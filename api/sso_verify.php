<?php
declare(strict_types=1);

require __DIR__ . '/../shared/bootstrap.php';
require __DIR__ . '/../shared/modules_api.php';

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$raw  = file_get_contents('php://input');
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

$token  = (string)($data['token'] ?? '');
$module = trim((string)($data['module'] ?? ''));
if ($token === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Missing token']);
    exit;
}

$check = sso_verify_token($token, $module);
if (!$check['ok']) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => $check['error']]);
    exit;
}

$payload = $check['payload'];
$row = q_one(
    "SELECT u.id, u.name, u.email, u.role, u.is_active, s.student_no, p.code AS program_code
     FROM users u
     LEFT JOIN students s ON s.user_id = u.id
     LEFT JOIN programs p ON p.id = COALESCE(s.program_id, u.program_id)
     WHERE u.id = ?",
    [(int)$payload['uid']]
);

if (!$row || !(int)$row['is_active']) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'User account inactive or missing']);
    exit;
}

echo json_encode([
    'ok'   => true,
    'user' => [
        'uid'          => (int)$row['id'],
        'name'         => (string)$row['name'],
        'email'        => (string)$row['email'],
        'role'         => (string)$row['role'],
        'student_no'   => (string)($row['student_no'] ?? ''),
        'program_code' => (string)($row['program_code'] ?? ''),
    ],
    'sis_url' => sis_current_public_url(),
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
