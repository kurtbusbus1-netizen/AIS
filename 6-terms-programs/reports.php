<?php
// Reports: enrollment by program and year level, class fill rates, grade completion, and collections, with CSV downloads.
require __DIR__ . '/../shared/admin_init.php';
$termId = (int)(input('term') ?: ($term['id'] ?? 0));
$selTerm = $termId ? q_one("SELECT * FROM terms WHERE id = ?", [$termId]) : null;
$report = input('report', 'enrollment');

$byProgram = $selTerm ? q_all("SELECT COALESCE(p.code, 'None') AS program, st.year_level,
                                      COUNT(DISTINCT st.id) AS students, SUM(c.units) AS units,
                                      COUNT(DISTINCT CASE WHEN r.status = 'registered' THEN st.id END) AS registered
                               FROM enrollments en JOIN sections s ON s.id = en.section_id JOIN courses c ON c.id = s.course_id
                               JOIN students st ON st.id = en.student_id LEFT JOIN programs p ON p.id = st.program_id
                               LEFT JOIN registrations r ON r.student_id = st.id AND r.term_id = s.term_id
                               WHERE s.term_id = ? AND en.status = 'enrolled' GROUP BY p.code, st.year_level ORDER BY p.code, st.year_level", [$termId]) : [];
$classes = $selTerm ? q_all("SELECT c.code AS course, s.code AS section, s.instructor, s.capacity, s.grades_status,
                                    (SELECT COUNT(*) FROM enrollments e WHERE e.section_id = s.id AND e.status = 'enrolled') AS enrolled,
                                    (SELECT COUNT(*) FROM waitlist w WHERE w.section_id = s.id) AS waitlisted
                             FROM sections s JOIN courses c ON c.id = s.course_id WHERE s.term_id = ? ORDER BY c.code, s.code", [$termId]) : [];
$money = $selTerm ? q_one("SELECT COUNT(*) n, COALESCE(SUM(amount),0) total FROM payments WHERE term_id = ?", [$termId]) : ['n' => 0, 'total' => 0];

if (input('export') === 'csv') {
    if ($report === 'classes') send_csv("classes-$termId.csv", ['Course', 'Section', 'Instructor', 'Enrolled', 'Capacity', 'Waitlisted', 'Grades'],
        array_map(fn($c) => [$c['course'], $c['section'], $c['instructor'], $c['enrolled'], $c['capacity'], $c['waitlisted'], GRADE_STATUS[$c['grades_status']][1] ?? ''], $classes));
    send_csv("enrollment-$termId.csv", ['Program', 'Year level', 'Students', 'Officially enrolled', 'Units'],
        array_map(fn($r) => [$r['program'], $r['year_level'], $r['students'], $r['registered'], $r['units']], $byProgram));
}
$totStudents = array_sum(array_column($byProgram, 'students'));
$progTotals = [];
foreach ($byProgram as $r) $progTotals[$r['program']] = ($progTotals[$r['program']] ?? 0) + (int)$r['students'];
arsort($progTotals);
$maxProg = max($progTotals ?: [1]);
$full = count(array_filter($classes, fn($c) => $c['enrolled'] >= $c['capacity']));
$gradesDone = count(array_filter($classes, fn($c) => $c['grades_status'] === 'approved'));

page_header('Reports', 'admin');
page_hero('Term', 'reports', $selTerm ? term_label($selTerm) : 'No term');
?>
<div class="wrap page">
  <section class="panel overlap" style="margin-top:-56px">
    <form class="panel-body inline-form" method="get">
      <div class="field"><label for="term">Term</label><select id="term" name="term" onchange="this.form.submit()"><?= select_options(terms_map() ?: ['' => 'No terms'], $termId) ?></select></div>
      <a class="btn btn-ghost" href="?<?= http_build_query(['term' => $termId, 'report' => 'enrollment', 'export' => 'csv']) ?>"><?= icon('download') ?> Enrollment CSV</a>
      <a class="btn btn-ghost" href="?<?= http_build_query(['term' => $termId, 'report' => 'classes', 'export' => 'csv']) ?>"><?= icon('download') ?> Classes CSV</a>
      <a class="btn btn-ghost" href="<?= url('3-courses-grades/standing.php?term=' . $termId) ?>"><?= icon('layers') ?> Dean's list</a>
    </form>
  </section>
  <div class="stats" style="margin-top:24px">
    <div class="stat"><small>Students enrolled</small><b data-count="<?= $totStudents ?>"><?= number_format($totStudents) ?></b><span><?= number_format(array_sum(array_column($byProgram, 'registered'))) ?> officially enrolled</span></div>
    <div class="stat"><small>Classes</small><b><?= count($classes) ?></b><span><?= $full ?> full</span></div>
    <div class="stat"><small>Grades approved</small><b><?= $gradesDone ?></b><span>of <?= count($classes) ?> classes</span></div>
    <div class="stat"><small>Collections</small><b style="font-size:24px;line-height:1.5"><?= e(money($money['total'])) ?></b><span><?= (int)$money['n'] ?> payments</span></div>
  </div>
  <div class="two-col" style="margin-top:24px">
    <section class="panel">
      <div class="panel-head"><h2>Students by program</h2></div>
      <div class="panel-body">
        <?php if (!$progTotals): ?><p class="muted" style="margin:0">No enrollments in this term.</p><?php endif; ?>
        <?php foreach ($progTotals as $prog => $n): ?>
          <div class="cap" style="margin-bottom:12px"><div style="display:flex;justify-content:space-between"><b style="color:var(--ink)"><?= e($prog) ?></b><span><?= number_format($n) ?></span></div><div class="bar"><i style="width:<?= round($n / $maxProg * 100) ?>%"></i></div></div>
        <?php endforeach; ?>
      </div>
    </section>
    <section class="panel">
      <div class="panel-head"><h2>By program and year</h2></div>
      <div class="table-wrap"><table class="data">
        <thead><tr><th>Program</th><th>Year</th><th class="num">Students</th><th class="num">Official</th><th class="num">Units</th></tr></thead>
        <tbody><?php if (!$byProgram): ?><tr class="empty-row"><td colspan="5">No data.</td></tr><?php endif; ?>
        <?php foreach ($byProgram as $r): ?><tr><td><?= e($r['program']) ?></td><td><?= (int)$r['year_level'] ?></td><td class="num"><?= number_format($r['students']) ?></td><td class="num"><?= number_format($r['registered']) ?></td><td class="num"><?= units_fmt($r['units']) ?></td></tr><?php endforeach; ?>
        </tbody>
      </table></div>
    </section>
  </div>
  <section class="panel" style="margin-top:24px">
    <div class="panel-head"><h2>Classes</h2><span class="muted">Fullest first</span></div>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Class</th><th>Instructor</th><th>Fill</th><th class="num">Waitlist</th><th>Grades</th></tr></thead>
      <tbody><?php usort($classes, fn($a, $b) => ($b['enrolled'] / max(1, $b['capacity'])) <=> ($a['enrolled'] / max(1, $a['capacity'])));
      foreach (array_slice($classes, 0, 100) as $c): ?>
        <tr><td><b style="color:var(--ink)"><?= e($c['course']) ?> <?= e($c['section']) ?></b></td><td><?= e($c['instructor'] ?: 'TBA') ?></td>
          <td class="cap"><?= (int)$c['enrolled'] ?> / <?= (int)$c['capacity'] ?><div class="bar"><i style="width:<?= min(100, round($c['enrolled'] / max(1, $c['capacity']) * 100)) ?>%"></i></div></td>
          <td class="num"><?= (int)$c['waitlisted'] ?: '—' ?></td><td><?= grade_status_chip($c['grades_status']) ?></td></tr>
      <?php endforeach; if (!$classes): ?><tr class="empty-row"><td colspan="5">No classes.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </section>
</div>
<?php page_footer();
