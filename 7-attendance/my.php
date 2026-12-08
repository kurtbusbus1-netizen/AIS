<?php
// A student's own attendance: totals per class this term and every recorded meeting.
require __DIR__ . '/../shared/student_init.php';
require __DIR__ . '/../shared/attendance.php';

if (is_post()) {
    verify_csrf();
    if (input('action') === 'reissue') {
        att_card_reissue((int)$student['id']);
        flash('ok', 'You have a new attendance code. Your old code and any printed card no longer work.');
    }
    redirect('7-attendance/my.php');
}

$termId = (int)(input('term') ?: ($term['id'] ?? 0));
$terms = [];
foreach (q_all("SELECT DISTINCT t.* FROM terms t JOIN sections s ON s.term_id = t.id JOIN enrollments en ON en.section_id = s.id AND en.student_id = ? ORDER BY t.start_date DESC", [$student['id']]) as $t) $terms[$t['id']] = term_label($t);
if ($termId && !isset($terms[$termId]) && $terms) $termId = (int)array_key_first($terms);

$classes = $termId ? q_all("SELECT s.id, s.code, s.instructor, c.code AS course_code, c.title AS course_title,
                                   SUM(CASE WHEN r.status = 'present' THEN 1 ELSE 0 END) AS present,
                                   SUM(CASE WHEN r.status = 'late' THEN 1 ELSE 0 END) AS late,
                                   SUM(CASE WHEN r.status = 'absent' THEN 1 ELSE 0 END) AS absent,
                                   SUM(CASE WHEN r.status = 'excused' THEN 1 ELSE 0 END) AS excused
                            FROM enrollments en JOIN sections s ON s.id = en.section_id JOIN courses c ON c.id = s.course_id
                            LEFT JOIN attendance_sessions a ON a.section_id = s.id
                            LEFT JOIN attendance_records r ON r.session_id = a.id AND r.student_id = en.student_id
                            WHERE en.student_id = ? AND s.term_id = ? AND en.status = 'enrolled'
                            GROUP BY s.id ORDER BY c.code", [$student['id'], $termId]) : [];
$history = $termId ? q_all("SELECT a.meeting_date, a.started_at, a.topic, a.closed_at, c.code AS course_code, s.code AS section_code, r.status, r.method, r.checked_in_at
                            FROM attendance_sessions a JOIN sections s ON s.id = a.section_id JOIN courses c ON c.id = s.course_id
                            JOIN enrollments en ON en.section_id = s.id AND en.student_id = ?
                            LEFT JOIN attendance_records r ON r.session_id = a.id AND r.student_id = en.student_id
                            WHERE s.term_id = ? AND (en.status = 'enrolled' OR r.id IS NOT NULL)
                            ORDER BY a.meeting_date DESC, a.started_at DESC LIMIT 200", [$student['id'], $termId]) : [];
$tot = ['present' => 0, 'late' => 0, 'absent' => 0, 'excused' => 0];
foreach ($classes as $c) foreach ($tot as $k => $_) $tot[$k] += (int)$c[$k];
$overall = att_rate($tot['present'], $tot['late'], $tot['absent']);

page_header('My attendance', 'student');
page_hero('My', 'attendance', $termId ? ($terms[$termId] ?? '') : 'You have no classes yet',
    '<a class="btn btn-red btn-lg" href="' . url('7-attendance/checkin.php') . '">' . icon('check') . ' Check in</a>');
?>
<div class="wrap page">
  <div class="stats">
    <div class="stat"><small>Attendance</small><b><?= $overall === null ? '—' : $overall . '%' ?></b><span>present or late, all classes</span></div>
    <div class="stat"><small>Present</small><b><?= $tot['present'] ?></b><span>on time</span></div>
    <div class="stat"><small>Late</small><b><?= $tot['late'] ?></b><span>checked in after the cut-off</span></div>
    <div class="stat"><small>Absent</small><b><?= $tot['absent'] ?></b><span><?= $tot['excused'] ?> excused not counted</span></div>
  </div>

  <?php $card = q_one("SELECT s.*, p.code AS program_code FROM students s LEFT JOIN programs p ON p.id = s.program_id WHERE s.id = ?", [$student['id']]); ?>
  <section class="panel" style="margin-top:24px">
    <div class="panel-head"><div><h2>My attendance card</h2><p class="muted" style="margin:2px 0 0;font-size:13px">Show this code to your teacher's webcam to check in. It works in all your classes.</p></div></div>
    <div class="panel-body" style="display:flex;gap:24px;align-items:center;flex-wrap:wrap">
      <div id="my-card" style="width:220px;height:220px;background:#fff;border-radius:12px;padding:4px;flex:none"><?= QrCode::svg(att_card_payload($card), 'My attendance card') ?></div>
      <div style="max-width:420px">
        <p style="margin-top:0"><b><?= e($card['first_name'] . ' ' . $card['last_name']) ?></b><br><span class="muted"><?= e($card['student_no']) ?></span></p>
        <p class="muted" style="font-size:14px">Save it to your phone so you can show it without internet. Turn the screen brightness up when scanning. Keep it to yourself: anyone with this code can check in as you.</p>
        <div style="display:flex;gap:10px;flex-wrap:wrap">
          <button class="btn btn-red" type="button" id="save-card"><?= icon('download') ?> Save as image</button>
          <form method="post" class="inline" onsubmit="return confirm('Make a new code? Your old code and any printed card will stop working.')"><?= csrf_field() ?>
            <input type="hidden" name="action" value="reissue"><button class="btn btn-ghost" type="submit"><?= icon('refresh') ?> Make a new code</button></form>
        </div>
      </div>
    </div>
  </section>
  <script>
  document.getElementById('save-card').addEventListener('click', function () {
    var svg = document.querySelector('#my-card svg'), img = new Image(), name = <?= json_encode($card['first_name'] . ' ' . $card['last_name']) ?>, no = <?= json_encode($card['student_no']) ?>;
    img.onload = function () {
      var c = document.createElement('canvas'), x = c.getContext('2d');
      c.width = 600; c.height = 720; x.fillStyle = '#fff'; x.fillRect(0, 0, 600, 720);
      x.imageSmoothingEnabled = false; x.drawImage(img, 30, 20, 540, 540);
      x.fillStyle = '#111'; x.textAlign = 'center'; x.font = 'bold 34px system-ui, sans-serif'; x.fillText(name, 300, 610);
      x.font = '28px system-ui, sans-serif'; x.fillStyle = '#555'; x.fillText(no + ' · Attendance card', 300, 660);
      var a = document.createElement('a'); a.href = c.toDataURL('image/png'); a.download = 'attendance-card-' + no + '.png';
      document.body.appendChild(a); a.click(); a.remove();
    };
    img.src = 'data:image/svg+xml;base64,' + btoa(new XMLSerializer().serializeToString(svg));
  });
  </script>

  <section class="panel" style="margin-top:24px">
    <div class="panel-head"><h2>By class</h2>
      <?php if (count($terms) > 1): ?><form class="panel-tools" method="get"><label class="sr-only" for="term">Term</label><select id="term" name="term" onchange="this.form.submit()"><?= select_options($terms, $termId) ?></select></form><?php endif; ?></div>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Class</th><th class="num">Present</th><th class="num">Late</th><th class="num">Absent</th><th class="num">Excused</th><th class="num">Attendance</th></tr></thead>
      <tbody>
      <?php if (!$classes): ?><tr class="empty-row"><td colspan="6">You aren't enrolled in any classes this term.</td></tr>
      <?php else: foreach ($classes as $c): $rate = att_rate((int)$c['present'], (int)$c['late'], (int)$c['absent']); ?>
        <tr><td><b style="color:var(--ink)"><?= e("{$c['course_code']} {$c['code']}") ?></b><br><small class="muted"><?= e($c['course_title']) ?> · <?= e($c['instructor'] ?: 'TBA') ?></small></td>
            <td class="num"><?= (int)$c['present'] ?></td><td class="num"><?= (int)$c['late'] ?></td><td class="num"><?= (int)$c['absent'] ?></td><td class="num"><?= (int)$c['excused'] ?></td>
            <td class="num"><?= att_rate_html($rate) ?><?php if ($rate !== null && $rate < ATT_LOW_RATE): ?><br><small style="color:var(--chip-red-ink)">Talk to your instructor</small><?php endif; ?></td></tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table></div>
  </section>

  <section class="panel" style="margin-top:24px">
    <div class="panel-head"><h2>Every meeting</h2></div>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Date</th><th>Class</th><th>Status</th><th>Checked in</th></tr></thead>
      <tbody>
      <?php if (!$history): ?><tr class="empty-row"><td colspan="4">No attendance has been taken in your classes yet.</td></tr>
      <?php else: foreach ($history as $h): ?>
        <tr><td><b style="color:var(--ink)"><?= fmt_date($h['meeting_date'], 'D, M j') ?></b><?= $h['topic'] ? '<br><small class="muted">' . e($h['topic']) . '</small>' : '' ?></td>
            <td><?= e("{$h['course_code']} {$h['section_code']}") ?></td>
            <td><?= $h['status'] ? att_chip($h['status']) : ($h['closed_at'] ? att_chip('absent') : '<span class="chip gray">Open now</span>') ?></td>
            <td><small class="muted"><?= $h['checked_in_at'] ? date('g:i a', strtotime($h['checked_in_at'])) . ' · ' . e(ATT_METHOD[$h['method']] ?? '') : '' ?></small></td></tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table></div>
  </section>
</div>
<?php page_footer();
