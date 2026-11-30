<?php
require __DIR__ . '/../shared/admin_init.php';

$id = (int)input('id');
$load = fn() => q_one("SELECT s.*, c.code AS course_code, c.title AS course_title, c.units, t.school_year, t.semester, t.id AS term_id
                       FROM sections s JOIN courses c ON c.id = s.course_id JOIN terms t ON t.id = s.term_id WHERE s.id = ?", [$id]);
$sec = $load();
if (!$sec) render_error(404, 'Class not found');
$self = '4-classes-scheduling/section.php?id=' . $id;
$errors = [];

if (is_post()) {
    switch (input('action')) {
        case 'update':
            $code = strtoupper(input('code')); $cap = input('capacity');
            $enrolled = (int)q_val("SELECT COUNT(*) FROM enrollments WHERE section_id = ? AND status = 'enrolled'", [$id]);
            if (!preg_match('/^[A-Z0-9\-]{1,20}$/', $code)) $errors['code'] = 'Use letters, numbers, or dashes.';
            elseif (q_val("SELECT id FROM sections WHERE course_id = ? AND term_id = ? AND code = ? AND id <> ?", [$sec['course_id'], $sec['term_id'], $code, $id])) $errors['code'] = 'That section code is taken.';
            if (!ctype_digit($cap) || $cap < 1) $errors['capacity'] = 'Enter a class size.';
            elseif ($cap < $enrolled) $errors['capacity'] = "$enrolled students are enrolled. The size can't be smaller.";
            elseif ($rp = room_capacity_problem(input('room') ?: null, (int)$cap)) $errors['capacity'] = $rp;
            [$insId, $insName] = instructor_input();
            if (!$errors) {
                q("UPDATE sections SET code=?, instructor=?, instructor_user_id=?, room=?, capacity=? WHERE id=?", [$code, $insName, $insId, input('room') ?: null, (int)$cap, $id]);
                audit('section_updated', 'section', $id, ['instructor' => $insName, 'room' => input('room'), 'capacity' => (int)$cap]);
                // Re-check existing meetings against the new room or instructor
                $clashes = [];
                foreach (q_all("SELECT * FROM section_meetings WHERE section_id = ?", [$id]) as $m) {
                    $others = q_all("SELECT s.code, c.code AS cc, s.room, s.instructor FROM section_meetings m JOIN sections s ON s.id = m.section_id JOIN courses c ON c.id = s.course_id
                                     WHERE s.term_id = ? AND s.id <> ? AND m.day = ? AND m.start_time < ? AND ? < m.end_time", [$sec['term_id'], $id, $m['day'], $m['end_time'], $m['start_time']]);
                    foreach ($others as $o) {
                        if (input('room') && strcasecmp((string)$o['room'], input('room')) === 0) $clashes[] = DAYS[$m['day']] . " room clash with {$o['cc']} {$o['code']}";
                        if ($insName && strcasecmp((string)$o['instructor'], $insName) === 0) $clashes[] = DAYS[$m['day']] . " instructor clash with {$o['cc']} {$o['code']}";
                    }
                }
                flash($clashes ? 'error' : 'ok', $clashes ? 'Saved, but check these conflicts: ' . implode('; ', array_unique($clashes)) . '.' : 'Class details saved.');
                redirect($self);
            }
            break;
        case 'add_meeting':
            $errs = add_meetings($id, (array)($_POST['days'] ?? []), input('start_time'), input('end_time'));
            $errs ? flash('error', implode(' ', $errs)) : flash('ok', 'Meeting time added.');
            redirect($self);
        case 'delete_meeting':
            q("DELETE FROM section_meetings WHERE id = ? AND section_id = ?", [(int)input('meeting_id'), $id]);
            flash('ok', 'Meeting time removed.');
            redirect($self);
        case 'add_student':
            $st = q_one("SELECT * FROM students WHERE student_no = ?", [input('student_no')]);
            if (!$st) { flash('error', 'No student with that number.'); redirect($self); }
            $err = enroll_student((int)$st['id'], $id, true);
            if (!$err) {
                audit('enrolled_by_registrar', 'student', (int)$st['id'], ['section_id' => $id]);
                $warn = [];
                if ($adm = admission_block($st)) $warn[] = $adm;
                if ($h = active_holds((int)$st['id'])) $warn[] = hold_message($h);
                flash($warn ? 'info' : 'ok', $warn ? "Enrolled {$st['first_name']} {$st['last_name']} (admin override — " . implode(' ', $warn) . ').' : "Enrolled {$st['first_name']} {$st['last_name']}.");
            } else {
                flash('error', "{$st['first_name']} {$st['last_name']}: $err");
            }
            redirect($self);
        case 'drop':
            $en = q_one("SELECT en.id, t.* FROM enrollments en JOIN sections s ON s.id = en.section_id JOIN terms t ON t.id = s.term_id WHERE en.id = ? AND en.section_id = ?", [(int)input('enrollment_id'), $id]);
            if ($en && term_closed($en)) {
                flash('error', 'This term is closed. Reopen it from Terms and programs before dropping classes.');
            } elseif ($en) {
                drop_enrollment((int)$en['id']);   // the seat goes to the first student on the waitlist
                audit('dropped_by_registrar', 'enrollment', (int)$en['id']);
                flash('ok', 'Student dropped from this class.');
            }
            redirect($self);
        case 'grades':
            if ($sec['grades_status'] === 'approved' || $sec['grades_status'] === 'submitted') {
                flash('error', 'These grades are ' . ($sec['grades_status'] === 'approved' ? 'approved and locked' : 'waiting for the chair') . '. Use the Grades page to correct them with a reason.');
                redirect('3-courses-grades/grades.php?section=' . $id);
            }
            $n = 0;
            foreach ((array)($_POST['grade'] ?? []) as $enId => $g) {
                $g = trim((string)$g);
                if ($g !== '' && !in_array($g, GRADES, true)) continue;
                $n += q("UPDATE enrollments SET grade = ?, updated_at = ? WHERE id = ? AND section_id = ? AND grade IS NOT ?", [$g === '' ? null : $g, now_sql(), (int)$enId, $id, $g === '' ? null : $g])->rowCount();
            }
            if ($n) audit('grades_entered', 'section', $id, ['count' => $n]);
            flash('ok', $n ? "Saved $n grade" . ($n === 1 ? '' : 's') . '.' : 'No grade changes.');
            redirect($self . '#roster');
        case 'delete':
            $n = (int)q_val("SELECT COUNT(*) FROM enrollments WHERE section_id = ?", [$id]);
            if ($n) { flash('error', "This class has $n enrollment record" . ($n === 1 ? '' : 's') . ". Drop or move students first so grades aren't lost."); redirect($self); }
            q("DELETE FROM sections WHERE id = ?", [$id]);
            flash('ok', "Deleted {$sec['course_code']} {$sec['code']}.");
            redirect('4-classes-scheduling/sections.php?term=' . $sec['term_id']);
        case 'export':
            $rows = q_all("SELECT st.student_no, st.last_name, st.first_name, st.email, p.code AS program, en.grade FROM enrollments en JOIN students st ON st.id = en.student_id LEFT JOIN programs p ON p.id = st.program_id
                           WHERE en.section_id = ? AND en.status = 'enrolled' ORDER BY st.last_name, st.first_name", [$id]);
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . preg_replace('/[^\w\-]+/', '_', "{$sec['course_code']}_{$sec['code']}") . '_roster.csv"');
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Student no.', 'Last name', 'First name', 'Email', 'Program', 'Grade']);
            foreach ($rows as $r) fputcsv($out, array_values($r));
            exit;
    }
    $sec = $load();
}

$meetings = q_all("SELECT * FROM section_meetings WHERE section_id = ? ORDER BY day, start_time", [$id]);
$roster = q_all("SELECT en.*, st.student_no, st.first_name, st.last_name, st.id AS student_id, p.code AS program_code FROM enrollments en
                 JOIN students st ON st.id = en.student_id LEFT JOIN programs p ON p.id = st.program_id
                 WHERE en.section_id = ? AND en.status = 'enrolled' ORDER BY st.last_name, st.first_name", [$id]);
$v = fn($k) => e($_POST[$k] ?? $sec[$k] ?? '');

page_header("{$sec['course_code']} {$sec['code']}", 'admin');
page_hero($sec['course_code'], $sec['code'], "{$sec['course_title']} · {$sec['semester']} Semester {$sec['school_year']} · " . units_fmt($sec['units']) . ' units',
    '<a class="btn btn-ghost" style="color:#fff;border-color:rgba(255,255,255,.4)" href="' . url('4-classes-scheduling/sections.php?term=' . $sec['term_id']) . '">' . icon('left') . ' All classes</a>');
?>
<div class="wrap page">
  <div class="stats">
    <div class="stat"><small>Enrolled</small><b><?= count($roster) ?></b><span>of <?= (int)$sec['capacity'] ?> seats</span></div>
    <div class="stat"><small>Schedule</small><b style="font-size:22px;line-height:1.4"><?= $meetings ? count($meetings) . ' meeting' . (count($meetings) === 1 ? '' : 's') : 'Not set' ?></b><span><?= e($meetings ? meetings_text($meetings) : 'Add days and times below') ?></span></div>
    <div class="stat"><small>Room</small><b style="font-size:26px;line-height:1.35"><?= e($sec['room'] ?: 'TBA') ?></b><span><?= e($sec['instructor'] ?: 'No instructor yet') ?></span></div>
    <div class="stat"><small>Graded</small><b><?= count(array_filter($roster, fn($r) => $r['grade'] !== null)) ?></b><span>of <?= count($roster) ?> students</span></div>
  </div>

  <div class="two-col" style="margin-top:24px">
    <section class="panel">
      <div class="panel-head"><h2>Meeting times</h2></div>
      <div class="table-wrap"><table class="data">
        <thead><tr><th>Day</th><th>Time</th><th></th></tr></thead>
        <tbody>
        <?php if (!$meetings): ?><tr class="empty-row"><td colspan="3">No meeting times yet.</td></tr>
        <?php else: foreach ($meetings as $m): ?>
          <tr><td><b style="color:var(--ink)"><?= DAYS[(int)$m['day']] ?></b></td><td><?= fmt_range($m['start_time'], $m['end_time']) ?></td>
            <td class="num"><form method="post" class="inline" data-confirm="Remove this meeting time?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_meeting"><input type="hidden" name="meeting_id" value="<?= $m['id'] ?>"><button class="btn btn-ghost btn-sm btn-icon" aria-label="Remove"><?= icon('trash') ?></button></form></td></tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table></div>
      <form method="post" class="panel-body" style="border-top:1px solid var(--line)">
        <?= csrf_field() ?><input type="hidden" name="action" value="add_meeting">
        <div class="field"><label>Add days</label><?= day_checkboxes() ?></div>
        <div class="inline-form" style="margin-top:12px">
          <div class="field"><label for="start_time">Start</label><input id="start_time" name="start_time" type="time" value="08:00"></div>
          <div class="field"><label for="end_time">End</label><input id="end_time" name="end_time" type="time" value="09:30"></div>
          <button class="btn btn-crimson"><?= icon('plus') ?> Add time</button>
        </div>
        <p class="muted" style="font-size:13px;margin:10px 0 0">Blocked if the room or instructor is already booked at that time.</p>
      </form>
    </section>

    <section class="panel">
      <div class="panel-head"><h2>Class details</h2></div>
      <form method="post" class="panel-body" novalidate>
        <?= csrf_field() ?><input type="hidden" name="action" value="update">
        <div class="field<?= inv($errors, 'code') ?>"><label for="code">Section</label><input id="code" name="code" value="<?= $v('code') ?>"><?= field_err($errors, 'code') ?></div>
        <?= instructor_fields(ctype_digit($_POST['instructor_user_id'] ?? '') ? (int)$_POST['instructor_user_id'] : ($sec['instructor_user_id'] ? (int)$sec['instructor_user_id'] : null), $_POST['instructor'] ?? $sec['instructor']) ?>
        <div class="field" style="margin-top:12px"><label for="room">Room</label><input id="room" name="room" list="room-list" value="<?= $v('room') ?>"><?= rooms_datalist() ?></div>
        <div class="field<?= inv($errors, 'capacity') ?>" style="margin-top:12px"><label for="capacity">Class size</label><input id="capacity" name="capacity" type="number" min="1" value="<?= $v('capacity') ?>"><?= field_err($errors, 'capacity') ?></div>
        <div class="form-actions"><button class="btn btn-red">Save details</button></div>
      </form>
      <form method="post" class="panel-body" style="border-top:1px solid var(--line)" data-confirm="Delete this class section?">
        <?= csrf_field() ?><input type="hidden" name="action" value="delete">
        <button class="btn btn-ghost btn-sm" style="color:var(--red-dark)"><?= icon('trash') ?> Delete section</button>
      </form>
    </section>
  </div>

  <section class="panel" id="roster" style="margin-top:24px">
    <div class="panel-head">
      <div><h2>Class roster</h2><p class="muted" style="margin:2px 0 0;font-size:13px">Enter final grades here or on the <a href="<?= url('3-courses-grades/grades.php?section=' . $id) ?>" style="color:var(--teal);font-weight:700;text-decoration:underline">Grades page</a>. They show on each student's Grades page and count toward GWA.</p></div>
      <div class="panel-tools">
        <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="add_student">
          <label class="sr-only" for="student_no">Student number</label><input id="student_no" name="student_no" placeholder="Student number" required>
          <button class="btn btn-crimson btn-sm"><?= icon('plus') ?> Enroll student</button></form>
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="export"><button class="btn btn-ghost btn-sm"><?= icon('download') ?> CSV</button></form>
      </div>
    </div>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="grades">
      <div class="table-wrap"><table class="data">
        <thead><tr><th>Student no.</th><th>Name</th><th>Program</th><th>Grade</th><th>Remarks</th><th></th></tr></thead>
        <tbody>
        <?php if (!$roster): ?><tr class="empty-row"><td colspan="6">No students enrolled yet.</td></tr>
        <?php else: foreach ($roster as $r): ?>
          <tr>
            <td><code><?= e($r['student_no']) ?></code></td>
            <td><a href="<?= url('2-student-records/student.php?id=' . $r['student_id']) ?>"><b style="color:var(--ink)"><?= e("{$r['last_name']}, {$r['first_name']}") ?></b></a></td>
            <td><?= e($r['program_code'] ?: '—') ?></td>
            <td><label class="sr-only" for="g<?= $r['id'] ?>">Grade</label><select id="g<?= $r['id'] ?>" name="grade[<?= $r['id'] ?>]"><?= select_options(['' => '—'] + array_combine(GRADES, GRADES), $r['grade'] ?? '') ?></select></td>
            <td><?= grade_chip($r['grade']) ?></td>
            <td class="num"><button class="btn btn-ghost btn-sm" form="drop<?= $r['id'] ?>"><?= icon('x') ?> Drop</button></td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table></div>
      <?php if ($roster): ?><div class="panel-body" style="text-align:right"><button class="btn btn-red">Save grades</button></div><?php endif; ?>
    </form>
    <?php foreach ($roster as $r): ?>
      <form id="drop<?= $r['id'] ?>" method="post" data-confirm="Drop <?= e($r['first_name']) ?> from this class?"><?= csrf_field() ?><input type="hidden" name="action" value="drop"><input type="hidden" name="enrollment_id" value="<?= $r['id'] ?>"></form>
    <?php endforeach; ?>
  </section>
</div>
<?php page_footer();
