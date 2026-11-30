<?php
// Student email verification code entry (used after sign-up and on every student login).
require __DIR__ . '/../shared/bootstrap.php';

if ($u = current_user()) redirect(home_for($u));

$p = $_SESSION['pending_email_verify'] ?? null;
if (!$p || time() - ($p['at'] ?? 0) > 900) {
    unset($_SESSION['pending_email_verify']);
    flash('info', 'That verification session expired. Log in or sign up again.');
    redirect('1-accounts/login.php');
}

$u = q_one("SELECT * FROM users WHERE id = ? AND is_active = 1 AND role = 'student'", [$p['uid']]);
if (!$u) {
    unset($_SESSION['pending_email_verify']);
    redirect('1-accounts/login.php');
}

$purpose = $p['purpose'] === 'signup' ? 'signup' : 'login';
$error = null;
$info = null;

if (is_post()) {
    verify_csrf();
    if (input('action') === 'resend') {
        $wait = email_code_cooldown_left((int)$u['id'], $purpose, (int)($p['sent_at'] ?? 0));
        if ($wait > 0) {
            $error = "Wait {$wait} seconds before requesting another code.";
        } else {
            issue_email_code($u, $purpose);
            $_SESSION['pending_email_verify']['sent_at'] = time();
            $info = 'A new 6-digit code was sent to your email.';
        }
    } else {
        [$ok, $msg] = verify_email_code((int)$u['id'], $purpose, input('code'));
        if ($ok) {
            if ($purpose === 'signup') {
                q("UPDATE users SET email_verified_at = ? WHERE id = ? AND email_verified_at IS NULL", [now_sql(), $u['id']]);
                audit('email_verified', 'user', (int)$u['id']);
                login_user($u);
                flash('ok', "Email verified. Welcome, {$u['name']}.");
                redirect(home_for($u));
            }
            login_user($u);
            audit('login', 'user', (int)$u['id'], ['email_code' => true]);
            finish_login_redirect($u);
        }
        $error = $msg;
    }
}

$cooldown = email_code_cooldown_left((int)$u['id'], $purpose, (int)($p['sent_at'] ?? 0));
$resendLabel = $cooldown > 0 ? "Resend code ({$cooldown}s)" : 'Resend code';
$footer = '<form method="post" class="inline">' . csrf_field()
    . '<input type="hidden" name="action" value="resend"><button type="submit">' . e($resendLabel) . '</button></form>'
    . ' &middot; <a href="' . url('1-accounts/login.php') . '">Back to log in</a>';

auth_code_page([
    'page_title'  => 'Enter your code',
    'hero_gold'   => 'Email',
    'hero_rest'   => 'verification',
    'hero_sub'    => $purpose === 'signup'
        ? 'Your account was created. Enter the 6-digit code sent to your email to activate login (valid for 10 minutes).'
        : 'Your password was correct. Enter the 6-digit code sent to your email to continue (valid for 10 minutes).',
    'email'       => $u['email'],
    'error'       => $error,
    'info'        => $info,
    'footer_html' => $footer,
]);
