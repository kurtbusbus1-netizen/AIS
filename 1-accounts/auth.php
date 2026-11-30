<?php
// Authentication: login, logout, roles, two-factor codes, password resets, and brute-force protection.

const MAX_LOGIN_ATTEMPTS = 5;        // wrong passwords for one account from one network, then a pause
const MAX_ACCOUNT_ATTEMPTS = 15;     // wrong passwords for one account from anywhere (password spraying)
const MAX_IP_ATTEMPTS = 200;         // wrong passwords from one network for any accounts (bots); campus NAT stays well under this
const LOCKOUT_MINUTES = 15;

const ROLE_LABELS = [
    'super_admin' => 'Super admin', 'admin' => 'Registrar', 'chair' => 'Department chair',
    'instructor' => 'Instructor', 'cashier' => 'Cashier', 'student' => 'Student',
];
const STAFF_ROLES = ['super_admin', 'admin', 'chair', 'instructor', 'cashier'];

/** The logged-in user (cached per request). Pass true to reload after logging in. */
function current_user(bool $reload = false): ?array
{
    static $user = false;
    if ($reload) $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['uid'])) {
            $user = q_one("SELECT id, name, email, role, is_active, program_id, session_version FROM users WHERE id = ?", [$_SESSION['uid']]);
            // Deactivated accounts, and sessions ended with "log out everywhere", stop working at once
            if (!$user || !$user['is_active'] || (int)$user['session_version'] !== (int)($_SESSION['sv'] ?? 0)) {
                $user = null;
                unset($_SESSION['uid'], $_SESSION['sv']);
            }
        }
    }
    return $user;
}

function is_admin(): bool { return in_array(current_user()['role'] ?? '', ['admin', 'super_admin'], true); }
function is_super_admin(): bool { return (current_user()['role'] ?? '') === 'super_admin'; }
function has_role(string ...$roles): bool { return in_array(current_user()['role'] ?? '', $roles, true); }

/** Registrar pages: admins and the super admin. */
function require_admin(): array { return require_role(['admin', 'super_admin']); }

/** Validates a post-login return path as same-site relative only (blocks open redirects). */
function safe_next_path(?string $raw): ?string
{
    $next = trim((string)$raw);
    if ($next === '' || preg_match('/[\x00-\x1f\x7f]/', $next) || str_contains($next, '\\')) return null;
    if (!preg_match('#^/(?!/)#', $next)) return null;
    $parts = parse_url($next);
    if ($parts === false || !empty($parts['scheme']) || !empty($parts['host']) || !empty($parts['user']) || !empty($parts['pass'])) return null;
    $path = $parts['path'] ?? '';
    if (preg_match('#/(?:1-accounts/(?:login|logout))\.php$#', $path)) return null;
    return $next;
}

function finish_login_redirect(array $user): never
{
    $explicit = trim((string)($_POST['next'] ?? ''));
    $next = $explicit !== '' ? safe_next_path($explicit) : safe_next_path($_SESSION['after_login'] ?? null);
    unset($_SESSION['after_login']);
    if ($next !== null) {
        header('Location: ' . $next);
        exit;
    }
    redirect(home_for($user));
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        if ($n = safe_next_path($_SERVER['REQUEST_URI'] ?? null)) $_SESSION['after_login'] = $n;
        else unset($_SESSION['after_login']);
        flash('info', !empty($_SESSION['timed_out']) ? 'You were logged out after a period of inactivity. Log in again.' : 'Log in to continue.');
        unset($_SESSION['timed_out']);
        redirect('1-accounts/login.php');
    }
    return $u;
}

function require_role(string|array $roles): array
{
    $u = require_login();
    if (!in_array($u['role'], (array)$roles, true)) {
        http_response_code(403);
        render_error(403, "You don't have access to this page.");
    }
    return $u;
}

/** The student record linked to the logged-in user, or null. */
function current_student(): ?array
{
    $u = current_user();
    if (!$u) return null;
    return q_one("SELECT s.*, p.code AS program_code, p.name AS program_name FROM students s LEFT JOIN programs p ON p.id = s.program_id WHERE s.user_id = ?", [$u['id']]);
}

