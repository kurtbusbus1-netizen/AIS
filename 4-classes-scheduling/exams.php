<?php
// Midterm and final exam schedule. The registrar sets dates and rooms; students and instructors see their own.
require __DIR__ . '/../shared/bootstrap.php';
require __DIR__ . '/../shared/academics.php';
$user = require_role(['student', 'instructor', 'chair', 'admin', 'super_admin']);
verify_csrf();
$term = current_term();
$isRegistrar = in_array($user['role'], ['admin', 'super_admin'], true);
$kind = input('kind') === 'midterm' ? 'midterm' : 'final';

if ($isRegistrar && is_post() && input('action') === 'save' && $term) {
    $n = 0; $bad = [];
    foreach ((array)($_POST['exam'] ?? []) as $secId => $x) {
        $d = trim((string)($x['date'] ?? '')); $a = trim((string)($x['start'] ?? '')); $b = trim((string)($x['end'] ?? '')); $room = trim((string)($x['room'] ?? ''));
        if ($d === '' && $a === '') { $n += q("DELETE FROM exam_schedules WHERE section_id = ? AND kind = ?", [(int)$secId, $kind])->rowCount(); continue; }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || !preg_match('/^\d{2}:\d{2}$/', $a) || !preg_match('/^\d{2}:\d{2}$/', $b) || $b <= $a) { $bad[] = (int)$secId; continue; }
        q("INSERT INTO exam_schedules (section_id, kind, exam_date, start_time, end_time, room) VALUES (?, ?, ?, ?, ?, ?)
           ON CONFLICT (section_id, kind) DO UPDATE SET exam_date = excluded.exam_date, start_time = excluded.start_time, end_time = excluded.end_time, room = excluded.room",
          [(int)$secId, $kind, $d, "$a:00", "$b:00", $room ?: null]);
        $n++;
    }
    // Room double-booking check
    $clash = q_all("SELECT a.room, a.exam_date FROM exam_schedules a JOIN exam_schedules b ON a.id < b.id AND a.kind = b.kind AND a.room = b.room COLLATE NOCASE AND a.exam_date = b.exam_date
                    AND a.start_time < b.end_time AND b.start_time < a.end_time JOIN sections s ON s.id = a.section_id WHERE s.term_id = ? AND a.kind = ? AND a.room IS NOT NULL", [$term['id'], $kind]);
    audit('exam_schedule_saved', 'term', (int)$term['id'], ['kind' => $kind, 'rows' => $n]);
    if ($bad) flash('error', count($bad) . ' row(s) were skipped: give a date, a start time, and a later end time.');
    if ($clash) flash('error', 'Room double-booked: ' . implode(', ', array_unique(array_map(fn($c) => "{$c['room']} on " . fmt_date($c['exam_date'], 'M j'), $clash))) . '.');
    flash('ok', "Saved the $kind exam schedule.");
    redirect('4-classes-scheduling/exams.php?kind=' . $kind);
}

if (!$term) { page_header('Exam schedule', area_for($user)); page_hero('Exam', 'schedule', 'There is no active term.'); page_footer(); exit; }

