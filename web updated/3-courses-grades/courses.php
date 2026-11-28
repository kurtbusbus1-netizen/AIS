<?php
require __DIR__ . '/../shared/admin_init.php';

$editId = (int)input('edit');
$editing = $editId ? q_one("SELECT * FROM courses WHERE id = ?", [$editId]) : null;
$errors = [];

if (is_post()) {
    $action = input('action');
    if ($action === 'save') {
        $id = (int)input('id');
        $d = ['code' => strtoupper(input('code')), 'title' => input('title'), 'units' => input('units'), 'program_id' => input('program_id'), 'description' => input('description')];
        $pre = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['prereqs'] ?? [])), fn($p) => $p && $p !== $id)));
        if (!preg_match('/^[A-Z0-9\-\s]{2,20}$/', $d['code'])) $errors['code'] = 'Use 2 to 20 letters or numbers.';
        elseif (q_val("SELECT id FROM courses WHERE code = ? AND id <> ?", [$d['code'], $id])) $errors['code'] = 'That course code already exists.';
        if ($d['title'] === '') $errors['title'] = 'Enter a course title.';
        if (!is_numeric($d['units']) || $d['units'] <= 0 || $d['units'] > 12) $errors['units'] = 'Enter units between 0.5 and 12.';
        $prog = ctype_digit($d['program_id']) ? (int)$d['program_id'] : null;
        if (!$errors) {
            tx_begin();
            if ($id) {
                q("UPDATE courses SET code=?, title=?, units=?, program_id=?, description=? WHERE id=?", [$d['code'], $d['title'], $d['units'], $prog, $d['description'] ?: null, $id]);
                q("DELETE FROM course_prerequisites WHERE course_id = ?", [$id]);
            } else {
                q("INSERT INTO courses (code, title, units, program_id, description) VALUES (?, ?, ?, ?, ?)", [$d['code'], $d['title'], $d['units'], $prog, $d['description'] ?: null]);
                $id = (int)db()->lastInsertId();
            }
            foreach ($pre as $p) q("INSERT INTO course_prerequisites (course_id, prereq_course_id) VALUES (?, ?)", [$id, $p]);
            tx_commit();
            flash('ok', "Saved {$d['code']}.");
            redirect('3-courses-grades/courses.php');
        }
        $editing = $id ? q_one("SELECT * FROM courses WHERE id = ?", [$id]) : null;
    }
    if ($action === 'delete') {
        $c = q_one("SELECT * FROM courses WHERE id = ?", [(int)input('id')]);
        $used = $c ? (int)q_val("SELECT COUNT(*) FROM sections WHERE course_id = ?", [$c['id']]) : 0;
        if (!$c) flash('error', 'Course not found.');
        elseif ($used) flash('error', "{$c['code']} has $used class section" . ($used === 1 ? '' : 's') . '. Remove those first to protect student records.');
        else { q("DELETE FROM courses WHERE id = ?", [$c['id']]); flash('ok', "Deleted {$c['code']}."); }
        redirect('3-courses-grades/courses.php');
    }
}

