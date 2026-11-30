<?php
// Registration and fees: the student's registration status, fee assessment, payments, and printable Certificate of Registration (COR).
require __DIR__ . '/../shared/bootstrap.php';
require __DIR__ . '/../shared/academics.php';
$user = require_role(['student', 'admin', 'super_admin', 'cashier']);
verify_csrf();
$isStudent = $user['role'] === 'student';
$s = $isStudent ? current_student()
    : q_one("SELECT s.*, p.code AS program_code, p.name AS program_name FROM students s LEFT JOIN programs p ON p.id = s.program_id WHERE s.id = ?", [(int)input('student')]);
if (!$s) render_error(404, 'Student not found.');
$tid = (int)input('term');
$term = $tid ? q_one("SELECT * FROM terms WHERE id = ?", [$tid]) : current_term();
if (!$term) render_error(404, 'There is no active term.');
$sid = (int)$s['id'];
$reg = registration($sid, (int)$term['id']);
$classes = student_enrollments($sid, (int)$term['id']);
$fees = fee_assessment($sid, $term);
$payments = q_all("SELECT * FROM payments WHERE student_id = ? AND term_id = ? ORDER BY received_at", [$sid, $term['id']]);
$official = $reg && $reg['status'] === 'registered';

// One verification code per COR, made the first time it is printed
$code = null;
if ($official) {
    $code = q_val("SELECT code FROM verifications WHERE doc_type = 'COR' AND student_id = ? AND term_id = ? ORDER BY id DESC LIMIT 1", [$sid, $term['id']]);
    if (!$code) $code = new_verification('COR', $sid, (int)$term['id'], "Certificate of Registration {$reg['cor_no']} · {$s['first_name']} {$s['last_name']} ({$s['student_no']}) · " . term_label($term) . ' · ' . count($classes) . ' classes, ' . units_fmt(units_total($classes)) . ' units');
}
page_header('Registration and fees', $isStudent ? 'student' : 'admin');
?>
<div class="wrap page doc-page">
  <div class="doc-tools no-print">
    <?php if (!$isStudent): ?><a class="btn btn-ghost" href="<?= url($user['role'] === 'cashier' ? '5-enrollment/payments.php?q=' . urlencode($s['student_no']) : '2-student-records/student.php?id=' . $sid) ?>"><?= icon('left') ?> Back</a><?php endif; ?>
    <?php if ($isStudent && !registration_locks($reg)): ?><a class="btn btn-red" href="<?= url('5-enrollment/enroll.php') ?>"><?= icon('plus') ?> Choose classes and submit</a><?php endif; ?>
    <button class="btn btn-ghost" data-print><?= icon('print') ?> Print</button>
    <span class="muted"><?= reg_chip($reg) ?></span>
  </div>
  <article class="doc-sheet">
    <header class="doc-head">
      <?= logo_svg(56, false) ?>
      <div><b><?= e(school_name()) ?></b><span>Office of the Registrar</span></div>
      <h1><?= $official ? 'Certificate of Registration' : 'Fee Assessment' ?></h1>
      <p class="doc-kind"><?= $official ? 'No. ' . e($reg['cor_no']) : 'Assessment only · COR is issued only after official enrollment' ?></p>
    </header>
    <dl class="doc-meta">
      <dt>Name</dt><dd><?= e(strtoupper($s['last_name']) . ', ' . $s['first_name']) ?></dd>
      <dt>Student no.</dt><dd><?= e($s['student_no']) ?></dd>
      <dt>Program</dt><dd><?= e(($s['program_code'] ?? '') ?: '—') ?> · Year <?= (int)$s['year_level'] ?></dd>
      <dt>Term</dt><dd><?= e(term_label($term)) ?></dd>
      <dt>Status</dt><dd><?= e(REG_LABELS[$reg['status'] ?? '']['1'] ?? 'Not submitted') ?></dd>
      <dt>Date</dt><dd><?= e(date('F j, Y', strtotime($reg['registered_at'] ?? 'now'))) ?></dd>
    </dl>
    <table class="doc-table">
      <thead><tr><th>Code</th><th>Title</th><th>Section</th><th>Schedule</th><th>Room</th><th class="num">Units</th></tr></thead>
      <tbody>
      <?php if (!$classes): ?><tr><td colspan="6">No classes yet.</td></tr><?php endif; ?>
      <?php foreach ($classes as $c): ?><tr><td><?= e($c['course_code']) ?></td><td><?= e($c['course_title']) ?></td><td><?= e($c['section_code']) ?></td><td><?= e(meetings_text($c['meetings'])) ?></td><td><?= e($c['room'] ?: 'TBA') ?></td><td class="num"><?= units_fmt($c['units']) ?></td></tr><?php endforeach; ?>
      </tbody>
      <tfoot><tr><td colspan="5">Total units</td><td class="num"><?= units_fmt(units_total($classes)) ?></td></tr></tfoot>
    </table>
    <div class="doc-fees">
      <h2 class="doc-term">Assessment of fees</h2>
      <dl class="doc-meta">
        <dt>Tuition</dt><dd><?= units_fmt($fees['units']) ?> units × <?= e(money($term['tuition_per_unit'])) ?> = <?= e(money($fees['tuition'])) ?></dd>
        <dt>Miscellaneous</dt><dd><?= e(money($fees['misc'])) ?></dd>
        <dt>Total</dt><dd><b><?= e(money($fees['total'])) ?></b></dd>
        <dt>Paid</dt><dd><?= e(money($fees['paid'])) ?><?php foreach ($payments as $p) echo '<br><small>OR ' . e($p['or_no']) . ' · ' . e(money($p['amount'])) . ' · ' . e(date('M j', strtotime($p['received_at']))) . '</small>'; ?></dd>
        <dt>Balance</dt><dd><b><?= e(money($fees['balance'])) ?></b></dd>
      </dl>
      <?php if ((float)$term['tuition_per_unit'] == 0 && (float)$term['misc_fee'] == 0): ?><p class="doc-legend">No fees are set for this term (for example, free tuition under RA 10931). The registrar sets fees on the term.</p><?php endif; ?>
    </div>
    <footer class="doc-foot">
      <?php if ($code): ?><div><span>Verification code</span><b class="doc-code"><?= e($code) ?></b><small>Check it at <?= e(verify_link($code)) ?></small></div>
      <div class="doc-sign"><span></span><b>University Registrar</b></div>
      <?php else: ?><div><small>Official COR, receipt number, and verification code are issued only after official enrollment.</small></div><?php endif; ?>
    </footer>
  </article>
</div>
<?php page_footer();
