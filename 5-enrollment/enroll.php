<?php
require __DIR__ . '/../shared/student_init.php';
$curTerm = $term;
$term = enrollment_term() ?? $term;

if (is_post()) {
    verify_csrf();
    $action = input('action');
    $sid = (int)$student['id'];
    if ($action === 'enroll') {
        $err = enroll_student($sid, (int)input('section_id'));
        if (!$err) audit('enrolled', 'student', $sid, ['section_id' => (int)input('section_id')]);
        $err ? flash('error', $err) : flash('ok', 'Enrolled. The class is now on your schedule.');
    } elseif ($action === 'drop') {
        $en = q_one("SELECT en.id, c.code, s.term_id FROM enrollments en JOIN sections s ON s.id = en.section_id JOIN courses c ON c.id = s.course_id
                     WHERE en.id = ? AND en.student_id = ? AND en.status = 'enrolled'", [(int)input('enrollment_id'), $sid]);
        $dropTerm = $en ? q_one("SELECT * FROM terms WHERE id = ?", [$en['term_id']]) : null;
        $why = $dropTerm ? drop_block($student, $dropTerm) : null;
        if (!$en) flash('error', 'That enrollment was not found.');
        elseif ($why) flash('error', $why . ' Classes can no longer be dropped online. Contact the registrar.');
        elseif (registration_locks(registration($sid, (int)$en['term_id']))) flash('error', 'Your registration was already submitted. Ask your adviser to return it before changing classes.');
        else { drop_enrollment((int)$en['id']); audit('dropped', 'student', $sid, ['course' => $en['code']]); flash('ok', "Dropped {$en['code']}."); }
    } elseif ($action === 'waitlist' && $term) {
        $sec = q_one("SELECT s.id, s.course_id, c.code, c.program_id, s.code AS sc FROM sections s JOIN courses c ON c.id = s.course_id WHERE s.id = ? AND s.term_id = ?", [(int)input('section_id'), $term['id']]);
        $why = $sec ? (admission_block($student) ?: enlistment_block($student, $term)) : null;
        if ($sec && !$why) {
            // Same eligibility as enrolling, so nobody waits for a seat they could never take
            $passed = passed_course_ids($sid);
            $missing = array_filter(q_all("SELECT p.prereq_course_id, c.code FROM course_prerequisites p JOIN courses c ON c.id = p.prereq_course_id WHERE p.course_id = ?", [$sec['course_id']]), fn($p) => !in_array((int)$p['prereq_course_id'], $passed, true));
            if (!course_open_to_program($sec['program_id'], $student['program_id'])) $why = "{$sec['code']} is not offered to your program.";
            elseif (in_array((int)$sec['course_id'], $passed, true)) $why = "You already passed {$sec['code']}.";
            elseif ($missing) $why = "{$sec['code']} requires passing " . implode(', ', array_column($missing, 'code')) . ' first.';
            elseif ($h = active_holds($sid)) $why = hold_message($h);
            elseif (registration_locks(registration($sid, (int)$term['id']))) $why = 'Your registration was already submitted.';
        }
        if ($sec && !$why) {
            q("INSERT OR IGNORE INTO waitlist (section_id, student_id) VALUES (?, ?)", [$sec['id'], $sid]);
            flash('ok', "You're #" . waitlist_position((int)$sec['id'], $sid) . " on the waitlist for {$sec['code']} {$sec['sc']}. If a seat opens you'll be enrolled automatically and emailed.");
        } else flash('error', $why ?? 'That class was not found.');
    } elseif ($action === 'unwaitlist') {
        q("DELETE FROM waitlist WHERE section_id = ? AND student_id = ?", [(int)input('section_id'), $sid]);
        flash('ok', 'You left the waitlist.');
    } elseif ($action === 'submit_reg' && $term) {
        $reg = registration($sid, (int)$term['id']);
        $subBlock = admission_block($student) ?: (term_closed($term) ? 'This term is closed.' : (!$term['enrollment_open'] ? 'Enrollment is closed.' : (add_drop_passed($term) ? 'The adding and dropping period has ended.' : null)));
        if ($subBlock) flash('error', $subBlock);
        elseif ($h = active_holds($sid)) flash('error', hold_message($h));
        elseif (!student_enrollments($sid, (int)$term['id'])) flash('error', 'Enroll in at least one class first.');
        elseif (registration_locks($reg)) flash('info', 'Your registration is already submitted.');
        else {
            $adviser = $student['adviser_user_id'] ? q_one("SELECT name, email FROM users WHERE id = ? AND is_active = 1", [$student['adviser_user_id']]) : null;
            $status = $adviser ? 'submitted' : 'approved';   // no adviser assigned: goes straight to the registrar
            if ($reg) q("UPDATE registrations SET status = ?, note = NULL, submitted_at = ? WHERE id = ?", [$status, now_sql(), $reg['id']]);
            else q("INSERT INTO registrations (student_id, term_id, status) VALUES (?, ?, ?)", [$sid, $term['id'], $status]);
            audit('registration_submitted', 'student', $sid, ['term' => term_label($term)]);
            if ($adviser) send_mail($adviser['email'], "Registration to approve: {$student['first_name']} {$student['last_name']}", "Hi {$adviser['name']},\n\n{$student['first_name']} {$student['last_name']} ({$student['student_no']}) submitted their classes for " . term_label($term) . ".\n\nReview student registrations here:\n" . abs_url('5-enrollment/registrations.php?term=' . (int)$term['id']) . "\n\n" . school_name());
            flash('ok', $adviser ? "Submitted to your adviser, {$adviser['name']}. You'll get an email when it's approved." : 'Submitted to the registrar for official enrollment.');
        }
    }
    redirect('5-enrollment/enroll.php' . (input('q') !== '' ? '?q=' . urlencode(input('q')) : ''));
}

$search = input('q');
$adm = admission_status((int)$student['id']);
$admBlock = admission_block($student);
$block = $term ? enlistment_block($student, $term) : 'There is no active term.';
$holds = active_holds((int)$student['id']);
$reg = $term ? registration((int)$student['id'], (int)$term['id']) : null;
$frozen = registration_locks($reg);
$canChange = $term && !$admBlock && !$block && !$holds && !$frozen;
$canDrop = $term && !drop_block($student, $term) && !$frozen;
$published = $term && (int)$term['schedule_published'];
$limit = $term ? unit_limit($student, $term) : 0;
$myWaits = $term ? array_map('intval', array_column(q_all("SELECT w.section_id FROM waitlist w JOIN sections s ON s.id = w.section_id WHERE w.student_id = ? AND s.term_id = ?", [$student['id'], $term['id']]), 'section_id')) : [];
$window = $term ? my_window($student, (int)$term['id']) : null;
$mine = $term ? student_enrollments((int)$student['id'], (int)$term['id']) : [];
$mineSections = array_map('intval', array_column($mine, 'section_id'));
$mineCourses = array_map('intval', array_column($mine, 'course_id'));
$passed = passed_course_ids((int)$student['id']);
$offer = $term && $published ? term_sections((int)$term['id'], $search !== '' ? '(c.code LIKE ? OR c.title LIKE ? OR s.instructor LIKE ?)' : '1', $search !== '' ? array_fill(0, 3, "%$search%") : []) : [];
$prereqs = [];
foreach (q_all("SELECT p.course_id, p.prereq_course_id, c.code FROM course_prerequisites p JOIN courses c ON c.id = p.prereq_course_id") as $p) $prereqs[$p['course_id']][] = $p;
$effAddDrop = $term ? effective_add_drop_deadline($term) : null;

page_header('Enrollment', 'student');
page_hero('Enrollment', $term ? term_label($term) : '', $term
    ? ($canChange ? 'Enrollment is open for you. Pick one section per course, then submit your registration.' : ($frozen ? 'Your registration is submitted.' : ($admBlock ?: ($holds ? 'You have a hold on your account.' : $block))))
    : 'There is no active term yet.',
    $term && $mine && $canChange ? '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="action" value="submit_reg"><button class="btn btn-gold btn-lg" data-confirm-button="Submit these classes? You can\'t change them while your adviser reviews.">' . icon('share') . ' Submit registration</button></form>' : '');
?>
<div class="wrap page">
  <div class="stats">
    <div class="stat"><small>Enrolled units</small><b><?= units_fmt(units_total($mine)) ?></b><span>of <?= units_fmt($limit) ?> allowed<?= (int)$student['is_graduating'] && $term && (float)$term['overload_units'] ? ' (graduating overload)' : '' ?></span></div>
    <div class="stat"><small>Classes</small><b><?= count($mine) ?></b><span><?= $myWaits ? count($myWaits) . ' on waitlists' : 'this term' ?></span></div>
    <div class="stat"><small>Registration</small><b style="font-size:20px;line-height:1.6"><?= reg_chip($reg) ?></b><span><?= $reg && $reg['status'] === 'registered' ? 'COR ' . e($reg['cor_no']) : ($effAddDrop ? 'Add/drop until ' . fmt_date($effAddDrop, 'M j') : '') ?></span></div>
    <div class="stat"><small>Program</small><b style="font-size:26px;line-height:1.35"><?= e($student['program_code'] ?: '—') ?></b><span>Year <?= e($student['year_level']) ?></span></div>
  </div>

  <?php if ($curTerm && $term && (int)$term['id'] !== (int)$curTerm['id']): ?><div class="notice info" style="margin-top:24px"><b>Pre-enlistment for <?= e(term_label($term)) ?>.</b> Classes for <?= e(term_label($curTerm)) ?> are currently ongoing (add/drop ended).</div><?php endif; ?>
  <?php if ($admBlock): ?><div class="notice bad" style="margin-top:24px"><b>Not yet admitted to enroll.</b> <?= e($adm['reason'] ?? $admBlock) ?><?= $adm['missing_labels'] ? ' Missing/unverified: ' . e(implode(', ', $adm['missing_labels'])) . '.' : '' ?> <a href="<?= url('2-student-records/documents.php') ?>">Go to My documents</a>.</div><?php endif; ?>
  <?php if ($holds): ?><div class="notice bad" style="margin-top:24px"><b><?= e(hold_message($holds)) ?></b><?php foreach ($holds as $h) echo '<br>' . e($h['office']) . ': ' . e($h['reason']) . ($h['amount'] ? ' (' . e(money($h['amount'])) . ')' : ''); ?></div><?php endif; ?>
  <?php if ($reg && $reg['status'] === 'returned'): ?><div class="notice bad" style="margin-top:24px"><b>Your adviser returned your registration.</b> <?= e($reg['note'] ?: 'Adjust your classes and submit again.') ?></div><?php endif; ?>
  <?php if ($frozen): ?><div class="notice info" style="margin-top:24px"><b><?= e(REG_LABELS[$reg['status']][1]) ?>.</b> <?= $reg['status'] === 'registered' ? 'You are officially enrolled. <a href="' . url('5-enrollment/cor.php?term=' . (int)$term['id']) . '">Print your Certificate of Registration</a>.' : 'Classes are frozen while it is reviewed. Ask your adviser to return it if you need changes.' ?></div><?php endif; ?>
  <?php if ($window && !$frozen): ?><div class="notice info" style="margin-top:24px"><b>Your enlistment schedule: <?= e($window['label']) ?>.</b> <?= e(date('M j, g:ia', strtotime($window['opens_at']))) ?> to <?= e(date('M j, g:ia', strtotime($window['closes_at']))) ?>.</div><?php endif; ?>

  <?php if ($term): ?>
  <section class="panel" style="margin-top:24px">
    <div class="panel-head"><h2>My classes · <?= e(term_label($term)) ?></h2><a class="btn btn-ghost btn-sm" href="<?= url('4-classes-scheduling/schedule.php?term=' . (int)$term['id']) ?>"><?= icon('calendar') ?> Weekly view</a></div>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Course</th><th>Section</th><th>Schedule</th><th>Room</th><th class="num">Units</th><th></th></tr></thead>
      <tbody>
      <?php if (!$mine): ?><tr class="empty-row"><td colspan="6">No classes yet. Choose from the offerings below.</td></tr>
      <?php else: foreach ($mine as $r): ?>
        <tr>
          <td><b style="color:var(--ink)"><?= e($r['course_code']) ?></b><br><small class="muted"><?= e($r['course_title']) ?></small></td>
          <td><?= e($r['section_code']) ?><br><small class="muted"><?= e($r['instructor'] ?: 'TBA') ?></small></td>
          <td><?= e(meetings_text($r['meetings'])) ?></td><td><?= e($r['room'] ?: 'TBA') ?></td><td class="num"><?= units_fmt($r['units']) ?></td>
          <td class="num"><?php if ($canDrop): ?>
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
        elseif ($need) $reason = ['chip amber', 'Needs ' . implode(', ', array_column($need, 'code'))];
        elseif ($left <= 0) $reason = ['chip red', 'Full'];   // only eligible students are offered the waitlist
        else $reason = null;
        $s['left'] = $left; $s['reason'] = $reason; $s['other'] = $otherProgram;
        if ($reason) $unavailable[] = $s; else $available[] = $s;
    }
    usort($unavailable, fn($a, $b) => [$a['other'], $a['course_code']] <=> [$b['other'], $b['course_code']]);

    $row = function (array $s) use ($term, $search, $canChange, $myWaits, $student) {
        ob_start(); ?>
        <tr>
          <td><b style="color:var(--ink)"><?= e($s['course_code']) ?></b><?= $s['course_program_code'] ? ' <span class="chip gray">' . e($s['course_program_code']) . '</span>' : '' ?><br><small class="muted"><?= e($s['course_title']) ?></small></td>
          <td><?= e($s['code']) ?><br><small class="muted"><?= e($s['instructor'] ?: 'TBA') ?></small></td>
          <td><?= e(meetings_text($s['meetings'])) ?></td>
          <td><?= e($s['room'] ?: 'TBA') ?></td>
          <td class="cap"><?= max(0, $s['left']) ?> of <?= (int)$s['capacity'] ?> left<div class="bar"><i style="width:<?= $s['capacity'] ? min(100, round($s['enrolled'] / $s['capacity'] * 100)) : 0 ?>%"></i></div></td>
          <td class="num"><?= units_fmt($s['units']) ?></td>
          <td class="num">
            <?php if (in_array((int)$s['id'], $myWaits, true)): ?>
              <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="unwaitlist"><input type="hidden" name="section_id" value="<?= $s['id'] ?>"><button class="btn btn-ghost btn-sm" title="Leave the waitlist">#<?= waitlist_position((int)$s['id'], (int)$student['id']) ?> on waitlist <?= icon('x') ?></button></form>
            <?php elseif ($s['reason'] && $s['reason'][1] === 'Full' && $canChange): ?>
              <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="waitlist"><input type="hidden" name="section_id" value="<?= $s['id'] ?>"><button class="btn btn-ghost btn-sm"><?= icon('clock') ?> Join waitlist</button></form>
            <?php elseif ($s['reason']): ?><span class="<?= $s['reason'][0] ?>"><?= e($s['reason'][1]) ?></span>
            <?php elseif ($canChange): ?>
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
        <tr class="empty-row"><td colspan="7"><?= !$published ? "The registrar hasn't published this term's class schedule yet." : ($search ? 'No classes you can take match your search.' : ($offer ? 'There are no more classes you can enroll in right now.' : 'No classes have been offered for this term yet.')) ?></td></tr>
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
