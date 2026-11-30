<?php
// MODULE: Grades. Instructors enter grades for their own classes and submit them; the department chair approves,
// which locks them. The registrar sees every class and can correct locked grades with a logged reason.
$ALLOWED = ['admin', 'super_admin', 'chair', 'instructor'];
require __DIR__ . '/../shared/admin_init.php';
expire_incompletes();

$isRegistrar = in_array($user['role'], ['admin', 'super_admin'], true);
$canApprove = $isRegistrar || $user['role'] === 'chair';
$termId = (int)(input('term') ?: ($term['id'] ?? 0));
$selTerm = $termId ? q_one("SELECT * FROM terms WHERE id = ?", [$termId]) : null;
$sectionId = (int)input('section');
$onlyUngraded = input('show') === 'ungraded';

$sec = $sectionId ? q_one("SELECT s.*, c.code AS course_code, c.title AS course_title, c.units, c.program_id AS course_program_id, t.school_year, t.semester, t.id AS term_id, t.start_date, t.end_date, t.grade_deadline, t.closed_at
                           FROM sections s JOIN courses c ON c.id = s.course_id JOIN terms t ON t.id = s.term_id WHERE s.id = ?", [$sectionId]) : null;
if ($sectionId && (!$sec || !can_handle_section($user, $sec))) render_error(404, 'Class not found');
if ($sec) { $termId = (int)$sec['term_id']; $selTerm = q_one("SELECT * FROM terms WHERE id = ?", [$termId]); }

// Who may change this sheet right now
$notStarted = $sec && term_not_started($sec);
$termClosed = $sec && term_closed($sec);
$locked = $sec && ($sec['grades_status'] === 'approved' || $termClosed);
$waiting = $sec && $sec['grades_status'] === 'submitted';
$late = $sec && grade_deadline_passed($sec) && !$isRegistrar;
$canEdit = $sec && !$notStarted && ($isRegistrar || (!$locked && !$waiting && !$late));
$back = '3-courses-grades/grades.php?term=' . $termId;

if (is_post() && $sec) {
    $action = input('action');
    if (in_array($action, ['save', 'submit'], true)) {
        if (!$canEdit) { flash('error', $notStarted ? 'Classes have not started yet for this term.' : ($late ? 'The grade deadline has passed. Ask the registrar to enter late grades.' : ($termClosed ? 'This term is closed. Only the registrar can make audited corrections.' : 'This grade sheet is locked.'))); redirect('3-courses-grades/grades.php?section=' . $sectionId); }
        if ($action === 'submit' && $locked) { flash('error', 'This term or grade sheet is locked.'); redirect('3-courses-grades/grades.php?section=' . $sectionId); }
        $reason = input('grade_reason');
        if ($locked && mb_strlen($reason) < 5) { flash('error', 'These grades are locked. Write the reason for the correction (at least 5 characters).'); redirect('3-courses-grades/grades.php?section=' . $sectionId); }
        $n = 0;
        tx_begin();
        foreach ((array)($_POST['grade'] ?? []) as $enId => $g) {
            $g = trim((string)$g);
            if ($g !== '' && !in_array($g, GRADES, true)) continue;
            $val = $g === '' ? null : $g;
            $cur = q_one("SELECT student_id, grade FROM enrollments WHERE id = ? AND section_id = ? AND status = 'enrolled'", [(int)$enId, $sectionId]);
            if (!$cur || $cur['grade'] === $val) continue;
            q("UPDATE enrollments SET grade = ?, updated_at = ? WHERE id = ?", [$val, now_sql(), (int)$enId]);
            audit($locked ? 'grade_corrected' : 'grade_entered', 'student', (int)$cur['student_id'], ['course' => $sec['course_code'] . ' ' . $sec['code'], 'from' => $cur['grade'] ?? '—', 'to' => $val ?? '—'] + ($locked ? ['reason' => $reason] : []));
            if ($locked) notify_student((int)$cur['student_id'], "Grade correction in {$sec['course_code']}", "Your grade in {$sec['course_code']} was corrected to " . ($val ?? 'not graded') . ".\n\nView your grades here:\n" . abs_url('3-courses-grades/records.php'));
            $n++;
        }
        tx_commit();
        if ($action === 'submit') {
            $missing = (int)q_val("SELECT COUNT(*) FROM enrollments WHERE section_id = ? AND status = 'enrolled' AND grade IS NULL", [$sectionId]);
            if ($missing) { flash('error', "Saved $n change(s), but $missing student" . ($missing > 1 ? 's have' : ' has') . ' no grade yet. Grade everyone before submitting.'); redirect('3-courses-grades/grades.php?section=' . $sectionId); }
            q("UPDATE sections SET grades_status = 'submitted', grades_submitted_at = ?, grades_submitted_by = ? WHERE id = ?", [now_sql(), $user['id'], $sectionId]);
            audit('grades_submitted', 'section', $sectionId, ['class' => $sec['course_code'] . ' ' . $sec['code']]);
            flash('ok', "Grades for {$sec['course_code']} {$sec['code']} were submitted to the chair for approval.");
            redirect($back . '&saved=' . $sectionId);
        }
        flash($n ? 'ok' : 'info', $n ? "Saved $n grade" . ($n === 1 ? '' : 's') . " for {$sec['course_code']} {$sec['code']}." : 'No grade changes.');
        redirect($locked ? '3-courses-grades/grades.php?section=' . $sectionId : $back . '&saved=' . $sectionId);
    }
    if (in_array($action, ['approve', 'return'], true) && $canApprove && $waiting) {
        if ($termClosed && !$isRegistrar) { flash('error', 'This term is closed.'); redirect('3-courses-grades/grades.php?section=' . $sectionId); }
        if ($action === 'approve' && (int)$sec['grades_submitted_by'] === (int)$user['id'] && !$isRegistrar) {
            flash('error', 'You submitted these grades. Another chair or the registrar must approve them.');
            redirect('3-courses-grades/grades.php?section=' . $sectionId);
        }
        if ($action === 'approve') {
            q("UPDATE sections SET grades_status = 'approved', grades_approved_at = ?, grades_approved_by = ? WHERE id = ?", [now_sql(), $user['id'], $sectionId]);
            audit('grades_approved', 'section', $sectionId, ['class' => $sec['course_code'] . ' ' . $sec['code']]);
            foreach (q_all("SELECT student_id FROM enrollments WHERE section_id = ? AND status = 'enrolled'", [$sectionId]) as $r)
                notify_student((int)$r['student_id'], "Final grade posted: {$sec['course_code']}", "Your final grade in {$sec['course_code']} {$sec['course_title']} is posted. See My grades in the portal.\n\nView your grades here:\n" . abs_url('3-courses-grades/records.php'));
            flash('ok', "Approved. Grades for {$sec['course_code']} {$sec['code']} are now final and visible to students.");
        } else {
            q("UPDATE sections SET grades_status = 'returned' WHERE id = ?", [$sectionId]);
            audit('grades_returned', 'section', $sectionId, ['note' => input('note')]);
            if ($sec['grades_submitted_by'] && ($to = q_one("SELECT email, name FROM users WHERE id = ?", [$sec['grades_submitted_by']])))
                send_mail($to['email'], "Grades returned: {$sec['course_code']} {$sec['code']}", "Hi {$to['name']},\n\nThe grades you submitted for {$sec['course_code']} {$sec['code']} were returned for changes." . (input('note') ? "\n\nNote: " . input('note') : '') . "\n\nUpdate and re-submit grades here:\n" . abs_url('3-courses-grades/grades.php?section=' . $sectionId) . "\n\n" . school_name());
            flash('ok', 'Returned to the instructor for changes.');
        }
        redirect($back . '&saved=' . $sectionId);
    }
    redirect('3-courses-grades/grades.php?section=' . $sectionId);
}

page_header('Grades', 'admin');

if (!$sec) {
    // ---------- Class list ----------
    $scope = '1'; $p = [$termId];
    if ($user['role'] === 'instructor') { $scope = 's.instructor_user_id = ?'; $p[] = $user['id']; }
    elseif ($user['role'] === 'chair') { $scope = '(s.instructor_user_id = ? OR c.program_id = ? OR c.program_id IS NULL)'; $p[] = $user['id']; $p[] = $user['program_id'] ?? 0; }
    $filter = input('status');
    if (isset(GRADE_STATUS[$filter])) { $scope .= ' AND s.grades_status = ?'; $p[] = $filter; }
    $classes = $selTerm ? q_all("SELECT s.id, s.code, s.instructor, s.grades_status, c.code AS course_code, c.title AS course_title,
                                        COUNT(en.id) AS enrolled, SUM(CASE WHEN en.grade IS NOT NULL THEN 1 ELSE 0 END) AS graded
                                 FROM sections s JOIN courses c ON c.id = s.course_id
                                 LEFT JOIN enrollments en ON en.section_id = s.id AND en.status = 'enrolled'
                                 WHERE s.term_id = ? AND $scope GROUP BY s.id
                                 ORDER BY CASE s.grades_status WHEN 'submitted' THEN 0 WHEN 'returned' THEN 1 WHEN 'draft' THEN 2 ELSE 3 END, c.code, s.code", $p) : [];
    $toApprove = count(array_filter($classes, fn($c) => $c['grades_status'] === 'submitted'));
    $totEnrolled = array_sum(array_column($classes, 'enrolled'));
    $totGraded = array_sum(array_column($classes, 'graded'));
    $title = $user['role'] === 'instructor' ? ['My classes', 'and grades'] : ($user['role'] === 'chair' ? ['Grades', 'to approve'] : ['Courses', 'and grades']);
    page_hero($title[0], $title[1], $selTerm ? term_label($selTerm) . " · $totGraded of $totEnrolled grades entered" . (term_closed($selTerm) ? ' · Term closed' : ($canApprove && $toApprove ? " · $toApprove waiting for approval" : ''))
        . ($selTerm && $selTerm['grade_deadline'] ? ' · due ' . fmt_date($selTerm['grade_deadline'], 'M j') : '') : 'Add a term first');
    ?>
    <div class="wrap page">
      <?php if ($isRegistrar) courses_grades_tabs('grades'); ?>
      <section class="panel" style="margin-top:24px">
        <div class="panel-head">
          <div><h2><?= $user['role'] === 'instructor' ? 'Your classes' : 'Grade sheets by class' ?> <?= $selTerm && term_closed($selTerm) ? '<span class="chip red">Closed</span>' : '' ?></h2><p class="muted" style="margin:2px 0 0;font-size:13px">Instructors enter and submit grades. The chair approves them, which locks them and shows them to students.</p></div>
          <form class="panel-tools" method="get"><label class="sr-only" for="term">Term</label>
            <select id="term" name="term" onchange="this.form.submit()"><?= select_options(terms_map() ?: ['' => 'No terms'], $termId) ?></select>
            <label class="sr-only" for="status">Status</label><select id="status" name="status" onchange="this.form.submit()"><?= select_options(['' => 'Any status'] + array_map(fn($x) => $x[1], GRADE_STATUS), $filter) ?></select></form>
        </div>
        <div class="table-wrap"><table class="data">
          <thead><tr><th>Class</th><th>Instructor</th><th>Progress</th><th>Status</th><th style="text-align:right"></th></tr></thead>
          <tbody>
          <?php if (!$classes): ?><tr class="empty-row"><td colspan="5"><?= $user['role'] === 'instructor' ? 'No classes are assigned to you in this term. The registrar assigns instructors to classes.' : ($selTerm ? 'No classes match.' : 'Create a term and offer classes first.') ?></td></tr>
          <?php else: foreach ($classes as $c):
              $pct = $c['enrolled'] ? (int)round($c['graded'] / $c['enrolled'] * 100) : 0;
              $isSaved = (int)input('saved') === (int)$c['id']; ?>
            <tr id="class-<?= $c['id'] ?>"<?= $isSaved ? ' class="just-saved"' : '' ?>>
              <td><b style="color:var(--ink)"><?= e($c['course_code']) ?> <?= e($c['code']) ?></b><?= $isSaved ? ' <span class="chip green">Updated</span>' : '' ?><br><small class="muted"><?= e($c['course_title']) ?></small></td>
              <td><?= e($c['instructor'] ?: 'TBA') ?></td>
              <td class="cap"><?php if (!$c['enrolled']): ?><span class="muted">No students</span>
                <?php else: ?><?= (int)$c['graded'] ?> of <?= (int)$c['enrolled'] ?> graded<div class="bar"><i style="width:<?= $pct ?>%"></i></div><?php endif; ?></td>
              <td><?= grade_status_chip($c['grades_status']) ?><?= $selTerm && term_closed($selTerm) ? ' <span class="chip red">Closed</span>' : '' ?></td>
              <td class="num"><?php if ($c['enrolled']):
                  $primary = ($canApprove && $c['grades_status'] === 'submitted') ? 'Review and approve' : (in_array($c['grades_status'], ['approved', 'submitted'], true) ? 'View grades' : 'Enter grades'); ?>
                <a class="btn btn-sm <?= $primary === 'View grades' ? 'btn-ghost' : 'btn-red' ?>" href="<?= url('3-courses-grades/grades.php?section=' . $c['id']) ?>"><?= icon($primary === 'View grades' ? 'search' : 'edit') ?> <?= $primary ?></a><?php endif; ?></td>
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
$dist = array_count_values(array_filter(array_column($roster, 'grade')));

page_hero($sec['course_code'] . ' ' . $sec['code'], 'grades', "{$sec['course_title']} · {$sec['semester']} Semester {$sec['school_year']} · " . ($sec['instructor'] ?: 'No instructor'),
    '<a class="btn btn-outline-light" href="' . url($back) . '">' . icon('left') . ' All classes</a> <a class="btn btn-outline-light" href="#" onclick="window.print();return false">' . icon('print') . ' Print</a>');
?>
<div class="wrap page">
  <div class="stats">
    <div class="stat"><small>Students</small><b><?= count($roster) ?></b><span>enrolled</span></div>
    <div class="stat"><small>Graded</small><b><?= $graded ?></b><span>of <?= count($roster) ?></span></div>
    <div class="stat"><small>Status</small><b style="font-size:22px;line-height:1.5"><?= e(GRADE_STATUS[$sec['grades_status']][1] ?? 'Draft') ?><?= $termClosed ? ' <span class="chip red">Closed</span>' : '' ?></b><span><?= $sec['grade_deadline'] ? 'Due ' . fmt_date($sec['grade_deadline'], 'M j') : 'No deadline set' ?></span></div>
    <div class="stat"><small>Passed</small><b><?= count(array_filter($roster, fn($r) => grade_remark($r['grade']) === 'Passed')) ?></b><span><?= isset($dist['5.00']) ? $dist['5.00'] . ' failed' : 'none failed' ?><?= isset($dist['INC']) ? ' · ' . $dist['INC'] . ' INC' : '' ?></span></div>
  </div>

  <?php if ($waiting && $canApprove): ?>
  <section class="panel" style="margin-top:24px">
    <div class="panel-head"><h2>Approve these grades?</h2><span class="chip amber">Submitted <?= $sec['grades_submitted_at'] ? e(date('M j, g:ia', strtotime($sec['grades_submitted_at']))) : '' ?></span></div>
    <form method="post" class="panel-body inline-form"><?= csrf_field() ?>
      <p class="muted" style="flex-basis:100%;margin:0 0 8px">Approving makes the grades final: students see them, and later changes need a logged correction by the registrar.</p>
      <div class="field" style="flex:1"><label for="note">Note to the instructor (for returning)</label><input id="note" name="note"></div>
      <button class="btn btn-ghost" name="action" value="return"><?= icon('left') ?> Return for changes</button>
      <button class="btn btn-red" name="action" value="approve" data-confirm-button="Approve and lock these grades?"><?= icon('check') ?> Approve and lock</button>
    </form>
  </section>
  <?php endif; ?>

  <section class="panel" style="margin-top:24px">
    <form method="post">
      <?= csrf_field() ?>
      <div class="panel-head grade-sheet-head">
        <div><h2>Grade sheet</h2><p class="muted" style="margin:2px 0 0;font-size:13px">
          <?php if ($notStarted): ?>Classes have not started yet for this term. Grade encoding opens on <?= e(fmt_date($sec['start_date'], 'M j, Y')) ?>.
          <?php elseif ($termClosed): ?>This term is closed. <?= $isRegistrar ? 'As registrar you can correct a grade with a reason; it is logged and the student is emailed.' : 'Grades can no longer change.' ?>
          <?php elseif ($locked): ?>Approved and locked. <?= $isRegistrar ? 'As registrar you can correct a grade with a reason; it is logged and the student is emailed.' : 'Ask the registrar for corrections.' ?>
          <?php elseif ($waiting): ?>Submitted and waiting for the chair.
          <?php elseif ($late): ?>The grade deadline passed. The registrar can enter late grades.
          <?php else: ?>1.00 to 3.00 passes, 5.00 fails. INC must be completed within <?= (int)($selTerm['inc_months'] ?? 12) ?> months or it becomes 5.00. Save as you go, then submit.<?php endif; ?></p></div>
        <div class="panel-tools">
          <a class="btn btn-ghost btn-sm" href="<?= url('3-courses-grades/grades.php?section=' . $sectionId . ($onlyUngraded ? '' : '&show=ungraded')) ?>"><?= $onlyUngraded ? 'Show all students' : 'Show only not graded' ?></a>
          <?php if ($canEdit): ?>
            <button class="btn btn-ghost" name="action" value="save"><?= icon('check') ?> Save</button>
            <?php if (!$locked): ?><button class="btn btn-red" name="action" value="submit" data-confirm-button="Submit these grades to the chair? You can't change them while they're being reviewed."><?= icon('share') ?> Submit for approval</button><?php endif; ?>
          <?php endif; ?>
        </div>
      </div>
      <?php if ($canEdit && $locked): ?><div class="panel-body" style="padding-top:0"><div class="field"><label for="grade_reason">Reason for the correction</label><input id="grade_reason" name="grade_reason" required placeholder="For example: completion of INC, computation error"></div></div><?php endif; ?>
      <div class="table-wrap"><table class="data">
        <thead><tr><th>Student no.</th><th>Name</th><th>Program</th><th>Grade</th><th>Remarks</th></tr></thead>
        <tbody>
        <?php if (!$shown): ?><tr class="empty-row"><td colspan="5"><?= $onlyUngraded ? 'Every student in this class has a grade.' : 'No students are enrolled in this class.' ?></td></tr>
        <?php else: foreach ($shown as $r): ?>
          <tr>
            <td><code><?= e($r['student_no']) ?></code></td>
            <td><?php if ($isRegistrar): ?><a href="<?= url('2-student-records/student.php?id=' . $r['student_id']) ?>"><?php endif; ?><b style="color:var(--ink)"><?= e("{$r['last_name']}, {$r['first_name']}") ?></b><?= $isRegistrar ? '</a>' : '' ?></td>
            <td><?= e($r['program_code'] ?: '—') ?></td>
            <td><?php if ($canEdit): ?><label class="sr-only" for="g<?= $r['id'] ?>">Grade for <?= e("{$r['first_name']} {$r['last_name']}") ?></label>
              <select id="g<?= $r['id'] ?>" name="grade[<?= $r['id'] ?>]" class="grade-select"><?= select_options($gradeOpts, $r['grade'] ?? '') ?></select>
              <?php else: ?><b style="color:var(--ink);font-family:var(--mono)"><?= e($r['grade'] ?? '—') ?></b><?php endif; ?></td>
            <td><?= grade_chip($r['grade']) ?></td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table></div>
    </form>
  </section>
</div>
<?php page_footer();
