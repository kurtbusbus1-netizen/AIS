<?php
require __DIR__ . '/../shared/admin_init.php';

$id = (int)input('id');
$s = q_one("SELECT s.*, p.code AS program_code, p.name AS program_name FROM students s LEFT JOIN programs p ON p.id = s.program_id WHERE s.id = ?", [$id]);
if (!$s) render_error(404, 'Student not found');
$acct = $s['user_id'] ? q_one("SELECT * FROM users WHERE id = ?", [$s['user_id']]) : null;
$errors = [];
$self = '2-student-records/student.php?id=' . $id;

if (is_post()) {
    switch (input('action')) {
        case 'update':
            [$d, $errors] = student_form_input($id);
            if (!$errors) {
                $changed = array_keys(array_filter($d, fn($v, $k) => (string)$v !== (string)($s[$k] ?? ''), ARRAY_FILTER_USE_BOTH));
                if ($d['status'] !== $s['status']) {
                    q("INSERT INTO status_history (student_id, old_status, new_status, note, changed_by) VALUES (?, ?, ?, ?, ?)", [$id, $s['status'], $d['status'], input('status_note') ?: null, $user['id']]);
                    notify_student($id, 'Your student status changed', 'Your status is now: ' . STUDENT_STATUSES[$d['status']] . '.' . (input('status_note') ? "\nNote: " . input('status_note') : '') . "\n\nView your student portal here:\n" . abs_url('2-student-records/overview.php'));
                }
                if ($changed) audit('student_updated', 'student', $id, ['fields' => implode(', ', $changed)]);
                q("UPDATE students SET student_no=?, first_name=?, last_name=?, email=?, phone=?, birthdate=?, address=?, program_id=?, year_level=?, status=? WHERE id = ?", [...array_values($d), $id]);
                if ($acct) q("UPDATE users SET name = ? WHERE id = ?", ["{$d['first_name']} {$d['last_name']}", $acct['id']]);
                flash('ok', 'Student record saved.');
                redirect($self);
            }
            break;

        case 'enroll':
            $err = enroll_student($id, (int)input('section_id'), true);
            if (!$err) {
                audit('enrolled_by_registrar', 'student', $id, ['section_id' => (int)input('section_id')]);
                $warn = [];
                if ($adm = admission_block($s)) $warn[] = $adm;
                if ($h = active_holds($id)) $warn[] = hold_message($h);
                flash($warn ? 'info' : 'ok', $warn ? 'Student enrolled (admin override — ' . implode(' ', $warn) . ').' : 'Student enrolled.');
            } else {
                flash('error', $err);
            }
            redirect($self . '#records');

        case 'drop':
            $en = q_one("SELECT en.id, t.* FROM enrollments en JOIN sections s ON s.id = en.section_id JOIN terms t ON t.id = s.term_id WHERE en.id = ? AND en.student_id = ?", [(int)input('enrollment_id'), $id]);
            if ($en && term_closed($en)) flash('error', 'This term is closed. Reopen it from Terms and programs before dropping classes.');
            elseif ($en) { drop_enrollment((int)$en['id']); audit('dropped_by_registrar', 'enrollment', (int)$en['id']); flash('ok', 'Class dropped.'); }
            redirect($self . '#records');

        case 'grades':
            // Changing a grade the chair already approved (or in a closed term) is a grade correction: it needs a reason and is logged
            $n = 0; $reason = input('grade_reason'); $blocked = [];
            foreach ((array)($_POST['grade'] ?? []) as $enId => $g) {
                $g = trim((string)$g);
                if ($g !== '' && !in_array($g, GRADES, true)) continue;
                $val = $g === '' ? null : $g;
                $cur = q_one("SELECT en.grade, s.grades_status, c.code, t.closed_at, t.end_date FROM enrollments en JOIN sections s ON s.id = en.section_id JOIN courses c ON c.id = s.course_id JOIN terms t ON t.id = s.term_id WHERE en.id = ? AND en.student_id = ?", [(int)$enId, $id]);
                if (!$cur || $cur['grade'] === $val) continue;
                $locked = $cur['grades_status'] === 'approved' || term_closed($cur);
                if ($locked && mb_strlen($reason) < 5) { $blocked[] = $cur['code']; continue; }
                q("UPDATE enrollments SET grade = ?, updated_at = ? WHERE id = ?", [$val, now_sql(), (int)$enId]);
                audit($locked ? 'grade_corrected' : 'grade_entered', 'student', $id, ['course' => $cur['code'], 'from' => $cur['grade'] ?? '—', 'to' => $val ?? '—'] + ($locked ? ['reason' => $reason] : []));
                $n++;
            }
            if ($blocked) flash('error', 'Approved grades for ' . implode(', ', $blocked) . ' need a reason for the correction (at least 5 characters). Those were not changed.');
            if ($n) notify_student($id, 'Your grades were updated', "One or more of your grades changed. See My grades in the portal.\n\nView your grades here:\n" . abs_url('3-courses-grades/records.php'));
            flash($n ? 'ok' : 'info', $n ? "Saved $n grade" . ($n === 1 ? '' : 's') . '.' : 'No grade changes.');
            redirect($self . '#records');

        case 'adviser':
            $adv = ctype_digit(input('adviser_user_id')) ? (int)input('adviser_user_id') : null;
            $cur = ctype_digit(input('curriculum_id')) ? (int)input('curriculum_id') : null;
            q("UPDATE students SET adviser_user_id = ?, curriculum_id = ?, is_graduating = ? WHERE id = ?", [$adv, $cur, input('is_graduating') === '1' ? 1 : 0, $id]);
            audit('advising_updated', 'student', $id, ['adviser' => $adv, 'curriculum' => $cur, 'graduating' => input('is_graduating') === '1']);
            flash('ok', 'Adviser and curriculum saved.');
            redirect($self);

        case 'hold':
            if (mb_strlen(input('reason')) < 3) { flash('error', 'Write the reason for the hold.'); redirect($self); }
            $amt = is_numeric(input('amount')) ? (float)input('amount') : null;
            place_hold($id, HOLD_OFFICES[input('office')] ?? 'Registrar', input('reason'), $amt, (int)$user['id']);
            flash('ok', 'Hold placed. The student can\'t enroll until it is cleared.');
            redirect($self);

        case 'clear_hold':
            $h = q_one("SELECT * FROM holds WHERE id = ? AND student_id = ? AND cleared_at IS NULL", [(int)input('hold_id'), $id]);
            if ($h) {
                q("UPDATE holds SET cleared_at = ?, cleared_by = ?, clear_note = ? WHERE id = ?", [now_sql(), $user['id'], input('note') ?: null, $h['id']]);
                audit('hold_cleared', 'student', $id, ['office' => $h['office']]);
                notify_student($id, "Your {$h['office']} hold was cleared", "The hold \"{$h['reason']}\" was cleared.\n\nGo to Enrollment here:\n" . abs_url('5-enrollment/enroll.php'));
                flash('ok', 'Hold cleared.');
            }
            redirect($self);

        case 'delete':
            if (input('confirm_no') !== $s['student_no']) { flash('error', 'Type the student number exactly to confirm deletion.'); redirect($self); }
            tx_begin();
            q("DELETE FROM students WHERE id = ?", [$id]);
            if ($acct) q("DELETE FROM users WHERE id = ? AND role = 'student'", [$acct['id']]);
            tx_commit();
            audit('student_deleted', 'student', $id, ['student_no' => $s['student_no'], 'name' => "{$s['first_name']} {$s['last_name']}"]);
            flash('ok', "Deleted the record for {$s['first_name']} {$s['last_name']}.");
            redirect('2-student-records/students.php');
    }
}

