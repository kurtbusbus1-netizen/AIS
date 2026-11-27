<?php
require __DIR__ . '/../shared/admin_init.php';

$termId = (int)(input('term') ?: ($term['id'] ?? 0));
$selTerm = $termId ? q_one("SELECT * FROM terms WHERE id = ?", [$termId]) : null;
$errors = [];

if (is_post() && input('action') === 'create' && $selTerm) {
    $courseId = (int)input('course_id');
    $code = strtoupper(input('code'));
    $cap = input('capacity', '40');
    if (!q_val("SELECT id FROM courses WHERE id = ?", [$courseId])) $errors['course_id'] = 'Pick a course.';
    if (!preg_match('/^[A-Z0-9\-]{1,20}$/', $code)) $errors['code'] = 'Use letters, numbers, or dashes, like BSIT-2A.';
    elseif (q_val("SELECT id FROM sections WHERE course_id = ? AND term_id = ? AND code = ?", [$courseId, $termId, $code])) $errors['code'] = 'That section already exists for this course and term.';
    if (!ctype_digit($cap) || $cap < 1 || $cap > 500) $errors['capacity'] = 'Enter a class size from 1 to 500.';
    $days = (array)($_POST['days'] ?? []);
    if (!$errors) {
        tx_begin();
        q("INSERT INTO sections (course_id, term_id, code, instructor, room, capacity) VALUES (?, ?, ?, ?, ?, ?)", [$courseId, $termId, $code, input('instructor') ?: null, input('room') ?: null, (int)$cap]);
        $sid = (int)db()->lastInsertId();
        $meetErr = $days ? add_meetings($sid, $days, input('start_time'), input('end_time')) : [];
        if ($meetErr) {
            tx_rollback();
            $errors['schedule'] = implode(' ', $meetErr);
        } else {
            tx_commit();
            flash('ok', "Section $code created." . ($days ? '' : ' Add its meeting times next.'));
            redirect('4-classes-scheduling/section.php?id=' . $sid);
        }
    }
}

$search = input('q');
$rows = $selTerm ? term_sections($termId, $search !== '' ? '(c.code LIKE ? OR c.title LIKE ? OR s.code LIKE ? OR s.instructor LIKE ? OR s.room LIKE ?)' : '1', $search !== '' ? array_fill(0, 5, "%$search%") : []) : [];
$courseOpts = ['' => 'Choose a course'];
foreach (q_all("SELECT id, code, title, units FROM courses ORDER BY code") as $c) $courseOpts[$c['id']] = "{$c['code']} · {$c['title']} (" . units_fmt($c['units']) . " units)";
$noCourses = count($courseOpts) === 1;

page_header('Classes and schedules', 'admin');
page_hero('Classes', 'and schedules', $selTerm ? term_label($selTerm) . ' · ' . count($rows) . ' sections' : 'Add a term first',
    $selTerm ? '<button class="btn btn-red btn-lg" data-modal="newSection">' . icon('plus') . ' Offer a class</button>' : '<a class="btn btn-red btn-lg" href="' . url('6-terms-programs/terms.php') . '">Add a term</a>');
?>
<div class="wrap page">
  <section class="panel overlap">
    <div class="panel-head">
      <form class="inline-form" method="get" style="flex:1">
        <div class="field"><label for="term">Term</label><select id="term" name="term" onchange="this.form.submit()"><?= select_options(terms_map() ?: ['' => 'No terms'], $termId) ?></select></div>
        <div class="field" style="flex:2 1 240px"><label for="sq">Search</label><input id="sq" name="q" type="search" value="<?= e($search) ?>" placeholder="Course, section, instructor, or room"></div>
        <button class="btn btn-crimson"><?= icon('search') ?> Search</button>
      </form>
      <a class="btn btn-ghost" href="<?= url('4-classes-scheduling/rooms.php?term=' . $termId) ?>"><?= icon('grid') ?> Room schedule</a>
    </div>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Course</th><th>Section</th><th>Schedule</th><th>Room</th><th>Instructor</th><th>Enrolled</th></tr></thead>
      <tbody>
      <?php if (!$rows): ?><tr class="empty-row"><td colspan="6"><?= $selTerm ? ($search ? 'No classes match.' : 'No classes offered for this term yet.') : 'Create a term to start offering classes.' ?></td></tr>
      <?php else: foreach ($rows as $s): ?>
        <tr>
          <td><b style="color:var(--ink)"><?= e($s['course_code']) ?></b><br><small class="muted"><?= e($s['course_title']) ?></small></td>
          <td><a href="<?= url('4-classes-scheduling/section.php?id=' . $s['id']) ?>"><b><?= e($s['code']) ?></b></a></td>
          <td><?= $s['meetings'] ? e(meetings_text($s['meetings'])) : '<span class="chip amber">No schedule</span>' ?></td>
          <td><?= e($s['room'] ?: '—') ?></td>
          <td><?= e($s['instructor'] ?: '—') ?></td>
          <td class="cap"><?= (int)$s['enrolled'] ?> / <?= (int)$s['capacity'] ?><div class="bar"><i style="width:<?= $s['capacity'] ? min(100, round($s['enrolled'] / $s['capacity'] * 100)) : 0 ?>%"></i></div></td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table></div>
  </section>
