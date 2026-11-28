<?php
// Super admin only: create admins, and reset or deactivate any login.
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
            $role = input('role') === 'super_admin' ? 'super_admin' : 'admin';
            [$pw, $gen, $pwErr] = chosen_password();
            if (mb_strlen($name) < 2) $errors['name'] = 'Enter a name.';
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email address.';
            elseif (q_val("SELECT id FROM users WHERE email = ?", [$email])) $errors['email'] = 'That email already has an account.';
            if ($pwErr) $errors['password'] = $pwErr;
            if (!$errors) {
                q("INSERT INTO users (name, email, password_hash, role, must_change_password) VALUES (?, ?, ?, ?, 1)", [$name, $email, password_hash($pw, PASSWORD_DEFAULT), $role]);
                flash('ok', ROLE_LABELS[$role] . " account created for $email." . ($gen ? " Temporary password: $pw" : '') . ' They will set their own password at first login.');
                redirect($self);
            }
            break;

        case 'reset':
            if (!$target || $isSelf) break;
            $pw = temp_password();
            q("UPDATE users SET password_hash = ?, must_change_password = 1 WHERE id = ?", [password_hash($pw, PASSWORD_DEFAULT), $target['id']]);
            flash('ok', "New temporary password for {$target['email']}: $pw. They will set their own password at next login.");
            redirect($self);

        case 'toggle':
            if (!$target) break;
            if ($isSelf) { flash('error', "You can't deactivate your own account."); redirect($self); }
            if ($target['role'] === 'super_admin' && $target['is_active'] && $activeSupers() <= 1) { flash('error', 'At least one active super admin is required.'); redirect($self); }
            q("UPDATE users SET is_active = 1 - is_active WHERE id = ?", [$target['id']]);
            flash('ok', $target['is_active'] ? "Deactivated {$target['email']}." : "Reactivated {$target['email']}.");
            redirect($self);

        case 'role':
            if (!$target || $target['role'] === 'student') break;
            if ($isSelf) { flash('error', "You can't change your own role."); redirect($self); }
            $new = $target['role'] === 'admin' ? 'super_admin' : 'admin';
            if ($new === 'admin' && $activeSupers() <= 1) { flash('error', 'At least one active super admin is required.'); redirect($self); }
            q("UPDATE users SET role = ? WHERE id = ?", [$new, $target['id']]);
            flash('ok', "{$target['email']} is now " . ROLE_LABELS[$new] . '.');
            redirect($self);

        case 'delete':
            if (!$target) break;
            if ($isSelf) { flash('error', "You can't delete your own account."); redirect($self); }
            if ($target['role'] === 'super_admin' && (int)q_val("SELECT COUNT(*) FROM users WHERE role = 'super_admin'") <= 1) { flash('error', 'At least one super admin is required.'); redirect($self); }
            q("DELETE FROM users WHERE id = ?", [$target['id']]);   // a student's record stays; only the login is removed
            flash('ok', "Deleted the login for {$target['email']}." . ($target['role'] === 'student' ? ' Their student record and grades were kept.' : ''));
            redirect($self);
    }
}

$staff = q_all("SELECT * FROM users WHERE role IN ('super_admin','admin') ORDER BY CASE role WHEN 'super_admin' THEN 0 ELSE 1 END, name");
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
    if ($staffRow) $h .= '<form method="post" class="inline" data-confirm="' . ($r['role'] === 'admin' ? 'Make this person a super admin? They will be able to create admins.' : 'Change this super admin to a regular admin?') . '">' . csrf_field() . '<input type="hidden" name="action" value="role"><input type="hidden" name="id" value="' . $id . '"><button class="btn btn-ghost btn-sm">' . ($r['role'] === 'admin' ? 'Make super admin' : 'Make admin') . '</button></form>';
    $h .= '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="' . $id . '"><button class="btn btn-ghost btn-sm">' . ($r['is_active'] ? 'Deactivate' : 'Reactivate') . '</button></form>';
    $h .= '<form method="post" class="inline" data-confirm="Delete the login for ' . $email . '?' . ($staffRow ? '' : ' Their student record and grades are kept.') . '">' . csrf_field() . '<input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="' . $id . '"><button class="btn btn-ghost btn-sm btn-icon" aria-label="Delete login for ' . $email . '">' . icon('trash') . '</button></form>';
    return '<div class="row-actions">' . $h . '</div>';
}

