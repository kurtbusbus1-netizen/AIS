<?php
// Privacy notice (Philippine Data Privacy Act, RA 10173). Every user accepts it once before using the system.
require __DIR__ . '/../shared/bootstrap.php';
$u = require_login();
$row = q_one("SELECT privacy_accepted_at FROM users WHERE id = ?", [$u['id']]);

if (is_post() && input('action') === 'accept') {
    verify_csrf();
    q("UPDATE users SET privacy_accepted_at = ? WHERE id = ?", [now_sql(), $u['id']]);
    audit('privacy_consent', 'user', (int)$u['id']);
    redirect(home_for($u));
}
page_header('Privacy notice', $row['privacy_accepted_at'] ? area_for($u) : 'public');
page_hero('Privacy', 'notice', 'How ' . school_name() . ' handles your personal information under the Data Privacy Act of 2012 (RA 10173)');
?>
<div class="wrap page">
  <div class="two-col overlap">
    <section class="panel">
      <div class="panel-head"><h2>What we collect and why</h2></div>
      <div class="panel-body prose" style="font-size:15px">
        <p style="margin-top:0"><b>What we collect.</b> Your name, student or employee number, email, contact number, birthdate, address, program, enrollment, grades, uploaded requirements, payments, and a record of logins and changes made with your account.</p>
        <p><b>Why.</b> To admit and enroll you, schedule classes, record grades, issue your Certificate of Registration and transcript, and keep the records the school must keep by law (including reports to CHED).</p>
        <p><b>Who sees it.</b> Only staff whose work needs it: the registrar, your department chair and adviser, your instructors (for their own classes), and the cashier (for payments). We don't sell or share it with others unless the law requires it.</p>
        <p><b>How long we keep it.</b> Academic records (grades, transcript) are kept permanently, as schools must. Uploaded documents are kept while you're enrolled and up to 5 years after you leave. Login records are kept for 1 year.</p>
        <p style="margin-bottom:0"><b>Your rights.</b> You can see your data, download a copy, ask for corrections, and object to processing that isn't required by law. Students can download their data from <i>My account</i> and request corrections from <i>My portal</i>. For other requests, contact the school's Data Protection Officer through the registrar.</p>
      </div>
    </section>
    <section class="panel">
      <div class="panel-head"><h2><?= $row['privacy_accepted_at'] ? 'You agreed' : 'Your consent' ?></h2></div>
      <div class="panel-body">
        <?php if ($row['privacy_accepted_at']): ?>
          <p style="margin-top:0">You accepted this notice on <?= e(date('F j, Y', strtotime($row['privacy_accepted_at']))) ?>.</p>
          <?php if ($u['role'] === 'student'): ?><a class="btn btn-ghost" href="<?= url('1-accounts/export.php') ?>"><?= icon('download') ?> Download my data</a><?php endif; ?>
        <?php else: ?>
          <p style="margin-top:0">By pressing <b>I agree</b>, you consent to <?= e(school_name()) ?> processing your personal information as described here.</p>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="accept"><button class="btn btn-red btn-lg" style="width:100%"><?= icon('check') ?> I agree</button></form>
          <form method="post" action="<?= url('1-accounts/logout.php') ?>" style="margin-top:10px"><?= csrf_field() ?><button class="btn btn-ghost" style="width:100%">Log out instead</button></form>
        <?php endif; ?>
      </div>
    </section>
  </div>
</div>
<?php page_footer();
