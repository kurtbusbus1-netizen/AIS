<?php
declare(strict_types=1);

/**
 * Shared module registry, health-check, and HMAC-SHA256 single-use SSO helpers for Main SIS.
 */

function sso_shared_key(): string
{
    static $key = null;
    if ($key !== null) {
        return $key;
    }
    $cfgFile = __DIR__ . '/sso.local.php';
    if (!is_file($cfgFile)) {
        throw new RuntimeException('Missing shared/sso.local.php');
    }
    $cfg = (array)(require $cfgFile);
    $val = trim((string)($cfg['shared_key'] ?? ''));
    if ($val === '') {
        throw new RuntimeException('Empty shared_key in shared/sso.local.php');
    }
    $key = $val;
    return $key;
}

function sis_b64url_encode(string $raw): string
{
    return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
}

function sis_b64url_decode(string $b64): ?string
{
    if ($b64 === '' || !preg_match('/^[A-Za-z0-9\-_]+$/', $b64)) {
        return null;
    }
    $pad = strlen($b64) % 4;
    if ($pad > 0) {
        $b64 .= str_repeat('=', 4 - $pad);
    }
    $decoded = base64_decode(strtr($b64, '-_', '+/'), true);
    return $decoded === false ? null : $decoded;
}

function sso_sign_token(array $user, string $moduleSlug = '', ?int $now = null, int $ttlSeconds = 60, ?string $keyOverride = null): string
{
    $now = $now ?? time();
    $key = $keyOverride ?? sso_shared_key();
    $payload = [
        'jti'          => bin2hex(random_bytes(16)),
        'uid'          => (int)($user['id'] ?? $user['uid'] ?? 0),
        'email'        => strtolower(trim((string)($user['email'] ?? ''))),
        'name'         => trim((string)($user['name'] ?? '')),
        'role'         => trim((string)($user['role'] ?? 'student')),
        'student_no'   => trim((string)($user['student_no'] ?? '')),
        'program_code' => trim((string)($user['program_code'] ?? '')),
        'aud'          => $moduleSlug,
        'iat'          => $now,
        'exp'          => $now + $ttlSeconds,
    ];
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $b64  = sis_b64url_encode((string)$json);
    $sig  = hash_hmac('sha256', $b64, $key);
    return $b64 . '.' . $sig;
}

function sso_token_db(?string $dbPath = null): PDO
{
    $path = $dbPath ?? (dirname(__DIR__) . '/database/sso_tokens.sqlite');
    if (!is_dir(dirname($path))) {
        mkdir(dirname($path), 0775, true);
    }
    $pdo = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->exec('CREATE TABLE IF NOT EXISTS used_tokens (jti TEXT PRIMARY KEY, expires_at INTEGER NOT NULL)');
    return $pdo;
}

/**
 * Verifies HMAC-SHA256 signature, 60s expiry, audience, and single-use jti.
 * Returns ['ok' => true, 'payload' => array] or ['ok' => false, 'error' => string].
 */
