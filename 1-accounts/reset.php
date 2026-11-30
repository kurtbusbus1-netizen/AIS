<?php
// Choose a new password from an emailed reset link.
require __DIR__ . '/../shared/bootstrap.php';

$token = input('token');
$u = reset_token_user($token);
$errors = [];
if ($u && is_post()) {
    verify_csrf();
    $pw = $_POST['password'] ?? '';
    if ($p = password_problem($pw)) $errors['password'] = $p;
    if ($pw !== ($_POST['confirm'] ?? '')) $errors['confirm'] = "Passwords don't match.";
    if (!$errors) {
        tx_begin();
        q("UPDATE users SET password_hash = ?, must_change_password = 0 WHERE id = ?", [password_hash($pw, PASSWORD_DEFAULT), $u['id']]);
        q("UPDATE password_resets SET used_at = ? WHERE user_id = ? AND used_at IS NULL", [now_sql(), $u['id']]);
        tx_commit();
        logout_everywhere((int)$u['id']);   // anyone using the old password is signed out
        audit('password_reset_completed', 'user', (int)$u['id']);
        send_mail($u['email'], 'Your password was changed', "Hi {$u['name']},\n\nThe password for your " . app_name() . " account was just changed. If this wasn't you, contact the registrar right away.\n\n" . school_name());
        flash('ok', 'Password changed. Log in with your new password.');
        redirect('1-accounts/login.php');
    }
}
page_header('Choose a new password');
?>
<section class="auth">
  <?= wave_bg() ?>
  <div class="wrap">
   <div class="auth-shell">
    <div class="auth-copy">
      <?= logo_svg(64) ?>
      <h1><span class="gold">New</span> password</h1>
      <p>Use at least 8 characters with letters and numbers. You'll be signed out on every other device.</p>
    </div>
    <div class="auth-card">
      <?php if (!$u): ?>
        <h2>This link doesn't work</h2>
        <div class="notice bad">The reset link is expired, already used, or incomplete. Request a new one.</div>
        <a class="btn btn-red btn-lg" style="width:100%;margin-top:22px" href="<?= url('1-accounts/forgot.php') ?>">Send a new link</a>
      <?php else: ?>
        <h2>Choose a new password</h2>
        <p class="muted"><?= e($u['email']) ?></p>
        <form method="post" novalidate>
          <?= csrf_field() ?><input type="hidden" name="token" value="<?= e($token) ?>">
          <div class="field<?= isset($errors['password']) ? ' invalid' : '' ?>"><label for="password">New password</label><input id="password" name="password" type="password" autocomplete="new-password" required autofocus><span class="err"><?= e($errors['password'] ?? '') ?></span></div>
          <div class="field<?= isset($errors['confirm']) ? ' invalid' : '' ?>"><label for="confirm">Confirm new password</label><input id="confirm" name="confirm" type="password" autocomplete="new-password" required><span class="err"><?= e($errors['confirm'] ?? '') ?></span></div>
          <button class="btn btn-red btn-lg" type="submit">Save password <?= icon('arrow') ?></button>
        </form>
      <?php endif; ?>
    </div>
   </div>
  </div>
</section>
<?php page_footer();
