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
    <div class="panel-head"><h2>My classes this term</h2><a class="btn btn-ghost btn-sm" href="<?= url('4-terms-scheduling/schedule.php') ?>"><?= icon('calendar') ?> Weekly view</a></div>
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

  <section class="panel" style="margin-top:24px">
    <div class="panel-head">
      <h2>Class offerings</h2>
      <form class="panel-tools" method="get"><label class="sr-only" for="q">Search offerings</label>
        <input id="q" name="q" type="search" value="<?= e($search) ?>" placeholder="Course code, title, or instructor">
        <button class="btn btn-crimson"><?= icon('search') ?> Search</button></form>
    </div>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Course</th><th>Section</th><th>Schedule</th><th>Room</th><th>Slots</th><th class="num">Units</th><th></th></tr></thead>
      <tbody>
      <?php if (!$offer): ?><tr class="empty-row"><td colspan="7"><?= $search ? 'No classes match your search.' : 'No classes have been offered for this term yet.' ?></td></tr>
      <?php else: foreach ($offer as $s):
          $left = (int)$s['capacity'] - (int)$s['enrolled'];
          $need = array_filter($prereqs[$s['course_id']] ?? [], fn($p) => !in_array((int)$p['prereq_course_id'], $passed, true));
          if (in_array((int)$s['id'], $mineSections, true)) $state = ['chip blue', 'Enrolled'];
          elseif (in_array((int)$s['course_id'], $mineCourses, true)) $state = ['chip gray', 'Other section taken'];
          elseif (in_array((int)$s['course_id'], $passed, true)) $state = ['chip green', 'Passed'];
          elseif ($left <= 0) $state = ['chip red', 'Full'];
          elseif ($need) $state = ['chip amber', 'Needs ' . implode(', ', array_column($need, 'code'))];
          else $state = null; ?>
        <tr>
          <td><b style="color:var(--ink)"><?= e($s['course_code']) ?></b><br><small class="muted"><?= e($s['course_title']) ?></small></td>
          <td><?= e($s['code']) ?><br><small class="muted"><?= e($s['instructor'] ?: 'TBA') ?></small></td>
          <td><?= e(meetings_text($s['meetings'])) ?></td>
          <td><?= e($s['room'] ?: 'TBA') ?></td>
          <td class="cap"><?= max(0, $left) ?> of <?= (int)$s['capacity'] ?> left<div class="bar"><i style="width:<?= $s['capacity'] ? min(100, round($s['enrolled'] / $s['capacity'] * 100)) : 0 ?>%"></i></div></td>
          <td class="num"><?= units_fmt($s['units']) ?></td>
          <td class="num">
            <?php if ($state): ?><span class="<?= $state[0] ?>"><?= e($state[1]) ?></span>
            <?php elseif ($term['enrollment_open']): ?>
              <form method="post" class="inline"><?= csrf_field() ?>
                <input type="hidden" name="action" value="enroll"><input type="hidden" name="section_id" value="<?= $s['id'] ?>"><input type="hidden" name="q" value="<?= e($search) ?>">
                <button class="btn btn-red btn-sm"><?= icon('plus') ?> Enroll</button></form>
            <?php else: ?><span class="chip gray">Closed</span><?php endif; ?>
          </td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table></div>
  </section>
  <?php endif; ?>
</div>
<?php page_footer();