function sso_verify_token(string $token, string $expectedModule = '', ?int $now = null, ?string $keyOverride = null, ?string $tokenDbPath = null): array
{
    $now = $now ?? time();
    $token = trim($token);
    $parts = explode('.', $token, 2);
    if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
        return ['ok' => false, 'error' => 'Malformed token'];
    }
    [$b64, $sig] = $parts;
    $key = $keyOverride ?? sso_shared_key();
    $expectedSig = hash_hmac('sha256', $b64, $key);
    if (!hash_equals($expectedSig, strtolower($sig))) {
        return ['ok' => false, 'error' => 'Invalid token signature'];
    }

    $raw = sis_b64url_decode($b64);
    if ($raw === null) {
        return ['ok' => false, 'error' => 'Invalid token encoding'];
    }
    $payload = json_decode($raw, true);
    if (!is_array($payload)) {
        return ['ok' => false, 'error' => 'Invalid token payload'];
    }

    $iat = (int)($payload['iat'] ?? 0);
    $exp = (int)($payload['exp'] ?? 0);
    $jti = trim((string)($payload['jti'] ?? ''));
    $uid = (int)($payload['uid'] ?? 0);
    if ($jti === '' || $uid <= 0 || $iat <= 0 || $exp <= 0) {
        return ['ok' => false, 'error' => 'Missing required token claims'];
    }
    if ($iat > $now + 5) {
        return ['ok' => false, 'error' => 'Token not yet valid'];
    }
    if ($exp < $now) {
        return ['ok' => false, 'error' => 'Token expired'];
    }
    if ($expectedModule !== '' && !empty($payload['aud']) && $payload['aud'] !== $expectedModule) {
        return ['ok' => false, 'error' => 'Token audience mismatch'];
    }

    $db = sso_token_db($tokenDbPath);
    $db->exec('BEGIN IMMEDIATE');
    try {
        $del = $db->prepare('DELETE FROM used_tokens WHERE expires_at < ?');
        $del->execute([$now - 60]);

        $ins = $db->prepare('INSERT INTO used_tokens (jti, expires_at) VALUES (?, ?)');
        $ins->execute([$jti, $exp]);
        $db->exec('COMMIT');
    } catch (PDOException $ex) {
        if ($db->inTransaction()) {
            $db->exec('ROLLBACK');
        }
        return ['ok' => false, 'error' => 'Token already used'];
    }

    return ['ok' => true, 'payload' => $payload];
}

function sis_module_definitions(): array
{
    return [
        'projects' => [
            'slug'          => 'projects',
            'title'         => 'Project Management',
            'description'   => 'Group projects, task boards, deadlines, and file submissions.',
            'icon'          => 'mod-projects',
            'default_local' => 'http://127.0.0.1:8101',
        ],
        'syllabus' => [
            'slug'          => 'syllabus',
            'title'         => 'Course Syllabus & Resources',
            'description'   => 'Approved course syllabi, weekly units, and learning materials.',
            'icon'          => 'mod-syllabus',
            'default_local' => 'http://127.0.0.1:8102',
        ],
        'gradebook' => [
            'slug'          => 'gradebook',
            'title'         => 'Faculty Grade Book',
            'description'   => 'Class records, assessment scores, period locks, and student grades.',
            'icon'          => 'mod-gradebook',
            'default_local' => 'http://127.0.0.1:8097',
        ],
    ];
}

function sis_registry_path(): string
{
    return dirname(__DIR__) . '/database/modules.json';
}

function sis_registry_read(): array
{
    $path = sis_registry_path();
    if (!is_file($path)) {
        return [];
    }
    $raw = @file_get_contents($path);
    $data = is_string($raw) ? json_decode($raw, true) : null;
    return is_array($data) ? $data : [];
}

function sis_registry_write(array $data): void
{
    $path = sis_registry_path();
    if (!is_dir(dirname($path))) {
        mkdir(dirname($path), 0775, true);
    }
    file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
}

function sis_current_public_url(): string
{
    $pubFile = dirname(__DIR__, 2) . '/tools/PUBLIC-URL.txt';
    if (is_file($pubFile)) {
        $u = trim((string)@file_get_contents($pubFile));
        if ($u !== '' && preg_match('#^https?://#i', $u)) {
            return rtrim($u, '/');
        }
    }
    if (function_exists('abs_url')) {
        return rtrim(abs_url(''), '/');
    }
    return 'http://localhost:8086';
}

function sis_health_ok_body(?string $body, int $status): bool
{
    if ($status !== 200 || !is_string($body) || $body === '') {
        return false;
    }
    $json = json_decode($body, true);
    return is_array($json) && !empty($json['ok']);
}

/**
 * Checks health URLs in parallel (curl_multi with fallback).
 * @param array<string,string> $urlMap key => full health URL
 * @return array<string,bool>
 */
