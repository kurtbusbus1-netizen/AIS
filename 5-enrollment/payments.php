<?php
// Cashier: look up a student's assessment, post payments with official receipt (OR) numbers, and clear Accounting holds.
$ALLOWED = ['cashier', 'admin', 'super_admin'];
require __DIR__ . '/../shared/admin_init.php';
if (!$term) { page_header('Payments', 'admin'); page_hero('Payments', '', 'There is no active term.'); page_footer(); exit; }

$q = input('q');
$st = $q !== '' ? q_one("SELECT s.*, p.code AS program_code FROM students s LEFT JOIN programs p ON p.id = s.program_id WHERE s.student_no = ? OR lower(s.email) = lower(?)", [$q, $q]) : null;
$matches = (!$st && $q !== '') ? q_all("SELECT s.id, s.student_no, s.first_name, s.last_name FROM students s WHERE s.last_name LIKE ? OR s.first_name LIKE ? ORDER BY s.last_name LIMIT 20", ["%$q%", "%$q%"]) : [];

if (is_post() && input('action') === 'pay') {
    $sid = (int)input('student_id');
    $amt = (float)input('amount'); $or = strtoupper(input('or_no'));
    $back = '5-enrollment/payments.php?q=' . urlencode(input('q'));
    if (term_closed($term)) { flash('error', 'This term is closed. Payments cannot be posted to a closed term.'); redirect($back); }
    if ($amt <= 0 || $amt > 1000000) { flash('error', 'Enter a positive payment amount.'); redirect($back); }
    if (!preg_match('/^[A-Z0-9\-]{3,30}$/', $or)) { flash('error', 'Enter the official receipt number.'); redirect($back); }
    $curFees = fee_assessment($sid, $term);
    if ($curFees['balance'] <= 0) { flash('error', 'This student has no remaining balance for the current term.'); redirect($back); }
    if ($amt > round($curFees['balance'], 2) + 0.001) { flash('error', 'Payment cannot exceed the remaining balance of ' . money($curFees['balance']) . '.'); redirect($back); }
    if (q_val("SELECT id FROM payments WHERE or_no = ?", [$or])) { flash('error', "OR $or was already used."); redirect($back); }
    try {
        q("INSERT INTO payments (student_id, term_id, amount, or_no, method, note, received_by) VALUES (?, ?, ?, ?, ?, ?, ?)",
          [$sid, $term['id'], $amt, $or, in_array(input('method'), ['Cash', 'Check', 'Bank transfer', 'GCash', 'Scholarship'], true) ? input('method') : 'Cash', input('note') ?: null, $user['id']]);
    } catch (PDOException $ex) {
        if (stripos($ex->getMessage(), 'UNIQUE constraint failed') !== false) { flash('error', "OR $or was already used."); redirect($back); }
        throw $ex;
    }
    audit('payment_posted', 'student', $sid, ['amount' => $amt, 'or' => $or]);
    $fees = fee_assessment($sid, $term);
    $cleared = 0;
    if ($fees['balance'] <= 0) {   // fully paid: lift Accounting holds automatically
        $cleared = q("UPDATE holds SET cleared_at = ?, cleared_by = ?, clear_note = 'Paid in full' WHERE student_id = ? AND office = 'Accounting' AND cleared_at IS NULL", [now_sql(), $user['id'], $sid])->rowCount();
    }
    notify_student($sid, "Payment received: OR $or", 'We received ' . money($amt) . ' (OR ' . $or . ') for ' . term_label($term) . '. Remaining balance: ' . money($fees['balance']) . '.' . ($cleared ? "\nYour Accounting hold was cleared." : '') . "\n\nView your assessment and receipt here:\n" . abs_url('5-enrollment/cor.php?term=' . (int)$term['id']));
    flash('ok', 'Payment of ' . money($amt) . " posted (OR $or)." . ($cleared ? ' Accounting hold cleared.' : '') . ' Balance: ' . money($fees['balance']) . '.');
    redirect($back);
}

$fees = $st ? fee_assessment((int)$st['id'], $term) : null;
$history = $st ? q_all("SELECT p.*, t.school_year, t.semester, u.name AS by_name FROM payments p JOIN terms t ON t.id = p.term_id LEFT JOIN users u ON u.id = p.received_by WHERE p.student_id = ? ORDER BY p.received_at DESC", [$st['id']]) : [];
$holds = $st ? active_holds((int)$st['id']) : [];
$today = q_one("SELECT COUNT(*) n, COALESCE(SUM(amount),0) total FROM payments WHERE date(received_at) = date('now','localtime')" . ($user['role'] === 'cashier' ? ' AND received_by = ' . (int)$user['id'] : ''));
$recent = q_all("SELECT p.*, s.student_no, s.first_name, s.last_name FROM payments p JOIN students s ON s.id = p.student_id WHERE date(p.received_at) = date('now','localtime') ORDER BY p.id DESC LIMIT 15");

if (input('export') === 'csv') send_csv('payments-' . date('Ymd') . '.csv', ['Time', 'OR no.', 'Student no.', 'Name', 'Amount', 'Method'],
    array_map(fn($p) => [$p['received_at'], $p['or_no'], $p['student_no'], "{$p['last_name']}, {$p['first_name']}", $p['amount'], $p['method']], q_all("SELECT p.*, s.student_no, s.first_name, s.last_name FROM payments p JOIN students s ON s.id = p.student_id WHERE date(p.received_at) = date('now','localtime') ORDER BY p.id")));

