<?php
// Sends one uploaded document, only to its owner or the registrar. Files live outside the web root's reach (database/uploads).
require __DIR__ . '/../shared/bootstrap.php';
require __DIR__ . '/../shared/portal.php';
$user = require_login();
$d = q_one("SELECT d.*, s.user_id FROM student_documents d JOIN students s ON s.id = d.student_id WHERE d.id = ?", [(int)input('id')]);
$staff = in_array($user['role'], ['admin', 'super_admin'], true);
if (!$d || (!$staff && (int)$d['user_id'] !== (int)$user['id'])) render_error(404, 'Document not found.');
$path = upload_dir() . '/' . basename($d['stored_name']);
if (!is_file($path)) render_error(404, 'The file is missing from the server.');
if ($staff) audit('document_viewed', 'student', (int)$d['student_id'], ['type' => $d['doc_type']]);
header('Content-Type: ' . $d['mime']);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="' . str_replace('"', '', $d['filename']) . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($path);
