<?php
require __DIR__ . '/../shared/student_init.php';

$all = student_enrollments((int)$student['id']);
$byTerm = group_by_term($all);
$cum = gwa($all);
$earned = units_total(array_filter($all, fn($r) => grade_remark($r['grade']) === 'Passed'));

page_header('Grades', 'student');
page_hero('Academic', 'records', "{$student['first_name']} {$student['last_name']} · {$student['student_no']}" . ($student['program_code'] ? " · {$student['program_code']}" : ''),
    '<button class="btn btn-red" data-print>' . icon('print') . ' Print</button>');
?>
<div class="wrap page">
  <div class="stats">
    <div class="stat"><small>Cumulative GWA</small><b><?= $cum !== null ? number_format($cum, 2) : '—' ?></b><span>1.00 highest, 3.00 passing</span></div>
    <div class="stat"><small>Units earned</small><b><?= units_fmt($earned) ?></b><span>From passed courses</span></div>
    <div class="stat"><small>Courses taken</small><b><?= count($all) ?></b><span>Across <?= count($byTerm) ?> term<?= count($byTerm) === 1 ? '' : 's' ?></span></div>
    <div class="stat"><small>Program</small><b style="font-size:26px;line-height:1.35"><?= e($student['program_code'] ?: '—') ?></b><span>Year <?= e($student['year_level']) ?></span></div>
  </div>

  <div class="notice info" style="margin-top:24px">
    <b>Where do these grades come from?</b> Your instructors' final grades are entered by the registrar for each class.
    A course shows <b>In progress</b> until its grade is entered. GWA counts only numeric grades (1.00 to 5.00), weighted by units.
    If a grade looks wrong, contact the registrar.
  </div>

  <?php if (!$byTerm): ?>
    <section class="panel" style="margin-top:24px"><div class="panel-body"><p class="muted" style="margin:0">No academic records yet.</p></div></section>
  <?php endif; ?>

  <?php foreach ($byTerm as $rows): $t = $rows[0]; $tg = gwa($rows); ?>
  <section class="panel" style="margin-top:24px">
    <div class="panel-head"><h2><?= e("{$t['semester']} Semester {$t['school_year']}") ?></h2>
      <span class="muted">Term GWA: <b style="color:var(--ink)"><?= $tg !== null ? number_format($tg, 2) : '—' ?></b></span></div>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Course</th><th>Title</th><th>Section</th><th class="num">Units</th><th class="num">Grade</th><th>Remarks</th></tr></thead>
      <tbody><?php foreach ($rows as $r): ?>
        <tr><td><b style="color:var(--ink)"><?= e($r['course_code']) ?></b></td><td><?= e($r['course_title']) ?></td><td><?= e($r['section_code']) ?></td>
            <td class="num"><?= units_fmt($r['units']) ?></td><td class="num"><b><?= e($r['grade'] ?? '—') ?></b></td><td><?= grade_chip($r['grade']) ?></td></tr>
      <?php endforeach; ?></tbody>
      <tfoot><tr><td colspan="3">Total</td><td class="num"><?= units_fmt(units_total($rows)) ?></td><td class="num"><?= $tg !== null ? number_format($tg, 2) : '' ?></td><td></td></tr></tfoot>
    </table></div>
  </section>
  <?php endforeach; ?>
</div>
<?php page_footer();
