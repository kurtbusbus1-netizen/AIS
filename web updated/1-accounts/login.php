<?php
require __DIR__ . '/../shared/bootstrap.php';

if ($u = current_user()) redirect(home_for($u));

$error = null;
if (is_post()) {
    verify_csrf();
    $error = attempt_login(input('email'), $_POST['password'] ?? '');
    if (!$error) {
        $next = $_SESSION['after_login'] ?? null;
        unset($_SESSION['after_login']);
        // Only follow local paths after login
        if ($next && str_starts_with($next, '/') && !str_starts_with($next, '//')) { header("Location: $next"); exit; }
        redirect(home_for(current_user(true)));   // true = reload, the user just changed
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
        <div class="field"><label for="email">Email</label><input id="email" name="email" type="email" value="<?= old('email') ?>" autocomplete="username" required autofocus></div>
        <div class="field"><label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password" required></div>
        <button class="btn btn-red btn-lg" type="submit">Log in <?= icon('arrow') ?></button>
      </form>
      <div class="auth-switch">New student? <a href="<?= url('1-accounts/register.php') ?>">Create your account</a></div>
    </div>
   </div>
  </div>
</section>
<?php page_footer();
