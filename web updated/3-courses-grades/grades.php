<?php
// MODULE 6: Grade entry for admins (registrar).
// Lists every class in a term with grading progress; each class opens a grade sheet.
require __DIR__ . '/../shared/admin_init.php';

$termId = (int)(input('term') ?: ($term['id'] ?? 0));
$selTerm = $termId ? q_one("SELECT * FROM terms WHERE id = ?", [$termId]) : null;
$sectionId = (int)input('section');
$onlyUngraded = input('show') === 'ungraded';

$sec = $sectionId ? q_one("SELECT s.*, c.code AS course_code, c.title AS course_title, c.units, t.school_year, t.semester, t.id AS term_id, t.end_date
                           FROM sections s JOIN courses c ON c.id = s.course_id JOIN terms t ON t.id = s.term_id WHERE s.id = ?", [$sectionId]) : null;
if ($sectionId && !$sec) render_error(404, 'Class not found');
if ($sec) { $termId = (int)$sec['term_id']; $selTerm = q_one("SELECT * FROM terms WHERE id = ?", [$termId]); }

// Save the grade sheet
if (is_post() && input('action') === 'save' && $sec) {
    $n = 0; $bad = 0;
    foreach ((array)($_POST['grade'] ?? []) as $enId => $g) {
        $g = trim((string)$g);
        if ($g !== '' && !in_array($g, GRADES, true)) { $bad++; continue; }
        $val = $g === '' ? null : $g;
        $n += q("UPDATE enrollments SET grade = ?, updated_at = ? WHERE id = ? AND section_id = ? AND status = 'enrolled' AND grade IS NOT ?",
                [$val, now_sql(), (int)$enId, $sectionId, $val])->rowCount();
    }
    flash($n ? 'ok' : 'info', $n ? "Saved $n grade" . ($n === 1 ? '' : 's') . " for {$sec['course_code']} {$sec['code']}." : "No grade changes for {$sec['course_code']} {$sec['code']}.");
    redirect('3-courses-grades/grades.php?term=' . $sec['term_id'] . '&saved=' . $sectionId);   // back to the class list
}

page_header('Grades', 'admin');

if (!$sec) {
    // ---------- Class list with grading progress ----------
    $classes = $selTerm ? q_all("SELECT s.id, s.code, s.instructor, c.code AS course_code, c.title AS course_title,
                                        COUNT(en.id) AS enrolled, SUM(CASE WHEN en.grade IS NOT NULL THEN 1 ELSE 0 END) AS graded
                                 FROM sections s JOIN courses c ON c.id = s.course_id
                                 LEFT JOIN enrollments en ON en.section_id = s.id AND en.status = 'enrolled'
                                 WHERE s.term_id = ? GROUP BY s.id ORDER BY c.code, s.code", [$termId]) : [];
    $totEnrolled = array_sum(array_column($classes, 'enrolled'));
    $totGraded = array_sum(array_column($classes, 'graded'));
    page_hero('Courses', 'and grades', $selTerm ? term_label($selTerm) . " · $totGraded of $totEnrolled grades entered" : 'Add a term first');
    ?>
    <div class="wrap page">
      <?php courses_grades_tabs('grades'); ?>
      <section class="panel" style="margin-top:24px">
        <div class="panel-head">
          <div><h2>Grade entry by class</h2><p class="muted" style="margin:2px 0 0;font-size:13px">Open a class to enter its final grades. Students see them on their Grades page, and they count toward GWA.</p></div>
          <form class="panel-tools" method="get"><label class="sr-only" for="term">Term</label>
            <select id="term" name="term" onchange="this.form.submit()"><?= select_options(terms_map() ?: ['' => 'No terms'], $termId) ?></select></form>
        </div>
        <div class="table-wrap"><table class="data">
          <thead><tr><th>Class</th><th>Instructor</th><th>Progress</th><th style="text-align:right"></th></tr></thead>
          <tbody>
          <?php if (!$classes): ?><tr class="empty-row"><td colspan="4"><?= $selTerm ? 'No classes in this term.' : 'Create a term and offer classes first.' ?></td></tr>
          <?php else: foreach ($classes as $c):
              $pct = $c['enrolled'] ? (int)round($c['graded'] / $c['enrolled'] * 100) : 0;
              $done = $c['enrolled'] > 0 && (int)$c['graded'] === (int)$c['enrolled']; ?>
            <tr id="class-<?= $c['id'] ?>"<?= (int)input('saved') === (int)$c['id'] ? ' class="just-saved"' : '' ?>>
              <td><b style="color:var(--ink)"><?= e($c['course_code']) ?> <?= e($c['code']) ?></b><?= (int)input('saved') === (int)$c['id'] ? ' <span class="chip green">Just saved</span>' : '' ?><br><small class="muted"><?= e($c['course_title']) ?></small></td>
              <td><?= e($c['instructor'] ?: 'TBA') ?></td>
              <td class="cap"><?php if (!$c['enrolled']): ?><span class="muted">No students</span>
                <?php else: ?><?= (int)$c['graded'] ?> of <?= (int)$c['enrolled'] ?> graded <?= $done ? '<span class="chip green">Done</span>' : '' ?><div class="bar"><i style="width:<?= $pct ?>%"></i></div><?php endif; ?></td>
              <td class="num"><?php if ($c['enrolled']): ?><a class="btn btn-sm <?= $done ? 'btn-ghost' : 'btn-red' ?>" href="<?= url('3-courses-grades/grades.php?section=' . $c['id']) ?>"><?= icon('edit') ?> <?= $done ? 'Review grades' : 'Enter grades' ?></a><?php endif; ?></td>
            </tr>
          <?php endforeach; endif; ?>
          </tbody>
        </table></div>
      </section>
    </div>
    <?php
    page_footer();
    exit;
}

// ---------- Grade sheet for one class ----------
$roster = q_all("SELECT en.id, en.grade, st.id AS student_id, st.student_no, st.first_name, st.last_name, p.code AS program_code
                 FROM enrollments en JOIN students st ON st.id = en.student_id LEFT JOIN programs p ON p.id = st.program_id
                 WHERE en.section_id = ? AND en.status = 'enrolled' ORDER BY st.last_name, st.first_name", [$sectionId]);
$graded = count(array_filter($roster, fn($r) => $r['grade'] !== null));
$shown = $onlyUngraded ? array_values(array_filter($roster, fn($r) => $r['grade'] === null)) : $roster;
$gradeOpts = ['' => 'Not graded'] + array_combine(GRADES, array_map(fn($g) => $g . ' · ' . grade_remark($g), GRADES));
$back = url('3-courses-grades/grades.php?term=' . $termId);

page_hero($sec['course_code'] . ' ' . $sec['code'], 'grades', "{$sec['course_title']} · {$sec['semester']} Semester {$sec['school_year']} · " . ($sec['instructor'] ?: 'No instructor'),
    '<a class="btn btn-outline-light" href="' . $back . '">' . icon('left') . ' All classes</a>');
?>
<div class="wrap page">
  <div class="stats">
    <div class="stat"><small>Students</small><b><?= count($roster) ?></b><span>enrolled</span></div>
    <div class="stat"><small>Graded</small><b><?= $graded ?></b><span>of <?= count($roster) ?></span></div>
    <div class="stat"><small>Not graded</small><b><?= count($roster) - $graded ?></b><span><?= count($roster) - $graded ? 'still in progress' : 'all done' ?></span></div>
    <div class="stat"><small>Units</small><b><?= units_fmt($sec['units']) ?></b><span>per student</span></div>
  </div>

  <section class="panel" style="margin-top:24px">
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="save">
      <div class="panel-head grade-sheet-head">
        <div><h2>Grade sheet</h2><p class="muted" style="margin:2px 0 0;font-size:13px">1.00 to 3.00 passes, 5.00 fails. INC is incomplete, DRP is dropped. Choose "Not graded" to clear a grade.</p></div>
        <div class="panel-tools">
          <a class="btn btn-ghost btn-sm" href="<?= url('3-courses-grades/grades.php?section=' . $sectionId . ($onlyUngraded ? '' : '&show=ungraded')) ?>"><?= $onlyUngraded ? 'Show all students' : 'Show only not graded' ?></a>
          <button class="btn btn-red" data-confirm-button="Are you sure?"><?= icon('check') ?> Save grades</button>
        </div>
      </div>
      <div class="table-wrap"><table class="data">
        <thead><tr><th>Student no.</th><th>Name</th><th>Program</th><th>Grade</th><th>Remarks</th></tr></thead>
        <tbody>
        <?php if (!$shown): ?><tr class="empty-row"><td colspan="5"><?= $onlyUngraded ? 'Every student in this class has a grade.' : 'No students are enrolled in this class.' ?></td></tr>
        <?php else: foreach ($shown as $r): ?>
          <tr>
            <td><code><?= e($r['student_no']) ?></code></td>
            <td><a href="<?= url('2-student-records/student.php?id=' . $r['student_id']) ?>"><b style="color:var(--ink)"><?= e("{$r['last_name']}, {$r['first_name']}") ?></b></a></td>
            <td><?= e($r['program_code'] ?: '—') ?></td>
            <td><label class="sr-only" for="g<?= $r['id'] ?>">Grade for <?= e("{$r['first_name']} {$r['last_name']}") ?></label>
              <select id="g<?= $r['id'] ?>" name="grade[<?= $r['id'] ?>]" class="grade-select"><?= select_options($gradeOpts, $r['grade'] ?? '') ?></select></td>
            <td><?= grade_chip($r['grade']) ?></td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table></div>
    </form>
  </section>
</div>
<?php page_footer();
