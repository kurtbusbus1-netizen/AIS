<?php
// Forgot password: emails a one-hour reset link. Shows the same message whether or not the email has an account.
require __DIR__ . '/../shared/bootstrap.php';
if ($u = current_user()) redirect(home_for($u));

$sent = false;
if (is_post()) {
    verify_csrf();
    if (filter_var(input('email'), FILTER_VALIDATE_EMAIL)) start_password_reset(input('email'));
    $sent = true;
}
page_header('Forgot password');
?>
<section class="auth">
  <?= wave_bg() ?>
  <div class="wrap">
   <div class="auth-shell">
    <div class="auth-copy">
      <?= logo_svg(64) ?>
      <h1><span class="gold">Reset</span> your password</h1>
      <p>Enter the email you log in with. We'll send a link to choose a new password. The link works for one hour.</p>
    </div>
    <div class="auth-card">
      <h2>Forgot password</h2>
      <?php if ($sent): ?>
        <div class="notice ok">If an account uses that email, a reset link is on its way. Check your inbox and spam folder.</div>
      <?php endif; ?>
      <form method="post" novalidate>
        <?= csrf_field() ?>
        <div class="field"><label for="email">Email</label><input id="email" name="email" type="email" value="<?= old('email') ?>" autocomplete="username" required autofocus></div>
        <button class="btn btn-red btn-lg" type="submit">Send reset link <?= icon('arrow') ?></button>
      </form>
      <div class="auth-switch">Remembered it? <a href="<?= url('1-accounts/login.php') ?>">Log in</a></div>
    </div>
   </div>
  </div>
</section>
<?php page_footer();
