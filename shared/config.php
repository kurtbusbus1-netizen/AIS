<?php
// App settings.
// shortcut: dev-only master 2FA code, REMOVE before deploying
const DEV_2FA_CODE = '123456';
// Optional production base URL and extra allowed Host headers (e.g. 'https://sis.school.edu' / ['sis.school.edu']).
const APP_URL   = '';
const APP_HOSTS = [];

$smtpLocal = is_file(__DIR__ . '/smtp.local.php') ? (array)(require __DIR__ . '/smtp.local.php') : [];

return [
    // SQLite database file. It's created automatically the first time the app runs.
    // No MySQL or XAMPP needed. Keep it inside database/, which the web server never serves.
    'db' => [
        'path' => getenv('SIS_DB_PATH') ?: __DIR__ . '/../database/sis.sqlite',
    ],
    'app' => [
        'name'     => 'Student Information System',
        'school'   => 'College of Computer Studies',
        'timezone' => 'Asia/Manila',
    ],
    // Security settings for a real deployment.
    'security' => [
        // Redirect every request to https:// (turn on once the server has an SSL certificate).
        'force_https'       => (bool)getenv('SIS_FORCE_HTTPS'),
        // Staff (registrar, chair, instructor, cashier, admins) must use an authenticator app code at login.
        'require_staff_2fa' => getenv('SIS_STAFF_2FA') !== '0',
        // Log out after this many minutes without activity.
        'idle_minutes'      => 30,
    ],
    // Email. Reads shared/smtp.local.php if present, else SIS_APPS_SCRIPT_* / SIS_SMTP_* env vars.
    // Leave empty to save messages to the Mail outbox; .demo and .local always go to the outbox.
    'mail' => [
        'apps_script_url' => ($smtpLocal['apps_script_url'] ?? '') !== '' ? (string)$smtpLocal['apps_script_url'] : (string)(getenv('SIS_APPS_SCRIPT_URL') ?: ''),
        'apps_script_key' => ($smtpLocal['apps_script_key'] ?? '') !== '' ? (string)$smtpLocal['apps_script_key'] : (string)(getenv('SIS_APPS_SCRIPT_KEY') ?: ''),
        'smtp_host'       => (string)($smtpLocal['host'] ?? $smtpLocal['smtp_host'] ?? (getenv('SIS_SMTP_HOST') ?: '')),
        'smtp_port'       => (int)($smtpLocal['port'] ?? $smtpLocal['smtp_port'] ?? (getenv('SIS_SMTP_PORT') ?: 587)),
        'smtp_user'       => (string)($smtpLocal['user'] ?? $smtpLocal['smtp_user'] ?? (getenv('SIS_SMTP_USER') ?: '')),
        'smtp_pass'       => (string)($smtpLocal['pass'] ?? $smtpLocal['smtp_pass'] ?? (getenv('SIS_SMTP_PASS') ?: '')),
        'from'            => (string)($smtpLocal['from'] ?? (getenv('SIS_MAIL_FROM') ?: '')),
        'from_name'       => (string)($smtpLocal['from_name'] ?? (getenv('SIS_MAIL_NAME') ?: '')),
    ],
    // Show PHP error details on screen. Keep false on a live server; errors still go to database/logs/.
    'debug' => (bool)getenv('SIS_DEBUG'),
    'currency' => '₱',
    // Built-in super admin, created automatically the first time the site runs.
    // The password must be changed at the first login.
    'super_admin' => [
        'name'     => 'Super Admin',
        'email'    => 'superadmin@sis.local',
        'password' => 'ChangeMe123',
    ],
];
