<?php
// Loaded at the top of every page: config, session, database, helpers, auth.
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
$CONFIG = require __DIR__ . '/config.php';
date_default_timezone_set($CONFIG['app']['timezone']);

// ---------- Errors: never show internals to visitors ----------
ini_set('display_errors', $CONFIG['debug'] ? '1' : '0');
ini_set('log_errors', '1');
function log_error_line(string $msg): string
{
    $id = strtoupper(bin2hex(random_bytes(4)));
    $dir = APP_ROOT . '/database/logs';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    @file_put_contents($dir . '/error-' . date('Y-m-d') . '.log', '[' . date('H:i:s') . "] [$id] " . ($_SERVER['REQUEST_METHOD'] ?? 'CLI') . ' ' . ($_SERVER['REQUEST_URI'] ?? '') . "\n$msg\n\n", FILE_APPEND | LOCK_EX);
    return $id;
}
set_exception_handler(function (Throwable $ex) {
    global $CONFIG;
    $id = log_error_line((string)$ex);
    if (PHP_SAPI === 'cli') { fwrite(STDERR, (string)$ex . "\n"); exit(1); }
    if (!headers_sent()) http_response_code(500);
    $busy = stripos($ex->getMessage(), 'database is locked') !== false;
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Something went wrong</title>'
        . '<body style="font-family:system-ui,sans-serif;background:#f6f3f4;color:#111;display:grid;place-items:center;min-height:100vh;margin:0;padding:24px">'
        . '<div style="max-width:520px;background:#fff;border:1px solid #e6dee1;border-radius:16px;padding:32px"><h1 style="margin:0 0 8px;font-size:22px">'
        . ($busy ? 'The system is busy right now' : 'Something went wrong') . '</h1><p style="margin:0 0 16px;line-height:1.6">'
        . ($busy ? 'Many students are using the portal at the same moment. Wait a few seconds, then try again. Nothing was saved twice.' : 'The error was recorded. Go back and try again. If it keeps happening, give the registrar this code.')
        . '</p><p style="margin:0 0 20px"><code style="background:#f2edef;padding:4px 8px;border-radius:6px">Error ' . $id . '</code></p>'
        . '<a href="javascript:history.back()" style="color:#003136;font-weight:700">Go back</a>'
        . ($CONFIG['debug'] ? '<pre style="white-space:pre-wrap;font-size:12px;margin-top:20px">' . htmlspecialchars((string)$ex) . '</pre>' : '') . '</div>';
    exit;
});

