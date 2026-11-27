<?php
// My account: change password. Required after logging in with a temporary password.
require __DIR__ . '/../shared/bootstrap.php';

$u = require_login();
$row = q_one("SELECT * FROM users WHERE id = ?", [$u['id']]);
$forced = (bool)$row['must_change_password'];
$errors = [];

if (is_post()) {
    verify_csrf();
    $current = $_POST['current'] ?? '';
    $new = $_POST['password'] ?? '';
    if (!password_verify($current, $row['password_hash'])) $errors['current'] = 'Your current password is incorrect.';
    if ($p = password_problem($new)) $errors['password'] = $p;
    elseif ($new === $current) $errors['password'] = 'Choose a password different from the current one.';
    if ($new !== ($_POST['confirm'] ?? '')) $errors['confirm'] = "Passwords don't match.";
    if (!$errors) {
        q("UPDATE users SET password_hash = ?, must_change_password = 0 WHERE id = ?", [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
        session_regenerate_id(true);
        flash('ok', 'Password updated.');
        redirect(home_for($u));
    }
}

$area = $u['role'] === 'student' ? 'student' : 'admin';
page_header('My account', $forced ? 'public' : $area);
page_hero($forced ? 'Set' : 'My', $forced ? 'your password' : 'account', $forced
    ? 'You signed in with a temporary password. Choose your own to continue.'
    : "{$u['name']} · " . ROLE_LABELS[$u['role']]);
?>
<div class="wrap page">
  <div class="two-col overlap">
    <section class="panel">
      <div class="panel-head"><h2>Change password</h2></div>
      <form method="post" class="panel-body" novalidate>
        <?= csrf_field() ?>
        <div class="form-grid">
          <div class="field full<?= isset($errors['current']) ? ' invalid' : '' ?>"><label for="current"><?= $forced ? 'Temporary password' : 'Current password' ?></label><input id="current" name="current" type="password" autocomplete="current-password" required autofocus><span class="err"><?= e($errors['current'] ?? '') ?></span></div>
          <div class="field<?= isset($errors['password']) ? ' invalid' : '' ?>"><label for="password">New password</label><input id="password" name="password" type="password" autocomplete="new-password" required><span class="err"<?= isset($errors['password']) ? '' : ' data-hint="1"' ?>><?= e($errors['password'] ?? 'At least 8 characters with letters and numbers.') ?></span></div>
          <div class="field<?= isset($errors['confirm']) ? ' invalid' : '' ?>"><label for="confirm">Confirm new password</label><input id="confirm" name="confirm" type="password" autocomplete="new-password" required><span class="err"><?= e($errors['confirm'] ?? '') ?></span></div>
        </div>
        <div class="form-actions"><button class="btn btn-red">Save password</button></div>
      </form>
    </section>
    <section class="panel">
      <div class="panel-head"><h2>Account</h2></div>
      <div class="panel-body"><dl class="kv">
        <dt>Name</dt><dd><?= e($u['name']) ?></dd>
        <dt>Email</dt><dd><?= e($u['email']) ?></dd>
        <dt>Role</dt><dd><?= e(ROLE_LABELS[$u['role']]) ?></dd>
        <dt>Last login</dt><dd><?= $row['last_login_at'] ? date('M j, Y g:ia', strtotime($row['last_login_at'])) : 'Now' ?></dd>
      </dl>
      <p class="muted" style="margin:14px 0 0;font-size:13px">To change your name or email, contact the super admin.</p></div>
    </section>
  </div>
</div>
<?php page_footer();