function sis_check_health_batch(array $urlMap, int $timeoutMs = 2000): array
{
    $results = [];
    foreach ($urlMap as $k => $u) {
        $results[$k] = false;
    }
    if ($urlMap === []) {
        return $results;
    }

    if (function_exists('curl_multi_init')) {
        $mh = curl_multi_init();
        $handles = [];
        foreach ($urlMap as $key => $healthUrl) {
            $ch = curl_init($healthUrl);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_TIMEOUT_MS     => $timeoutMs,
                CURLOPT_CONNECTTIMEOUT_MS => min(1200, $timeoutMs),
                CURLOPT_HTTPHEADER     => ['Accept: application/json'],
            ]);
            curl_multi_add_handle($mh, $ch);
            $handles[$key] = $ch;
        }
        $active = null;
        do {
            $mrc = curl_multi_exec($mh, $active);
            if ($active) {
                curl_multi_select($mh, 0.05);
            }
        } while ($active && $mrc === CURLM_OK);

        foreach ($handles as $key => $ch) {
            $body = curl_multi_getcontent($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $results[$key] = sis_health_ok_body(is_string($body) ? $body : null, $code);
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }
        curl_multi_close($mh);
        return $results;
    }

    $ctx = stream_context_create([
        'http' => [
            'method'        => 'GET',
            'timeout'       => max(1, (int)ceil($timeoutMs / 1000)),
            'ignore_errors' => true,
        ],
    ]);
    foreach ($urlMap as $key => $healthUrl) {
        $body = @file_get_contents($healthUrl, false, $ctx);
        $code = 0;
        if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
            $code = (int)$m[1];
        }
        $results[$key] = sis_health_ok_body(is_string($body) ? $body : null, $code);
    }
    return $results;
}

/**
 * Returns the 3 module cards merged with registered URLs and live health status.
 */
function sis_get_modules_status(bool $checkHealth = true): array
{
    $defs = sis_module_definitions();
    $reg  = sis_registry_read();
    $out  = [];

    $localProbes = [];
    foreach ($defs as $slug => $def) {
        $entry = is_array($reg[$slug] ?? null) ? $reg[$slug] : [];
        $url = trim((string)($entry['url'] ?? ''));
        $localUrl = trim((string)($entry['local_url'] ?? ''));
        if ($checkHealth) {
            if ($localUrl !== '') {
                $localProbes[$slug] = rtrim($localUrl, '/') . '/api/health.php';
            } elseif ($url !== '') {
                $localProbes[$slug] = rtrim($url, '/') . '/api/health.php';
            }
        }
    }

    $localOk = $checkHealth ? sis_check_health_batch($localProbes, 1200) : [];

    // If local is alive AND a separate public URL is registered, verify the public URL too so tunnel drops are caught.
    $publicProbes = [];
    if ($checkHealth) {
        foreach ($defs as $slug => $def) {
            $entry = is_array($reg[$slug] ?? null) ? $reg[$slug] : [];
            $url = trim((string)($entry['url'] ?? ''));
            $localUrl = trim((string)($entry['local_url'] ?? ''));
            if (!empty($localOk[$slug]) && $url !== '' && $localUrl !== '' && rtrim($url, '/') !== rtrim($localUrl, '/')) {
                $publicProbes[$slug] = rtrim($url, '/') . '/api/health.php';
            }
        }
    }
    $publicOk = $publicProbes ? sis_check_health_batch($publicProbes, 2500) : [];

    foreach ($defs as $slug => $def) {
        $entry = is_array($reg[$slug] ?? null) ? $reg[$slug] : [];
        $url = trim((string)($entry['url'] ?? ''));
        $online = false;
        if ($checkHealth && $url !== '') {
            $online = !empty($localOk[$slug]) && (!isset($publicProbes[$slug]) || !empty($publicOk[$slug]));
        } elseif (!$checkHealth && $url !== '') {
            $online = true;
        }
        $out[] = [
            'slug'        => $slug,
            'title'       => trim((string)($entry['title'] ?? '')) ?: $def['title'],
            'description' => trim((string)($entry['description'] ?? '')) ?: $def['description'],
            'icon'        => $def['icon'],
            'url'         => $url,
            'local_url'   => trim((string)($entry['local_url'] ?? '')),
            'online'      => $online,
            'updated_at'  => $entry['updated_at'] ?? null,
        ];
    }
    return $out;
}