function client_ip(): string { return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45); }

/**
 * Lockout is counted per account AND network, so one person's typos never lock out everyone behind
 * the same campus Wi-Fi. Separate, higher limits stop guessing one account from many places,
 * or many accounts from one machine.
 */
function too_many_attempts(string $email): bool
{
    $since = date('Y-m-d H:i:s', time() - LOCKOUT_MINUTES * 60);
    $email = strtolower($email);
    $pair = (int)q_val("SELECT COUNT(*) FROM login_attempts WHERE email = ? AND ip = ? AND attempted_at > ?", [$email, client_ip(), $since]);
    if ($pair >= MAX_LOGIN_ATTEMPTS) return true;
    if ((int)q_val("SELECT COUNT(*) FROM login_attempts WHERE email = ? AND attempted_at > ?", [$email, $since]) >= MAX_ACCOUNT_ATTEMPTS) return true;
    return (int)q_val("SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND attempted_at > ?", [client_ip(), $since]) >= MAX_IP_ATTEMPTS;
}

/**
 * Checks the password. Returns null on success or an error message.
 * When the account uses two-factor login, the user still has to enter a code (see twofactor.php).
 */
function attempt_login(string $email, string $password): ?string
{
    $email = strtolower(trim($email));
    if (too_many_attempts($email)) {
        return 'Too many failed attempts. Wait ' . LOCKOUT_MINUTES . ' minutes and try again.';
    }
    $u = q_one("SELECT * FROM users WHERE email = ?", [$email]);
    if (!$u || !password_verify($password, $u['password_hash'])) {
        q("INSERT INTO login_attempts (email, ip) VALUES (?, ?)", [$email, client_ip()]);
        return 'That email and password combination is incorrect.';
    }
    if (!$u['is_active']) return 'This account is deactivated. Contact the registrar.';

    // Bookkeeping must never break a correct login (it failed under heavy load before)
    try {
        if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
            q("UPDATE users SET password_hash = ? WHERE id = ?", [password_hash($password, PASSWORD_DEFAULT), $u['id']]);
        }
        q("DELETE FROM login_attempts WHERE email = ? AND ip = ?", [$email, client_ip()]);
    } catch (Throwable $ex) {
        log_error_line('Login bookkeeping skipped: ' . $ex->getMessage());
    }

    if ($u['role'] === 'student') {
        if (empty($u['email_verified_at'])) {
            return 'Verify your email address first before logging in.';
        }
        // shortcut: dev-only skip emailed login code for @student.demo accounts, REMOVE before deploying
        if (DEV_2FA_CODE === '' || !str_ends_with($email, '@student.demo')) {
            issue_email_code($u, 'login');
        }
        session_regenerate_id(true);
        $_SESSION['pending_email_verify'] = ['uid' => (int)$u['id'], 'purpose' => 'login', 'at' => time(), 'sent_at' => time()];
        return null;
    }

    if ((int)$u['totp_enabled']) {
        // Password is right; the code comes next
        session_regenerate_id(true);
        $_SESSION['pending_2fa'] = ['uid' => (int)$u['id'], 'at' => time()];
        return null;
    }
    login_user($u);
    return null;
}

function login_user(array $u): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$u['id'];
    $_SESSION['sv'] = (int)$u['session_version'];
    unset($_SESSION['csrf'], $_SESSION['pending_2fa'], $_SESSION['pending_email_verify']);
    current_user(true);
    try { q("UPDATE users SET last_login_at = ? WHERE id = ?", [now_sql(), $u['id']]); }
    catch (Throwable $ex) { log_error_line('last_login_at skipped: ' . $ex->getMessage()); }
}

function logout_user(): void
{
    // Clear everything and move to a brand-new session ID; the old session data is deleted
    $_SESSION = [];
    session_regenerate_id(true);
}

/** Ends every session of this user on every device (including this one). */
function logout_everywhere(int $userId): void
{
    q("UPDATE users SET session_version = session_version + 1 WHERE id = ?", [$userId]);
}

function home_for(array $user): string
{
    return match ($user['role']) {
        'student' => '2-student-records/overview.php',
        'instructor', 'chair' => '3-courses-grades/grades.php',
        'cashier' => '5-enrollment/payments.php',
        default => '2-student-records/dashboard.php',
    };
}