// ---------- HTTPS and security headers ----------
function is_https_request(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') return true;
    if (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') return true;
    return str_contains(strtolower((string)($_SERVER['HTTP_CF_VISITOR'] ?? '')), '"https"');
}

$isHttps = is_https_request();
if (PHP_SAPI !== 'cli') {
    if ($CONFIG['security']['force_https'] && !$isHttps) {
        header('Location: https://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
        exit;
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; font-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'");
    if ($isHttps) header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

// ---------- Session ----------
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name(getenv('SIS_SESSION') ?: 'sis_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => $isHttps,
    ]);
    session_start();
    // Idle timeout: a session unused for too long is cleared (the next page asks to log in again)
    $idle = (int)$CONFIG['security']['idle_minutes'] * 60;
    if (!empty($_SESSION['uid']) && isset($_SESSION['last_seen']) && time() - $_SESSION['last_seen'] > $idle) {
        $_SESSION = ['timed_out' => 1];
        session_regenerate_id(true);
    }
    $_SESSION['last_seen'] = time();
}

// ---------- Database (SQLite) ----------
function db(): PDO
{
    static $pdo = null;
    global $CONFIG;
    if ($pdo === null) {
        $path = $CONFIG['db']['path'];
        if (!is_dir(dirname($path))) mkdir(dirname($path), 0775, true);
        $pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA journal_mode = WAL');    // readers don't block the writer
        $pdo->exec('PRAGMA busy_timeout = 15000');  // wait up to 15s for another writer (enrollment day)
        $pdo->exec('PRAGMA synchronous = NORMAL');  // safe with WAL, and much faster commits
    }
    return $pdo;
}

// Transactions take the write lock up front (BEGIN IMMEDIATE), so checks like
// "is there still a seat?" and the insert that follows can't interleave with another request.
function tx_begin(): void { with_retry(fn() => db()->exec('BEGIN IMMEDIATE')); $GLOBALS['__tx'] = true; }

/** SQLite allows one writer at a time. When it's still busy after the timeout, wait a little and try again. */
function with_retry(callable $fn)
{
    for ($try = 1; ; $try++) {
        try {
            return $fn();
        } catch (PDOException $ex) {
            $busy = stripos($ex->getMessage(), 'database is locked') !== false || stripos($ex->getMessage(), 'database is busy') !== false;
            if (!$busy || $try >= 4 || !empty($GLOBALS['__tx'])) throw $ex;
            usleep(random_int(100, 400) * 1000 * $try);
        }
    }
}
function tx_commit(): void { db()->exec('COMMIT'); $GLOBALS['__tx'] = false; }
function tx_rollback(): void { if (!empty($GLOBALS['__tx'])) { db()->exec('ROLLBACK'); $GLOBALS['__tx'] = false; } }
function tx_active(): bool { return !empty($GLOBALS['__tx']); }

/** Current local date-time / date as stored in the database. */
function now_sql(): string { return date('Y-m-d H:i:s'); }

/** Run a query with bound params and return the statement. */
function q(string $sql, array $params = []): PDOStatement
{
    // A statement that failed with "database is busy" can't be run again, so each retry prepares a fresh one.
    // Bind typed values so SQLite preserves integer/bool/null comparisons (execute($params) coerces all to strings).
    return with_retry(function () use ($sql, $params) {
        $st = db()->prepare($sql);
        foreach (array_values($params) as $i => $val) {
            $type = match (true) {
                is_int($val) => PDO::PARAM_INT,
                is_bool($val) => PDO::PARAM_BOOL,
                $val === null => PDO::PARAM_NULL,
                default => PDO::PARAM_STR,
            };
            $st->bindValue($i + 1, $val, $type);
        }
        $st->execute();
        return $st;
    });
}
function q_all(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function q_one(string $sql, array $p = []): ?array { $r = q($sql, $p)->fetch(); return $r === false ? null : $r; }
function q_val(string $sql, array $p = []) { $v = q($sql, $p)->fetchColumn(); return $v === false ? null : $v; }

// ---------- Audit log ----------
/** Records who did what. $details is stored as JSON (keep it short: ids, old and new values). */
function audit(string $action, ?string $entity = null, ?int $entityId = null, array $details = []): void
{
    $u = function_exists('current_user') ? current_user() : null;
    try {
        q("INSERT INTO audit_log (user_id, user_name, action, entity, entity_id, details, ip) VALUES (?, ?, ?, ?, ?, ?, ?)",
          [$u['id'] ?? null, $u['name'] ?? 'System', $action, $entity, $entityId, $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null, substr($_SERVER['REMOTE_ADDR'] ?? 'cli', 0, 45)]);
    } catch (Throwable $ex) {
        log_error_line('Audit log write failed: ' . $ex->getMessage());   // never block the real action
    }
}

// ---------- Email ----------
require_once __DIR__ . '/mailer.php';

/** Sends via Apps Script (preferred) or SMTP when configured for real domains; otherwise logs to the outbox. */
function send_mail(string $to, string $subject, string $body): void
{
    global $CONFIG;
    $mail = $CONFIG['mail'];
    $toLower = strtolower(trim($to));
    $isDemoOrLocal = str_ends_with($toLower, '.demo') || str_ends_with($toLower, '.local');
    $status = 'logged';
    if (!$isDemoOrLocal) {
        if (apps_script_configured($mail)) {
            try {
                apps_script_send($mail, trim($to), $subject, $body);
                $status = 'sent';
            } catch (Throwable $ex) {
                $status = 'failed';
                $errMsg = 'Apps Script mail failed: ' . $ex->getMessage();
                log_error_line($errMsg);
                @error_log($errMsg);
            }
        } elseif (smtp_configured($mail)) {
            try {
                smtp_send($mail, trim($to), $subject, $body);
                $status = 'sent';
            } catch (Throwable $ex) {
                $status = 'failed';
                $errMsg = 'SMTP send failed: ' . $ex->getMessage();
                log_error_line($errMsg);
                @error_log($errMsg);
            }
        }
    }
    try { q("INSERT INTO mail_outbox (to_email, subject, body, status) VALUES (?, ?, ?, ?)", [$to, $subject, $body, $status]); }
    catch (Throwable $ex) { log_error_line('Mail outbox write failed: ' . $ex->getMessage()); }
}
function money($n): string { global $CONFIG; return $CONFIG['currency'] . number_format((float)$n, 2); }

// ---------- URLs ----------
function base_url(): string
{
    static $base = null;
    if ($base === null) {
        $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
        $dir = preg_replace('#/(1-accounts|2-student-records|3-courses-grades|4-classes-scheduling|5-enrollment|6-terms-programs|7-faculty-evaluation|7-attendance|shared|database)$#', '', $dir);
        $base = rtrim($dir, '/');
    }
    return $base;
}
function url(string $path = ''): string { return base_url() . '/' . ltrim($path, '/'); }
/** Absolute URL using an allowlisted request host (loopback, current tunnel host in ../tools/PUBLIC-URL.txt, APP_HOSTS/APP_URL) or safe default. */
function abs_url(string $path = ''): string
{
    static $tunnelHost = false;
    if ($tunnelHost === false) {
        $f = APP_ROOT . '/../tools/PUBLIC-URL.txt';
        $tunnelHost = (is_file($f) && ($u = trim((string)@file_get_contents($f))) !== '')
            ? strtolower((string)(parse_url($u, PHP_URL_HOST) ?: ''))
            : '';
    }
    $rawHost = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? '')));
    $hostPart = preg_replace('/:\d+$/', '', $rawHost);
    $extra = array_map('strtolower', defined('APP_HOSTS') ? (array)APP_HOSTS : []);
    if (defined('APP_URL') && APP_URL !== '' && ($ap = strtolower((string)parse_url(APP_URL, PHP_URL_HOST)))) $extra[] = $ap;
    if ($tunnelHost !== '') $extra[] = $tunnelHost;
    $allowed = preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d{1,5})?$/', $rawHost)
        || ($rawHost !== '' && preg_match('/^[a-z0-9.-]+(:\d{1,5})?$/', $rawHost) && (in_array($rawHost, $extra, true) || in_array($hostPart, $extra, true)));
    if ($allowed) {
        $scheme = is_https_request() ? 'https' : 'http';
        return $scheme . '://' . $rawHost . url($path);
    }
    $fallback = rtrim((defined('APP_URL') && APP_URL !== '') ? APP_URL : 'http://localhost:8086', '/');
    return $fallback . url($path);
}
function redirect(string $path): never { header('Location: ' . url($path)); exit; }
function current_path(): string { return basename($_SERVER['SCRIPT_NAME'] ?? ''); }

