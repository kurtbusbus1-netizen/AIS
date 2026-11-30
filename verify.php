<?php
// Public: anyone (an employer, another school) can check a COR or transcript verification code.
require __DIR__ . '/shared/bootstrap.php';
$code = strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', input('code')));
$v = null; $tried = $code !== '';
if ($tried) {
    // Slow down guessing: at most 30 lookups per network per 10 minutes
    $n = (int)q_val("SELECT COUNT(*) FROM login_attempts WHERE email = 'verify' AND ip = ? AND attempted_at > ?", [client_ip(), date('Y-m-d H:i:s', time() - 600)]);
    if ($n >= 30) { $limited = true; }
    else {
        q("INSERT INTO login_attempts (email, ip) VALUES ('verify', ?)", [client_ip()]);
        $v = q_one("SELECT v.*, u.name AS issued_by_name FROM verifications v LEFT JOIN users u ON u.id = v.issued_by WHERE v.code = ?", [$code]);
    }
}
page_header('Verify a document');
?>
<section class="auth">
  <?= wave_bg() ?>
  <div class="wrap">
   <div class="auth-shell">
    <div class="auth-copy">
      <?= logo_svg(64) ?>
      <h1><span class="gold">Verify</span> a document</h1>
      <p>Enter the code printed at the bottom of a Certificate of Registration or Transcript of Records from <?= e(school_name()) ?>.</p>
    </div>
    <div class="auth-card">
      <h2>Verification code</h2>
      <?php if (!empty($limited)): ?><div class="notice bad">Too many lookups. Wait 10 minutes and try again.</div>
      <?php elseif ($tried && !$v): ?><div class="notice bad">No document has the code <b><?= e($code) ?></b>. Check for typos. A document without a valid code is not genuine.</div>
      <?php elseif ($v): ?><div class="notice ok"><b>Genuine <?= $v['doc_type'] === 'TOR' ? 'Transcript of Records' : 'Certificate of Registration' ?>.</b><br><?= e($v['summary']) ?><br><small>Issued <?= e(date('F j, Y g:ia', strtotime($v['issued_at']))) ?><?= $v['issued_by_name'] ? ' by ' . e($v['issued_by_name']) : '' ?>. Compare these details with the paper copy.</small></div><?php endif; ?>
      <form method="get" novalidate>
        <div class="field"><label for="code">Code</label><input id="code" name="code" value="<?= e($code) ?>" placeholder="ABCDE-23456" autocomplete="off" style="font-family:var(--mono);letter-spacing:.12em;text-transform:uppercase" required autofocus></div>
        <button class="btn btn-red btn-lg" type="submit">Check <?= icon('arrow') ?></button>
      </form>
    </div>
   </div>
  </div>
</section>
<?php page_footer();