$search = input('q');
$courses = q_all("SELECT c.*, p.code AS program_code, (SELECT COUNT(*) FROM sections s WHERE s.course_id = c.id) AS section_count
                  FROM courses c LEFT JOIN programs p ON p.id = c.program_id
                  WHERE (? = '' OR c.code LIKE ? OR c.title LIKE ?) ORDER BY c.code", [$search, "%$search%", "%$search%"]);
$prereqs = [];
foreach (q_all("SELECT p.course_id, c.code FROM course_prerequisites p JOIN courses c ON c.id = p.prereq_course_id ORDER BY c.code") as $p) $prereqs[$p['course_id']][] = $p['code'];
$allCourses = [];
foreach (q_all("SELECT id, code, title FROM courses ORDER BY code") as $c) if (!$editing || $c['id'] != $editing['id']) $allCourses[$c['id']] = "{$c['code']} · {$c['title']}";
$selectedPre = $editing ? array_map('intval', array_column(q_all("SELECT prereq_course_id FROM course_prerequisites WHERE course_id = ?", [$editing['id']]), 'prereq_course_id')) : [];
if (isset($_POST['prereqs'])) $selectedPre = array_map('intval', (array)$_POST['prereqs']);
$v = fn($k) => e($_POST[$k] ?? ($editing[$k] ?? ($k === 'units' ? '3' : '')));

page_header('Courses', 'admin');
page_hero('Courses', 'and grades', count($courses) . ' course' . (count($courses) === 1 ? '' : 's'));
?>
<?php
  $openCourse = $editing || $errors || input('new');
  $closeCourse = $editing
      ? '<a class="btn btn-ghost btn-icon" href="' . url('3-courses-grades/courses.php') . '" aria-label="Close">' . icon('x') . '</a>'
      : '<button type="button" class="btn btn-ghost btn-icon" data-close aria-label="Close">' . icon('x') . '</button>';
?>
<div class="wrap page">
  <?php courses_grades_tabs('courses'); ?>
  <section class="panel" style="margin-top:24px">
    <div class="panel-head">
      <div><h2>All courses</h2><p class="muted" style="margin:2px 0 0;font-size:13px">Courses tied to a program are only open to that program's students. Leave the program empty for general education.</p></div>
      <div class="panel-tools">
        <form class="panel-tools" method="get"><label class="sr-only" for="cq">Search courses</label><input id="cq" name="q" type="search" value="<?= e($search) ?>" placeholder="Code or title"><button class="btn btn-crimson" aria-label="Search"><?= icon('search') ?></button></form>
        <button class="btn btn-red" data-modal="courseModal"><?= icon('plus') ?> Add course</button>
      </div>
    </div>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Code</th><th>Title</th><th class="num">Units</th><th>Prerequisites</th><th>Program</th><th style="text-align:right">Actions</th></tr></thead>
      <tbody>
      <?php if (!$courses): ?><tr class="empty-row"><td colspan="6"><?= $search ? 'No courses match.' : 'No courses yet. Press <b>Add course</b> to add one.' ?></td></tr>
      <?php else: foreach ($courses as $c): ?>
        <tr>
          <td><b style="color:var(--ink)"><?= e($c['code']) ?></b></td>
          <td><?= e($c['title']) ?><br><small class="muted"><?= (int)$c['section_count'] ?> class<?= $c['section_count'] == 1 ? '' : 'es' ?> offered</small></td>
          <td class="num"><?= units_fmt($c['units']) ?></td>
          <td><?= isset($prereqs[$c['id']]) ? e(implode(', ', $prereqs[$c['id']])) : '<span class="muted">None</span>' ?></td>
          <td><?= $c['program_code'] ? '<span class="program-code">' . e($c['program_code']) . '</span>' : '<span class="chip gray">General education</span>' ?></td>
          <td><div class="row-actions">
            <a class="btn btn-ghost btn-sm" href="<?= url('3-courses-grades/courses.php?edit=' . $c['id']) ?>"><?= icon('edit') ?> Edit</a>
            <form method="post" class="inline" data-confirm="Delete <?= e($c['code']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $c['id'] ?>"><button class="btn btn-ghost btn-sm btn-icon" aria-label="Delete <?= e($c['code']) ?>" title="Delete course"><?= icon('trash') ?></button></form>
          </div></td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table></div>
  </section>
</div>

<div class="modal" id="courseModal" role="dialog" aria-modal="true" aria-labelledby="courseModalTitle"<?= $openCourse ? ' data-open' : '' ?>>
  <div class="modal-box" style="width:min(720px,100%)">
    <div class="modal-head"><h2 id="courseModalTitle"><?= $editing ? 'Edit ' . e($editing['code']) : 'Add a course' ?></h2><?= $closeCourse ?></div>
    <form method="post" novalidate>
      <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($editing['id'] ?? 0) ?>">
      <div class="modal-body" style="padding-top:18px">
        <div class="form-grid">
          <div class="field<?= inv($errors, 'code') ?>"><label for="code">Code</label><input id="code" name="code" value="<?= $v('code') ?>" placeholder="IT101" required><?= field_err($errors, 'code') ?></div>
          <div class="field<?= inv($errors, 'units') ?>"><label for="units">Units</label><input id="units" name="units" type="number" step="0.5" min="0.5" max="12" value="<?= $v('units') ?>" required><?= field_err($errors, 'units') ?></div>
          <div class="field full<?= inv($errors, 'title') ?>"><label for="title">Title</label><input id="title" name="title" value="<?= $v('title') ?>" placeholder="Introduction to Computing" required><?= field_err($errors, 'title') ?></div>
          <div class="field full"><label for="program_id">Program</label><select id="program_id" name="program_id"><?= select_options(['' => 'None: general education, open to all programs'] + programs_map(), $_POST['program_id'] ?? ($editing['program_id'] ?? '')) ?></select></div>
          <div class="field full">
            <label>Prerequisites <span class="muted" style="font-weight:400">(students must pass these first)</span></label>
            <?php if (!$allCourses): ?><p class="muted" style="margin:4px 0 0;font-size:14px">No other courses yet.</p>
            <?php else: ?>
            <div class="check-list">
              <?php foreach ($allCourses as $cid => $label): ?>
                <label class="check-item"><input type="checkbox" name="prereqs[]" value="<?= $cid ?>"<?= in_array($cid, $selectedPre, true) ? ' checked' : '' ?>><span><?= e($label) ?></span></label>
              <?php endforeach; ?>
            </div>
            <?php endif; ?>
          </div>
          <div class="field full"><label for="description">Description <span class="muted" style="font-weight:400">(optional)</span></label><textarea id="description" name="description"><?= $v('description') ?></textarea></div>
        </div>
      </div>
      <div class="modal-foot">
        <?= $editing ? '<a class="btn btn-ghost" href="' . url('3-courses-grades/courses.php') . '">Cancel</a>' : '<button type="button" class="btn btn-ghost" data-close>Cancel</button>' ?>
        <button class="btn btn-red"><?= $editing ? 'Save changes' : 'Add course' ?></button>
      </div>
    </form>
  </div>
</div>
<?php page_footer();
