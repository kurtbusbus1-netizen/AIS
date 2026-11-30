<?php
// Super admin only: create staff accounts (registrar, chair, instructor, cashier), and reset or deactivate any login.
require __DIR__ . '/../shared/admin_init.php';
if (!is_super_admin()) render_error(403, 'Only the super admin can manage accounts.');

$tab = input('tab') === 'students' ? 'students' : 'staff';
$self = '1-accounts/users.php?tab=' . $tab;
$errors = [];

/** New or reset passwords: use the one typed, or generate one. Returns [password, generated?, error]. */
function chosen_password(): array
{
    $pw = $_POST['password'] ?? '';
    if ($pw === '') return [temp_password(), true, null];
    return [$pw, false, password_problem($pw)];
}

if (is_post()) {
    $target = ($tid = (int)input('id')) ? q_one("SELECT * FROM users WHERE id = ?", [$tid]) : null;
    $isSelf = $target && (int)$target['id'] === (int)$user['id'];
    $activeSupers = fn() => (int)q_val("SELECT COUNT(*) FROM users WHERE role = 'super_admin' AND is_active = 1");

    switch (input('action')) {
        case 'create_admin':
            $name = input('name'); $email = strtolower(input('email'));
            $role = in_array(input('role'), STAFF_ROLES, true) ? input('role') : 'admin';
            $prog = ctype_digit(input('program_id')) ? (int)input('program_id') : null;
            if ($role === 'chair' && !$prog) $errors['program_id'] = 'Pick the program this chair heads.';
            [$pw, $gen, $pwErr] = chosen_password();
            if (mb_strlen($name) < 2) $errors['name'] = 'Enter a name.';
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email address.';
            elseif (q_val("SELECT id FROM users WHERE email = ?", [$email])) $errors['email'] = 'That email already has an account.';
            if ($pwErr) $errors['password'] = $pwErr;
            if (!$errors) {
                q("INSERT INTO users (name, email, password_hash, role, must_change_password, program_id) VALUES (?, ?, ?, ?, 1, ?)", [$name, $email, password_hash($pw, PASSWORD_DEFAULT), $role, $prog]);
                audit('staff_created', 'user', (int)db()->lastInsertId(), ['email' => $email, 'role' => $role]);
                send_mail($email, 'Your ' . app_name() . ' staff account', "Hi $name,\n\nA " . ROLE_LABELS[$role] . " account was created for you. The super admin will give you a temporary password. At first login you'll choose your own password and set up two-factor login.\n\nLog in here:\n" . abs_url('1-accounts/login.php') . "\n\n" . school_name());
                flash('ok', ROLE_LABELS[$role] . " account created for $email." . ($gen ? " Temporary password: $pw" : '') . ' They will set their own password at first login.');
                redirect($self);
            }
            break;

        case 'reset':
            if (!$target || $isSelf) break;
            $pw = temp_password();
            q("UPDATE users SET password_hash = ?, must_change_password = 1, session_version = session_version + 1 WHERE id = ?", [password_hash($pw, PASSWORD_DEFAULT), $target['id']]);
            audit('password_reset_by_admin', 'user', (int)$target['id']);
            flash('ok', "New temporary password for {$target['email']}: $pw. They will set their own password at next login.");
            redirect($self);

        case 'toggle':
            if (!$target) break;
            if ($isSelf) { flash('error', "You can't deactivate your own account."); redirect($self); }
            if ($target['role'] === 'super_admin' && $target['is_active'] && $activeSupers() <= 1) { flash('error', 'At least one active super admin is required.'); redirect($self); }
            q("UPDATE users SET is_active = 1 - is_active WHERE id = ?", [$target['id']]);
            audit($target['is_active'] ? 'account_deactivated' : 'account_reactivated', 'user', (int)$target['id']);
            flash('ok', $target['is_active'] ? "Deactivated {$target['email']}." : "Reactivated {$target['email']}.");
            redirect($self);

        case 'role':
            if (!$target || $target['role'] === 'student') break;
            if ($isSelf) { flash('error', "You can't change your own role."); redirect($self); }
            $new = in_array(input('role'), STAFF_ROLES, true) ? input('role') : $target['role'];
            $prog = ctype_digit(input('program_id')) ? (int)input('program_id') : null;
            if ($new === 'chair' && !$prog) { flash('error', 'Pick the program this chair heads.'); redirect($self); }
            if ($target['role'] === 'super_admin' && $new !== 'super_admin' && $activeSupers() <= 1) { flash('error', 'At least one active super admin is required.'); redirect($self); }
            q("UPDATE users SET role = ?, program_id = ?, session_version = session_version + 1 WHERE id = ?", [$new, $prog, $target['id']]);
            audit('role_changed', 'user', (int)$target['id'], ['from' => $target['role'], 'to' => $new]);
            flash('ok', "{$target['email']} is now " . ROLE_LABELS[$new] . '.');
            redirect($self);

        case 'delete':
            if (!$target) break;
            if ($isSelf) { flash('error', "You can't delete your own account."); redirect($self); }
            if ($target['role'] === 'super_admin' && (int)q_val("SELECT COUNT(*) FROM users WHERE role = 'super_admin'") <= 1) { flash('error', 'At least one super admin is required.'); redirect($self); }
            q("DELETE FROM users WHERE id = ?", [$target['id']]);   // a student's record stays; only the login is removed
            audit('account_deleted', 'user', (int)$target['id'], ['email' => $target['email']]);
            flash('ok', "Deleted the login for {$target['email']}." . ($target['role'] === 'student' ? ' Their student record and grades were kept.' : ''));
            redirect($self);

        case 'reset_2fa':
            if (!$target || $isSelf) break;
            q("UPDATE users SET totp_secret = NULL, totp_enabled = 0, session_version = session_version + 1 WHERE id = ?", [$target['id']]);
            audit('two_factor_reset', 'user', (int)$target['id']);
            flash('ok', "Two-factor login was reset for {$target['email']}. They'll set it up again at next login.");
            redirect($self);
    }
}