</div>

<?php if ($selTerm): ?>
<div class="modal" id="newSection" role="dialog" aria-modal="true" aria-labelledby="newSectionTitle"<?= $errors ? ' data-open' : '' ?>>
  <div class="modal-box" style="width:min(720px,100%)">
    <div class="modal-head"><h2 id="newSectionTitle">Offer a class</h2><button class="btn btn-ghost btn-icon" data-close aria-label="Close"><?= icon('x') ?></button></div>
    <form method="post" novalidate>
      <?= csrf_field() ?><input type="hidden" name="action" value="create"><input type="hidden" name="term" value="<?= $termId ?>">
      <div class="modal-body" style="padding-top:18px">
        <?php if (isset($errors['schedule'])): ?><div class="notice bad" style="margin-top:0"><?= e($errors['schedule']) ?></div><?php endif; ?>
        <div class="form-grid">
          <div class="field full<?= inv($errors, 'course_id') ?>">
            <label for="course_id">Course</label>
            <div class="select-refresh">
              <select id="course_id" name="course_id"><?= select_options($courseOpts, $_POST['course_id'] ?? '') ?></select>
              <button type="button" class="btn btn-ghost" data-refresh-select="course_id" title="Reload the course list"><?= icon('refresh') ?> Refresh</button>
            </div>
            <?= field_err($errors, 'course_id') ?>
            <span class="hint" id="course_hint"><?= $noCourses ? 'No courses yet. ' : 'Missing a course? ' ?><a href="<?= url('3-courses-grades/courses.php') ?>" target="_blank" rel="noopener">Add a course</a> in a new tab, then press Refresh.</span>
          </div>
          <div class="field<?= inv($errors, 'code') ?>"><label for="code">Section</label><input id="code" name="code" value="<?= old('code') ?>" placeholder="BSIT-2A"><?= field_err($errors, 'code') ?></div>
          <div class="field<?= inv($errors, 'capacity') ?>"><label for="capacity">Class size</label><input id="capacity" name="capacity" type="number" min="1" value="<?= old('capacity', '40') ?>"><?= field_err($errors, 'capacity') ?></div>
          <div class="field"><label for="instructor">Instructor</label><input id="instructor" name="instructor" value="<?= old('instructor') ?>" placeholder="Prof. Santos"></div>
          <div class="field"><label for="room">Room</label><input id="room" name="room" value="<?= old('room') ?>" placeholder="Lab 2"></div>
          <div class="field full"><label>Meeting days (optional, you can add more later)</label><?= day_checkboxes(array_map('intval', (array)($_POST['days'] ?? []))) ?></div>
          <div class="field"><label for="start_time">Start time</label><input id="start_time" name="start_time" type="time" value="<?= old('start_time', '08:00') ?>"></div>
          <div class="field"><label for="end_time">End time</label><input id="end_time" name="end_time" type="time" value="<?= old('end_time', '09:30') ?>"></div>
        </div>
        <p class="muted" style="font-size:13px;margin-bottom:0">The system blocks times when the same room or instructor is already booked.</p>
      </div>
      <div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Cancel</button><button class="btn btn-red">Create section</button></div>
    </form>
  </div>
</div>
<?php endif; ?>
<?php page_footer();