page_header('Payments', 'admin');
page_hero('Cashier', 'payments', term_label($term) . ' · today: ' . (int)$today['n'] . ' payments, ' . money($today['total']) . ' · fees ' . money($term['tuition_per_unit']) . '/unit + ' . money($term['misc_fee']) . ' miscellaneous');
?>
<div class="wrap page">
  <section class="panel overlap" style="margin-top:-56px">
    <form class="panel-body inline-form" method="get">
      <div class="field" style="flex:1"><label for="pq">Student number, email, or last name</label><input id="pq" name="q" value="<?= e($q) ?>" autofocus></div>
      <button class="btn btn-red"><?= icon('search') ?> Find</button>
    </form>
    <?php if ($matches): ?><div class="table-wrap"><table class="data"><tbody><?php foreach ($matches as $m): ?><tr><td><a href="?q=<?= urlencode($m['student_no']) ?>"><b style="color:var(--ink)"><?= e("{$m['last_name']}, {$m['first_name']}") ?></b></a></td><td><code><?= e($m['student_no']) ?></code></td></tr><?php endforeach; ?></tbody></table></div>
    <?php elseif ($q !== '' && !$st): ?><div class="panel-body" style="padding-top:0"><p class="muted" style="margin:0">No student matches.</p></div><?php endif; ?>
  </section>

  <?php if ($st): ?>
  <div class="two-col" style="margin-top:24px">
    <section class="panel">
      <div class="panel-head"><h2><?= e("{$st['first_name']} {$st['last_name']}") ?></h2><span class="muted"><?= e($st['student_no']) ?> · <?= e($st['program_code'] ?: '—') ?></span></div>
      <div class="panel-body">
        <dl class="kv">
          <dt>Units</dt><dd><?= units_fmt($fees['units']) ?></dd>
          <dt>Assessment</dt><dd><?= e(money($fees['total'])) ?></dd>
          <dt>Paid this term</dt><dd><?= e(money($fees['paid'])) ?></dd>
          <dt>Balance</dt><dd><b style="color:var(--ink);font-size:20px"><?= e(money($fees['balance'])) ?></b></dd>
        </dl>
        <?php foreach ($holds as $h): ?><div class="notice <?= $h['office'] === 'Accounting' ? 'bad' : 'info' ?>" style="margin-top:12px"><b><?= e($h['office']) ?> hold:</b> <?= e($h['reason']) ?><?= $h['amount'] ? ' · ' . e(money($h['amount'])) : '' ?></div><?php endforeach; ?>
        <a class="btn btn-ghost btn-sm" style="margin-top:14px" href="<?= url('5-enrollment/cor.php?student=' . $st['id']) ?>"><?= icon('print') ?> Assessment / COR</a>
      </div>
    </section>
    <section class="panel">
      <div class="panel-head"><h2>Post a payment</h2></div>
      <form method="post" class="panel-body" data-confirm="Post this payment? Receipts can't be edited afterward."><?= csrf_field() ?><input type="hidden" name="action" value="pay"><input type="hidden" name="student_id" value="<?= $st['id'] ?>"><input type="hidden" name="q" value="<?= e($q) ?>">
        <div class="form-grid">
          <div class="field"><label for="amount">Amount (<?= e($CONFIG['currency']) ?>)</label><input id="amount" name="amount" inputmode="decimal" value="<?= $fees['balance'] > 0 ? e(number_format($fees['balance'], 2, '.', '')) : '' ?>" required></div>
          <div class="field"><label for="or_no">OR number</label><input id="or_no" name="or_no" required autocomplete="off"></div>
          <div class="field"><label for="method">Method</label><select id="method" name="method"><?= select_options(array_combine($m = ['Cash', 'Check', 'Bank transfer', 'GCash', 'Scholarship'], $m), 'Cash') ?></select></div>
          <div class="field"><label for="pnote">Note</label><input id="pnote" name="note"></div>
        </div>
        <div class="form-actions"><button class="btn btn-red"><?= icon('check') ?> Post payment</button></div>
        <p class="muted" style="margin:8px 0 0;font-size:13px">Paying the full balance clears Accounting holds automatically. The student gets an email receipt.</p>
      </form>
    </section>
  </div>
  <?php if ($history): ?>
  <section class="panel" style="margin-top:24px"><div class="panel-head"><h2>Payment history</h2></div>
    <div class="table-wrap"><table class="data"><thead><tr><th>Date</th><th>OR no.</th><th>Term</th><th>Method</th><th class="num">Amount</th><th>Received by</th></tr></thead><tbody>
    <?php foreach ($history as $p): ?><tr><td><?= e(date('M j, Y g:ia', strtotime($p['received_at']))) ?></td><td><code><?= e($p['or_no']) ?></code></td><td><?= e("{$p['semester']} {$p['school_year']}") ?></td><td><?= e($p['method']) ?></td><td class="num"><?= e(money($p['amount'])) ?></td><td><?= e($p['by_name'] ?? '') ?></td></tr><?php endforeach; ?>
    </tbody></table></div></section>
  <?php endif; endif; ?>

  <section class="panel" style="margin-top:24px">
    <div class="panel-head"><h2>Today's payments</h2><a class="btn btn-ghost btn-sm" href="?export=csv"><?= icon('download') ?> CSV</a></div>
    <div class="table-wrap"><table class="data"><thead><tr><th>Time</th><th>OR no.</th><th>Student</th><th class="num">Amount</th></tr></thead><tbody>
    <?php if (!$recent): ?><tr class="empty-row"><td colspan="4">No payments yet today.</td></tr><?php endif; ?>
    <?php foreach ($recent as $p): ?><tr><td><?= e(date('g:ia', strtotime($p['received_at']))) ?></td><td><code><?= e($p['or_no']) ?></code></td><td><?= e("{$p['last_name']}, {$p['first_name']}") ?> <small class="muted"><?= e($p['student_no']) ?></small></td><td class="num"><?= e(money($p['amount'])) ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
  </section>
</div>
<?php page_footer();
