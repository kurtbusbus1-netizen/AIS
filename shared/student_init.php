<?php
// Common setup for pages under public/student/.
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/academics.php';

$user = require_role('student');
$student = current_student();
if (!$student) render_error(403, 'Your account is not linked to a student record. Contact the registrar.');
$term = current_term();
