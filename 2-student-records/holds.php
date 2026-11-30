<?php
// Holds: registrar and cashier place and clear holds that stop a student from enrolling.
$ALLOWED = ['admin', 'super_admin', 'cashier'];
require __DIR__ . '/../shared/admin_init.php';
$isCashier = $user['role'] === 'cashier';
$offices = $isCashier ? ['Accounting' => 'Accounting'] : HOLD_OFFICES;

if (is_post()) {
    if (input('action') === 'place') {
        $st = q_one("SELECT id FROM students WHERE student_no = ?", [input('student_no')]);
        if (!$st) flash('error', 'No student has that number.');
        elseif (mb_strlen(input('reason')) < 3) flash('error', 'Write the reason for the hold.');
        else {
            place_hold((int)$st['id'], $offices[input('office')] ?? array_key_first($offices), input('reason'), is_numeric(input('amount')) ? (float)input('amount') : null, (int)$user['id']);
            flash('ok', 'Hold placed.');
        }
    }
    if (input('action') === 'clear') {
        $h = q_one("SELECT * FROM holds WHERE id = ? AND cleared_at IS NULL", [(int)input('id')]);
        if ($h && (!$isCashier || $h['office'] === 'Accounting')) {
            q("UPDATE holds SET cleared_at = ?, cleared_by = ?, clear_note = ? WHERE id = ?", [now_sql(), $user['id'], input('note') ?: null, $h['id']]);
            audit('hold_cleared', 'student', (int)$h['student_id'], ['office' => $h['office']]);
            notify_student((int)$h['student_id'], "Your {$h['office']} hold was cleared", "The hold \"{$h['reason']}\" was cleared. You can enroll now if you have no other holds.\n\nGo to Enrollment here:\n" . abs_url('5-enrollment/enroll.php'));
            flash('ok', 'Hold cleared.');
        }
    }
    redirect('2-student-records/holds.php');
}

$office = input('office');
$rows = q_all("SELECT h.*, s.student_no, s.first_name, s.last_name, p.code AS program_code, u.name AS by_name
               FROM holds h JOIN students s ON s.id = h.student_id LEFT JOIN programs p ON p.id = s.program_id LEFT JOIN users u ON u.id = h.created_by
               WHERE h.cleared_at IS NULL AND (? = '' OR h.office = ?) ORDER BY h.created_at DESC LIMIT 500", [$office, $office]);
$byOffice = q_all("SELECT office, COUNT(*) n FROM holds WHERE cleared_at IS NULL GROUP BY office ORDER BY n DESC");

page_header('Holds', 'admin');
page_hero('Student', 'holds', count($rows) . ' active hold' . (count($rows) === 1 ? '' : 's') . '. A student with any hold cannot enroll until every hold is cleared.');
?>
<div class="wrap page">
  <div class="two-col overlap">
    <section class="panel">
      <div class="panel-head"><h2>Active holds</h2>
        <form class="panel-tools" method="get"><label class="sr-only" for="of">Office</label><select id="of" name="office" onchange="this.form.submit()"><?= select_options(['' => 'All offices'] + HOLD_OFFICES, $office) ?></select></form></div>
      <div class="table-wrap"><table class="data">
        <thead><tr><th>Student</th><th>Office</th><th>Reason</th><th></th></tr></thead>
        <tbody>
        <?php if (!$rows): ?><tr class="empty-row"><td colspan="4">No active holds.</td></tr>
        <?php else: foreach ($rows as $h): ?>
          <tr>
            <td><?php if (!$isCashier): ?><a href="<?= url('2-student-records/student.php?id=' . $h['student_id']) ?>"><?php endif; ?><b style="color:var(--ink)"><?= e("{$h['last_name']}, {$h['first_name']}") ?></b><?= $isCashier ? '' : '</a>' ?><br><small class="muted"><?= e($h['student_no']) ?> · <?= e($h['program_code'] ?: '—') ?></small></td>
            <td><span class="chip gray"><?= e($h['office']) ?></span></td>
            <td><?= e($h['reason']) ?><?= $h['amount'] ? ' <b>' . e(money($h['amount'])) . '</b>' : '' ?><br><small class="muted"><?= e(date('M j, Y', strtotime($h['created_at']))) ?> · <?= e($h['by_name'] ?? '') ?></small></td>
            <td class="num"><?php if (!$isCashier || $h['office'] === 'Accounting'): ?>
              <form method="post" class="inline" data-confirm="Clear this hold?"><?= csrf_field() ?><input type="hidden" name="action" value="clear"><input type="hidden" name="id" value="<?= $h['id'] ?>"><button class="btn btn-ghost btn-sm"><?= icon('check') ?> Clear</button></form><?php endif; ?></td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table></div>
    </section>
    <div>
      <section class="panel">
        <div class="panel-head"><h2>Place a hold</h2></div>
        <form method="post" class="panel-body"><?= csrf_field() ?><input type="hidden" name="action" value="place">
          <div class="field"><label for="student_no">Student number</label><input id="student_no" name="student_no" required placeholder="2026-00001"></div>
          <div class="field" style="margin-top:12px"><label for="office">Office</label><select id="office" name="office"><?= select_options($offices, array_key_first($offices)) ?></select></div>
          <div class="field" style="margin-top:12px"><label for="amount">Amount (optional)</label><input id="amount" name="amount" inputmode="decimal"></div>
          <div class="field" style="margin-top:12px"><label for="reason">Reason</label><input id="reason" name="reason" required></div>
          <div class="form-actions"><button class="btn btn-red"><?= icon('pause') ?> Place hold</button></div>
          <p class="muted" style="margin:8px 0 0;font-size:13px">The student gets an email and sees the hold on their portal.</p>
        </form>
      </section>
      <?php if ($byOffice): ?>
      <section class="panel" style="margin-top:24px"><div class="panel-head"><h2>By office</h2></div>
        <div class="panel-body"><dl class="kv"><?php foreach ($byOffice as $b): ?><dt><?= e($b['office']) ?></dt><dd><?= (int)$b['n'] ?></dd><?php endforeach; ?></dl></div></section>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php page_footer();
