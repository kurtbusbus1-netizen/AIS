<?php
require __DIR__ . '/../shared/student_init.php';

$current = $term ? student_enrollments((int)$student['id'], (int)$term['id']) : [];
$all = released_grades(student_enrollments((int)$student['id']));
$cumGwa = gwa($all);
$earned = units_total(array_filter($all, fn($r) => grade_remark($r['grade']) === 'Passed'));

$today = (int)date('N');
$todayClasses = [];
foreach ($current as $r) foreach ($r['meetings'] as $m) if ((int)$m['day'] === $today) $todayClasses[] = $r + ['m' => $m];
usort($todayClasses, fn($a, $b) => strcmp($a['m']['start_time'], $b['m']['start_time']));

// Things the student must act on
$holds = active_holds((int)$student['id']);
$adm = admission_status((int)$student['id']);
$enlistTerm = enrollment_term();
$canSelfEnroll = $enlistTerm && !term_closed($enlistTerm) && $enlistTerm['enrollment_open'] && !add_drop_passed($enlistTerm) && $adm['ok'] && !$holds;
$reg = $term ? registration((int)$student['id'], (int)$term['id']) : null;
$fees = $term ? fee_assessment((int)$student['id'], $term) : null;
$todo = [];
foreach ($holds as $h) $todo[] = ['red', "Hold from {$h['office']}", $h['reason'] . ($h['amount'] ? ' · ' . money($h['amount']) : '') . '. Settle it there before enrolling.', null];
if (!$adm['ok']) $todo[] = ['amber', "{$adm['verified']} of {$adm['needed']} required documents verified", 'Upload missing files or wait for registrar verification before enrolling.', '2-student-records/documents.php'];
if ($term && $current && !$reg) $todo[] = ['amber', 'Submit your registration', 'Your adviser must approve your classes before the registrar can officially enroll you.', '5-enrollment/cor.php'];
if ($reg && $reg['status'] === 'returned') $todo[] = ['red', 'Your adviser returned your registration', $reg['note'] ?: 'Adjust your classes and submit again.', '5-enrollment/enroll.php'];
if ($reg && $reg['status'] === 'registered') $todo[] = ['green', 'You are officially enrolled', 'Certificate of Registration ' . $reg['cor_no'] . ' is ready to print.', '5-enrollment/cor.php'];
if ($fees && $fees['balance'] > 0 && $fees['units'] > 0 && (float)$term['tuition_per_unit'] > 0) $todo[] = ['blue', 'Balance: ' . money($fees['balance']), 'Pay at the cashier. Your official receipt number appears here once posted.', '5-enrollment/cor.php'];
if ($canSelfEnroll && $term && (int)$enlistTerm['id'] !== (int)$term['id'] && !student_enrollments((int)$student['id'], (int)$enlistTerm['id'])) {
    $todo[] = ['blue', 'Pre-enlistment open for ' . term_label($enlistTerm), 'Choose your classes for the next semester now.', '5-enrollment/enroll.php'];
}

page_header('My portal', 'student');
page_hero('Hello,', $student['first_name'],
    ($student['program_code'] ? "{$student['program_code']} · Year {$student['year_level']} · " : '') . "Student no. {$student['student_no']}",
    $canSelfEnroll ? '<a class="btn btn-red btn-lg" href="' . url('5-enrollment/enroll.php') . '">Enroll for ' . e(term_label($enlistTerm)) . ' ' . icon('arrow') . '</a>' : '');
