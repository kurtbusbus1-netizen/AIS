<?php
// Loaded at the top of every page: config, session, database, helpers, auth.
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
$CONFIG = require __DIR__ . '/config.php';
date_default_timezone_set($CONFIG['app']['timezone']);

// ---------- Session ----------
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name(getenv('SIS_SESSION') ?: 'sis_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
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
        $pdo->exec('PRAGMA busy_timeout = 5000');   // wait up to 5s for another writer
    }
    return $pdo;
}

// Transactions take the write lock up front (BEGIN IMMEDIATE), so checks like
// "is there still a seat?" and the insert that follows can't interleave with another request.
function tx_begin(): void { db()->exec('BEGIN IMMEDIATE'); $GLOBALS['__tx'] = true; }
function tx_commit(): void { db()->exec('COMMIT'); $GLOBALS['__tx'] = false; }
function tx_rollback(): void { if (!empty($GLOBALS['__tx'])) { db()->exec('ROLLBACK'); $GLOBALS['__tx'] = false; } }
function tx_active(): bool { return !empty($GLOBALS['__tx']); }

/** Current local date-time / date as stored in the database. */
function now_sql(): string { return date('Y-m-d H:i:s'); }

/** Run a query with bound params and return the statement. */
function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}
function q_all(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function q_one(string $sql, array $p = []): ?array { $r = q($sql, $p)->fetch(); return $r === false ? null : $r; }
function q_val(string $sql, array $p = []) { $v = q($sql, $p)->fetchColumn(); return $v === false ? null : $v; }

// ---------- URLs ----------
function base_url(): string
{
    static $base = null;
    if ($base === null) {
        $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
        $dir = preg_replace('#/(1-accounts|2-student-records|3-courses-grades|4-classes-scheduling|5-enrollment|6-terms-programs|shared|database)$#', '', $dir);
        $base = rtrim($dir, '/');
    }
    return $base;
}
function url(string $path = ''): string { return base_url() . '/' . ltrim($path, '/'); }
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
function current_term(): ?array { return q_one("SELECT * FROM terms WHERE is_current = 1 LIMIT 1"); }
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
} catch (PDOException $ex) {
    http_response_code(503);
    exit('<!doctype html><meta charset="utf-8"><title>Database unavailable</title><body style="font-family:sans-serif;padding:40px;max-width:640px">'
        . '<h1>Can\'t open the database</h1><p>Make sure the <code>database</code> folder exists and isn\'t read-only, and that PHP has the <code>pdo_sqlite</code> extension. Then refresh.</p>'
        . '<p style="color:#888">' . e($ex->getMessage()) . '</p>');
}

// Users with a temporary password must set a new one before using the system
if (!empty($_SESSION['uid']) && !in_array(current_path(), ['account.php', 'logout.php'], true)) {
    $u = current_user();
    if ($u && (int)q_val("SELECT must_change_password FROM users WHERE id = ?", [$u['id']])) redirect('1-accounts/account.php');
}
