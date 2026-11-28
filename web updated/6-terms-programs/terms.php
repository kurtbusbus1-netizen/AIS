<?php
require __DIR__ . '/../shared/admin_init.php';

$errors = [];
$editTerm = ($tid = (int)input('edit_term')) ? q_one("SELECT * FROM terms WHERE id = ?", [$tid]) : null;
$editProg = ($pid = (int)input('edit_program')) ? q_one("SELECT * FROM programs WHERE id = ?", [$pid]) : null;

if (is_post()) {
    switch (input('action')) {
        case 'save_term':
            $id = (int)input('id');
            $sy = input('school_year'); $sem = input('semester'); $start = input('start_date'); $end = input('end_date'); $max = input('max_units', '26');
            if (!preg_match('/^(\d{4})-(\d{4})$/', $sy, $m) || $m[2] != $m[1] + 1) $errors['school_year'] = 'Use the format 2026-2027.';
            if (!in_array($sem, ['1st', '2nd', 'Summer'], true)) $errors['semester'] = 'Pick a semester.';
            if (!$start || !$end || $end <= $start) $errors['end_date'] = 'The end date must be after the start date.';
            if (!is_numeric($max) || $max <= 0) $errors['max_units'] = 'Enter a unit limit.';
            if (!$errors && q_val("SELECT id FROM terms WHERE school_year = ? AND semester = ? AND id <> ?", [$sy, $sem, $id])) $errors['semester'] = 'That term already exists.';
            if (!$errors) {
                if ($id) q("UPDATE terms SET school_year=?, semester=?, start_date=?, end_date=?, max_units=? WHERE id=?", [$sy, $sem, $start, $end, $max, $id]);
                else {
                    $first = !(int)q_val("SELECT COUNT(*) FROM terms");
                    q("INSERT INTO terms (school_year, semester, start_date, end_date, max_units, is_current) VALUES (?, ?, ?, ?, ?, ?)", [$sy, $sem, $start, $end, $max, $first ? 1 : 0]);
                }
                flash('ok', "Saved $sem Semester $sy.");
                redirect('6-terms-programs/terms.php');
            }
            $editTerm = $id ? q_one("SELECT * FROM terms WHERE id = ?", [$id]) : null;
            break;
        case 'set_current':
            tx_begin();
            q("UPDATE terms SET is_current = 0, enrollment_open = CASE WHEN id = ? THEN enrollment_open ELSE 0 END", [(int)input('id')]);
            q("UPDATE terms SET is_current = 1 WHERE id = ?", [(int)input('id')]);
            tx_commit();
            flash('ok', 'Current term updated. Enrollment for other terms was closed.');
            redirect('6-terms-programs/terms.php');
        case 'toggle_enrollment':
            $t = q_one("SELECT * FROM terms WHERE id = ?", [(int)input('id')]);
            if ($t && !$t['is_current'] && !$t['enrollment_open']) { flash('error', 'Only the current term can be open for enrollment.'); redirect('6-terms-programs/terms.php'); }
            if ($t) { q("UPDATE terms SET enrollment_open = 1 - enrollment_open WHERE id = ?", [$t['id']]); flash('ok', $t['enrollment_open'] ? 'Enrollment closed.' : 'Enrollment is now open to students.'); }
            redirect('6-terms-programs/terms.php');
        case 'delete_term':
            $t = q_one("SELECT * FROM terms WHERE id = ?", [(int)input('id')]);
            $n = $t ? (int)q_val("SELECT COUNT(*) FROM sections WHERE term_id = ?", [$t['id']]) : 0;
            if ($n) flash('error', "This term has $n class section" . ($n === 1 ? '' : 's') . '. Remove them first.');
            elseif ($t) { q("DELETE FROM terms WHERE id = ?", [$t['id']]); flash('ok', 'Term deleted.'); }
            redirect('6-terms-programs/terms.php');
        case 'save_program':
            $id = (int)input('id');
            $code = strtoupper(input('code')); $name = input('name');
            if (!preg_match('/^[A-Z0-9\-]{2,20}$/', $code)) $errors['p_code'] = 'Use 2 to 20 letters or numbers.';
            elseif (q_val("SELECT id FROM programs WHERE code = ? AND id <> ?", [$code, $id])) $errors['p_code'] = 'That code already exists.';
            if ($name === '') $errors['p_name'] = 'Enter the program name.';
            if (!$errors) {
                $id ? q("UPDATE programs SET code=?, name=? WHERE id=?", [$code, $name, $id]) : q("INSERT INTO programs (code, name) VALUES (?, ?)", [$code, $name]);
                flash('ok', "Saved $code.");
                redirect('6-terms-programs/terms.php#programs');
            }
            $editProg = $id ? q_one("SELECT * FROM programs WHERE id = ?", [$id]) : null;
            break;
        case 'delete_program':
            $p = q_one("SELECT * FROM programs WHERE id = ?", [(int)input('id')]);
            $n = $p ? (int)q_val("SELECT COUNT(*) FROM students WHERE program_id = ?", [$p['id']]) : 0;
            if ($n) flash('error', "$n student" . ($n === 1 ? ' is' : 's are') . " in {$p['code']}. Move them to another program first.");
            elseif ($p) { q("DELETE FROM programs WHERE id = ?", [$p['id']]); flash('ok', "Deleted {$p['code']}."); }
            redirect('6-terms-programs/terms.php#programs');
    }
}

