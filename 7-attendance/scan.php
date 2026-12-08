<?php
// Webcam scanner: the teacher's laptop reads students' attendance cards. Works offline, no phones or
// Wi-Fi needed. The camera works when the page is opened as http://localhost on the laptop itself.
// GET shows the scanner; POST (from the scanner's script) records one card or typed student number as JSON.
$ALLOWED = ['admin', 'super_admin', 'chair', 'instructor'];
require __DIR__ . '/../shared/admin_init.php';
require __DIR__ . '/../shared/attendance.php';
header('Permissions-Policy: camera=(self), microphone=(), geolocation=()');   // this page may use the webcam

$sess = att_session((int)input('session'));
if (!$sess || !can_handle_section($user, $sess)) render_error(404, 'Attendance session not found');
$class = "{$sess['course_code']} {$sess['section_code']}";

if (is_post() && input('action') === 'scan') {
    header('Content-Type: application/json; charset=utf-8');
    $reply = function (string $kind, string $message, ?array $st = null, ?string $status = null) use ($sess) {
        echo json_encode(['kind' => $kind, 'message' => $message, 'status' => $status,
            'name' => $st ? "{$st['first_name']} {$st['last_name']}" : null, 'student_no' => $st['student_no'] ?? null,
            'counts' => att_counts(att_roster($sess))]);
        exit;
    };
    if ($sess['closed_at']) $reply('error', 'Attendance for this class has ended.');
    $text = trim(input('text'));
    $method = 'card';
    if ($text !== '') {
        // Only signed cards count; any other QR code held up by mistake is refused
        [$st, $why] = att_card_student($text);
        if (!$st) $reply('error', $why);
    } else {
        // The teacher typed a student number (forgotten or damaged card)
        $no = input('student_no');
        $st = preg_match('/^[A-Za-z0-9\-]{3,30}$/', $no) ? q_one("SELECT * FROM students WHERE student_no = ?", [$no]) : null;
        if (!$st) $reply('error', "No student has the number $no.");
        $method = 'manual';
    }
    $name = "{$st['first_name']} {$st['last_name']}";
    if (!att_enrolled((int)$st['id'], (int)$sess['section_id'])) $reply('error', "$name isn't enrolled in $class.", $st);
    $before = q_one("SELECT status, checked_in_at FROM attendance_records WHERE session_id = ? AND student_id = ?", [$sess['id'], $st['id']]);
    if ($before && $before['status'] !== 'absent') {
        $at = $before['checked_in_at'] ? ' at ' . fmt_time($before['checked_in_at']) : '';
        $reply('dup', "$name is already marked " . strtolower(ATT_STATUS[$before['status']][1]) . "$at.", $st, $before['status']);
    }
    [$ok, , $status] = att_check_in($sess, $st, $method);
    if ($method === 'manual') q("UPDATE attendance_records SET marked_by = ? WHERE session_id = ? AND student_id = ?", [$user['id'], $sess['id'], $st['id']]);
    $reply($status === 'late' ? 'late' : 'ok', $status === 'late' ? "$name is late." : "$name is present.", $st, $status);
}

$roster = att_roster($sess);
$c = att_counts($roster);
$recent = array_values(array_filter($roster, fn($r) => $r['checked_in_at'] && in_array($r['status'], ['present', 'late'], true)));
page_header('Scan cards: ' . $sess['course_code'], 'admin');
page_hero($class, 'card scanner', fmt_date($sess['meeting_date']) . ' · started ' . fmt_time($sess['started_at']) . ' · late after ' . (int)$sess['late_after_minutes'] . ' min',
    '<a class="btn btn-ghost btn-lg" href="' . url('7-attendance/attendance.php?session=' . $sess['id']) . '">' . icon('users') . ' Student list</a>');