$staff = q_all("SELECT u.*, p.code AS program_code FROM users u LEFT JOIN programs p ON p.id = u.program_id WHERE u.role <> 'student'
                ORDER BY CASE u.role WHEN 'super_admin' THEN 0 WHEN 'admin' THEN 1 WHEN 'chair' THEN 2 WHEN 'instructor' THEN 3 ELSE 4 END, u.name");
$progOpts = ['' => 'No program'] + programs_map();
$roleOpts = ['admin' => 'Registrar (records, grades, enrollment)', 'chair' => 'Department chair (approves grades, advises)', 'instructor' => 'Instructor (own classes and grades)', 'cashier' => 'Cashier (payments, finance holds)', 'super_admin' => 'Super admin (also manages accounts)'];
$search = input('q');
$students = q_all("SELECT s.id, s.student_no, s.first_name, s.last_name, s.email AS record_email, p.code AS program_code,
                          u.id AS uid, u.email, u.is_active, u.last_login_at, u.must_change_password
                   FROM students s LEFT JOIN users u ON u.id = s.user_id LEFT JOIN programs p ON p.id = s.program_id
                   WHERE (? = '' OR s.student_no LIKE ? OR s.first_name LIKE ? OR s.last_name LIKE ? OR s.email LIKE ?)
                   ORDER BY (u.id IS NULL) DESC, s.last_name, s.first_name LIMIT 200", [$search, "%$search%", "%$search%", "%$search%", "%$search%"]);
$noLogin = (int)q_val("SELECT COUNT(*) FROM students WHERE user_id IS NULL");
$counts = ['staff' => count($staff), 'students' => (int)q_val("SELECT COUNT(*) FROM users WHERE role = 'student'"), 'pending' => $noLogin];

function status_chip(array $r): string
{
    if (!$r['is_active']) return '<span class="chip red">Deactivated</span>';
    if ($r['must_change_password']) return '<span class="chip amber">Temporary password</span>';
    return '<span class="chip green">Active</span>';
}
function row_actions(array $r, bool $self, bool $staffRow): string
{
    if ($self) return '';
    $id = (int)($r['uid'] ?? $r['id']);
    $email = e($r['email']);
    $h = '<form method="post" class="inline" data-confirm="Reset the password for ' . $email . '?">' . csrf_field() . '<input type="hidden" name="action" value="reset"><input type="hidden" name="id" value="' . $id . '"><button class="btn btn-ghost btn-sm" title="Reset password">' . icon('key') . ' Reset</button></form>';
    if (!empty($r['totp_enabled'])) $h .= '<form method="post" class="inline" data-confirm="Reset two-factor login for ' . $email . '? They will set it up again.">' . csrf_field() . '<input type="hidden" name="action" value="reset_2fa"><input type="hidden" name="id" value="' . $id . '"><button class="btn btn-ghost btn-sm">' . icon('shield') . ' Reset 2FA</button></form>';
    if ($staffRow) $h .= '<button type="button" class="btn btn-ghost btn-sm" data-modal="role' . $id . '">' . icon('edit') . ' Role</button>';
    $h .= '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="' . $id . '"><button class="btn btn-ghost btn-sm">' . ($r['is_active'] ? 'Deactivate' : 'Reactivate') . '</button></form>';
    $h .= '<form method="post" class="inline" data-confirm="Delete the login for ' . $email . '?' . ($staffRow ? '' : ' Their student record and grades are kept.') . '">' . csrf_field() . '<input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="' . $id . '"><button class="btn btn-ghost btn-sm btn-icon" aria-label="Delete login for ' . $email . '">' . icon('trash') . '</button></form>';
    return '<div class="row-actions">' . $h . '</div>';
}

page_header('Accounts', 'admin');
page_hero('Staff and', 'accounts', "{$counts['staff']} staff · {$counts['students']} student logins · {$counts['pending']} student records without a login");
?>
<div class="wrap page">
  <div class="panel overlap" style="margin-top:-56px">
    <div class="tabs" style="margin:0;justify-content:flex-start;padding:0 22px">
      <a class="tab<?= $tab === 'staff' ? ' active' : '' ?>" href="<?= url('1-accounts/users.php?tab=staff') ?>">Staff (<?= $counts['staff'] ?>)</a>
      <a class="tab<?= $tab === 'students' ? ' active' : '' ?>" href="<?= url('1-accounts/users.php?tab=students') ?>">Students (<?= $counts['students'] ?>)</a>
    </div>
  </div>

  <?php if ($tab === 'staff'): ?>
  <section class="panel" style="margin-top:24px">
    <div class="panel-head">
      <div><h2>Staff accounts</h2><p class="muted" style="margin:2px 0 0;font-size:13px">Each role sees only its own work: the <b>registrar</b> runs records and enrollment, <b>chairs</b> approve grades and advise, <b>instructors</b> grade their own classes, <b>cashiers</b> post payments. Every staff login needs two-factor.</p></div>
      <button class="btn btn-red" data-modal="adminModal"><?= icon('plus') ?> Create staff account</button>
    </div>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Name</th><th>Role</th><th>Status</th><th>Last login</th><th style="text-align:right">Actions</th></tr></thead>
      <tbody><?php foreach ($staff as $a): $me = (int)$a['id'] === (int)$user['id']; ?>
        <tr>
          <td><b style="color:var(--ink)"><?= e($a['name']) ?></b><?= $me ? ' <span class="chip blue">You</span>' : '' ?><br><small class="muted"><?= e($a['email']) ?></small></td>
          <td><span class="chip <?= $a['role'] === 'super_admin' ? 'amber' : ($a['role'] === 'admin' ? 'blue' : 'gray') ?>"><?= e(ROLE_LABELS[$a['role']]) ?></span><?= $a['program_code'] ? ' <small class="muted">' . e($a['program_code']) . '</small>' : '' ?></td>
          <td><?= status_chip($a) ?><?= (int)$a['totp_enabled'] ? ' <span class="chip green">2FA</span>' : '' ?></td>
          <td><small class="muted"><?= $a['last_login_at'] ? date('M j, Y g:ia', strtotime($a['last_login_at'])) : 'Never' ?></small></td>
          <td><?= row_actions($a, $me, true) ?></td>
        </tr>
      <?php endforeach; ?></tbody>
    </table></div>
  </section>

  <?php foreach ($staff as $a): if ((int)$a['id'] === (int)$user['id']) continue; ?>
  <div class="modal" id="role<?= $a['id'] ?>" role="dialog" aria-modal="true" aria-labelledby="role<?= $a['id'] ?>t">
    <div class="modal-box" style="width:min(520px,100%)">
      <div class="modal-head"><h2 id="role<?= $a['id'] ?>t">Role for <?= e($a['name']) ?></h2><button type="button" class="btn btn-ghost btn-icon" data-close aria-label="Close"><?= icon('x') ?></button></div>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="role"><input type="hidden" name="id" value="<?= $a['id'] ?>">
        <div class="modal-body" style="padding-top:18px">
          <div class="field"><label for="r<?= $a['id'] ?>">Role</label><select id="r<?= $a['id'] ?>" name="role"><?= select_options($roleOpts, $a['role']) ?></select></div>
          <div class="field" style="margin-top:14px"><label for="p<?= $a['id'] ?>">Program (chairs)</label><select id="p<?= $a['id'] ?>" name="program_id"><?= select_options($progOpts, $a['program_id'] ?? '') ?></select></div>
          <p class="muted" style="margin:12px 0 0;font-size:13px">They are signed out so the new role takes effect at their next login.</p>
        </div>
        <div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Cancel</button><button class="btn btn-red"><?= icon('check') ?> Save role</button></div>
      </form>
    </div>
  </div>
  <?php endforeach; ?>

  <div class="modal" id="adminModal" role="dialog" aria-modal="true" aria-labelledby="adminModalTitle"<?= $errors ? ' data-open' : '' ?>>
    <div class="modal-box" style="width:min(560px,100%)">
      <div class="modal-head"><h2 id="adminModalTitle">Create a staff account</h2><button type="button" class="btn btn-ghost btn-icon" data-close aria-label="Close"><?= icon('x') ?></button></div>
      <form method="post" novalidate>
        <?= csrf_field() ?><input type="hidden" name="action" value="create_admin">
        <div class="modal-body" style="padding-top:18px">
          <div class="field<?= inv($errors, 'name') ?>"><label for="name">Full name</label><input id="name" name="name" value="<?= old('name') ?>" autocomplete="off"><?= field_err($errors, 'name') ?></div>
          <div class="field<?= inv($errors, 'email') ?>" style="margin-top:14px"><label for="email">Email</label><input id="email" name="email" type="email" value="<?= old('email') ?>" autocomplete="off"><?= field_err($errors, 'email') ?></div>
          <div class="field" style="margin-top:14px"><label for="role">Role</label><select id="role" name="role"><?= select_options($roleOpts, $_POST['role'] ?? 'admin') ?></select></div>
          <div class="field<?= inv($errors, 'program_id') ?>" style="margin-top:14px"><label for="program_id">Program (chairs only)</label><select id="program_id" name="program_id"><?= select_options($progOpts, $_POST['program_id'] ?? '') ?></select><?= field_err($errors, 'program_id') ?></div>
          <div class="field<?= inv($errors, 'password') ?>" style="margin-top:14px"><label for="password">Temporary password</label><input id="password" name="password" type="password" autocomplete="new-password"><?= isset($errors['password']) ? field_err($errors, 'password') : '<span class="hint">Leave blank to generate one. They choose their own at first login.</span>' ?></div>
        </div>
        <div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Cancel</button><button class="btn btn-red"><?= icon('plus') ?> Create account</button></div>
      </form>
    </div>
  </div>

  <?php else: ?>
  <div style="margin-top:24px">
    <section class="panel">
      <div class="panel-head"><h2>Student logins</h2><a class="btn btn-ghost btn-sm" href="<?= url('2-student-records/import.php') ?>"><?= icon('download') ?> Import students from CSV</a>
        <form class="panel-tools" method="get"><input type="hidden" name="tab" value="students"><label class="sr-only" for="sq">Search students</label><input id="sq" name="q" type="search" value="<?= e($search) ?>" placeholder="Name, number, or email"><button class="btn btn-crimson btn-sm"><?= icon('search') ?></button></form></div>
      <div class="table-wrap"><table class="data">
        <thead><tr><th>Student</th><th>Login email</th><th>Status</th><th>Last login</th><th></th></tr></thead>
        <tbody>
        <?php if (!$students): ?><tr class="empty-row"><td colspan="5"><?= $search ? 'No students match.' : 'No student records yet. Admins add them under Students.' ?></td></tr>
        <?php else: foreach ($students as $s): ?>
          <tr>
            <td><a href="<?= url('2-student-records/student.php?id=' . $s['id']) ?>"><b style="color:var(--ink)"><?= e("{$s['last_name']}, {$s['first_name']}") ?></b></a><br><small class="muted"><?= e($s['student_no']) ?><?= $s['program_code'] ? ' · ' . e($s['program_code']) : '' ?></small></td>
            <td><?= $s['uid'] ? e($s['email']) : '<span class="muted">' . e($s['record_email']) . '</span>' ?></td>
            <td><?= $s['uid'] ? status_chip($s) : '<span class="chip gray">No login</span>' ?></td>
            <td><small class="muted"><?= $s['uid'] ? ($s['last_login_at'] ? date('M j, Y', strtotime($s['last_login_at'])) : 'Never') : '' ?></small></td>
            <td><?= $s['uid'] ? row_actions($s, false, false) : '<small class="muted">Can sign up</small>' ?></td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table></div>
    </section>

  </div>
  <?php endif; ?>
</div>
<?php page_footer();