$terms = q_all("SELECT t.*, (SELECT COUNT(*) FROM sections s WHERE s.term_id = t.id) AS section_count FROM terms t ORDER BY t.start_date DESC");
$programs = q_all("SELECT p.*, (SELECT COUNT(*) FROM students s WHERE s.program_id = p.id) AS student_count FROM programs p ORDER BY p.code");
$tv = fn($k, $d = '') => e($_POST[$k] ?? ($editTerm[$k] ?? $d));
$pv = fn($k) => e($_POST[$k] ?? ($editProg[$k] ?? ''));
$suggestSy = date('n') >= 6 ? date('Y') . '-' . (date('Y') + 1) : (date('Y') - 1) . '-' . date('Y');

page_header('Terms and programs', 'admin');
page_hero('Terms', 'and programs', $term ? 'Current: ' . term_label($term) . ($term['enrollment_open'] ? ' · Enrollment open' : ' · Enrollment closed') : 'No current term yet');
?>
<?php
  // Which popup to open when the page loads: after a failed save, or when editing
  $termErr = array_intersect_key($errors, array_flip(['school_year', 'semester', 'end_date', 'max_units']));
  $progErr = array_intersect_key($errors, array_flip(['p_code', 'p_name']));
  $openTerm = $editTerm || $termErr;
  $openProg = $editProg || $progErr;
  $closeTerm = $editTerm ? '<a class="btn btn-ghost btn-icon" href="' . url('6-terms-programs/terms.php') . '" aria-label="Close">' . icon('x') . '</a>' : '<button type="button" class="btn btn-ghost btn-icon" data-close aria-label="Close">' . icon('x') . '</button>';
  $closeProg = $editProg ? '<a class="btn btn-ghost btn-icon" href="' . url('6-terms-programs/terms.php') . '#programs" aria-label="Close">' . icon('x') . '</a>' : '<button type="button" class="btn btn-ghost btn-icon" data-close aria-label="Close">' . icon('x') . '</button>';
