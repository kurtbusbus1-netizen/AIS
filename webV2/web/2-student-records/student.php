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
                q("UPDATE students SET student_no=?, first_name=?, last_name=?, email=?, phone=?, birthdate=?, address=?, program_id=?, year_level=?, status=? WHERE id = ?", [...array_values($d), $id]);
                if ($acct) q("UPDATE users SET name = ? WHERE id = ?", ["{$d['first_name']} {$d['last_name']}", $acct['id']]);
                flash('ok', 'Student record saved.');
                redirect($self);
            }
            break;

        case 'enroll':
            $err = enroll_student($id, (int)input('section_id'), true);
            $err ? flash('error', $err) : flash('ok', 'Student enrolled.');
            redirect($self . '#records');

        case 'drop':
            $en = q_one("SELECT id FROM enrollments WHERE id = ? AND student_id = ?", [(int)input('enrollment_id'), $id]);
            if ($en) { drop_enrollment((int)$en['id']); flash('ok', 'Class dropped.'); }
            redirect($self . '#records');

        case 'grades':
            $n = 0;
            foreach ((array)($_POST['grade'] ?? []) as $enId => $g) {
                $g = trim((string)$g);
                if ($g !== '' && !in_array($g, GRADES, true)) continue;
                $n += q("UPDATE enrollments SET grade = ?, updated_at = ? WHERE id = ? AND student_id = ? AND grade IS NOT ?", [$g === '' ? null : $g, now_sql(), (int)$enId, $id, $g === '' ? null : $g])->rowCount();
            }
            flash('ok', $n ? "Saved $n grade" . ($n === 1 ? '' : 's') . '.' : 'No grade changes.');
            redirect($self . '#records');

        case 'delete':
            if (input('confirm_no') !== $s['student_no']) { flash('error', 'Type the student number exactly to confirm deletion.'); redirect($self); }
            tx_begin();
            q("DELETE FROM students WHERE id = ?", [$id]);
            if ($acct) q("DELETE FROM users WHERE id = ? AND role = 'student'", [$acct['id']]);
            tx_commit();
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
        <div class="panel-tools"><span class="muted">Term GWA <b style="color:var(--ink)"><?= $tg !== null ? number_format($tg, 2) : '—' ?></b> · <?= units_fmt(units_total($rows)) ?> units</span><button class="btn btn-red btn-sm">Save grades</button></div></div>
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