?>
<style>
  .scan-view { position: relative; background: #111; border-radius: 16px; overflow: hidden; aspect-ratio: 4 / 3; display: grid; place-items: center; }
  .scan-view video { width: 100%; height: 100%; object-fit: cover; transform: scaleX(-1); display: block; }
  .scan-view .frame { position: absolute; inset: 14% 22%; border: 3px solid rgba(255,255,255,.75); border-radius: 18px; pointer-events: none; transition: border-color .15s; }
  .scan-view.hit-ok .frame { border-color: #2fbf6a; box-shadow: 0 0 0 9999px rgba(47,191,106,.18); }
  .scan-view.hit-late .frame { border-color: #f0b429; box-shadow: 0 0 0 9999px rgba(240,180,41,.2); }
  .scan-view.hit-error .frame, .scan-view.hit-dup .frame { border-color: #e5484d; box-shadow: 0 0 0 9999px rgba(229,72,77,.18); }
  .scan-idle { color: #eee; text-align: center; padding: 24px; position: absolute; inset: 0; display: grid; place-content: center; gap: 14px; }
  .scan-result { margin-top: 16px; border-radius: 14px; padding: 16px 18px; font-size: 20px; font-weight: 800; min-height: 64px; display: flex; align-items: center; gap: 12px; background: var(--sunken); color: var(--ink); }
  .scan-result.ok { background: var(--chip-green-bg); color: var(--chip-green-ink); }
  .scan-result.late { background: var(--chip-amber-bg); color: var(--chip-amber-ink); }
  .scan-result.error, .scan-result.dup { background: var(--chip-red-bg); color: var(--chip-red-ink); }
  .scan-result small { display: block; font-size: 13px; font-weight: 600; opacity: .8; }
  .scan-counts { display: flex; gap: 26px; flex-wrap: wrap; }
  .scan-counts b { display: block; font-size: 30px; color: var(--ink); line-height: 1.1; }
  .scan-counts small { color: var(--muted); font-weight: 700; font-size: 12px; text-transform: uppercase; letter-spacing: .06em; }
  #recent li { animation: none; }
</style>
<div class="wrap page">
  <?php if ($sess['closed_at']): ?>
    <div class="notice info" style="margin-top:24px">Attendance for this class has ended. <a href="<?= url('7-attendance/attendance.php?session=' . $sess['id']) ?>">See the results</a>.</div>
  <?php else: ?>
  <div class="two-col" style="margin-top:24px">
    <section class="panel">
      <div class="panel-body">
        <div class="scan-view" id="view">
          <video id="video" playsinline muted></video>
          <div class="frame" hidden id="frame"></div>
          <div class="scan-idle" id="idle">
            <div style="font-size:18px;font-weight:700">Students hold their attendance card up to the camera</div>
            <div><button class="btn btn-gold btn-lg" type="button" id="start"><?= icon('play') ?> Start camera</button></div>
            <small id="cam-msg" style="opacity:.8">Your browser will ask to use the camera. Choose Allow.</small>
          </div>
        </div>
        <div class="scan-result" id="result" aria-live="assertive">Waiting for the first card…</div>
        <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin-top:14px">
          <label class="sr-only" for="camera">Camera</label>
          <select id="camera" hidden></select>
          <label class="check" style="margin:0"><input type="checkbox" id="sound" checked> Beep</label>
          <small class="muted">Tip: hold the card 20 to 40 cm from the camera, flat and in good light. Phone screens work best at full brightness.</small>
        </div>
      </div>
    </section>

    <div>
      <section class="panel">
        <div class="panel-body">
          <div class="scan-counts">
            <div><b id="n-in"><?= $c['present'] + $c['late'] ?></b><small>Checked in</small></div>
            <div><b id="n-late"><?= $c['late'] ?></b><small>Late</small></div>
            <div><b id="n-wait"><?= $c['pending'] ?></b><small>Not yet</small></div>
          </div>
          <form id="manual" style="margin-top:18px">
            <div class="field"><label for="student_no">USB scanner, or no card? Scan or type here</label>
              <div style="display:flex;gap:8px"><input id="student_no" name="student_no" placeholder="Student number or card code" autocomplete="off" style="flex:1">
              <button class="btn btn-red" type="submit"><?= icon('check') ?> Mark</button></div></div>
          </form>
          <form method="post" action="<?= url('7-attendance/attendance.php') ?>" style="margin-top:16px" onsubmit="return confirm('End attendance? Students who have not checked in will be marked absent.')"><?= csrf_field() ?>
            <input type="hidden" name="action" value="close"><input type="hidden" name="session" value="<?= (int)$sess['id'] ?>">
            <button class="btn btn-ghost" type="submit"><?= icon('check') ?> End attendance</button></form>
        </div>
      </section>
      <section class="panel" style="margin-top:24px">
        <div class="panel-head"><h2>Checked in</h2></div>
        <div class="panel-body">
          <ul class="today-list" id="recent">
            <?php if (!$recent): ?><li class="none"><div><b>No one yet</b><small>Names appear here as cards are scanned.</small></div></li><?php endif; ?>
            <?php foreach (array_slice($recent, 0, 30) as $r): ?>
              <li><?= att_chip($r['status']) ?><div><b><?= e("{$r['first_name']} {$r['last_name']}") ?></b><small><?= e($r['student_no']) ?> · <?= date('g:i a', strtotime($r['checked_in_at'])) ?></small></div></li>
            <?php endforeach; ?>
          </ul>
        </div>
      </section>
    </div>
  </div>
  <?php endif; ?>
</div>
<?php if (!$sess['closed_at']): ?>
<script src="<?= url('shared/js/qr-reader.js') ?>?v=1"></script>
<script>
(function () {
  var postUrl = <?= json_encode(url('7-attendance/scan.php?session=' . (int)$sess['id'])) ?>;
  var csrf = <?= json_encode(csrf_token()) ?>;
  var $ = function (id) { return document.getElementById(id); };
  var video = $('video'), view = $('view'), result = $('result'), canvas = document.createElement('canvas');
  var ctx = canvas.getContext('2d', { willReadFrequently: true });
  var stream = null, detector = null, busy = false, audio = null;

  if ('BarcodeDetector' in window && BarcodeDetector.getSupportedFormats) {
    BarcodeDetector.getSupportedFormats().then(function (f) { if (f.indexOf('qr_code') >= 0) detector = new BarcodeDetector({ formats: ['qr_code'] }); }).catch(function () {});
  }

  function beep(kind) {
    if (!$('sound').checked) return;
    try {
      audio = audio || new (window.AudioContext || window.webkitAudioContext)();
      var tones = kind === 'ok' ? [[880, 0, .12]] : kind === 'late' ? [[660, 0, .12], [880, .15, .12]] : [[220, 0, .25]];
      tones.forEach(function (t) {
        var o = audio.createOscillator(), g = audio.createGain();
        o.frequency.value = t[0]; o.connect(g); g.connect(audio.destination);
        g.gain.setValueAtTime(.18, audio.currentTime + t[1]); g.gain.exponentialRampToValueAtTime(.001, audio.currentTime + t[1] + t[2]);
        o.start(audio.currentTime + t[1]); o.stop(audio.currentTime + t[1] + t[2] + .02);
      });
    } catch (e) { /* no sound */ }
  }

  function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }

  function show(d) {
    var icons = { ok: '✓', late: '⏰', dup: '•', error: '✕' };
    result.className = 'scan-result ' + d.kind;
    result.innerHTML = '<span style="font-size:28px">' + (icons[d.kind] || '') + '</span><div>' + esc(d.message) +
      (d.student_no ? '<small>' + esc(d.student_no) + ' · ' + new Date().toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }) + '</small>' : '') + '</div>';
    view.className = 'scan-view hit-' + d.kind;
    setTimeout(function () { view.className = 'scan-view'; }, 900);
    beep(d.kind === 'ok' ? 'ok' : d.kind === 'late' ? 'late' : 'error');
    if (d.counts) {
      $('n-in').textContent = d.counts.present + d.counts.late;
      $('n-late').textContent = d.counts.late;
      $('n-wait').textContent = d.counts.pending;
    }
    if (d.kind === 'ok' || d.kind === 'late') {
      var list = $('recent'), none = list.querySelector('.none');
      if (none) none.remove();
      var li = document.createElement('li');
      li.innerHTML = '<span class="chip ' + (d.kind === 'late' ? 'amber' : 'green') + '">' + (d.kind === 'late' ? 'Late' : 'Present') + '</span><div><b>' + esc(d.name) + '</b><small>' + esc(d.student_no) + ' · just now</small></div>';
      list.insertBefore(li, list.firstChild);
    }
  }

  function send(fields) {
    busy = true;
    var body = new FormData();
    body.append('_csrf', csrf); body.append('action', 'scan');
    Object.keys(fields).forEach(function (k) { body.append(k, fields[k]); });
    return fetch(postUrl, { method: 'POST', body: body, credentials: 'same-origin' })
      .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
      .then(show)
      .catch(function () { show({ kind: 'error', message: 'Could not save. Check that the app is still running, then scan again.' }); })
      .then(function () { busy = false; });
  }

  var seen = {};
  function found(text) {
    // A card still in front of the camera is ignored until it has been out of sight for 10 seconds
    var now = Date.now(), last = seen[text];
    seen[text] = now;
    if (last && now - last < 10000) return;
    send({ text: text });
  }

  function scanFrame() {
    if (!stream) return;
    if (!busy && video.readyState >= 2 && video.videoWidth) {
      var scale = Math.min(1, 800 / video.videoWidth), w = Math.round(video.videoWidth * scale), h = Math.round(video.videoHeight * scale);
      if (canvas.width !== w) { canvas.width = w; canvas.height = h; }
      ctx.drawImage(video, 0, 0, w, h);
      if (detector) {
        detector.detect(canvas).then(function (codes) { if (codes.length) found(codes[0].rawValue); }).catch(function () { detector = null; });
      } else {
        var r = window.QRReader.decode(ctx.getImageData(0, 0, w, h).data, w, h);
        if (r) found(r.text);
      }
    }
    setTimeout(scanFrame, 120);
  }

  function start(deviceId) {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      $('cam-msg').textContent = 'The camera only works when this page is opened on this laptop as http://localhost:8080. Open it that way, or type student numbers on the right.';
      return;
    }
    if (stream) stream.getTracks().forEach(function (t) { t.stop(); });
    var video_ = deviceId ? { deviceId: { exact: deviceId } } : { width: { ideal: 1280 }, height: { ideal: 720 } };
    navigator.mediaDevices.getUserMedia({ video: video_, audio: false }).then(function (s) {
      stream = s; video.srcObject = s; video.play();
      $('idle').hidden = true; $('frame').hidden = false;
      result.className = 'scan-result'; result.textContent = 'Ready. Hold a card up to the camera.';
      return navigator.mediaDevices.enumerateDevices();
    }).then(function (devs) {
      if (!devs) return;
      var cams = devs.filter(function (d) { return d.kind === 'videoinput'; }), sel = $('camera');
      if (cams.length > 1) {
        var current = stream.getVideoTracks()[0].getSettings().deviceId;
        sel.innerHTML = cams.map(function (d, i) { return '<option value="' + esc(d.deviceId) + '"' + (d.deviceId === current ? ' selected' : '') + '>' + esc(d.label || 'Camera ' + (i + 1)) + '</option>'; }).join('');
        sel.hidden = false;
      }
      scanFrame();
    }).catch(function (e) {
      $('cam-msg').textContent = e && e.name === 'NotAllowedError'
        ? 'The camera was blocked. Click the camera icon in the address bar, allow it, then press Start camera again.'
        : 'No camera was found, or another app is using it. Close other apps that use the camera, then try again.';
    });
  }

  $('start').addEventListener('click', function () { start(); });
  $('camera').addEventListener('change', function () { start(this.value); });
  $('manual').addEventListener('submit', function (e) {
    e.preventDefault();
    var no = $('student_no').value.trim();
    if (!no || busy) return;
    // A USB/handheld QR scanner types the card code followed by Enter, so card codes land here too
    send(/^SA1-/i.test(no) ? { text: no } : { student_no: no }).then(function () { $('student_no').value = ''; $('student_no').focus(); });
  });

  // A USB scanner also works when nothing is focused: collect its fast keystrokes up to Enter
  var keys = '', lastKey = 0;
  document.addEventListener('keydown', function (e) {
    var t = e.target;
    if (t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.tagName === 'SELECT' || t.isContentEditable)) return;
    var now = Date.now();
    if (now - lastKey > 300) keys = '';
    lastKey = now;
    if (e.key === 'Enter') {
      if (/^SA1-/i.test(keys) && !busy) { e.preventDefault(); send({ text: keys }); }
      keys = '';
    } else if (e.key.length === 1) keys += e.key;
  });
})();
</script>
<?php endif;
page_footer();
