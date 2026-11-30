<?php
require __DIR__ . '/../shared/bootstrap.php';

if ($u = current_user()) {
    if ($n = safe_next_path($_GET['next'] ?? null)) { header('Location: ' . $n); exit; }
    redirect(home_for($u));
}

if (isset($_GET['next'])) {
    if ($n = safe_next_path((string)$_GET['next'])) $_SESSION['after_login'] = $n;
    else unset($_SESSION['after_login']);
}
$nextField = safe_next_path($_GET['next'] ?? $_POST['next'] ?? null);

$error = null;
if (is_post()) {
    verify_csrf();
    $error = attempt_login(input('email'), $_POST['password'] ?? '');
    if (!$error && !empty($_SESSION['pending_2fa'])) redirect('1-accounts/twofactor.php?step=verify');
    if (!$error && !empty($_SESSION['pending_email_verify'])) redirect('1-accounts/verify-email.php');
    if (!$error) {
        audit('login', 'user', (int)current_user()['id']);
        finish_login_redirect(current_user(true));   // true = reload, the user just changed
    }
}

page_header('Log in');
?>
<section class="auth">
  <?= wave_bg() ?>
  <div class="wrap">
   <div class="auth-shell">
    <div class="auth-copy">
      <?= logo_svg(64) ?>
      <h1><span class="gold">Student</span> Information System</h1>
      <p>Check your grades, enroll in classes, and see your weekly schedule.</p>
      <ul class="auth-points">
        <li><?= icon('check') ?> Automatic student number</li>
        <li><?= icon('check') ?> Conflict-free schedules</li>
        <li><?= icon('check') ?> Grades and GWA anytime</li>
      </ul>
    </div>
    <div class="auth-card">
      <h2>Log in</h2>
      <p class="muted">Students and staff log in here.</p>
      <?php if ($error): ?><div class="notice bad"><?= e($error) ?></div><?php endif; ?>
      <form method="post" novalidate>
        <?= csrf_field() ?>
        <?php if ($nextField !== null): ?><input type="hidden" name="next" value="<?= e($nextField) ?>"><?php endif; ?>
        <div class="field"><label for="email">Email</label><input id="email" name="email" type="email" value="<?= old('email') ?>" autocomplete="username" required autofocus></div>
        <div class="field"><label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password" required></div>
        <button class="btn btn-red btn-lg" type="submit">Log in <?= icon('arrow') ?></button>
      </form>
      <p style="margin:14px 0 0;text-align:right;font-size:14px"><a href="<?= url('1-accounts/forgot.php') ?>" style="color:var(--link);font-weight:700">Forgot your password?</a></p>
      <div class="auth-switch">New student? <a href="<?= url('1-accounts/register.php') ?>">Create your account</a></div>
    </div>
   </div>
  </div>
</section>
<?php page_footer();
