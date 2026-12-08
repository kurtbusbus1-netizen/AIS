<?php
declare(strict_types=1);

require __DIR__ . '/../shared/bootstrap.php';
require __DIR__ . '/../shared/modules_api.php';

$slug = trim((string)($_GET['module'] ?? ''));
$modules = sis_get_modules_status(true);
$target = null;
foreach ($modules as $m) {
    if ($m['slug'] === $slug) {
        $target = $m;
        break;
    }
}

if (!$target || !$target['online'] || $target['url'] === '') {
    flash('info', ($target['title'] ?? 'That module') . ' is currently offline.');
    redirect('index.php');
}

$baseUrl = rtrim($target['url'], '/');
$u = current_user();
if (!$u) {
    header('Location: ' . $baseUrl . '/');
    exit;
}

$student = $u['role'] === 'student'
    ? q_one("SELECT s.student_no, p.code AS program_code FROM students s LEFT JOIN programs p ON p.id = s.program_id WHERE s.user_id = ?", [$u['id']])
    : null;
$progCode = $student['program_code'] ?? null;
if (!$progCode && !empty($u['program_id'])) {
    $progCode = q_val("SELECT code FROM programs WHERE id = ?", [(int)$u['program_id']]);
}

$u['student_no'] = $student['student_no'] ?? '';
$u['program_code'] = $progCode ?? '';

$token = sso_sign_token($u, $slug);
$dest  = $baseUrl . '/sso.php?token=' . rawurlencode($token);
header('Location: ' . $dest);
exit;