?>
<div class="wrap page">
  <section class="panel overlap">
    <div class="panel-head">
      <div><h2>Academic terms</h2><p class="muted" style="margin:2px 0 0;font-size:13px">Mark one term as current, then open enrollment when students can sign up for classes.</p></div>
      <button class="btn btn-red" data-modal="termModal"><?= icon('plus') ?> Add term</button>
    </div>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Term</th><th>Dates</th><th class="num">Max units</th><th>Status</th><th style="text-align:right">Actions</th></tr></thead>
      <tbody>
      <?php if (!$terms): ?><tr class="empty-row"><td colspan="5">No terms yet. Press <b>Add term</b> to add the current semester.</td></tr>
      <?php else: foreach ($terms as $t): ?>
        <tr>
          <td><b style="color:var(--ink)"><?= e(term_label($t)) ?></b><br><small class="muted"><?= (int)$t['section_count'] ?> class<?= $t['section_count'] == 1 ? '' : 'es' ?></small></td>
          <td><?= fmt_date($t['start_date'], 'M j, Y') ?> to <?= fmt_date($t['end_date'], 'M j, Y') ?></td>
          <td class="num"><?= units_fmt($t['max_units']) ?></td>
          <td><?= $t['is_current'] ? '<span class="chip blue">Current</span> ' : '<span class="chip gray">Past or upcoming</span> ' ?><?= $t['enrollment_open'] ? '<span class="chip green">Enrollment open</span>' : '' ?></td>
          <td><div class="row-actions">
            <?php if (!$t['is_current']): ?>
              <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="set_current"><input type="hidden" name="id" value="<?= $t['id'] ?>"><button class="btn btn-ghost btn-sm">Make current</button></form>
            <?php else: ?>
              <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_enrollment"><input type="hidden" name="id" value="<?= $t['id'] ?>"><button class="btn btn-sm <?= $t['enrollment_open'] ? 'btn-ghost' : 'btn-crimson' ?>"><?= $t['enrollment_open'] ? 'Close enrollment' : 'Open enrollment' ?></button></form>
            <?php endif; ?>
            <a class="btn btn-ghost btn-sm" href="<?= url('6-terms-programs/terms.php?edit_term=' . $t['id']) ?>"><?= icon('edit') ?> Edit</a>
            <form method="post" class="inline" data-confirm="Delete this term?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_term"><input type="hidden" name="id" value="<?= $t['id'] ?>"><button class="btn btn-ghost btn-sm btn-icon" aria-label="Delete term" title="Delete term"><?= icon('trash') ?></button></form>
          </div></td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table></div>
  </section>

  <section class="panel" id="programs">
    <div class="panel-head">
      <div><h2>Programs</h2><p class="muted" style="margin:2px 0 0;font-size:13px">Degree programs students belong to. Courses can be tied to a program or left open to all.</p></div>
      <button class="btn btn-red" data-modal="programModal"><?= icon('plus') ?> Add program</button>
    </div>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Code</th><th>Name</th><th class="num">Students</th><th style="text-align:right">Actions</th></tr></thead>
      <tbody>
      <?php if (!$programs): ?><tr class="empty-row"><td colspan="4">No programs yet. Press <b>Add program</b> to add one, like BSIT.</td></tr>
      <?php else: foreach ($programs as $p): ?>
        <tr><td><span class="program-code"><?= e($p['code']) ?></span></td><td><?= e($p['name']) ?></td><td class="num"><?= (int)$p['student_count'] ?></td>
          <td><div class="row-actions">
            <a class="btn btn-ghost btn-sm" href="<?= url('6-terms-programs/terms.php?edit_program=' . $p['id']) ?>#programs"><?= icon('edit') ?> Edit</a>
            <form method="post" class="inline" data-confirm="Delete <?= e($p['code']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_program"><input type="hidden" name="id" value="<?= $p['id'] ?>"><button class="btn btn-ghost btn-sm btn-icon" aria-label="Delete <?= e($p['code']) ?>" title="Delete program"><?= icon('trash') ?></button></form>
          </div></td></tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table></div>
  </section>
</div>