/** Basic password policy. Returns an error message or null. */
function password_problem(string $pw): ?string
{
    if (strlen($pw) < 8) return 'Use at least 8 characters.';
    if (!preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) return 'Use both letters and numbers.';
    return null;
}

// ---------- Two-factor login (TOTP, works with Google Authenticator, Microsoft Authenticator, Authy) ----------
function base32_encode_bytes(string $bin): string
{
    $alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split($bin) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    $out = '';
    foreach (str_split($bits, 5) as $chunk) $out .= $alpha[bindec(str_pad($chunk, 5, '0'))];
    return $out;
}
function base32_decode_str(string $b32): string
{
    $alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split(strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $b32))) as $c) $bits .= str_pad(decbin(strpos($alpha, $c)), 5, '0', STR_PAD_LEFT);
    $out = '';
    foreach (str_split($bits, 8) as $byte) if (strlen($byte) === 8) $out .= chr(bindec($byte));
    return $out;
}
function totp_new_secret(): string { return base32_encode_bytes(random_bytes(20)); }
function totp_code(string $secret, ?int $step = null): string
{
    $step ??= intdiv(time(), 30);
    $hash = hash_hmac('sha1', pack('J', $step), base32_decode_str($secret), true);
    $o = ord($hash[19]) & 0x0f;
    $n = ((ord($hash[$o]) & 0x7f) << 24) | (ord($hash[$o + 1]) << 16) | (ord($hash[$o + 2]) << 8) | ord($hash[$o + 3]);
    return str_pad((string)($n % 1000000), 6, '0', STR_PAD_LEFT);
}
/** Accepts the current code and one 30-second step either side (phone clocks drift). */
function totp_verify(string $secret, string $code): bool
{
    $code = preg_replace('/\D/', '', $code);
    if (strlen($code) !== 6) return false;
    $now = intdiv(time(), 30);
    foreach ([-1, 0, 1] as $d) if (hash_equals(totp_code($secret, $now + $d), $code)) return true;
    return false;
}
function totp_uri(string $secret, string $email): string
{
    return 'otpauth://totp/' . rawurlencode(app_name() . ':' . $email) . '?secret=' . $secret . '&issuer=' . rawurlencode(app_name()) . '&digits=6&period=30';
}

// ---------- Password reset by email ----------
/** Creates a one-hour reset link and emails it. Always behaves the same whether or not the email exists. */
function start_password_reset(string $email): void
{
    $u = q_one("SELECT id, name, email, is_active FROM users WHERE email = ?", [strtolower(trim($email))]);
    if (!$u || !$u['is_active']) return;
    // At most 3 reset emails per account per hour
    if ((int)q_val("SELECT COUNT(*) FROM password_resets WHERE user_id = ? AND created_at > ?", [$u['id'], date('Y-m-d H:i:s', time() - 3600)]) >= 3) return;
    $token = bin2hex(random_bytes(32));
    q("INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, ?)", [$u['id'], hash('sha256', $token), date('Y-m-d H:i:s', time() + 3600)]);
    $link = abs_url('1-accounts/reset.php?token=' . $token);
    send_mail($u['email'], 'Reset your ' . app_name() . ' password',
        "Hi {$u['name']},\n\nSomeone asked to reset the password for this account. To choose a new password, open this link within one hour:\n\n$link\n\nIf you didn't ask for this, ignore this email. Your password stays the same.\n\n" . school_name());
    audit('password_reset_requested', 'user', (int)$u['id']);
}

/** The user for a valid, unused, unexpired reset token, or null. */
function reset_token_user(string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) return null;
    return q_one("SELECT pr.id AS reset_id, u.* FROM password_resets pr JOIN users u ON u.id = pr.user_id
                  WHERE pr.token_hash = ? AND pr.used_at IS NULL AND pr.expires_at > ? AND u.is_active = 1", [hash('sha256', $token), now_sql()]);
}

