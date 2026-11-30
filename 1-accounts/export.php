<?php
// A student downloads a copy of their own data (Data Privacy Act right to data portability).
require __DIR__ . '/../shared/bootstrap.php';
$u = require_role('student');
$s = current_student();
if (!$s) render_error(403, 'Your account is not linked to a student record.');
$sid = (int)$s['id'];
$data = [
    'exported_at' => date('c'),
    'school' => school_name(),
    'account' => q_one("SELECT name, email, created_at, last_login_at, privacy_accepted_at FROM users WHERE id = ?", [$u['id']]),
    'student_record' => q_one("SELECT s.student_no, s.first_name, s.last_name, s.email, s.phone, s.birthdate, s.address, p.code AS program, s.year_level, s.status, s.created_at
                               FROM students s LEFT JOIN programs p ON p.id = s.program_id WHERE s.id = ?", [$sid]),
    'enrollments' => q_all("SELECT t.school_year, t.semester, c.code AS course, c.title, c.units, se.code AS section, en.status, en.grade, en.enrolled_at
                            FROM enrollments en JOIN sections se ON se.id = en.section_id JOIN courses c ON c.id = se.course_id JOIN terms t ON t.id = se.term_id
                            WHERE en.student_id = ? ORDER BY t.start_date, c.code", [$sid]),
    'documents' => q_all("SELECT doc_type, filename, status, uploaded_at FROM student_documents WHERE student_id = ?", [$sid]),
    'holds' => q_all("SELECT office, reason, amount, created_at, cleared_at FROM holds WHERE student_id = ?", [$sid]),
    'correction_requests' => q_all("SELECT field, new_value, status, created_at FROM profile_requests WHERE student_id = ?", [$sid]),
    'payments' => q_all("SELECT t.school_year, t.semester, p.amount, p.or_no, p.received_at FROM payments p JOIN terms t ON t.id = p.term_id WHERE p.student_id = ?", [$sid]),
    'status_history' => q_all("SELECT old_status, new_status, note, changed_at FROM status_history WHERE student_id = ?", [$sid]),
];
audit('data_export', 'student', $sid);
header('Content-Type: application/json; charset=utf-8');
header('Content-Disposition: attachment; filename="my-data-' . preg_replace('/[^A-Za-z0-9\-]/', '', $s['student_no']) . '.json"');
echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
