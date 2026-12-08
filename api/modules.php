<?php
declare(strict_types=1);

require __DIR__ . '/../shared/bootstrap.php';
require __DIR__ . '/../shared/modules_api.php';

header('Content-Type: application/json; charset=utf-8');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $check = ($_GET['check'] ?? '1') !== '0';
    echo json_encode([
        'ok'      => true,
        'sis_url' => sis_current_public_url(),
        'modules' => sis_get_modules_status($check),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($method !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$raw = file_get_contents('php://input');
$data = is_string($raw) ? json_decode($raw, true) : null;
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON']);
    exit;
}

$sentKey = (string)($_SERVER['HTTP_X_SIS_KEY'] ?? ($data['key'] ?? ''));
if ($sentKey === '' || !hash_equals(sso_shared_key(), $sentKey)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Invalid API key']);
    exit;
}

$defs = sis_module_definitions();
$slug = trim((string)($data['slug'] ?? ''));
$url  = rtrim(trim((string)($data['url'] ?? '')), '/');
$localUrl = rtrim(trim((string)($data['local_url'] ?? '')), '/');

if (!isset($defs[$slug])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Unknown module slug']);
    exit;
}
if ($url === '' || !preg_match('#^https?://[a-z0-9.\-:]+(/.*)?$#i', $url)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid module URL']);
    exit;
}
if ($localUrl !== '' && !preg_match('#^https?://[a-z0-9.\-:]+(/.*)?$#i', $localUrl)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid local URL']);
    exit;
}

$reg = sis_registry_read();
$reg[$slug] = [
    'slug'        => $slug,
    'title'       => trim((string)($data['title'] ?? '')) ?: $defs[$slug]['title'],
    'description' => trim((string)($data['description'] ?? '')) ?: $defs[$slug]['description'],
    'url'         => $url,
    'local_url'   => $localUrl !== '' ? $localUrl : ($defs[$slug]['default_local'] ?? ''),
    'updated_at'  => date('c'),
];
sis_registry_write($reg);

echo json_encode([
    'ok'      => true,
    'sis_url' => sis_current_public_url(),
    'module'  => $reg[$slug],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
