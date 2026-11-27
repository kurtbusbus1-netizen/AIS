<?php
require __DIR__ . '/../shared/student_init.php';

if (is_post()) {
    verify_csrf();
    $action = input('action');
    if ($action === 'enroll') {
        $err = enroll_student((int)$student['id'], (int)input('section_id'));
        $err ? flash('error', $err) : flash('ok', 'Enrolled. The class is now on your schedule.');
    } elseif ($action === 'drop') {
        $en = q_one("SELECT en.id, c.code, t.enrollment_open FROM enrollments en JOIN sections s ON s.id = en.section_id JOIN courses c ON c.id = s.course_id JOIN terms t ON t.id = s.term_id
                     WHERE en.id = ? AND en.student_id = ? AND en.status = 'enrolled'", [(int)input('enrollment_id'), $student['id']]);
        if (!$en) flash('error', 'That enrollment was not found.');
        elseif (!$en['enrollment_open']) flash('error', 'Enrollment is closed, so classes can no longer be dropped online. Contact the registrar.');
        else { drop_enrollment((int)$en['id']); flash('ok', "Dropped {$en['code']}."); }
    }
    redirect('5-enrollment/enroll.php' . (input('q') !== '' ? '?q=' . urlencode(input('q')) : ''));
}

$search = input('q');
$mine = $term ? student_enrollments((int)$student['id'], (int)$term['id']) : [];
$mineSections = array_map('intval', array_column($mine, 'section_id'));
$mineCourses = array_map('intval', array_column($mine, 'course_id'));
$passed = passed_course_ids((int)$student['id']);
$offer = $term ? term_sections((int)$term['id'], $search !== '' ? '(c.code LIKE ? OR c.title LIKE ? OR s.instructor LIKE ?)' : '1', $search !== '' ? array_fill(0, 3, "%$search%") : []) : [];
$prereqs = [];
foreach (q_all("SELECT p.course_id, p.prereq_course_id, c.code FROM course_prerequisites p JOIN courses c ON c.id = p.prereq_course_id") as $p) $prereqs[$p['course_id']][] = $p;

page_header('Enrollment', 'student');
page_hero('Enrollment', $term ? term_label($term) : '', $term
    ? ($term['enrollment_open'] ? 'Enrollment is open. Pick one section per course.' : 'Enrollment is closed for this term.')
    : 'There is no active term yet.');
?>
<div class="wrap page">
  <div class="stats">
    <div class="stat"><small>Enrolled units</small><b><?= units_fmt(units_total($mine)) ?></b><span>of <?= $term ? units_fmt($term['max_units']) : '0' ?> allowed</span></div>
    <div class="stat"><small>Classes</small><b><?= count($mine) ?></b><span>this term</span></div>
    <div class="stat"><small>Status</small><b style="font-size:26px;line-height:1.35"><?= $term && $term['enrollment_open'] ? 'Open' : 'Closed' ?></b><span><?= $term ? 'Term ends ' . fmt_date($term['end_date'], 'M j') : '' ?></span></div>
    <div class="stat"><small>Program</small><b style="font-size:26px;line-height:1.35"><?= e($student['program_code'] ?: '—') ?></b><span>Year <?= e($student['year_level']) ?></span></div>
  </div>

  <?php if ($term): ?>
  <section class="panel" style="margin-top:24px">
    <div class="panel-head"><h2>My classes this term</h2><a class="btn btn-ghost btn-sm" href="<?= url('4-classes-scheduling/schedule.php') ?>"><?= icon('calendar') ?> Weekly view</a></div>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Course</th><th>Section</th><th>Schedule</th><th>Room</th><th class="num">Units</th><th></th></tr></thead>
      <tbody>
      <?php if (!$mine): ?><tr class="empty-row"><td colspan="6">No classes yet. Choose from the offerings below.</td></tr>
      <?php else: foreach ($mine as $r): ?>
        <tr>
          <td><b style="color:var(--ink)"><?= e($r['course_code']) ?></b><br><small class="muted"><?= e($r['course_title']) ?></small></td>
          <td><?= e($r['section_code']) ?><br><small class="muted"><?= e($r['instructor'] ?: 'TBA') ?></small></td>
          <td><?= e(meetings_text($r['meetings'])) ?></td><td><?= e($r['room'] ?: 'TBA') ?></td><td class="num"><?= units_fmt($r['units']) ?></td>
          <td class="num"><?php if ($term['enrollment_open']): ?>
            <form method="post" class="inline" data-confirm="Drop <?= e($r['course_code']) ?>?"><?= csrf_field() ?>
              <input type="hidden" name="action" value="drop"><input type="hidden" name="enrollment_id" value="<?= $r['id'] ?>">
              <button class="btn btn-ghost btn-sm"><?= icon('x') ?> Drop</button></form>
          <?php endif; ?></td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table></div>
  </section>

  <?php
    // Sort every offering into "you can enroll" or "you can't" (with the reason).
    // Classes you can't take are kept, just tucked into a collapsed section at the bottom,
    // with other programs' courses listed last.
    $available = []; $unavailable = [];
    foreach ($offer as $s) {
        if (in_array((int)$s['id'], $mineSections, true)) continue;   // already listed under "My classes"
        $left = (int)$s['capacity'] - (int)$s['enrolled'];
        $need = array_filter($prereqs[$s['course_id']] ?? [], fn($p) => !in_array((int)$p['prereq_course_id'], $passed, true));
        $otherProgram = !course_open_to_program($s['course_program_id'], $student['program_id']);
        if ($otherProgram) $reason = ['chip gray', 'For ' . $s['course_program_code'] . ' only'];
        elseif (in_array((int)$s['course_id'], $mineCourses, true)) $reason = ['chip gray', 'Other section taken'];
        elseif (in_array((int)$s['course_id'], $passed, true)) $reason = ['chip green', 'Passed'];
        elseif ($left <= 0) $reason = ['chip red', 'Full'];
        elseif ($need) $reason = ['chip amber', 'Needs ' . implode(', ', array_column($need, 'code'))];
        else $reason = null;
        $s['left'] = $left; $s['reason'] = $reason; $s['other'] = $otherProgram;
        if ($reason) $unavailable[] = $s; else $available[] = $s;
    }
    usort($unavailable, fn($a, $b) => [$a['other'], $a['course_code']] <=> [$b['other'], $b['course_code']]);

    $row = function (array $s) use ($term, $search) {
        ob_start(); ?>
        <tr>
          <td><b style="color:var(--ink)"><?= e($s['course_code']) ?></b><?= $s['course_program_code'] ? ' <span class="chip gray">' . e($s['course_program_code']) . '</span>' : '' ?><br><small class="muted"><?= e($s['course_title']) ?></small></td>
          <td><?= e($s['code']) ?><br><small class="muted"><?= e($s['instructor'] ?: 'TBA') ?></small></td>
          <td><?= e(meetings_text($s['meetings'])) ?></td>
          <td><?= e($s['room'] ?: 'TBA') ?></td>
          <td class="cap"><?= max(0, $s['left']) ?> of <?= (int)$s['capacity'] ?> left<div class="bar"><i style="width:<?= $s['capacity'] ? min(100, round($s['enrolled'] / $s['capacity'] * 100)) : 0 ?>%"></i></div></td>
          <td class="num"><?= units_fmt($s['units']) ?></td>
          <td class="num">
            <?php if ($s['reason']): ?><span class="<?= $s['reason'][0] ?>"><?= e($s['reason'][1]) ?></span>
            <?php elseif ($term['enrollment_open']): ?>
              <form method="post" class="inline"><?= csrf_field() ?>
                <input type="hidden" name="action" value="enroll"><input type="hidden" name="section_id" value="<?= $s['id'] ?>"><input type="hidden" name="q" value="<?= e($search) ?>">
                <button class="btn btn-red btn-sm"><?= icon('plus') ?> Enroll</button></form>
            <?php else: ?><span class="chip gray">Closed</span><?php endif; ?>
          </td>
        </tr>
        <?php return ob_get_clean();
    };
    $head = '<thead><tr><th>Course</th><th>Section</th><th>Schedule</th><th>Room</th><th>Slots</th><th class="num">Units</th><th></th></tr></thead>';
  ?>
  <section class="panel" style="margin-top:24px">
    <div class="panel-head">
      <div><h2>Classes you can enroll in</h2><p class="muted" style="margin:2px 0 0;font-size:13px"><?= e($student['program_code'] ?: 'Your program') ?> courses and general education</p></div>
      <form class="panel-tools" method="get"><label class="sr-only" for="q">Search offerings</label>
        <input id="q" name="q" type="search" value="<?= e($search) ?>" placeholder="Course code, title, or instructor">
        <button class="btn btn-crimson"><?= icon('search') ?> Search</button></form>
    </div>
    <div class="table-wrap"><table class="data">
      <?= $head ?>
      <tbody>
      <?php if (!$available): ?>
        <tr class="empty-row"><td colspan="7"><?= $search ? 'No classes you can take match your search.' : ($offer ? 'There are no more classes you can enroll in right now.' : 'No classes have been offered for this term yet.') ?></td></tr>
      <?php else: foreach ($available as $s) echo $row($s); endif; ?>
      </tbody>
    </table></div>
  </section>

  <?php if ($unavailable): ?>
  <details class="panel more-classes" style="margin-top:24px">
    <summary class="panel-head">
      <span><b>Classes you can't enroll in</b> <span class="chip gray"><?= count($unavailable) ?></span></span>
      <span class="muted more-hint">Other programs, full classes, or missing prerequisites. Click to show.</span>
    </summary>
    <div class="table-wrap"><table class="data">
      <?= $head ?>
      <tbody><?php foreach ($unavailable as $s) echo $row($s); ?></tbody>
    </table></div>
  </details>
  <?php endif; ?>
  <?php endif; ?>
</div>
<?php page_footer();