page_header('Accounts', 'admin');
page_hero('User', 'accounts', "{$counts['staff']} staff · {$counts['students']} student logins · {$counts['pending']} student records without a login");
?>
<div class="wrap page">
  <div class="panel overlap" style="margin-top:-56px">
    <div class="tabs" style="margin:0;justify-content:flex-start;padding:0 22px">
      <a class="tab<?= $tab === 'staff' ? ' active' : '' ?>" href="<?= url('1-accounts/users.php?tab=staff') ?>">Admins (<?= $counts['staff'] ?>)</a>
      <a class="tab<?= $tab === 'students' ? ' active' : '' ?>" href="<?= url('1-accounts/users.php?tab=students') ?>">Students (<?= $counts['students'] ?>)</a>
    </div>
  </div>

  <?php if ($tab === 'staff'): ?>
  <section class="panel" style="margin-top:24px">
    <div class="panel-head">
      <div><h2>Admin accounts</h2><p class="muted" style="margin:2px 0 0;font-size:13px"><b>Admins</b> manage students, courses, terms, classes, and grades. <b>Super admins</b> also create admins and can reset or deactivate any login.</p></div>
      <button class="btn btn-red" data-modal="adminModal"><?= icon('plus') ?> Create admin</button>
    </div>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Name</th><th>Role</th><th>Status</th><th>Last login</th><th style="text-align:right">Actions</th></tr></thead>
      <tbody><?php foreach ($staff as $a): $me = (int)$a['id'] === (int)$user['id']; ?>
        <tr>
          <td><b style="color:var(--ink)"><?= e($a['name']) ?></b><?= $me ? ' <span class="chip blue">You</span>' : '' ?><br><small class="muted"><?= e($a['email']) ?></small></td>
          <td><span class="chip <?= $a['role'] === 'super_admin' ? 'amber' : 'gray' ?>"><?= e(ROLE_LABELS[$a['role']]) ?></span></td>
          <td><?= status_chip($a) ?></td>
          <td><small class="muted"><?= $a['last_login_at'] ? date('M j, Y g:ia', strtotime($a['last_login_at'])) : 'Never' ?></small></td>
          <td><?= row_actions($a, $me, true) ?></td>
        </tr>
      <?php endforeach; ?></tbody>
    </table></div>
  </section>

  <div class="modal" id="adminModal" role="dialog" aria-modal="true" aria-labelledby="adminModalTitle"<?= $errors ? ' data-open' : '' ?>>
    <div class="modal-box" style="width:min(560px,100%)">
      <div class="modal-head"><h2 id="adminModalTitle">Create an admin</h2><button type="button" class="btn btn-ghost btn-icon" data-close aria-label="Close"><?= icon('x') ?></button></div>
      <form method="post" novalidate>
        <?= csrf_field() ?><input type="hidden" name="action" value="create_admin">
        <div class="modal-body" style="padding-top:18px">
          <div class="field<?= inv($errors, 'name') ?>"><label for="name">Full name</label><input id="name" name="name" value="<?= old('name') ?>" autocomplete="off"><?= field_err($errors, 'name') ?></div>
          <div class="field<?= inv($errors, 'email') ?>" style="margin-top:14px"><label for="email">Email</label><input id="email" name="email" type="email" value="<?= old('email') ?>" autocomplete="off"><?= field_err($errors, 'email') ?></div>
          <div class="field" style="margin-top:14px"><label for="role">Role</label><select id="role" name="role"><?= select_options(['admin' => 'Admin (registrar staff)', 'super_admin' => 'Super admin (can create admins)'], $_POST['role'] ?? 'admin') ?></select></div>
          <div class="field<?= inv($errors, 'password') ?>" style="margin-top:14px"><label for="password">Temporary password</label><input id="password" name="password" type="password" autocomplete="new-password"><?= isset($errors['password']) ? field_err($errors, 'password') : '<span class="hint">Leave blank to generate one. They choose their own at first login.</span>' ?></div>
        </div>
        <div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Cancel</button><button class="btn btn-red"><?= icon('plus') ?> Create admin</button></div>
      </form>
    </div>
  </div>

  <?php else: ?>
  <div style="margin-top:24px">
    <section class="panel">
      <div class="panel-head"><h2>Student logins</h2>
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
