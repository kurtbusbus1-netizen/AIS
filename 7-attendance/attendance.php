<?php
// MODULE 7: Attendance monitoring with QR codes.
// Instructors start an attendance session for a class meeting; the page shows a QR code that changes every
// few seconds. Students scan it with their phone (or type the short code) to check in. The teacher can mark
// anyone by hand, end the session (everyone left is marked absent), and see per-student totals and a CSV export.
$ALLOWED = ['admin', 'super_admin', 'chair', 'instructor'];
require __DIR__ . '/../shared/admin_init.php';
require __DIR__ . '/../shared/attendance.php';

$isRegistrar = in_array($user['role'], ['admin', 'super_admin'], true);

/** Loads a class with what can_handle_section() needs, or stops with 404. */
function att_load_section(int $id, array $user): array
{
    $sec = $id ? q_one("SELECT s.*, c.code AS course_code, c.title AS course_title, c.program_id AS course_program_id,
                               t.school_year, t.semester, t.start_date, t.end_date, t.closed_at
                        FROM sections s JOIN courses c ON c.id = s.course_id JOIN terms t ON t.id = s.term_id WHERE s.id = ?", [$id]) : null;
    if (!$sec || !can_handle_section($user, $sec)) render_error(404, 'Class not found');
    return $sec;
}
function att_load_session(int $id, array $user): array
{
    $sess = $id ? att_session($id) : null;
    if (!$sess || !can_handle_section($user, $sess)) render_error(404, 'Attendance session not found');
    return $sess;
}

// ---------- Actions ----------
if (is_post()) {
    $action = input('action');

    if ($action === 'start') {
        $sec = att_load_section((int)input('section'), $user);
        if (term_closed($sec) && !$isRegistrar) { flash('error', 'This term is closed.'); redirect('7-attendance/attendance.php?section=' . $sec['id']); }
        if ($open = q_val("SELECT id FROM attendance_sessions WHERE section_id = ? AND closed_at IS NULL", [$sec['id']])) {
            flash('info', 'Attendance is already open for this class.');
            redirect('7-attendance/attendance.php?session=' . $open);
        }
        $date = input('meeting_date', date('Y-m-d'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !strtotime($date)) $date = date('Y-m-d');
        $late = max(0, min(240, (int)input('late_after', '15')));
        $topic = mb_substr(input('topic'), 0, 120) ?: null;
        q("INSERT INTO attendance_sessions (section_id, meeting_date, topic, late_after_minutes, secret, opened_by, started_at) VALUES (?, ?, ?, ?, ?, ?, ?)",
          [(int)$sec['id'], $date, $topic, $late, bin2hex(random_bytes(16)), $user['id'], now_sql()]);
        $sid = (int)db()->lastInsertId();
        audit('attendance_opened', 'section', (int)$sec['id'], ['session' => $sid, 'class' => "{$sec['course_code']} {$sec['code']}", 'date' => $date]);
        redirect(input('mode') === 'phones' ? '7-attendance/attendance.php?session=' . $sid : '7-attendance/scan.php?session=' . $sid);
    }

    $sess = att_load_session((int)input('session'), $user);
    $back = '7-attendance/attendance.php?session=' . $sess['id'];

    if ($action === 'mark') {
        $studentId = (int)input('student');
        $status = input('status');
        if (!isset(ATT_STATUS[$status])) redirect($back);
        $known = att_enrolled($studentId, (int)$sess['section_id']) || q_val("SELECT 1 FROM attendance_records WHERE session_id = ? AND student_id = ?", [$sess['id'], $studentId]);
        if (!$known) { flash('error', 'That student is not in this class.'); redirect($back); }
        $old = q_val("SELECT status FROM attendance_records WHERE session_id = ? AND student_id = ?", [$sess['id'], $studentId]);
        q("INSERT INTO attendance_records (session_id, student_id, status, method, checked_in_at, marked_by, updated_at) VALUES (?, ?, ?, 'manual', ?, ?, ?)
           ON CONFLICT(session_id, student_id) DO UPDATE SET status = excluded.status, method = 'manual', marked_by = excluded.marked_by, updated_at = excluded.updated_at,
             checked_in_at = COALESCE(attendance_records.checked_in_at, excluded.checked_in_at)",
          [$sess['id'], $studentId, $status, in_array($status, ['present', 'late'], true) ? now_sql() : null, $user['id'], now_sql()]);
        audit('attendance_marked', 'student', $studentId, ['session' => (int)$sess['id'], 'class' => "{$sess['course_code']} {$sess['section_code']}", 'from' => $old ?? '—', 'to' => $status]);
        $name = q_val("SELECT first_name || ' ' || last_name FROM students WHERE id = ?", [$studentId]);
        flash('ok', "$name marked " . strtolower(ATT_STATUS[$status][1]) . '.');
        redirect($back);
    }

    if ($action === 'close' && !$sess['closed_at']) {
        $n = att_close_session($sess, (int)$user['id']);
        audit('attendance_closed', 'section', (int)$sess['section_id'], ['session' => (int)$sess['id'], 'marked_absent' => $n]);
        flash('ok', 'Attendance ended.' . ($n ? " $n student" . ($n === 1 ? ' was' : 's were') . ' marked absent.' : ' Everyone was accounted for.'));
        redirect($back);
    }

    if ($action === 'delete') {
        q("DELETE FROM attendance_sessions WHERE id = ?", [$sess['id']]);
        audit('attendance_deleted', 'section', (int)$sess['section_id'], ['session' => (int)$sess['id'], 'date' => $sess['meeting_date']]);
        flash('ok', 'Attendance session for ' . fmt_date($sess['meeting_date'], 'M j, Y') . ' was deleted.');
        redirect('7-attendance/attendance.php?section=' . $sess['section_id']);
    }
    redirect($back);
}

// ---------- CSV export: one row per student, one column per meeting ----------
if (input('export') === 'csv') {
    $sec = att_load_section((int)input('section'), $user);
    $sessions = q_all("SELECT id, meeting_date, started_at FROM attendance_sessions WHERE section_id = ? ORDER BY meeting_date, started_at", [$sec['id']]);
    $marks = [];
    foreach (q_all("SELECT r.session_id, r.student_id, r.status FROM attendance_records r JOIN attendance_sessions a ON a.id = r.session_id WHERE a.section_id = ?", [$sec['id']]) as $r)
        $marks[$r['student_id']][$r['session_id']] = $r['status'];
    $summary = att_section_summary((int)$sec['id']);
    audit('attendance_exported', 'section', (int)$sec['id'], ['class' => "{$sec['course_code']} {$sec['code']}"]);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="attendance-' . preg_replace('/[^A-Za-z0-9-]/', '', "{$sec['course_code']}-{$sec['code']}") . '-' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");   // so Excel reads names with ñ correctly
    $head = ['Student number', 'Last name', 'First name'];
    foreach ($sessions as $s) $head[] = date('M j', strtotime($s['meeting_date'])) . (count(array_filter($sessions, fn($x) => $x['meeting_date'] === $s['meeting_date'])) > 1 ? ' ' . date('g:ia', strtotime($s['started_at'])) : '');
    $csvSafe = fn($v) => preg_match('/^[=+\-@\t\r]/', (string)$v) ? "'" . $v : $v;   // stop spreadsheet formulas
    fputcsv($out, array_merge($head, ['Present', 'Late', 'Absent', 'Excused', 'Attendance %']));
    foreach ($summary as $sid => $r) {
        $row = [$csvSafe($r['student_no']), $csvSafe($r['last_name']), $csvSafe($r['first_name'])];
        foreach ($sessions as $s) $row[] = isset($marks[$sid][$s['id']]) ? ATT_STATUS[$marks[$sid][$s['id']]][1] : '';
        fputcsv($out, array_merge($row, [$r['present'], $r['late'], $r['absent'], $r['excused'], $r['rate'] === null ? '' : $r['rate']]));
    }
    fclose($out);
    exit;
}

// ---------- Live session screen ----------
if ($sessionId = (int)input('session')) {
    $sess = att_load_session($sessionId, $user);
    $open = !$sess['closed_at'];
    $roster = att_roster($sess);
    $c = att_counts($roster);
    page_header('Attendance: ' . $sess['course_code'], 'admin');
    page_hero($sess['course_code'] . ' ' . $sess['section_code'], 'attendance',
        fmt_date($sess['meeting_date']) . ($sess['topic'] ? ' · ' . $sess['topic'] : '') . ' · started ' . fmt_time($sess['started_at']) . ' · late after ' . (int)$sess['late_after_minutes'] . ' min'
        . ($open ? '' : ' · ended ' . fmt_time($sess['closed_at'])),
        '<a class="btn btn-ghost btn-lg" href="' . url('7-attendance/attendance.php?section=' . $sess['section_id']) . '">' . icon('left') . ' Class attendance</a>');
    ?>
    <style>
      .att-qr-panel { text-align: center; }
      .att-qr { width: min(100%, 420px); aspect-ratio: 1; margin: 8px auto 0; background: #fff; border-radius: 16px; padding: 6px; box-shadow: var(--shadow); }
      .att-qr svg { width: 100%; height: 100%; display: block; }
      .att-code { font-family: var(--mono, monospace); font-size: 40px; font-weight: 800; letter-spacing: .25em; color: var(--ink); margin: 14px 0 2px; }
      .att-timer { height: 6px; background: var(--sunken); border-radius: 6px; overflow: hidden; max-width: 420px; margin: 10px auto 0; }
      .att-timer i { display: block; height: 100%; background: var(--crimson); transition: width 1s linear; }
      [data-theme="dark"] .att-timer i { background: var(--gold); }
      .att-big-counts { display: flex; justify-content: center; gap: 28px; margin-top: 16px; flex-wrap: wrap; }
      .att-big-counts b { display: block; font-size: 30px; color: var(--ink); line-height: 1.1; }
      .att-big-counts small { color: var(--muted); font-weight: 700; font-size: 12px; text-transform: uppercase; letter-spacing: .06em; }
      .att-qr-panel:fullscreen { background: var(--surface); display: flex; flex-direction: column; justify-content: center; align-items: center; padding: 3vh; }
      .att-qr-panel:fullscreen .att-qr { width: min(70vh, 90vw); }
      .att-qr-panel:fullscreen .att-code { font-size: 7vh; }
      .att-qr-panel:fullscreen .att-hide-full { display: none; }
      .att-mark { padding: 6px 8px; font-size: 13px; }
      .att-link { word-break: break-all; font-size: 12px; }
    </style>
    <div class="wrap page">
      <div class="two-col even" style="margin-top:24px">
        <section class="panel att-qr-panel" id="qr-panel">
          <div class="panel-head att-hide-full"><h2><?= $open ? 'Scan to check in' : 'Attendance ended' ?> <?= $open ? '<span class="chip green">Open</span>' : '<span class="chip gray">Closed</span>' ?></h2></div>
          <div class="panel-body">
          <?php if ($open): ?>
            <h2 style="margin:0 0 4px"><?= e("{$sess['course_code']} {$sess['section_code']}") ?></h2>
            <p class="muted" style="margin:0">Open your phone's camera and point it at the code. Or go to <b>Attendance → Check in</b> and type the code.</p>
            <div class="att-qr" id="qr"><?= QrCode::svg(att_checkin_url($sess), 'Attendance QR code') ?></div>
            <div class="att-code" id="code" aria-live="polite"><?= e(att_code($sess, att_window())) ?></div>
            <small class="muted">New code in <span id="left"><?= att_seconds_left() ?></span>s · screenshots stop working</small>
            <div class="att-timer"><i id="bar" style="width:<?= round(att_seconds_left() / ATT_WINDOW * 100) ?>%"></i></div>
            <div class="att-big-counts">
              <div><b id="n-in"><?= $c['present'] + $c['late'] ?></b><small>Checked in</small></div>
              <div><b id="n-late"><?= $c['late'] ?></b><small>Late</small></div>
              <div><b id="n-wait"><?= $c['pending'] ?></b><small>Not yet</small></div>
            </div>
            <div class="att-hide-full" style="margin-top:18px;display:flex;gap:10px;justify-content:center;flex-wrap:wrap">
              <a class="btn btn-red" href="<?= url('7-attendance/scan.php?session=' . $sess['id']) ?>"><?= icon('qr') ?> Scan student cards</a>
              <button class="btn btn-gold" type="button" id="fullscreen"><?= icon('grid') ?> Show full screen</button>
              <form method="post" class="inline" onsubmit="return confirm('End attendance? Students who have not checked in will be marked absent.')"><?= csrf_field() ?>
                <input type="hidden" name="action" value="close"><input type="hidden" name="session" value="<?= (int)$sess['id'] ?>">
                <button class="btn btn-ghost" type="submit"><?= icon('check') ?> End attendance</button></form>
            </div>
            <?php if (att_is_local_view()): ?>
              <p class="hint att-hide-full" style="margin-top:16px">Phones open: <span class="att-link" id="qr-link"><?= e(att_public_base()) ?></span><br>
              Phones must be on the same Wi-Fi as this computer. If a phone can't open the link, allow PHP through Windows Firewall when asked.</p>
            <?php endif; ?>
          <?php else: ?>
            <div class="att-big-counts">
              <div><b><?= $c['present'] ?></b><small>Present</small></div>
              <div><b><?= $c['late'] ?></b><small>Late</small></div>
              <div><b><?= $c['absent'] ?></b><small>Absent</small></div>
              <div><b><?= $c['excused'] ?></b><small>Excused</small></div>
            </div>
            <p class="muted" style="margin-top:16px">You can still correct anyone's status in the list.</p>
            <form method="post" class="inline" onsubmit="return confirm('Delete this attendance session and all its records? This cannot be undone.')"><?= csrf_field() ?>
              <input type="hidden" name="action" value="delete"><input type="hidden" name="session" value="<?= (int)$sess['id'] ?>">
              <button class="btn btn-ghost btn-sm" type="submit"><?= icon('trash') ?> Delete session</button></form>
          <?php endif; ?>
          </div>
        </section>

        <section class="panel">
          <div class="panel-head"><div><h2>Students</h2><p class="muted" style="margin:2px 0 0;font-size:13px"><span id="n-sum"><?= $c['present'] + $c['late'] ?> of <?= $c['total'] ?> checked in</span>. Newest check-ins are at the top.</p></div></div>
          <div class="table-wrap"><table class="data">
            <thead><tr><th>Student</th><th>Status</th><th style="text-align:right">Mark</th></tr></thead>
            <tbody id="roster"><?= att_roster_rows($sess, $roster, true) ?></tbody>
          </table></div>
        </section>
      </div>
    </div>
    <?php if ($open): ?>
    <script>
    (function () {
      var url = <?= json_encode(url('7-attendance/live.php?session=' . (int)$sess['id'])) ?>, win = <?= ATT_WINDOW ?>;
      var left = <?= att_seconds_left() ?>, lastCode = document.getElementById('code').textContent;
      var $ = function (id) { return document.getElementById(id); };
      function tick() {
        left = Math.max(0, left - 1);
        $('left').textContent = left;
        $('bar').style.width = (left / win * 100) + '%';
      }
      function refresh() {
        fetch(url, { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (d) {
          if (!d.open) { location.reload(); return; }
          if (d.code !== lastCode) { $('qr').innerHTML = d.svg; $('code').textContent = d.code; lastCode = d.code; }
          left = d.seconds_left; $('left').textContent = left; $('bar').style.width = (left / win * 100) + '%';
          $('n-in').textContent = d.counts.present + d.counts.late;
          $('n-late').textContent = d.counts.late;
          $('n-wait').textContent = d.counts.pending;
          $('n-sum').textContent = (d.counts.present + d.counts.late) + ' of ' + d.counts.total + ' checked in';
          // Don't redraw the list while the teacher is choosing a status
          if (!document.activeElement || !document.activeElement.classList.contains('att-mark')) $('roster').innerHTML = d.roster_html;
        }).catch(function () {});
      }
      setInterval(tick, 1000);
      setInterval(refresh, 3000);
      $('fullscreen').addEventListener('click', function () {
        var p = $('qr-panel');
        if (document.fullscreenElement) document.exitFullscreen(); else if (p.requestFullscreen) p.requestFullscreen();
      });
    })();
    </script>
    <?php endif;
    page_footer();
    exit;
}

// ---------- One class: sessions and per-student totals ----------
if ($sectionId = (int)input('section')) {
    $sec = att_load_section($sectionId, $user);
    $sessions = q_all("SELECT a.*, u.name AS opened_by_name,
                              SUM(CASE WHEN r.status = 'present' THEN 1 ELSE 0 END) AS present,
                              SUM(CASE WHEN r.status = 'late' THEN 1 ELSE 0 END) AS late,
                              SUM(CASE WHEN r.status = 'absent' THEN 1 ELSE 0 END) AS absent,
                              SUM(CASE WHEN r.status = 'excused' THEN 1 ELSE 0 END) AS excused
                       FROM attendance_sessions a LEFT JOIN attendance_records r ON r.session_id = a.id LEFT JOIN users u ON u.id = a.opened_by
                       WHERE a.section_id = ? GROUP BY a.id ORDER BY a.meeting_date DESC, a.started_at DESC", [$sectionId]);
    $openSess = array_values(array_filter($sessions, fn($s) => !$s['closed_at']))[0] ?? null;
    $summary = att_section_summary($sectionId);
    $enrolled = count(array_filter($summary, fn($r) => $r['enrollment_status'] === 'enrolled'));
    $rates = array_filter(array_column($summary, 'rate'), fn($r) => $r !== null);
    $avg = $rates ? (int)round(array_sum($rates) / count($rates)) : null;
    $low = count(array_filter($rates, fn($r) => $r < ATT_LOW_RATE));
    $closed = term_closed($sec) && !$isRegistrar;
    $meet = meetings_text(section_meetings([$sectionId])[$sectionId] ?? []);

    page_header('Attendance: ' . $sec['course_code'], 'admin');
    page_hero($sec['course_code'] . ' ' . $sec['code'], 'attendance', "{$sec['course_title']} · {$sec['semester']} Semester {$sec['school_year']} · $meet",
        '<a class="btn btn-ghost btn-lg" href="' . url('7-attendance/attendance.php?term=' . $sec['term_id']) . '">' . icon('left') . ' All classes</a>'
        . ' <a class="btn btn-ghost btn-lg" href="' . url('7-attendance/cards.php?section=' . $sectionId) . '">' . icon('print') . ' Print QR cards</a>'
        . ($sessions ? ' <a class="btn btn-gold btn-lg" href="' . url('7-attendance/attendance.php?section=' . $sectionId . '&export=csv') . '">' . icon('download') . ' Export CSV</a>' : ''));
    ?>
    <div class="wrap page">
      <div class="stats">
        <div class="stat"><small>Students</small><b><?= $enrolled ?></b><span>enrolled in this class</span></div>
        <div class="stat"><small>Meetings recorded</small><b><?= count($sessions) ?></b><span><?= $openSess ? 'one is open now' : 'attendance sessions' ?></span></div>
        <div class="stat"><small>Average attendance</small><b><?= $avg === null ? '—' : $avg . '%' ?></b><span>present or late; excused not counted</span></div>
        <div class="stat"><small>Below <?= ATT_LOW_RATE ?>%</small><b><?= $low ?></b><span>student<?= $low === 1 ? '' : 's' ?> to follow up</span></div>
      </div>

      <div class="two-col" style="margin-top:24px">
        <section class="panel">
          <div class="panel-head"><div><h2>Students</h2><p class="muted" style="margin:2px 0 0;font-size:13px">Totals across all recorded meetings. Under <?= ATT_LOW_RATE ?>% is shown in red.</p></div></div>
          <div class="table-wrap"><table class="data">
            <thead><tr><th>Student</th><th class="num">Present</th><th class="num">Late</th><th class="num">Absent</th><th class="num">Excused</th><th class="num">Attendance</th><th></th></tr></thead>
            <tbody>
            <?php if (!$summary): ?><tr class="empty-row"><td colspan="7">No students are enrolled in this class yet.</td></tr>
            <?php else: foreach ($summary as $r): ?>
              <tr><td><b style="color:var(--ink)"><?= e("{$r['last_name']}, {$r['first_name']}") ?></b><?= $r['enrollment_status'] !== 'enrolled' ? ' <span class="chip gray">Dropped</span>' : '' ?><br><small class="muted"><?= e($r['student_no']) ?></small></td>
                  <td class="num"><?= $r['present'] ?></td><td class="num"><?= $r['late'] ?></td><td class="num"><?= $r['absent'] ?></td><td class="num"><?= $r['excused'] ?></td>
                  <td class="num"><?= att_rate_html($r['rate']) ?></td>
                  <td class="num"><a class="btn btn-sm btn-ghost" href="<?= url('7-attendance/cards.php?student=' . $r['student_id'] . '&section=' . $sectionId) ?>" title="Print or replace this student's card"><?= icon('qr') ?> Card</a></td></tr>
            <?php endforeach; endif; ?>
            </tbody>
          </table></div>
        </section>

        <div>
          <section class="panel">
            <div class="panel-head"><h2><?= $openSess ? 'Attendance is open' : 'Take attendance' ?></h2></div>
            <div class="panel-body">
            <?php if ($openSess): ?>
              <p style="margin-top:0">Started <?= fmt_time($openSess['started_at']) ?>, <?= fmt_date($openSess['meeting_date'], 'M j') ?>.</p>
              <a class="btn btn-red btn-lg" href="<?= url('7-attendance/scan.php?session=' . $openSess['id']) ?>"><?= icon('qr') ?> Scan student cards</a>
              <a class="btn btn-ghost btn-lg" href="<?= url('7-attendance/attendance.php?session=' . $openSess['id']) ?>" style="margin-top:8px"><?= icon('users') ?> Student list and screen QR</a>
            <?php elseif ($closed): ?>
              <p class="muted" style="margin:0">This term is closed, so new attendance can't be taken.</p>
            <?php else: ?>
              <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="start"><input type="hidden" name="section" value="<?= $sectionId ?>">
                <div class="form-grid">
                  <div class="field"><label for="meeting_date">Date</label><input id="meeting_date" name="meeting_date" type="date" value="<?= date('Y-m-d') ?>" required></div>
                  <div class="field"><label for="late_after">Late after (minutes)</label><input id="late_after" name="late_after" type="number" min="0" max="240" value="15"><span class="hint">Check-ins after this are marked late.</span></div>
                  <div class="field full"><label for="topic">Topic (optional)</label><input id="topic" name="topic" maxlength="120" placeholder="Lab 3: Loops"></div>
                  <fieldset class="field full" style="border:0;padding:0;margin:0"><legend style="font-weight:700;font-size:14px;margin-bottom:6px">How will students check in?</legend>
                    <label class="check"><input type="radio" name="mode" value="cards" checked> <span><b>Scan their QR cards with this laptop's webcam</b><br><small class="muted">Works offline. Students show a printed card or the code on their phone.</small></span></label>
                    <label class="check"><input type="radio" name="mode" value="phones"> <span><b>Students scan the screen with their phones</b><br><small class="muted">Phones must reach this computer over Wi-Fi.</small></span></label>
                  </fieldset>
                </div>
                <button class="btn btn-red btn-lg" type="submit" style="margin-top:12px"><?= icon('play') ?> Start attendance</button>
              </form>
            <?php endif; ?>
            </div>
          </section>

          <section class="panel" style="margin-top:24px">
            <div class="panel-head"><h2>Meetings</h2></div>
            <div class="table-wrap"><table class="data">
              <thead><tr><th>Date</th><th>Turnout</th><th></th></tr></thead>
              <tbody>
              <?php if (!$sessions): ?><tr class="empty-row"><td colspan="3">No attendance taken yet.</td></tr>
              <?php else: foreach ($sessions as $s): $in = (int)$s['present'] + (int)$s['late']; ?>
                <tr><td><b style="color:var(--ink)"><?= fmt_date($s['meeting_date'], 'D, M j') ?></b> <?= $s['closed_at'] ? '' : '<span class="chip green">Open</span>' ?><br>
                        <small class="muted"><?= fmt_time($s['started_at']) ?><?= $s['topic'] ? ' · ' . e($s['topic']) : '' ?></small></td>
                    <td class="cap"><?= $in ?> in<?= (int)$s['late'] ? ' (' . (int)$s['late'] . ' late)' : '' ?><br><small class="muted"><?= (int)$s['absent'] ?> absent<?= (int)$s['excused'] ? ', ' . (int)$s['excused'] . ' excused' : '' ?></small></td>
                    <td class="num"><a class="btn btn-sm btn-ghost" href="<?= url('7-attendance/attendance.php?session=' . $s['id']) ?>"><?= icon('search') ?> Open</a></td></tr>
              <?php endforeach; endif; ?>
              </tbody>
            </table></div>
          </section>
        </div>
      </div>
    </div>
    <?php
    page_footer();
    exit;
}

// ---------- Class list ----------
$termId = (int)(input('term') ?: ($term['id'] ?? 0));
$selTerm = $termId ? q_one("SELECT * FROM terms WHERE id = ?", [$termId]) : null;
$scope = '1'; $p = [$termId];
if ($user['role'] === 'instructor') { $scope = 's.instructor_user_id = ?'; $p[] = $user['id']; }
elseif ($user['role'] === 'chair') { $scope = '(s.instructor_user_id = ? OR c.program_id = ? OR c.program_id IS NULL)'; $p[] = $user['id']; $p[] = $user['program_id'] ?? 0; }
$classes = $selTerm ? q_all("SELECT s.id, s.code, s.instructor, c.code AS course_code, c.title AS course_title,
                                    (SELECT COUNT(*) FROM enrollments en WHERE en.section_id = s.id AND en.status = 'enrolled') AS enrolled,
                                    (SELECT COUNT(*) FROM attendance_sessions a WHERE a.section_id = s.id) AS meetings,
                                    (SELECT id FROM attendance_sessions a WHERE a.section_id = s.id AND a.closed_at IS NULL ORDER BY a.id DESC LIMIT 1) AS open_session,
                                    (SELECT SUM(CASE WHEN r.status IN ('present','late') THEN 1 ELSE 0 END) FROM attendance_records r JOIN attendance_sessions a ON a.id = r.session_id WHERE a.section_id = s.id) AS attended,
                                    (SELECT SUM(CASE WHEN r.status IN ('present','late','absent') THEN 1 ELSE 0 END) FROM attendance_records r JOIN attendance_sessions a ON a.id = r.session_id WHERE a.section_id = s.id) AS counted
                             FROM sections s JOIN courses c ON c.id = s.course_id
                             WHERE s.term_id = ? AND $scope ORDER BY c.code, s.code", $p) : [];
$meetings = section_meetings(array_column($classes, 'id'));
$today = (int)date('N');
$openNow = count(array_filter($classes, fn($c) => $c['open_session']));
$totalMeetings = array_sum(array_column($classes, 'meetings'));
$att = array_sum(array_map('intval', array_column($classes, 'attended')));
$cnt = array_sum(array_map('intval', array_column($classes, 'counted')));

page_header('Attendance', 'admin');
page_hero('QR', 'attendance', $selTerm ? term_label($selTerm) . ' · ' . count($classes) . ' class' . (count($classes) === 1 ? '' : 'es') . ($openNow ? " · $openNow open now" : '') : 'Add a term first');
?>
<div class="wrap page">
  <div class="stats">
    <div class="stat"><small>Classes</small><b><?= count($classes) ?></b><span><?= $user['role'] === 'instructor' ? 'assigned to you' : 'this term' ?></span></div>
    <div class="stat"><small>Open now</small><b><?= $openNow ?></b><span>taking attendance</span></div>
    <div class="stat"><small>Meetings recorded</small><b><?= $totalMeetings ?></b><span>across these classes</span></div>
    <div class="stat"><small>Overall attendance</small><b><?= $cnt ? round($att / $cnt * 100) . '%' : '—' ?></b><span>present or late</span></div>
  </div>
  <section class="panel" style="margin-top:24px">
    <div class="panel-head">
      <div><h2><?= $user['role'] === 'instructor' ? 'Your classes' : 'Classes' ?></h2><p class="muted" style="margin:2px 0 0;font-size:13px">Start attendance at the beginning of class, show the QR code, and students scan it with their phones.</p></div>
      <form class="panel-tools" method="get"><label class="sr-only" for="term">Term</label>
        <select id="term" name="term" onchange="this.form.submit()"><?= select_options(terms_map() ?: ['' => 'No terms'], $termId) ?></select></form>
    </div>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Class</th><th>Schedule</th><th class="num">Students</th><th class="num">Meetings</th><th class="num">Attendance</th><th style="text-align:right"></th></tr></thead>
      <tbody>
      <?php if (!$classes): ?><tr class="empty-row"><td colspan="6"><?= $user['role'] === 'instructor' ? 'No classes are assigned to you in this term. The registrar assigns instructors to classes.' : ($selTerm ? 'No classes in this term.' : 'Create a term and offer classes first.') ?></td></tr>
      <?php else: foreach ($classes as $c):
          $m = $meetings[$c['id']] ?? [];
          $meetsToday = (bool)array_filter($m, fn($x) => (int)$x['day'] === $today);
          $rate = $c['counted'] ? (int)round($c['attended'] / $c['counted'] * 100) : null; ?>
        <tr><td><b style="color:var(--ink)"><?= e("{$c['course_code']} {$c['code']}") ?></b><?= $c['open_session'] ? ' <span class="chip green">Open</span>' : ($meetsToday ? ' <span class="chip blue">Today</span>' : '') ?><br><small class="muted"><?= e($c['course_title']) ?><?= $user['role'] !== 'instructor' ? ' · ' . e($c['instructor'] ?: 'No instructor') : '' ?></small></td>
            <td><small><?= e(meetings_text($m)) ?></small></td>
            <td class="num"><?= (int)$c['enrolled'] ?></td>
            <td class="num"><?= (int)$c['meetings'] ?></td>
            <td class="num"><?= att_rate_html($rate) ?></td>
            <td class="num" style="white-space:nowrap">
              <?php if ($c['open_session']): ?><a class="btn btn-sm btn-red" href="<?= url('7-attendance/attendance.php?session=' . $c['open_session']) ?>"><?= icon('qr') ?> Continue</a>
              <?php else: ?><a class="btn btn-sm <?= $meetsToday ? 'btn-red' : 'btn-ghost' ?>" href="<?= url('7-attendance/attendance.php?section=' . $c['id']) ?>"><?= icon($meetsToday ? 'play' : 'search') ?> <?= $meetsToday ? 'Take attendance' : 'Open' ?></a><?php endif; ?></td></tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table></div>
  </section>
</div>
<?php page_footer();