$all = student_enrollments($id);
$byTerm = group_by_term($all);
$cum = gwa($all);
$earned = units_total(array_filter($all, fn($r) => grade_remark($r['grade']) === 'Passed'));
$enrollTermId = (int)(input('term') ?: ($term['id'] ?? 0));
$mineIds = array_map('intval', array_column($all, 'section_id'));
$offer = $enrollTermId ? array_filter(term_sections($enrollTermId), fn($x) => !in_array((int)$x['id'], $mineIds, true)) : [];
$offerOpts = ['' => 'Choose a class'];
foreach ($offer as $o) $offerOpts[$o['id']] = "{$o['course_code']} {$o['code']} · " . meetings_text($o['meetings']) . " · {$o['enrolled']}/{$o['capacity']}";
$holds = active_holds($id);
$docs = [];
foreach (q_all("SELECT * FROM student_documents WHERE student_id = ? ORDER BY uploaded_at", [$id]) as $d) $docs[$d['doc_type']] = $d;
$history = q_all("SELECT h.*, u.name AS by_name FROM status_history h LEFT JOIN users u ON u.id = h.changed_by WHERE h.student_id = ? ORDER BY h.id DESC", [$id]);
$curricula = ['' => 'Not assigned'];
foreach (q_all("SELECT c.id, c.name, p.code FROM curricula c JOIN programs p ON p.id = c.program_id ORDER BY p.code, c.effective_year DESC") as $c) $curricula[$c['id']] = "{$c['code']} · {$c['name']}";
$pendingReq = (int)q_val("SELECT COUNT(*) FROM profile_requests WHERE student_id = ? AND status = 'pending'", [$id]);
$initials = strtoupper(mb_substr($s['first_name'], 0, 1) . mb_substr($s['last_name'], 0, 1));

