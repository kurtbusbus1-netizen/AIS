<?php
// Curriculum checklist: every course in the student's curriculum by year and semester, with what is passed, in progress, or still to take.
require __DIR__ . '/../shared/bootstrap.php';
require __DIR__ . '/../shared/academics.php';
$user = require_role(['student', 'admin', 'super_admin', 'chair', 'instructor']);
$isStudent = $user['role'] === 'student';
$s = $isStudent ? current_student()
    : q_one("SELECT s.*, p.code AS program_code, p.name AS program_name FROM students s LEFT JOIN programs p ON p.id = s.program_id WHERE s.id = ?", [(int)input('student')]);
if (!$s) render_error(404, 'Student not found.');
if (!$isStudent && !in_array($user['role'], ['admin', 'super_admin'], true) && (int)$s['adviser_user_id'] !== (int)$user['id']) render_error(403, 'You can only see checklists of your advisees.');

$cur = $s['curriculum_id'] ? q_one("SELECT * FROM curricula WHERE id = ?", [$s['curriculum_id']])
    : ($s['program_id'] ? q_one("SELECT * FROM curricula WHERE program_id = ? ORDER BY effective_year DESC LIMIT 1", [$s['program_id']]) : null);
$items = $cur ? q_all("SELECT cc.year_level, cc.semester, c.id, c.code, c.title, c.units FROM curriculum_courses cc JOIN courses c ON c.id = cc.course_id
                       WHERE cc.curriculum_id = ? ORDER BY cc.year_level, CASE cc.semester WHEN '1st' THEN 1 WHEN '2nd' THEN 2 ELSE 3 END, c.code", [$cur['id']]) : [];
$taken = [];
foreach (released_grades(student_enrollments((int)$s['id'])) as $r) {
    $prev = $taken[$r['course_id']] ?? null;
    $passed = grade_remark($r['grade']) === 'Passed';
    if (!$prev || $passed) $taken[$r['course_id']] = $r + ['passed' => $passed];
}
$need = array_sum(array_column($items, 'units'));
$done = array_sum(array_map(fn($i) => !empty($taken[$i['id']]['passed']) ? (float)$i['units'] : 0, $items));
$groups = [];
foreach ($items as $i) $groups["Year {$i['year_level']} · {$i['semester']} Semester"][] = $i;

page_header('Curriculum checklist', $isStudent ? 'student' : 'admin');
page_hero('Curriculum', 'checklist', "{$s['first_name']} {$s['last_name']} · " . ($cur ? e($cur['name']) . ' · ' . units_fmt($done) . ' of ' . units_fmt($need) . ' units completed' : 'No curriculum assigned yet'),
    '<button class="btn btn-outline-light" data-print>' . icon('print') . ' Print</button>');
?>
<div class="wrap page">
  <?php if (!$cur): ?>
    <section class="panel overlap" style="margin-top:-56px"><div class="panel-body"><p style="margin:0">No curriculum is set up for <?= e($s['program_code'] ?: 'this student') ?> yet. The registrar adds curricula under Courses and grades → Curricula.</p></div></section>
  <?php else: $pct = $need ? round($done / $need * 100) : 0; ?>
  <div class="stats">
    <div class="stat"><small>Completed</small><b><?= $pct ?>%</b><span><?= units_fmt($done) ?> of <?= units_fmt($need) ?> units</span></div>
    <div class="stat"><small>Courses passed</small><b><?= count(array_filter($items, fn($i) => !empty($taken[$i['id']]['passed']))) ?></b><span>of <?= count($items) ?></span></div>
    <div class="stat"><small>In progress</small><b><?= count(array_filter($items, fn($i) => isset($taken[$i['id']]) && empty($taken[$i['id']]['passed']) && $taken[$i['id']]['grade'] === null)) ?></b><span>this term</span></div>
    <div class="stat"><small>Remaining</small><b><?= count(array_filter($items, fn($i) => empty($taken[$i['id']]['passed']))) ?></b><span>courses</span></div>
  </div>
  <?php foreach ($groups as $label => $rows): ?>
  <section class="panel" style="margin-top:24px">
    <div class="panel-head"><h2><?= e($label) ?></h2><span class="muted"><?= units_fmt(array_sum(array_column($rows, 'units'))) ?> units</span></div>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Course</th><th>Title</th><th class="num">Units</th><th>Grade</th><th>Status</th></tr></thead>
      <tbody><?php foreach ($rows as $i): $t = $taken[$i['id']] ?? null; ?>
        <tr><td><b style="color:var(--ink)"><?= e($i['code']) ?></b></td><td><?= e($i['title']) ?></td><td class="num"><?= units_fmt($i['units']) ?></td>
          <td><?= $t && $t['grade'] ? '<b>' . e($t['grade']) . '</b> <small class="muted">' . e("{$t['semester']} {$t['school_year']}") . '</small>' : '—' ?></td>
          <td><?= $t ? ($t['passed'] ? '<span class="chip green">Passed</span>' : ($t['grade'] === null ? '<span class="chip blue">In progress</span>' : grade_chip($t['grade']))) : '<span class="chip gray">Not taken</span>' ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
  </section>
  <?php endforeach; endif; ?>
</div>
<?php page_footer();
