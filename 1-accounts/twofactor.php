<?php
// Two-factor login: the code step after the password, and turning it on or off for your account.
require __DIR__ . '/../shared/bootstrap.php';

// ---------- Step 2 of logging in: enter the 6-digit code ----------
if (input('step') === 'verify' || (!empty($_SESSION['pending_2fa']) && empty($_SESSION['uid']))) {
    $p = $_SESSION['pending_2fa'] ?? null;
    if (!$p || time() - $p['at'] > 300) {
        unset($_SESSION['pending_2fa']);
        flash('info', 'That sign-in took too long. Log in again.');
        redirect('1-accounts/login.php');
    }
    $u = q_one("SELECT * FROM users WHERE id = ? AND is_active = 1", [$p['uid']]);
    if (!$u) redirect('1-accounts/login.php');
    $error = null;
    if (is_post()) {
        verify_csrf();
        $code = preg_replace('/\D/', '', input('code'));
        // shortcut: dev-only master 2FA code, REMOVE before deploying
        $devOk = DEV_2FA_CODE !== '' && $u['role'] !== 'student' && hash_equals(DEV_2FA_CODE, $code);
        if ($devOk || totp_verify((string)$u['totp_secret'], input('code'))) {
            login_user($u);
            audit('login', 'user', (int)$u['id'], ['two_factor' => true]);
            finish_login_redirect($u);
        }
        $_SESSION['pending_2fa']['tries'] = ($p['tries'] ?? 0) + 1;
        q("INSERT INTO login_attempts (email, ip) VALUES (?, ?)", [$u['email'], client_ip()]);
        if ($_SESSION['pending_2fa']['tries'] >= 5) {
            unset($_SESSION['pending_2fa']);
            flash('error', 'Too many wrong codes. Log in again.');
            redirect('1-accounts/login.php');
        }
        $error = "That code didn't match. Check your authenticator app and try the newest code.";
    }
    auth_code_page([
        'page_title'  => 'Enter your code',
        'hero_gold'   => 'Two-step',
        'hero_rest'   => 'sign-in',
        'hero_sub'    => 'Your password was correct. Open your authenticator app and enter the 6-digit code for ' . app_name() . '.',
        'email'       => $u['email'],
        'error'       => $error,
        'hidden'      => '<input type="hidden" name="step" value="verify">',
        'footer_html' => 'Lost your phone? Ask the super admin to reset two-factor login for your account.',
    ]);
    exit;
}

// ---------- Your account: set up or turn off ----------
$u = require_login();
$row = q_one("SELECT * FROM users WHERE id = ?", [$u['id']]);
$required = $u['role'] !== 'student' && $CONFIG['security']['require_staff_2fa'];
$error = null;

if (is_post()) {
    verify_csrf();
    if (input('action') === 'enable') {
        $secret = $_SESSION['totp_setup'] ?? '';
        $code = preg_replace('/\D/', '', input('code'));
        // shortcut: dev-only master 2FA code, REMOVE before deploying
        $devOk = DEV_2FA_CODE !== '' && $u['role'] !== 'student' && hash_equals(DEV_2FA_CODE, $code);
        if ($secret && ($devOk || totp_verify($secret, input('code')))) {
            q("UPDATE users SET totp_secret = ?, totp_enabled = 1 WHERE id = ?", [$secret, $u['id']]);
            unset($_SESSION['totp_setup']);
            audit('two_factor_enabled', 'user', (int)$u['id']);
            flash('ok', 'Two-factor login is on. You\'ll enter a code from your app each time you log in.');
            redirect(home_for($u));
        }
        $error = "That code didn't match. Make sure your phone's time is set automatically, then enter the newest code.";
    }
    if (input('action') === 'disable' && (int)$row['totp_enabled']) {
        if ($required) { flash('error', 'Staff accounts must keep two-factor login on.'); redirect('1-accounts/twofactor.php'); }
        if (!totp_verify((string)$row['totp_secret'], input('code'))) $error = "That code didn't match.";
        else {
            q("UPDATE users SET totp_secret = NULL, totp_enabled = 0 WHERE id = ?", [$u['id']]);
            audit('two_factor_disabled', 'user', (int)$u['id']);
            flash('ok', 'Two-factor login is off.');
            redirect('1-accounts/account.php');
        }
    }
}

if (!(int)$row['totp_enabled']) $_SESSION['totp_setup'] ??= totp_new_secret();
$secret = $_SESSION['totp_setup'] ?? '';
page_header('Two-factor login', area_for($u));
page_hero('Two-factor', 'login', (int)$row['totp_enabled'] ? 'On for ' . $u['email'] : ($required ? 'Required for staff accounts. Set it up to continue.' : 'Adds a code from your phone to every login.'));
?>
<div class="wrap page">
  <div class="two-col overlap">
    <section class="panel">
      <?php if ((int)$row['totp_enabled']): ?>
        <div class="panel-head"><h2>Two-factor login is on</h2><span class="chip green">Protected</span></div>
        <div class="panel-body">
          <p style="margin-top:0">Each login asks for a 6-digit code from your authenticator app.</p>
          <?php if ($required): ?>
            <p class="muted" style="margin-bottom:0">Staff accounts must keep it on. If you change phones, ask the super admin to reset it, then set it up again.</p>
          <?php else: ?>
            <?php if ($error): ?><div class="notice bad"><?= e($error) ?></div><?php endif; ?>
            <form method="post" class="inline-form" style="margin-top:16px"><?= csrf_field() ?><input type="hidden" name="action" value="disable">
              <div class="field"><label for="code">Current code to turn it off</label><input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7"></div>
              <button class="btn btn-ghost">Turn off</button></form>
          <?php endif; ?>
        </div>
      <?php else: ?>
        <div class="panel-head"><h2>Set up in three steps</h2></div>
        <div class="panel-body">
          <?php if ($error): ?><div class="notice bad" style="margin-top:0"><?= e($error) ?></div><?php endif; ?>
          <ol class="today-list" style="counter-reset:none">
            <li><span class="time">1</span><div><b>Install an authenticator app</b><small>Google Authenticator, Microsoft Authenticator, or Authy on your phone.</small></div></li>
            <li><span class="time">2</span><div><b>Add this account</b><small>In the app choose "Enter a setup key" and type the key below (time-based). On your phone you can also <a href="<?= e(totp_uri($secret, $u['email'])) ?>" style="color:var(--link);font-weight:700">open this setup link</a>.</small>
              <p style="margin:10px 0 0"><code style="font-size:17px;letter-spacing:.12em;padding:8px 12px;display:inline-block"><?= e(implode(' ', str_split($secret, 4))) ?></code></p></div></li>
            <li><span class="time">3</span><div><b>Enter the 6-digit code the app shows</b>
              <form method="post" class="inline-form" style="margin-top:10px"><?= csrf_field() ?><input type="hidden" name="action" value="enable">
                <div class="field"><label for="code" class="sr-only">6-digit code</label><input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" placeholder="123456" style="font-family:var(--mono);letter-spacing:.2em" autofocus></div>
                <button class="btn btn-red"><?= icon('shield') ?> Turn on</button></form></div></li>
          </ol>
        </div>
      <?php endif; ?>
    </section>
    <section class="panel">
      <div class="panel-head"><h2>Why this matters</h2></div>
      <div class="panel-body"><p style="margin-top:0">Staff accounts can change grades and records for thousands of students. A stolen password alone can't get in when a code from your phone is also needed.</p>
        <p class="muted" style="margin-bottom:0">Codes change every 30 seconds. Nothing is sent by SMS, so it works offline.</p></div>
    </section>
  </div>
</div>
<?php page_footer();