page_header("{$s['first_name']} {$s['last_name']}", 'admin');
page_hero($s['first_name'], $s['last_name'], "{$s['student_no']}" . ($s['program_code'] ? " · {$s['program_code']} · Year {$s['year_level']}" : '') . ' · ' . STUDENT_STATUSES[$s['status']],
    '<a class="btn btn-ghost" style="color:#fff;border-color:rgba(255,255,255,.4)" href="' . url('2-student-records/students.php') . '">' . icon('left') . ' All students</a>');
?>
<div class="wrap page">
  <div class="stats">
    <div class="stat"><small>Cumulative GWA</small><b><?= $cum !== null ? number_format($cum, 2) : '—' ?></b><span>All graded courses</span></div>
    <div class="stat"><small>Units earned</small><b><?= units_fmt($earned) ?></b><span>Passed courses</span></div>
    <div class="stat"><small>This term</small><b><?= units_fmt(units_total($term ? ($byTerm[$term['id']] ?? []) : [])) ?></b><span>Units enrolled</span></div>
    <div class="stat"><small>Login</small><b style="font-size:26px;line-height:1.35"><?= $acct ? ($acct['is_active'] ? 'Active' : 'Deactivated') : 'None' ?></b><span><?= $acct && $acct['last_login_at'] ? 'Last login ' . date('M j', strtotime($acct['last_login_at'])) : ($acct ? 'Never logged in' : 'Not activated yet') ?></span></div>
  </div>

  <div class="two-col" style="margin-top:24px">
    <section class="panel">
      <div class="panel-head"><h2>Student information</h2></div>
      <form method="post" class="panel-body" novalidate>
        <?= csrf_field() ?><input type="hidden" name="action" value="update">
        <?= student_fields($s, $errors) ?>
        <div class="field" style="margin-top:14px"><label for="status_note">Note for a status change (optional)</label><input id="status_note" name="status_note" placeholder="For example: LOA approved for 2nd semester, medical"></div>
        <div class="form-actions"><button class="btn btn-red">Save changes</button></div>
      </form>
    </section>

    <div>
      <section class="panel">
        <div class="panel-head"><h2>Account</h2></div>
        <div class="panel-body">
          <div class="profile" style="margin-bottom:16px"><div class="avatar"><?= e($initials) ?></div><div><b style="color:var(--ink)"><?= e("{$s['first_name']} {$s['last_name']}") ?></b><br><small class="muted"><?= e($acct['email'] ?? $s['email']) ?></small></div></div>
          <?php if ($acct): ?>
            <p class="muted" style="margin-top:0;font-size:14px">Signs in with <b><?= e($acct['email']) ?></b>.
              <?= !$acct['is_active'] ? '<span class="chip red">Deactivated</span>' : ($acct['must_change_password'] ? '<span class="chip amber">Temporary password</span>' : '<span class="chip green">Active</span>') ?></p>
          <?php else: ?>
            <p class="muted" style="margin-top:0;font-size:14px">No login yet. When the student signs up with <?= e($s['email']) ?>, their login links to this record.</p>
          <?php endif; ?>
          <?php if (is_super_admin()): ?>
            <?php if ($acct): ?><a class="btn btn-crimson btn-sm" href="<?= url('1-accounts/users.php?tab=students&q=' . urlencode($s['student_no'])) ?>"><?= icon('key') ?> Manage login</a><?php endif; ?>
          <?php else: ?>
            <p class="muted" style="margin:0;font-size:13px">Password resets are handled by the super admin.</p>
          <?php endif; ?>
        </div>
      </section>

      <section class="panel" style="margin-top:24px">
        <div class="panel-head"><h2>Holds</h2><?= $holds ? '<span class="chip red">' . count($holds) . ' active</span>' : '<span class="chip green">None</span>' ?></div>
        <div class="panel-body">
          <?php foreach ($holds as $h): ?>
            <div class="hold-row" style="display:flex;gap:12px;align-items:flex-start;justify-content:space-between;padding:10px 0;border-bottom:1px solid var(--line)">
              <div><b style="color:var(--ink)"><?= e($h['office']) ?></b><?= $h['amount'] ? ' · ' . e(money($h['amount'])) : '' ?><br><small class="muted"><?= e($h['reason']) ?> · since <?= e(date('M j', strtotime($h['created_at']))) ?></small></div>
              <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="clear_hold"><input type="hidden" name="hold_id" value="<?= $h['id'] ?>"><button class="btn btn-ghost btn-sm"><?= icon('check') ?> Clear</button></form>
            </div>
          <?php endforeach; ?>
          <details style="margin-top:10px"><summary class="btn btn-ghost btn-sm" style="display:inline-flex"><?= icon('plus') ?> Place a hold</summary>
            <form method="post" style="margin-top:12px"><?= csrf_field() ?><input type="hidden" name="action" value="hold">
              <div class="form-grid"><div class="field"><label for="office">Office</label><select id="office" name="office"><?= select_options(HOLD_OFFICES, 'Registrar') ?></select></div>
                <div class="field"><label for="amount">Amount (optional)</label><input id="amount" name="amount" inputmode="decimal"></div>
                <div class="field full"><label for="reason">Reason</label><input id="reason" name="reason" placeholder="For example: unreturned library books"></div></div>
              <div class="form-actions"><button class="btn btn-red btn-sm">Place hold</button></div></form></details>
        </div>
      </section>

      <section class="panel" style="margin-top:24px">
        <div class="panel-head"><h2>Adviser and curriculum</h2></div>
        <form method="post" class="panel-body"><?= csrf_field() ?><input type="hidden" name="action" value="adviser">
          <div class="field"><label for="adviser_user_id">Adviser</label><select id="adviser_user_id" name="adviser_user_id"><?= select_options(['' => 'No adviser'] + faculty_map(), $s['adviser_user_id'] ?? '') ?></select></div>
          <div class="field" style="margin-top:12px"><label for="curriculum_id">Curriculum</label><select id="curriculum_id" name="curriculum_id"><?= select_options($curricula, $s['curriculum_id'] ?? '') ?></select></div>
          <label class="check" style="display:flex;gap:8px;align-items:center;margin-top:12px"><input type="checkbox" name="is_graduating" value="1"<?= (int)$s['is_graduating'] ? ' checked' : '' ?>> Graduating this school year (may take overload units)</label>
          <div class="form-actions"><button class="btn btn-red btn-sm">Save</button></div>
        </form>
      </section>

      <section class="panel" style="margin-top:24px">
        <div class="panel-head"><h2>Documents</h2><a class="btn btn-ghost btn-sm" href="<?= url('2-student-records/documents.php?student=' . $id) ?>">Review</a></div>
        <div class="panel-body">
          <ul class="doc-list" style="list-style:none;margin:0;padding:0">
          <?php foreach (DOC_TYPES as $k => $label): $d = $docs[$k] ?? null; ?>
            <li style="display:flex;justify-content:space-between;gap:10px;padding:7px 0;border-bottom:1px solid var(--line)"><span><?= e($label) ?></span>
              <?= $d ? '<span class="chip ' . ['pending' => 'amber', 'verified' => 'green', 'rejected' => 'red'][$d['status']] . '">' . e(ucfirst($d['status'])) . '</span>' : '<span class="chip gray">' . (in_array($k, REQUIRED_DOCS, true) ? 'Missing' : 'Not needed') . '</span>' ?></li>
          <?php endforeach; ?>
          </ul>
          <div class="row-actions" style="justify-content:flex-start;margin-top:14px;flex-wrap:wrap">
            <a class="btn btn-ghost btn-sm" href="<?= url('3-courses-grades/transcript.php?student=' . $id) ?>"><?= icon('print') ?> Transcript</a>
            <a class="btn btn-ghost btn-sm" href="<?= url('3-courses-grades/checklist.php?student=' . $id) ?>"><?= icon('check') ?> Checklist</a>
            <?php if ($term): ?><a class="btn btn-ghost btn-sm" href="<?= url('5-enrollment/cor.php?student=' . $id) ?>"><?= icon('ticket') ?> COR</a><?php endif; ?>
            <?php if ($pendingReq): ?><a class="btn btn-ghost btn-sm" href="<?= url('2-student-records/requests.php') ?>"><?= icon('edit') ?> <?= $pendingReq ?> correction request<?= $pendingReq > 1 ? 's' : '' ?></a><?php endif; ?>
          </div>
        </div>
      </section>

      <?php if ($history): ?>
      <section class="panel" style="margin-top:24px">
        <div class="panel-head"><h2>Status history</h2></div>
        <div class="panel-body"><ul style="list-style:none;margin:0;padding:0">
          <?php foreach ($history as $h): ?><li style="padding:7px 0;border-bottom:1px solid var(--line)"><b style="color:var(--ink)"><?= e(STUDENT_STATUSES[$h['old_status']] ?? $h['old_status']) ?> → <?= e(STUDENT_STATUSES[$h['new_status']] ?? $h['new_status']) ?></b><br><small class="muted"><?= e(date('M j, Y', strtotime($h['changed_at']))) ?> · <?= e($h['by_name'] ?? 'System') ?><?= $h['note'] ? ' · ' . e($h['note']) : '' ?></small></li><?php endforeach; ?>
        </ul></div>
      </section>
      <?php endif; ?>

      <section class="panel" style="margin-top:24px">
        <div class="panel-head"><h2>Enroll in a class</h2></div>
        <div class="panel-body">
          <form method="get" class="field" style="margin-bottom:12px"><input type="hidden" name="id" value="<?= $id ?>"><label for="term">Term</label>
            <select id="term" name="term" onchange="this.form.submit()"><?= select_options(['' => 'Choose a term'] + terms_map(), $enrollTermId) ?></select></form>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="enroll">
            <div class="field"><label for="section_id">Class</label><select id="section_id" name="section_id" required><?= select_options($offerOpts, '') ?></select></div>
            <p class="muted" style="font-size:13px">Prerequisites, conflicts, capacity, and unit limits still apply. Admins can enroll even when enrollment is closed.</p>
            <button class="btn btn-red btn-sm" <?= count($offerOpts) < 2 ? 'disabled' : '' ?>><?= icon('plus') ?> Enroll</button>
          </form>
        </div>
      </section>
    </div>
  </div>

  <div id="records"></div>
  <p class="muted" style="margin:24px 0 0;font-size:14px">Grades entered here, or under the <a href="<?= url('3-courses-grades/grades.php') ?>" style="color:var(--teal);font-weight:700;text-decoration:underline">Grades</a> tab, show on the student's Grades page and count toward their GWA.</p>
  <?php if (!$byTerm): ?>
    <section class="panel" style="margin-top:24px"><div class="panel-head"><h2>Academic records</h2></div><div class="panel-body"><p class="muted" style="margin:0">No enrollments yet.</p></div></section>
  <?php endif; ?>
  <?php foreach ($byTerm as $rows): $t = $rows[0]; $tg = gwa($rows); ?>
  <section class="panel" style="margin-top:24px">
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="grades">
      <div class="panel-head"><h2><?= e("{$t['semester']} Semester {$t['school_year']}") ?></h2>
        <div class="panel-tools"><span class="muted"><?php [$stc, $stl] = term_standing($rows); ?><span class="chip <?= $stc ?>"><?= e($stl) ?></span> Term GWA <b style="color:var(--ink)"><?= $tg !== null ? number_format($tg, 2) : '—' ?></b> · <?= units_fmt(units_total($rows)) ?> units</span><button class="btn btn-red btn-sm">Save grades</button></div></div>
      <div class="table-wrap"><table class="data">
        <thead><tr><th>Course</th><th>Section</th><th>Schedule</th><th class="num">Units</th><th>Grade</th><th>Remarks</th><th></th></tr></thead>
        <tbody><?php foreach ($rows as $r): ?>
          <tr>
            <td><b style="color:var(--ink)"><?= e($r['course_code']) ?></b><br><small class="muted"><?= e($r['course_title']) ?></small></td>
            <td><a href="<?= url('4-classes-scheduling/section.php?id=' . $r['section_id']) ?>"><?= e($r['section_code']) ?></a></td>
            <td><small><?= e(meetings_text($r['meetings'])) ?></small></td>
            <td class="num"><?= units_fmt($r['units']) ?></td>
            <td><label class="sr-only" for="g<?= $r['id'] ?>">Grade for <?= e($r['course_code']) ?></label>
              <select id="g<?= $r['id'] ?>" name="grade[<?= $r['id'] ?>]"><?= select_options(['' => '—'] + array_combine(GRADES, GRADES), $r['grade'] ?? '') ?></select></td>
            <td><?= grade_chip($r['grade']) ?></td>
            <td class="num"><button class="btn btn-ghost btn-sm" form="drop<?= $r['id'] ?>" title="Drop this class"><?= icon('x') ?> Drop</button></td>
          </tr>
        <?php endforeach; ?></tbody>
      </table></div>
      <div class="panel-body" style="padding-top:12px"><label class="sr-only" for="gr<?= $t['term_id'] ?>">Reason for correcting approved grades</label><input id="gr<?= $t['term_id'] ?>" name="grade_reason" placeholder="Reason, required only when correcting a grade the chair already approved" style="width:100%"></div>
    </form>
    <?php foreach ($rows as $r): ?>
      <form id="drop<?= $r['id'] ?>" method="post" data-confirm="Drop <?= e($r['course_code']) ?> for this student?"><?= csrf_field() ?><input type="hidden" name="action" value="drop"><input type="hidden" name="enrollment_id" value="<?= $r['id'] ?>"></form>
    <?php endforeach; ?>
  </section>
  <?php endforeach; ?>

  <section class="panel" style="margin-top:24px;border-top:4px solid var(--red)">
    <div class="panel-head"><h2>Delete record</h2></div>
    <form method="post" class="panel-body inline-form" data-confirm="Permanently delete this student, their grades, and their login? This can't be undone.">
      <?= csrf_field() ?><input type="hidden" name="action" value="delete">
      <p class="muted" style="flex-basis:100%;margin:0 0 8px">Deletes the student, all enrollments and grades, and their login. To keep history, set the status to Inactive instead.</p>
      <div class="field"><label for="confirm_no">Type <?= e($s['student_no']) ?> to confirm</label><input id="confirm_no" name="confirm_no" autocomplete="off"></div>
      <button class="btn btn-ghost" style="color:var(--red-dark);border-color:var(--red)"><?= icon('trash') ?> Delete student</button>
    </form>
  </section>
</div>
<?php page_footer();
