<?php
// Authentication: login, logout, role checks, and brute-force protection.

const MAX_LOGIN_ATTEMPTS = 5;
const LOCKOUT_MINUTES = 15;

/** The logged-in user (cached per request). Pass true to reload after logging in. */
function current_user(bool $reload = false): ?array
{
    static $user = false;
    if ($reload) $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['uid'])) {
            $user = q_one("SELECT id, name, email, role, is_active FROM users WHERE id = ?", [$_SESSION['uid']]);
            if (!$user || !$user['is_active']) { $user = null; unset($_SESSION['uid']); }
        }
    }
    return $user;
}

const ROLE_LABELS = ['super_admin' => 'Super admin', 'admin' => 'Admin', 'student' => 'Student'];

function is_admin(): bool { return in_array(current_user()['role'] ?? '', ['admin', 'super_admin'], true); }
function is_super_admin(): bool { return (current_user()['role'] ?? '') === 'super_admin'; }

/** Admin pages: admins and the super admin. */
function require_admin(): array { return require_role(['admin', 'super_admin']); }

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        $_SESSION['after_login'] = $_SERVER['REQUEST_URI'] ?? null;
        flash('info', 'Log in to continue.');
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

function too_many_attempts(string $email): bool
{
    $n = (int)q_val(
        "SELECT COUNT(*) FROM login_attempts WHERE (email = ? OR ip = ?) AND attempted_at > ?",
        [strtolower($email), client_ip(), date('Y-m-d H:i:s', time() - LOCKOUT_MINUTES * 60)]
    );
    return $n >= MAX_LOGIN_ATTEMPTS;
}

/** Returns null on success or an error message. */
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

    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
        q("UPDATE users SET password_hash = ? WHERE id = ?", [password_hash($password, PASSWORD_DEFAULT), $u['id']]);
    }
    q("DELETE FROM login_attempts WHERE email = ?", [$email]);
    q("UPDATE users SET last_login_at = ? WHERE id = ?", [now_sql(), $u['id']]);
    login_user((int)$u['id']);
    return null;
}

function login_user(int $id): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = $id;
    unset($_SESSION['csrf']);
}

function logout_user(): void
{
    // Clear everything and move to a brand-new session ID; the old session data is deleted
    $_SESSION = [];
    session_regenerate_id(true);
}

function home_for(array $user): string { return $user['role'] === 'student' ? '2-student-records/overview.php' : '2-student-records/dashboard.php'; }

/** Basic password policy. Returns an error message or null. */
function password_problem(string $pw): ?string
{
    if (strlen($pw) < 8) return 'Use at least 8 characters.';
    if (!preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) return 'Use both letters and numbers.';
    return null;
}