// ---------- Output helpers ----------
function e($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
function app_name(): string { global $CONFIG; return $CONFIG['app']['name']; }
function school_name(): string { global $CONFIG; return $CONFIG['app']['school']; }
function is_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'; }
function input(string $key, $default = ''): string { return trim((string)($_POST[$key] ?? $_GET[$key] ?? $default)); }
function old(string $key, $default = ''): string { return e($_POST[$key] ?? $default); }

// ---------- Flash messages ----------
function flash(string $type, string $msg): void { $_SESSION['flash'][] = [$type, $msg]; }
function take_flashes(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }

// ---------- CSRF ----------
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . csrf_token() . '">'; }
function verify_csrf(): void
{
    if (!is_post()) return;
    $sent = $_POST['_csrf'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(419);
        exit('Your session expired. Go back, refresh the page, and try again.');
    }
}

// ---------- Formatting ----------
const DAYS = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
const GRADES = ['1.00', '1.25', '1.50', '1.75', '2.00', '2.25', '2.50', '2.75', '3.00', '5.00', 'INC', 'DRP'];

function fmt_date(?string $dt, string $f = 'l, F j, Y'): string { return $dt ? date($f, strtotime($dt)) : ''; }
function fmt_time(?string $t): string
{
    if (!$t) return '';
    $s = date('g:ia', strtotime($t));
    return str_replace(':00', '', $s);
}
function units_fmt($n): string { return rtrim(rtrim(number_format((float)$n, 1), '0'), '.') ?: '0'; }
function fmt_range(string $a, string $b): string { return fmt_time($a) . ' to ' . fmt_time($b); }
function term_label(?array $t): string { return $t ? "{$t['semester']} Semester {$t['school_year']}" : 'No term'; }
function grade_remark(?string $g): string
{
    if ($g === null || $g === '') return 'In progress';
    if ($g === 'INC') return 'Incomplete';
    if ($g === 'DRP') return 'Dropped';
    return (float)$g <= 3.0 ? 'Passed' : 'Failed';
}
function grade_chip(?string $g): string
{
    $r = grade_remark($g);
    $cls = ['Passed' => 'green', 'Failed' => 'red', 'Incomplete' => 'amber', 'Dropped' => 'gray', 'In progress' => 'gray'][$r];
    return "<span class=\"chip $cls\">$r</span>";
}
/** Weighted average of numeric grades. Rows need 'grade' and 'units'. */
function gwa(array $rows): ?float
{
    $sum = 0; $units = 0;
    foreach ($rows as $r) {
        if ($r['grade'] !== null && is_numeric($r['grade'])) { $sum += (float)$r['grade'] * (float)$r['units']; $units += (float)$r['units']; }
    }
    return $units > 0 ? round($sum / $units, 2) : null;
}
function meetings_text(array $meetings): string
{
    if (!$meetings) return 'TBA';
    return implode(', ', array_map(fn($m) => DAYS[(int)$m['day']] . ' ' . fmt_range($m['start_time'], $m['end_time']), $meetings));
}

