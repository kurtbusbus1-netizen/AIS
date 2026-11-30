<?php
// My account: change password. Required after logging in with a temporary password.
require __DIR__ . '/../shared/bootstrap.php';

$u = require_login();
$row = q_one("SELECT * FROM users WHERE id = ?", [$u['id']]);
$forced = (bool)$row['must_change_password'];
$errors = [];

if (is_post() && input('action') === 'everywhere') {
    verify_csrf();
    logout_everywhere((int)$u['id']);
    audit('logout_everywhere', 'user', (int)$u['id']);
    logout_user();
    flash('ok', 'You were logged out on every device. Log in again.');
    redirect('1-accounts/login.php');
}

if (is_post()) {
    verify_csrf();
    $current = $_POST['current'] ?? '';
    $new = $_POST['password'] ?? '';
    if (!password_verify($current, $row['password_hash'])) $errors['current'] = 'Your current password is incorrect.';
    if ($p = password_problem($new)) $errors['password'] = $p;
    elseif ($new === $current) $errors['password'] = 'Choose a password different from the current one.';
    if ($new !== ($_POST['confirm'] ?? '')) $errors['confirm'] = "Passwords don't match.";
    if (!$errors) {
        q("UPDATE users SET password_hash = ?, must_change_password = 0, session_version = session_version + 1 WHERE id = ?", [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
        $_SESSION['sv'] = (int)$row['session_version'] + 1;   // stay signed in here; other devices are signed out
        session_regenerate_id(true);
        audit('password_changed', 'user', (int)$u['id']);
        send_mail($u['email'], 'Your password was changed', "Hi {$u['name']},

Your " . app_name() . " password was just changed. If this wasn't you, contact the registrar right away.

" . school_name());
        flash('ok', 'Password updated.');
        redirect(home_for($u));
    }
}

$area = area_for($u);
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
      <p class="muted" style="margin:14px 0 0;font-size:13px"><?= $u['role'] === 'student' ? 'To correct your name or other details, send a <a href="' . url('2-student-records/requests.php') . '" style="color:var(--link);font-weight:700">correction request</a>.' : 'To change your name or email, contact the super admin.' ?></p></div>
    </section>
  </div>
  <?php if (!$forced): ?>
  <div class="two-col" style="margin-top:24px">
    <section class="panel">
      <div class="panel-head"><h2>Security</h2><?= (int)$row['totp_enabled'] ? '<span class="chip green">Two-factor on</span>' : '<span class="chip amber">Two-factor off</span>' ?></div>
      <div class="panel-body">
        <p style="margin-top:0">Two-factor login asks for a code from your phone after your password<?= $u['role'] === 'student' ? '. It is optional for students and strongly recommended.' : '.' ?></p>
        <div class="row-actions" style="justify-content:flex-start">
          <a class="btn btn-ghost" href="<?= url('1-accounts/twofactor.php') ?>"><?= icon('shield') ?> <?= (int)$row['totp_enabled'] ? 'Manage two-factor login' : 'Set up two-factor login' ?></a>
          <form method="post" class="inline" data-confirm="Log out on every device, including this one?"><?= csrf_field() ?><input type="hidden" name="action" value="everywhere"><button class="btn btn-ghost"><?= icon('logout') ?> Log out everywhere</button></form>
        </div>
      </div>
    </section>
    <section class="panel">
      <div class="panel-head"><h2>Your data</h2></div>
      <div class="panel-body">
        <p style="margin-top:0">You agreed to the <a href="<?= url('1-accounts/privacy.php') ?>" style="color:var(--link);font-weight:700">privacy notice</a><?= $row['privacy_accepted_at'] ? ' on ' . e(date('F j, Y', strtotime($row['privacy_accepted_at']))) : '' ?>.</p>
        <?php if ($u['role'] === 'student'): ?><a class="btn btn-ghost" href="<?= url('1-accounts/export.php') ?>"><?= icon('download') ?> Download a copy of my data</a><?php endif; ?>
      </div>
    </section>
  </div>
  <?php endif; ?>
</div>
<?php page_footer();