<div class="modal" id="termModal" role="dialog" aria-modal="true" aria-labelledby="termModalTitle"<?= $openTerm ? ' data-open' : '' ?>>
  <div class="modal-box">
    <div class="modal-head"><h2 id="termModalTitle"><?= $editTerm ? 'Edit term' : 'Add a term' ?></h2><?= $closeTerm ?></div>
    <form method="post" novalidate>
      <?= csrf_field() ?><input type="hidden" name="action" value="save_term"><input type="hidden" name="id" value="<?= (int)($editTerm['id'] ?? 0) ?>">
      <div class="modal-body" style="padding-top:18px">
        <div class="form-grid">
          <div class="field<?= inv($errors, 'school_year') ?>"><label for="school_year">School year</label><input id="school_year" name="school_year" value="<?= $tv('school_year', $suggestSy) ?>" placeholder="2026-2027"><?= field_err($errors, 'school_year') ?></div>
          <div class="field<?= inv($errors, 'semester') ?>"><label for="semester">Semester</label><select id="semester" name="semester"><?= select_options(['1st' => '1st Semester', '2nd' => '2nd Semester', 'Summer' => 'Summer'], $_POST['semester'] ?? ($editTerm['semester'] ?? '1st')) ?></select><?= field_err($errors, 'semester') ?></div>
          <div class="field"><label for="start_date">Start date</label><input id="start_date" name="start_date" type="date" value="<?= $tv('start_date') ?>"></div>
          <div class="field<?= inv($errors, 'end_date') ?>"><label for="end_date">End date</label><input id="end_date" name="end_date" type="date" value="<?= $tv('end_date') ?>"><?= field_err($errors, 'end_date') ?></div>
          <div class="field full<?= inv($errors, 'max_units') ?>"><label for="max_units">Max units per student</label><input id="max_units" name="max_units" type="number" step="0.5" value="<?= $tv('max_units', '26') ?>"><?= field_err($errors, 'max_units') ?></div>
        </div>
      </div>
      <div class="modal-foot">
        <?= $editTerm ? '<a class="btn btn-ghost" href="' . url('6-terms-programs/terms.php') . '">Cancel</a>' : '<button type="button" class="btn btn-ghost" data-close>Cancel</button>' ?>
        <button class="btn btn-red"><?= $editTerm ? 'Save term' : 'Add term' ?></button>
      </div>
    </form>
  </div>
</div>

<div class="modal" id="programModal" role="dialog" aria-modal="true" aria-labelledby="programModalTitle"<?= $openProg ? ' data-open' : '' ?>>
  <div class="modal-box" style="width:min(520px,100%)">
    <div class="modal-head"><h2 id="programModalTitle"><?= $editProg ? 'Edit program' : 'Add a program' ?></h2><?= $closeProg ?></div>
    <form method="post" novalidate>
      <?= csrf_field() ?><input type="hidden" name="action" value="save_program"><input type="hidden" name="id" value="<?= (int)($editProg['id'] ?? 0) ?>">
      <div class="modal-body" style="padding-top:18px">
        <div class="field<?= inv($errors, 'p_code') ?>"><label for="pcode">Code</label><input id="pcode" name="code" value="<?= $pv('code') ?>" placeholder="BSIT"><?= field_err($errors, 'p_code') ?></div>
        <div class="field<?= inv($errors, 'p_name') ?>" style="margin-top:14px"><label for="pname">Name</label><input id="pname" name="name" value="<?= $pv('name') ?>" placeholder="Bachelor of Science in Information Technology"><?= field_err($errors, 'p_name') ?></div>
      </div>
      <div class="modal-foot">
        <?= $editProg ? '<a class="btn btn-ghost" href="' . url('6-terms-programs/terms.php') . '#programs">Cancel</a>' : '<button type="button" class="btn btn-ghost" data-close>Cancel</button>' ?>
        <button class="btn btn-red"><?= $editProg ? 'Save program' : 'Add program' ?></button>
      </div>
    </form>
  </div>
</div>
<?php page_footer();
