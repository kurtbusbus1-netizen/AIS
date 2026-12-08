<?php
// Printable personal attendance cards (QR + name + student number), sized like an ID card, 10 per A4 page.
// Students don't need an account: the card is tied to the student record. One card works in all their classes.
//   ?section=ID            cards for everyone enrolled in a class
//   ?student=ID&section=ID one student's card, with "Make a new card" for a lost one
$ALLOWED = ['admin', 'super_admin', 'chair', 'instructor'];
require __DIR__ . '/../shared/admin_init.php';
require __DIR__ . '/../shared/attendance.php';

$sec = q_one("SELECT s.*, c.code AS course_code, c.title AS course_title, c.program_id AS course_program_id
              FROM sections s JOIN courses c ON c.id = s.course_id WHERE s.id = ?", [(int)input('section')]);
if (!$sec || !can_handle_section($user, $sec)) render_error(404, 'Class not found');
$studentId = (int)input('student');
$cols = "st.*, p.code AS program_code";

if ($studentId) {
    $students = q_all("SELECT $cols FROM students st LEFT JOIN programs p ON p.id = st.program_id
                       JOIN enrollments en ON en.student_id = st.id AND en.section_id = ? WHERE st.id = ?", [$sec['id'], $studentId]);
    if (!$students) render_error(404, 'Student not found in this class');
    if (is_post() && input('action') === 'reissue') {
        att_card_reissue($studentId);
        flash('ok', 'A new card was made. The old card no longer works.');
        redirect('7-attendance/cards.php?student=' . $studentId . '&section=' . $sec['id']);
    }
} else {
    $students = q_all("SELECT $cols FROM students st LEFT JOIN programs p ON p.id = st.program_id
                       JOIN enrollments en ON en.student_id = st.id AND en.section_id = ? AND en.status = 'enrolled'
                       ORDER BY st.last_name, st.first_name", [$sec['id']]);
}
$flashes = take_flashes();
$title = $studentId ? 'Attendance card: ' . $students[0]['first_name'] . ' ' . $students[0]['last_name'] : "Attendance cards: {$sec['course_code']} {$sec['code']}";
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?></title>
<style>
  @page { size: A4; margin: 10mm; }
  * { box-sizing: border-box; }
  body { margin: 0; font-family: system-ui, "Segoe UI", sans-serif; color: #111; background: #f3eff0; }
  .toolbar { position: sticky; top: 0; background: #fff; border-bottom: 1px solid #e3dade; padding: 12px 20px; display: flex; gap: 12px; align-items: center; flex-wrap: wrap; z-index: 2; }
  .toolbar h1 { font-size: 16px; margin: 0 auto 0 0; }
  .toolbar a, .toolbar button { font: inherit; font-weight: 700; font-size: 14px; padding: 9px 16px; border-radius: 10px; border: 1px solid #d9cdd2; background: #fff; color: #750113; cursor: pointer; text-decoration: none; }
  .toolbar button.primary { background: #750113; color: #fff; border-color: #750113; }
  .note { max-width: 820px; margin: 14px auto 0; padding: 0 20px; color: #555; font-size: 14px; }
  .flash { max-width: 820px; margin: 14px auto 0; padding: 10px 14px; border-radius: 10px; background: #e5f4ea; color: #1d5b33; font-weight: 600; }
  .sheet { display: grid; grid-template-columns: repeat(2, 85.6mm); gap: 5mm; justify-content: center; padding: 8mm 0 16mm; }
  .card { width: 85.6mm; height: 54mm; background: #fff; border: 0.3mm dashed #9a8f93; border-radius: 3mm; display: flex; gap: 3mm; padding: 3.5mm; break-inside: avoid; }
  .qr { width: 47mm; height: 47mm; flex: none; }
  .qr svg { width: 100%; height: 100%; display: block; }
  .info { display: flex; flex-direction: column; justify-content: center; min-width: 0; font-size: 8.5pt; line-height: 1.3; }
  .info small { color: #750113; font-weight: 700; font-size: 7pt; }
  .info .kind { font-size: 7pt; letter-spacing: .08em; color: #777; margin: 1mm 0 2mm; }
  .info .name { font-size: 11.5pt; line-height: 1.15; margin-bottom: 1mm; overflow-wrap: anywhere; }
  .info em { font-style: normal; color: #777; font-size: 6.5pt; margin-top: 2mm; }
  .empty { text-align: center; padding: 60px 20px; color: #666; }
  @media print { body { background: #fff; } .toolbar, .note, .flash { display: none; } .sheet { padding: 0; } }
</style>
</head>
<body>
<div class="toolbar">
  <h1><?= e($title) ?> <span style="font-weight:500;color:#777">· <?= count($students) ?> card<?= count($students) === 1 ? '' : 's' ?></span></h1>
  <a href="<?= url('7-attendance/attendance.php?section=' . $sec['id']) ?>">Back to class</a>
  <?php if ($studentId): ?>
  <form method="post" style="margin:0" onsubmit="return confirm('Make a new card? The old card will stop working.')"><?= csrf_field() ?>
    <input type="hidden" name="action" value="reissue"><input type="hidden" name="student" value="<?= $studentId ?>"><input type="hidden" name="section" value="<?= (int)$sec['id'] ?>">
    <button type="submit">Make a new card (lost card)</button></form>
  <?php endif; ?>
  <?php if ($openId = q_val("SELECT id FROM attendance_sessions WHERE section_id = ? AND closed_at IS NULL", [$sec['id']])): ?>
  <a href="<?= url('7-attendance/scan.php?session=' . $openId) ?>">Open the scanner</a>
  <?php else: ?>
  <form method="post" action="<?= url('7-attendance/attendance.php') ?>" style="margin:0"><?= csrf_field() ?>
    <input type="hidden" name="action" value="start"><input type="hidden" name="section" value="<?= (int)$sec['id'] ?>"><input type="hidden" name="mode" value="cards">
    <button type="submit">Start attendance and scan</button></form>
  <?php endif; ?>
  <button class="primary" type="button" onclick="window.print()">Print</button>
</div>
<?php foreach ($flashes as [, $msg]): ?><div class="flash"><?= e($msg) ?></div><?php endforeach; ?>
<p class="note"><b>How to scan:</b> press <b>Start attendance and scan</b>, then hold the card up to the laptop webcam, or scan it with a USB QR scanner. A phone's QR app only shows the code's text. It does not record attendance.</p>
<p class="note">Print on card stock or plain paper and cut along the dashed lines. One card works in all of a student's classes. Students with a portal account can also show the same code from <b>My attendance</b> on their phone. If a card is lost, open that student's card from the class page and make a new one.</p>
<?php if (!$students): ?><p class="empty">No students are enrolled in this class yet.</p>
<?php else: ?><div class="sheet"><?php foreach ($students as $st) echo att_card_html($st); ?></div><?php endif; ?>
</body>
</html>