// ---------- Student numbers ----------
/** Next number in the form YYYY-00001 for the current year. */
function next_student_no(): string
{
    $y = date('Y');
    $max = (int)q_val("SELECT MAX(CAST(substr(student_no, 6) AS INTEGER)) FROM students WHERE student_no GLOB ?", ["$y-[0-9]*"]);
    return sprintf('%s-%05d', $y, $max + 1);
}

/**
 * Inserts a student with an automatically assigned student number.
 * $d holds the other columns (first_name, last_name, email, ...). Returns [id, student_no].
 */
function insert_student(array $d): array
{
    for ($try = 0; $try < 5; $try++) {
        $no = next_student_no();
        $cols = array_merge(['student_no' => $no], $d);
        try {
            q('INSERT INTO students (' . implode(', ', array_keys($cols)) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')', array_values($cols));
            return [(int)db()->lastInsertId(), $no];
        } catch (PDOException $ex) {
            // Someone took this number at the same moment, so try the next one
            if (stripos($ex->getMessage(), 'UNIQUE constraint failed: students.student_no') === false) throw $ex;
        }
    }
    throw new RuntimeException('Could not assign a student number. Try again.');
}

// ---------- Data helpers ----------
function current_term(): ?array
{
    $t = q_one("SELECT * FROM terms WHERE is_current = 1 LIMIT 1");
    if ($t && !empty($t['end_date']) && date('Y-m-d') > $t['end_date']) {
        $next = q_one(
            "SELECT * FROM terms WHERE id <> ? AND closed_at IS NULL AND end_date >= ? ORDER BY start_date ASC LIMIT 1",
            [$t['id'], date('Y-m-d')]
        );
        if ($next) {
            tx_begin();
            q("UPDATE terms SET is_current = 0, enrollment_open = 0 WHERE id = ?", [$t['id']]);
            q("UPDATE terms SET is_current = 1 WHERE id = ?", [$next['id']]);
            tx_commit();
            return q_one("SELECT * FROM terms WHERE id = ?", [$next['id']]);
        }
    }
    return $t;
}
function section_meetings(array $sectionIds): array
{
    if (!$sectionIds) return [];
    $in = implode(',', array_fill(0, count($sectionIds), '?'));
    $out = [];
    foreach (q_all("SELECT * FROM section_meetings WHERE section_id IN ($in) ORDER BY day, start_time", array_values($sectionIds)) as $m) {
        $out[$m['section_id']][] = $m;
    }
    return $out;
}

require __DIR__ . '/../1-accounts/auth.php';
require __DIR__ . '/ui.php';
require __DIR__ . '/migrate.php';

// ---------- First run ----------
// Installs the tables and the built-in super admin automatically.
function ensure_installed(): void
{
    global $CONFIG;
    $hasUsers = (int)q_val("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'users'");
    if (!$hasUsers) {
        $sql = file_get_contents(APP_ROOT . '/database/schema.sql');
        foreach (array_filter(array_map('trim', preg_split('/;\s*$/m', $sql))) as $stmt) {
            if (preg_match('/^\s*(--.*\s*)*$/', $stmt)) continue;
            db()->exec($stmt);
        }
    }
    if (!(int)q_val("SELECT COUNT(*) FROM users WHERE role = 'super_admin'")) {
        $sa = $CONFIG['super_admin'];
        q("INSERT INTO users (name, email, password_hash, role, must_change_password) VALUES (?, ?, ?, 'super_admin', 1)",
          [$sa['name'], strtolower($sa['email']), password_hash($sa['password'], PASSWORD_DEFAULT)]);
    }
}

try {
    ensure_installed();
    run_migrations();
} catch (PDOException $ex) {
    http_response_code(503);
    exit('<!doctype html><meta charset="utf-8"><title>Database unavailable</title><body style="font-family:sans-serif;padding:40px;max-width:640px">'
        . '<h1>Can\'t open the database</h1><p>Make sure the <code>database</code> folder exists and isn\'t read-only, and that PHP has the <code>pdo_sqlite</code> extension. Then refresh.</p>'
        . '<p style="color:#888">' . e($ex->getMessage()) . '</p>');
}

// Before using the system: set your own password, accept the privacy notice, and (staff) turn on two-factor login
if (!empty($_SESSION['uid']) && PHP_SAPI !== 'cli' && !in_array(current_path(), ['account.php', 'logout.php', 'privacy.php', 'twofactor.php', 'verify.php'], true)) {
    $u = current_user();
    if ($u) {
        $row = q_one("SELECT must_change_password, privacy_accepted_at, totp_enabled FROM users WHERE id = ?", [$u['id']]);
        if ((int)$row['must_change_password']) redirect('1-accounts/account.php');
        if (!$row['privacy_accepted_at']) redirect('1-accounts/privacy.php');
        if ($u['role'] !== 'student' && $CONFIG['security']['require_staff_2fa'] && !(int)$row['totp_enabled']) redirect('1-accounts/twofactor.php');
    }
}