$scope = '1'; $p = [$term['id']];
if ($user['role'] === 'student') {
    $st = current_student();
    $scope = "s.id IN (SELECT section_id FROM enrollments WHERE student_id = ? AND status = 'enrolled')"; $p[] = $st['id'] ?? 0;
} elseif (!$isRegistrar) { $scope = 's.instructor_user_id = ?'; $p[] = $user['id']; }
$rows = q_all("SELECT s.id, s.code, s.room AS class_room, s.instructor, c.code AS course_code, c.title AS course_title,
                      m.exam_date AS m_date, m.start_time AS m_start, m.end_time AS m_end, m.room AS m_room,
                      f.exam_date AS f_date, f.start_time AS f_start, f.end_time AS f_end, f.room AS f_room
               FROM sections s JOIN courses c ON c.id = s.course_id
               LEFT JOIN exam_schedules m ON m.section_id = s.id AND m.kind = 'midterm'
               LEFT JOIN exam_schedules f ON f.section_id = s.id AND f.kind = 'final'
               WHERE s.term_id = ? AND $scope ORDER BY COALESCE(" . ($kind === 'midterm' ? 'm.exam_date' : 'f.exam_date') . ", '9999'), c.code, s.code", $p);
$k = $kind === 'midterm' ? 'm' : 'f';

page_header('Exam schedule', area_for($user));
page_hero(ucfirst($kind), 'exams', term_label($term) . ($isRegistrar ? ' · leave a row blank for no exam' : ''),
    '<a class="btn ' . ($kind === 'midterm' ? 'btn-gold' : 'btn-outline-light') . '" href="' . url('4-classes-scheduling/exams.php?kind=midterm') . '">Midterm</a> <a class="btn ' . ($kind === 'final' ? 'btn-gold' : 'btn-outline-light') . '" href="' . url('4-classes-scheduling/exams.php?kind=final') . '">Final</a> <button class="btn btn-outline-light" data-print>' . icon('print') . ' Print</button>');
?>
<div class="wrap page">
  <section class="panel overlap" style="margin-top:-56px">
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="kind" value="<?= $kind ?>">
    <?php if ($isRegistrar): ?><div class="panel-head"><h2>All classes</h2><button class="btn btn-red"><?= icon('check') ?> Save schedule</button></div><?php endif; ?>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Class</th><th>Date</th><th>Time</th><th>Room</th></tr></thead>
      <tbody>
      <?php if (!$rows): ?><tr class="empty-row"><td colspan="4"><?= $user['role'] === 'student' ? "You're not enrolled in any classes this term." : 'No classes to show.' ?></td></tr>
      <?php else: foreach ($rows as $r): $has = $r[$k . '_date']; ?>
        <tr>
          <td><b style="color:var(--ink)"><?= e($r['course_code']) ?> <?= e($r['code']) ?></b><br><small class="muted"><?= e($r['course_title']) ?> · <?= e($r['instructor'] ?: 'TBA') ?></small></td>
          <?php if ($isRegistrar): $nm = 'exam[' . $r['id'] . ']'; ?>
            <td><label class="sr-only" for="d<?= $r['id'] ?>">Date</label><input id="d<?= $r['id'] ?>" type="date" name="<?= $nm ?>[date]" value="<?= e($r[$k . '_date']) ?>"></td>
            <td style="white-space:nowrap"><label class="sr-only" for="a<?= $r['id'] ?>">Start</label><input id="a<?= $r['id'] ?>" type="time" name="<?= $nm ?>[start]" value="<?= e(substr((string)$r[$k . '_start'], 0, 5)) ?>" style="width:120px"> to <label class="sr-only" for="b<?= $r['id'] ?>">End</label><input id="b<?= $r['id'] ?>" type="time" name="<?= $nm ?>[end]" value="<?= e(substr((string)$r[$k . '_end'], 0, 5)) ?>" style="width:120px"></td>
            <td><label class="sr-only" for="r<?= $r['id'] ?>">Room</label><input id="r<?= $r['id'] ?>" name="<?= $nm ?>[room]" list="room-list" value="<?= e($r[$k . '_room'] ?? $r['class_room']) ?>" style="width:130px"></td>
          <?php else: ?>
            <td><?= $has ? '<b style="color:var(--ink)">' . e(fmt_date($has, 'D, M j')) . '</b>' : '<span class="chip gray">Not scheduled</span>' ?></td>
            <td><?= $has ? e(fmt_range($r[$k . '_start'], $r[$k . '_end'])) : '' ?></td>
            <td><?= $has ? e($r[$k . '_room'] ?: $r['class_room'] ?: 'TBA') : '' ?></td>
          <?php endif; ?>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table></div>
    <?php if ($isRegistrar) echo rooms_datalist(); ?>
    </form>
  </section>
</div>
<?php page_footer();