// ---------- Student email verification codes (sign-up and login) ----------
const EMAIL_CODE_TTL_SECONDS = 600;
const EMAIL_CODE_COOLDOWN_SECONDS = 60;
const EMAIL_CODE_MAX_TRIES = 5;

function issue_email_code(array $u, string $purpose, string $extraLine = ''): void
{
    $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $expires = date('Y-m-d H:i:s', time() + EMAIL_CODE_TTL_SECONDS);
    tx_begin();
    q("UPDATE email_codes SET used_at = ? WHERE user_id = ? AND purpose = ? AND used_at IS NULL", [now_sql(), $u['id'], $purpose]);
    q("INSERT INTO email_codes (user_id, purpose, code_hash, expires_at) VALUES (?, ?, ?, ?)",
      [$u['id'], $purpose, password_hash($code, PASSWORD_DEFAULT), $expires]);
    tx_commit();

    $subj = $purpose === 'signup' ? 'Verify your ' . app_name() . ' email' : 'Your ' . app_name() . ' login code';
    $intro = $purpose === 'signup'
        ? 'Enter this 6-digit code to finish creating your student account:'
        : 'Enter this 6-digit code to finish logging in:';
    $body = "Hi {$u['name']},\n\n$intro\n\n$code\n\nThis code expires in 10 minutes and can only be used once."
        . ($extraLine !== '' ? "\n$extraLine" : '')
        . "\n\nIf you didn't request this, ignore this email.\n\n" . school_name();
    send_mail($u['email'], $subj, $body);
}

function email_code_cooldown_left(int $userId, string $purpose, int $sessionSentAt = 0): int
{
    $last = q_val("SELECT created_at FROM email_codes WHERE user_id = ? AND purpose = ? ORDER BY id DESC LIMIT 1", [$userId, $purpose]);
    $lastTs = max($sessionSentAt, $last ? (int)strtotime($last) : 0);
    return max(0, EMAIL_CODE_COOLDOWN_SECONDS - (time() - $lastTs));
}

/** @return array{0: bool, 1: string} */
function verify_email_code(int $userId, string $purpose, string $rawCode): array
{
    $code = preg_replace('/\D/', '', $rawCode);
    // shortcut: dev-only master login code for @student.demo accounts (same as staff DEV_2FA_CODE), REMOVE before deploying
    if ($purpose === 'login' && DEV_2FA_CODE !== '' && hash_equals(DEV_2FA_CODE, $code)) {
        $email = strtolower((string)q_val("SELECT email FROM users WHERE id = ?", [$userId]));
        if (str_ends_with($email, '@student.demo')) return [true, ''];
    }
    $row = q_one("SELECT * FROM email_codes WHERE user_id = ? AND purpose = ? AND used_at IS NULL ORDER BY id DESC LIMIT 1", [$userId, $purpose]);
    if (!$row) return [false, 'No active code found. Request a new code.'];
    if ($row['expires_at'] <= now_sql()) {
        q("UPDATE email_codes SET used_at = ? WHERE id = ?", [now_sql(), $row['id']]);
        return [false, 'That code has expired. Request a new code.'];
    }
    if ((int)$row['attempts'] >= EMAIL_CODE_MAX_TRIES) {
        q("UPDATE email_codes SET used_at = ? WHERE id = ?", [now_sql(), $row['id']]);
        return [false, 'Too many wrong attempts. Request a new code.'];
    }
    if (strlen($code) !== 6 || !password_verify($code, $row['code_hash'])) {
        $tries = (int)$row['attempts'] + 1;
        if ($tries >= EMAIL_CODE_MAX_TRIES) {
            q("UPDATE email_codes SET attempts = ?, used_at = ? WHERE id = ?", [$tries, now_sql(), $row['id']]);
            return [false, 'Too many wrong attempts. Request a new code.'];
        }
        q("UPDATE email_codes SET attempts = ? WHERE id = ?", [$tries, $row['id']]);
        $left = EMAIL_CODE_MAX_TRIES - $tries;
        return [false, "That code didn't match ($left " . ($left === 1 ? 'try' : 'tries') . ' left).'];
    }
    q("UPDATE email_codes SET used_at = ? WHERE id = ?", [now_sql(), $row['id']]);
    return [true, ''];
}
