<?php
// Live data for the attendance screen: the current QR and code, the counts, and the student list.
// Polled every few seconds by 7-attendance/attendance.php while a session is open.
$ALLOWED = ['admin', 'super_admin', 'chair', 'instructor'];
require __DIR__ . '/../shared/admin_init.php';
require __DIR__ . '/../shared/attendance.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$sess = att_session((int)input('session'));
if (!$sess || !can_handle_section($user, $sess)) { http_response_code(404); echo json_encode(['error' => 'not found']); exit; }

$roster = att_roster($sess);
$out = ['open' => !$sess['closed_at'], 'counts' => att_counts($roster), 'roster_html' => att_roster_rows($sess, $roster, true)];
if ($out['open']) {
    $out['svg'] = QrCode::svg(att_checkin_url($sess), 'Attendance QR code');
    $out['code'] = att_code($sess, att_window());
    $out['seconds_left'] = att_seconds_left();
}
echo json_encode($out);
