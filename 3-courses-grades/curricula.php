<?php
// Curricula: each program can have several versions (for example BSIT 2024), each listing its courses by year and semester.
require __DIR__ . '/../shared/admin_init.php';
$cid = (int)input('id');

if (is_post()) {
    switch (input('action')) {
        case 'create':
            $prog = (int)input('program_id'); $name = input('name'); $yr = (int)input('effective_year');
            if (!$prog || mb_strlen($name) < 2 || $yr < 2000) { flash('error', 'Pick a program, a name, and the first school year it applies to.'); redirect('3-courses-grades/curricula.php'); }
            if (q_val("SELECT id FROM curricula WHERE program_id = ? AND name = ?", [$prog, $name])) { flash('error', 'That program already has a curriculum with this name.'); redirect('3-courses-grades/curricula.php'); }
            q("INSERT INTO curricula (program_id, name, effective_year) VALUES (?, ?, ?)", [$prog, $name, $yr]);
            $new = (int)db()->lastInsertId();
            if ($from = (int)input('copy_from')) q("INSERT INTO curriculum_courses (curriculum_id, course_id, year_level, semester) SELECT ?, course_id, year_level, semester FROM curriculum_courses WHERE curriculum_id = ?", [$new, $from]);
            audit('curriculum_created', 'curriculum', $new, ['name' => $name]);
            flash('ok', "Curriculum $name created.");
            redirect('3-courses-grades/curricula.php?id=' . $new);
        case 'add':
            $course = (int)input('course_id'); $yl = (int)input('year_level'); $sem = input('semester');
            if ($cid && $course && $yl >= 1 && $yl <= 6 && in_array($sem, ['1st', '2nd', 'Summer'], true)) {
                q("INSERT INTO curriculum_courses (curriculum_id, course_id, year_level, semester) VALUES (?, ?, ?, ?)
                   ON CONFLICT (curriculum_id, course_id) DO UPDATE SET year_level = excluded.year_level, semester = excluded.semester", [$cid, $course, $yl, $sem]);
                flash('ok', 'Course added to the curriculum.');
            }
            redirect('3-courses-grades/curricula.php?id=' . $cid);
        case 'remove':
            q("DELETE FROM curriculum_courses WHERE id = ? AND curriculum_id = ?", [(int)input('item'), $cid]);
            flash('ok', 'Removed from the curriculum.');
            redirect('3-courses-grades/curricula.php?id=' . $cid);
        case 'assign':
            $n = q("UPDATE students SET curriculum_id = ? WHERE program_id = (SELECT program_id FROM curricula WHERE id = ?) AND curriculum_id IS NULL AND status = 'active'", [$cid, $cid])->rowCount();
            audit('curriculum_assigned', 'curriculum', $cid, ['students' => $n]);
            flash('ok', "Assigned to $n active student" . ($n === 1 ? '' : 's') . ' who had no curriculum.');
            redirect('3-courses-grades/curricula.php?id=' . $cid);
    }
}

$list = q_all("SELECT c.*, p.code AS program_code, (SELECT COUNT(*) FROM curriculum_courses x WHERE x.curriculum_id = c.id) AS n,
                      (SELECT COALESCE(SUM(co.units),0) FROM curriculum_courses x JOIN courses co ON co.id = x.course_id WHERE x.curriculum_id = c.id) AS units,
                      (SELECT COUNT(*) FROM students s WHERE s.curriculum_id = c.id) AS students
               FROM curricula c JOIN programs p ON p.id = c.program_id ORDER BY p.code, c.effective_year DESC");
$cur = $cid ? q_one("SELECT c.*, p.code AS program_code FROM curricula c JOIN programs p ON p.id = c.program_id WHERE c.id = ?", [$cid]) : null;
$items = $cur ? q_all("SELECT x.id, x.year_level, x.semester, co.code, co.title, co.units FROM curriculum_courses x JOIN courses co ON co.id = x.course_id
                       WHERE x.curriculum_id = ? ORDER BY x.year_level, CASE x.semester WHEN '1st' THEN 1 WHEN '2nd' THEN 2 ELSE 3 END, co.code", [$cid]) : [];
$courseOpts = ['' => 'Choose a course'];
if ($cur) foreach (q_all("SELECT id, code, title FROM courses WHERE program_id IS NULL OR program_id = ? ORDER BY code", [$cur['program_id']]) as $c) $courseOpts[$c['id']] = "{$c['code']} · {$c['title']}";

page_header('Curricula', 'admin');
page_hero('Curricula', $cur ? '· ' . $cur['name'] : '', $cur ? count($items) . ' courses · ' . units_fmt(array_sum(array_column($items, 'units'))) . ' units · effective SY ' . $cur['effective_year'] : 'Program study plans used for checklists and graduation evaluation',
    $cur ? '<a class="btn btn-outline-light" href="' . url('3-courses-grades/curricula.php') . '">' . icon('left') . ' All curricula</a>' : '<button class="btn btn-gold" data-modal="curModal">' . icon('plus') . ' New curriculum</button>');
?>
<div class="wrap page">
<?php if (!$cur): ?>
  <section class="panel overlap" style="margin-top:-56px">
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Curriculum</th><th>Program</th><th>Effective</th><th class="num">Courses</th><th class="num">Units</th><th class="num">Students</th></tr></thead>
      <tbody>
      <?php if (!$list): ?><tr class="empty-row"><td colspan="6">No curricula yet. Create one for each program.</td></tr>
      <?php else: foreach ($list as $c): ?>
        <tr><td><a href="<?= url('3-courses-grades/curricula.php?id=' . $c['id']) ?>"><b style="color:var(--ink)"><?= e($c['name']) ?></b></a></td><td><?= e($c['program_code']) ?></td><td>SY <?= (int)$c['effective_year'] ?></td>
          <td class="num"><?= (int)$c['n'] ?></td><td class="num"><?= units_fmt($c['units']) ?></td><td class="num"><?= (int)$c['students'] ?></td></tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table></div>
  </section>
  <div class="modal" id="curModal" role="dialog" aria-modal="true" aria-labelledby="curT">
    <div class="modal-box" style="width:min(560px,100%)">
      <div class="modal-head"><h2 id="curT">New curriculum</h2><button type="button" class="btn btn-ghost btn-icon" data-close aria-label="Close"><?= icon('x') ?></button></div>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="create">
        <div class="modal-body" style="padding-top:18px"><div class="form-grid">
          <div class="field"><label for="program_id">Program</label><select id="program_id" name="program_id"><?= select_options(programs_map(), '') ?></select></div>
          <div class="field"><label for="effective_year">First school year</label><input id="effective_year" name="effective_year" inputmode="numeric" value="<?= date('Y') ?>"></div>
          <div class="field full"><label for="name">Name</label><input id="name" name="name" placeholder="BSIT 2026"></div>
          <div class="field full"><label for="copy_from">Copy courses from (optional)</label><select id="copy_from" name="copy_from"><?= select_options(['' => 'Start empty'] + array_column(array_map(fn($c) => ['id' => $c['id'], 'l' => "{$c['program_code']} · {$c['name']}"], $list), 'l', 'id'), '') ?></select></div>
        </div></div>
        <div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Cancel</button><button class="btn btn-red"><?= icon('plus') ?> Create</button></div>
      </form>
    </div>
  </div>
<?php else: ?>
  <div class="two-col overlap">
    <section class="panel">
      <div class="panel-head"><h2>Courses by term</h2></div>
      <div class="table-wrap"><table class="data">
        <thead><tr><th>Year</th><th>Semester</th><th>Course</th><th class="num">Units</th><th></th></tr></thead>
        <tbody>
        <?php if (!$items): ?><tr class="empty-row"><td colspan="5">No courses yet. Add them on the right.</td></tr>
        <?php else: foreach ($items as $i): ?>
          <tr><td><?= (int)$i['year_level'] ?></td><td><?= e($i['semester']) ?></td><td><b style="color:var(--ink)"><?= e($i['code']) ?></b><br><small class="muted"><?= e($i['title']) ?></small></td><td class="num"><?= units_fmt($i['units']) ?></td>
            <td class="num"><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="id" value="<?= $cid ?>"><input type="hidden" name="item" value="<?= $i['id'] ?>"><button class="btn btn-ghost btn-sm btn-icon" aria-label="Remove <?= e($i['code']) ?>"><?= icon('x') ?></button></form></td></tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table></div>
    </section>
    <div>
      <section class="panel">
        <div class="panel-head"><h2>Add a course</h2></div>
        <form method="post" class="panel-body"><?= csrf_field() ?><input type="hidden" name="action" value="add"><input type="hidden" name="id" value="<?= $cid ?>">
          <div class="field"><label for="course_id">Course</label><select id="course_id" name="course_id" required><?= select_options($courseOpts, '') ?></select></div>
          <div class="form-grid" style="margin-top:12px">
            <div class="field"><label for="year_level">Year</label><select id="year_level" name="year_level"><?= select_options([1 => '1st year', 2 => '2nd year', 3 => '3rd year', 4 => '4th year', 5 => '5th year'], 1) ?></select></div>
            <div class="field"><label for="semester">Semester</label><select id="semester" name="semester"><?= select_options(['1st' => '1st', '2nd' => '2nd', 'Summer' => 'Summer'], '1st') ?></select></div>
          </div>
          <div class="form-actions"><button class="btn btn-red btn-sm"><?= icon('plus') ?> Add</button></div>
        </form>
      </section>
      <section class="panel" style="margin-top:24px">
        <div class="panel-head"><h2>Students</h2></div>
        <form method="post" class="panel-body"><?= csrf_field() ?><input type="hidden" name="action" value="assign"><input type="hidden" name="id" value="<?= $cid ?>">
          <p style="margin-top:0"><?= (int)q_val("SELECT COUNT(*) FROM students WHERE curriculum_id = ?", [$cid]) ?> students follow this curriculum. Set one student's curriculum on their record, or assign it to every active <?= e($cur['program_code']) ?> student who has none yet.</p>
          <button class="btn btn-ghost btn-sm"><?= icon('users') ?> Assign to unassigned students</button>
        </form>
      </section>
    </div>
  </div>
<?php endif; ?>
</div>
<?php page_footer();
