<?php
// Student check-in. Scanning the QR on the instructor's screen opens this page with the session and a
// short-lived token; students without a camera link can type the 6-character code instead.
require __DIR__ . '/../shared/student_init.php';
require __DIR__ . '/../shared/attendance.php';

$result = null;   // [ok, message, status, session]
$error = null;

// Typed codes are rate-limited per login so they can't be guessed
$tries = array_values(array_filter($_SESSION['att_code_tries'] ?? [], fn($t) => $t > time() - 600));

if (($sid = (int)($_GET['s'] ?? 0)) && ($tok = (string)($_GET['t'] ?? '')) !== '') {
    $sess = att_session($sid);
    if (!$sess) $error = 'This attendance QR code is not valid.';
    elseif ($sess['closed_at']) $error = "Attendance for {$sess['course_code']} {$sess['section_code']} has already ended. Ask your instructor to mark you.";
    elseif (!att_token_ok($sess, $tok)) $error = 'This QR code has expired. Scan the code on the screen again, or type the code shown under it.';
    else {
        $r = att_check_in($sess, $student, 'qr');
        $r[] = $sess;
        $result = $r;
    }
} elseif (is_post()) {
    verify_csrf();
    $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', input('code')));
    if (count($tries) >= 10) {
        $error = 'Too many wrong codes. Wait a few minutes, or scan the QR code instead.';
    } elseif (strlen($code) !== 6) {
        $error = 'Enter the 6-character code shown under the QR code.';
    } else {
        $match = null;
        foreach (q_all("SELECT a.id FROM attendance_sessions a JOIN enrollments en ON en.section_id = a.section_id AND en.student_id = ? AND en.status = 'enrolled'
                        WHERE a.closed_at IS NULL", [$student['id']]) as $row) {
            $s = att_session((int)$row['id']);
            if ($s && att_code_ok($s, $code)) { $match = $s; break; }
        }
        if ($match) {
            $r = att_check_in($match, $student, 'code');
            $r[] = $match;
            $result = $r;
            $tries = [];
        } else {
            $tries[] = time();
            $error = "That code doesn't match an open class of yours. Codes change every " . ATT_WINDOW . ' seconds, so check the screen and try again.';
        }
    }
}
$_SESSION['att_code_tries'] = $tries;

$open = q_all("SELECT a.id, a.started_at, c.code AS course_code, s.code AS section_code, c.title AS course_title, r.status
               FROM attendance_sessions a JOIN sections s ON s.id = a.section_id JOIN courses c ON c.id = s.course_id
               JOIN enrollments en ON en.section_id = s.id AND en.student_id = ? AND en.status = 'enrolled'
               LEFT JOIN attendance_records r ON r.session_id = a.id AND r.student_id = en.student_id
               WHERE a.closed_at IS NULL ORDER BY a.started_at DESC", [$student['id']]);

page_header('Check in', 'student');
page_hero('Check in', 'to class', 'Scan the QR code your instructor shows, or type the code under it.');
?>
<div class="wrap page">
  <div class="two-col" style="margin-top:24px">
    <section class="panel">
      <div class="panel-body" style="text-align:center;padding:32px 24px">
      <?php if ($result): [$ok, $msg, $status, $sess] = $result; ?>
        <div style="width:84px;height:84px;margin:0 auto 12px;border-radius:50%;display:grid;place-items:center;background:var(--chip-<?= $ok ? ($status === 'late' ? 'amber' : 'green') : 'red' ?>-bg);color:var(--chip-<?= $ok ? ($status === 'late' ? 'amber' : 'green') : 'red' ?>-ink)">
          <?= icon($ok ? 'check' : 'x', 'xl') ?></div>
        <h2 style="margin:0 0 6px"><?= e("{$sess['course_code']} {$sess['section_code']}") ?></h2>
        <p style="font-size:17px;margin:0 0 6px"><?= e($msg) ?></p>
        <p class="muted" style="margin:0"><?= e($student['first_name'] . ' ' . $student['last_name']) ?> · <?= e($student['student_no']) ?> · <?= date('g:i a') ?></p>
        <?php if ($ok && $status): ?><p style="margin-top:14px"><?= att_chip($status) ?></p><?php endif; ?>
        <p style="margin-top:20px"><a class="btn btn-ghost" href="<?= url('7-attendance/my.php') ?>"><?= icon('calendar') ?> My attendance</a></p>
      <?php else: ?>
        <?php if ($error): ?><div class="notice bad" style="text-align:left"><?= e($error) ?></div><?php endif; ?>
        <h2 style="margin:0 0 6px">Type the code</h2>
        <p class="muted" style="margin:0 0 16px">The 6 letters and numbers under the QR code on the screen.</p>
        <form method="post" style="max-width:320px;margin:0 auto"><?= csrf_field() ?>
          <div class="field"><label class="sr-only" for="code">Attendance code</label>
            <input id="code" name="code" maxlength="7" autocomplete="off" autocapitalize="characters" spellcheck="false" required autofocus
                   style="font-family:var(--mono, monospace);font-size:28px;letter-spacing:.3em;text-align:center;text-transform:uppercase"></div>
          <button class="btn btn-red btn-lg" type="submit" style="width:100%"><?= icon('check') ?> Check in</button>
        </form>
        <p class="muted" style="margin-top:20px;font-size:14px">Faster: open your phone's camera and point it at the QR code, then tap the link that appears.</p>
      <?php endif; ?>
      </div>
    </section>
    <section class="panel">
      <div class="panel-head"><h2>Open now</h2></div>
      <div class="panel-body">
        <ul class="today-list">
        <?php if (!$open): ?><li><div><b>No class is taking attendance</b><small>When your instructor starts attendance, the class appears here.</small></div></li>
        <?php else: foreach ($open as $o): ?>
          <li><?= att_chip($o['status']) ?><div><b><?= e("{$o['course_code']} {$o['section_code']}") ?></b><small><?= e($o['course_title']) ?> · started <?= fmt_time($o['started_at']) ?></small></div></li>
        <?php endforeach; endif; ?>
        </ul>
      </div>
    </section>
  </div>
</div>
<?php page_footer();
