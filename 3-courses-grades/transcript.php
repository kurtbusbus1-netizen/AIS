<?php
// Transcript of records. Students print an unofficial copy; the registrar issues an official copy with a verification code.
require __DIR__ . '/../shared/bootstrap.php';
require __DIR__ . '/../shared/academics.php';
$user = require_role(['student', 'admin', 'super_admin']);
verify_csrf();
$isRegistrar = $user['role'] !== 'student';
$s = $isRegistrar
    ? q_one("SELECT s.*, p.code AS program_code, p.name AS program_name FROM students s LEFT JOIN programs p ON p.id = s.program_id WHERE s.id = ?", [(int)input('student')])
    : current_student();
if (!$s) render_error(404, 'Student not found.');
$sid = (int)$s['id'];
$all = released_grades(student_enrollments($sid));
$byTerm = array_reverse(group_by_term($all), true);   // oldest term first, as on a paper transcript
$cum = gwa($all);
$earned = units_total(array_filter($all, fn($r) => grade_remark($r['grade']) === 'Passed'));
$summary = "Transcript of records · {$s['first_name']} {$s['last_name']} ({$s['student_no']}) · " . ($s['program_code'] ?: 'No program')
    . ' · ' . count($all) . ' courses · ' . units_fmt($earned) . ' units earned · GWA ' . ($cum !== null ? number_format($cum, 2) : '—');

$code = null;
if ($isRegistrar && is_post() && input('action') === 'issue') {
    $code = new_verification('TOR', $sid, null, $summary);
    audit('transcript_issued', 'student', $sid, ['code' => $code]);
}
page_header('Transcript of records', $isRegistrar ? 'admin' : 'student');
?>
<div class="wrap page doc-page">
  <div class="doc-tools no-print">
    <?php if ($isRegistrar): ?><a class="btn btn-ghost" href="<?= url('2-student-records/student.php?id=' . $sid) ?>"><?= icon('left') ?> Back to record</a><?php endif; ?>
    <?php if ($isRegistrar && !$code): ?>
      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="issue"><input type="hidden" name="student" value="<?= $sid ?>"><button class="btn btn-red"><?= icon('shield') ?> Issue official copy</button></form>
    <?php endif; ?>
    <button class="btn btn-ghost" data-print><?= icon('print') ?> Print</button>
  </div>
  <article class="doc-sheet">
    <header class="doc-head">
      <?= logo_svg(56, false) ?>
      <div><b><?= e(school_name()) ?></b><span>Office of the Registrar</span></div>
      <h1>Transcript of Records</h1>
      <p class="doc-kind"><?= $code ? 'Official copy' : 'Unofficial copy · not valid without the registrar\'s verification code' ?></p>
    </header>
    <dl class="doc-meta">
      <dt>Name</dt><dd><?= e(strtoupper($s['last_name']) . ', ' . $s['first_name']) ?></dd>
      <dt>Student no.</dt><dd><?= e($s['student_no']) ?></dd>
      <dt>Program</dt><dd><?= e($s['program_name'] ?: '—') ?></dd>
      <dt>Birthdate</dt><dd><?= e($s['birthdate'] ? fmt_date($s['birthdate'], 'F j, Y') : '—') ?></dd>
      <dt>Status</dt><dd><?= e(ucfirst($s['status'])) ?></dd>
      <dt>Date issued</dt><dd><?= e(date('F j, Y')) ?></dd>
    </dl>
    <?php if (!$byTerm): ?><p>No academic records.</p><?php endif; ?>
    <?php foreach ($byTerm as $rows): $t = $rows[0]; $tg = gwa($rows); ?>
      <h2 class="doc-term"><?= e("{$t['semester']} Semester, School Year {$t['school_year']}") ?></h2>
      <table class="doc-table">
        <thead><tr><th>Code</th><th>Descriptive title</th><th class="num">Units</th><th class="num">Grade</th><th>Remarks</th></tr></thead>
        <tbody><?php foreach ($rows as $r): ?>
          <tr><td><?= e($r['course_code']) ?></td><td><?= e($r['course_title']) ?></td><td class="num"><?= units_fmt($r['units']) ?></td><td class="num"><?= e($r['grade'] ?? '—') ?></td><td><?= e($r['grade'] ? grade_remark($r['grade']) : 'In progress') ?></td></tr>
        <?php endforeach; ?></tbody>
        <tfoot><tr><td colspan="2">Term GWA</td><td class="num"><?= units_fmt(units_total($rows)) ?></td><td class="num"><?= $tg !== null ? number_format($tg, 2) : '—' ?></td><td></td></tr></tfoot>
      </table>
    <?php endforeach; ?>
    <div class="doc-totals"><span>Units earned <b><?= units_fmt($earned) ?></b></span><span>Cumulative GWA <b><?= $cum !== null ? number_format($cum, 2) : '—' ?></b></span></div>
    <p class="doc-legend">Grading: 1.00 (highest) to 3.00 passing · 5.00 failed · INC incomplete · DRP dropped. GWA is weighted by units and counts numeric grades only.</p>
    <footer class="doc-foot">
      <?php if ($code): ?>
        <div><span>Verification code</span><b class="doc-code"><?= e($code) ?></b><small>Check it at <?= e(verify_link($code)) ?></small></div>
      <?php else: ?><div><small>Printed from <?= e(app_name()) ?> by <?= e($user['name']) ?> on <?= e(date('M j, Y g:ia')) ?></small></div><?php endif; ?>
      <div class="doc-sign"><span></span><b>University Registrar</b></div>
    </footer>
  </article>
</div>
<?php page_footer();