?>
<div class="wrap page">
  <div class="stats">
    <div class="stat"><small>Current term</small><b style="font-size:26px;line-height:1.35"><?= $term ? e("{$term['semester']} Semester") : 'None' ?></b><span><?= $term ? e($term['school_year']) : 'No active term' ?></span></div>
    <div class="stat"><small>Units this term</small><b><?= units_fmt(units_total($current)) ?></b><span><?= count($current) ?> class<?= count($current) === 1 ? '' : 'es' ?><?= $term ? ', ' . units_fmt($term['max_units']) . ' max' : '' ?></span></div>
    <div class="stat"><small>Cumulative GWA</small><b><?= $cumGwa !== null ? number_format($cumGwa, 2) : '—' ?></b><span><?= $cumGwa !== null ? '1.00 is the highest' : 'No grades yet' ?></span></div>
    <div class="stat"><small>Units earned</small><b><?= units_fmt($earned) ?></b><span>From passed courses</span></div>
  </div>

  <?php if ($todo): ?>
  <section class="panel" style="margin-top:24px">
    <div class="panel-head"><h2>To do</h2><span class="muted"><?= count($todo) ?> item<?= count($todo) > 1 ? 's' : '' ?></span></div>
    <div class="panel-body"><ul class="today-list">
      <?php foreach ($todo as [$c, $t, $d, $href]): ?>
        <li><span class="chip <?= $c ?>" style="align-self:flex-start"><?= icon($c === 'green' ? 'check' : ($c === 'red' ? 'pause' : 'clock')) ?></span><div><b><?= $href ? '<a href="' . url($href) . '">' . e($t) . '</a>' : e($t) ?></b><small><?= e($d) ?></small></div></li>
      <?php endforeach; ?></ul></div>
  </section>
  <?php endif; ?>

  <div class="two-col" style="margin-top:24px">
    <section class="panel">
      <div class="panel-head"><h2>This term's classes</h2><a class="btn btn-ghost btn-sm" href="<?= url('4-classes-scheduling/schedule.php') ?>"><?= icon('calendar') ?> Weekly view</a></div>
      <div class="table-wrap"><table class="data">
        <thead><tr><th>Course</th><th>Section</th><th>Schedule</th><th>Room</th><th class="num">Units</th></tr></thead>
        <tbody>
        <?php if (!$current): ?>
          <tr class="empty-row"><td colspan="5">You're not enrolled in any classes this term.<?= $canSelfEnroll ? ' <a href="' . url('5-enrollment/enroll.php') . '">Enroll now</a>.' : '' ?></td></tr>
        <?php else: foreach ($current as $r): ?>
          <tr><td><b style="color:var(--ink)"><?= e($r['course_code']) ?></b><br><small class="muted"><?= e($r['course_title']) ?></small></td>
              <td><?= e($r['section_code']) ?><br><small class="muted"><?= e($r['instructor'] ?: 'TBA') ?></small></td>
              <td><?= e(meetings_text($r['meetings'])) ?></td><td><?= e($r['room'] ?: 'TBA') ?></td><td class="num"><?= units_fmt($r['units']) ?></td></tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table></div>
    </section>

    <div>
      <section class="panel">
        <div class="panel-head"><h2>Today</h2><span class="muted"><?= date('l, M j') ?></span></div>
        <div class="panel-body">
          <?php if (!$todayClasses): ?><p class="muted" style="margin:0">No classes today.</p>
          <?php else: ?><ul class="today-list">
            <?php foreach ($todayClasses as $c): ?>
              <li><span class="time"><?= fmt_time($c['m']['start_time']) ?></span><div><b><?= e($c['course_code']) ?> · <?= e($c['course_title']) ?></b><small><?= fmt_range($c['m']['start_time'], $c['m']['end_time']) ?> · <?= e($c['room'] ?: 'TBA') ?></small></div></li>
            <?php endforeach; ?></ul>
          <?php endif; ?>
        </div>
      </section>
      <section class="panel" style="margin-top:24px">
        <div class="panel-head"><h2>Profile</h2></div>
        <div class="panel-body"><dl class="kv">
          <dt>Name</dt><dd><?= e("{$student['first_name']} {$student['last_name']}") ?></dd>
          <dt>Student no.</dt><dd><?= e($student['student_no']) ?></dd>
          <dt>Program</dt><dd><?= e($student['program_name'] ?: 'Not set') ?></dd>
          <dt>Year level</dt><dd><?= e($student['year_level']) ?></dd>
          <dt>Email</dt><dd><?= e($student['email']) ?></dd>
          <dt>Status</dt><dd><?= e(ucfirst($student['status'])) ?></dd>
        </dl><p class="muted" style="margin:14px 0 0;font-size:13px">To correct your details, contact the registrar.</p></div>
      </section>
    </div>
  </div>
</div>
<?php page_footer();
