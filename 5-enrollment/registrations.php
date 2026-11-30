<?php
// Registrations: the adviser (or chair) approves a student's classes, then the registrar officially enrolls them and a COR number is issued.
$ALLOWED = ['admin', 'super_admin', 'chair', 'instructor'];
require __DIR__ . '/../shared/admin_init.php';
$isRegistrar = in_array($user['role'], ['admin', 'super_admin'], true);
$termId = (int)(input('term') ?: ($term['id'] ?? 0));
$selTerm = $termId ? q_one("SELECT * FROM terms WHERE id = ?", [$termId]) : $term;
if (!$selTerm) { page_header('Registrations', 'admin'); page_hero('Registrations', '', 'There is no active term.'); page_footer(); exit; }

$mayAdvise = function (array $r) use ($user, $isRegistrar): bool {
    return $isRegistrar || (int)$r['adviser_user_id'] === (int)$user['id'] || ($user['role'] === 'chair' && (int)$r['program_id'] === (int)$user['program_id']);
};
if (is_post()) {
    if (term_closed($selTerm)) {
        flash('error', 'This term is closed. Registrations can no longer change.');
        redirect('5-enrollment/registrations.php?term=' . $selTerm['id'] . '&show=' . urlencode(input('show', 'todo')));
    }
    $ids = array_map('intval', (array)($_POST['ids'] ?? [input('id')]));
    $act = input('action'); $done = 0; $blocked = 0;
    foreach ($ids as $rid) {
        $r = q_one("SELECT r.*, s.user_id AS student_user_id, s.adviser_user_id, s.program_id, s.first_name, s.student_no, s.status AS student_status, s.id AS sid
                    FROM registrations r JOIN students s ON s.id = r.student_id WHERE r.id = ? AND r.term_id = ?", [$rid, $selTerm['id']]);
        if (!$r || !$mayAdvise($r)) continue;
        if ((int)$r['student_user_id'] === (int)$user['id']) { $blocked++; continue; }   // cannot approve/finalize own registration
        if ($act === 'approve' && $r['status'] === 'submitted') {
            q("UPDATE registrations SET status = 'approved', approved_by = ?, approved_at = ? WHERE id = ?", [$user['id'], now_sql(), $rid]);
            audit('registration_approved', 'student', (int)$r['student_id']);
            notify_student((int)$r['student_id'], 'Your adviser approved your classes', 'Your classes for ' . term_label($selTerm) . " were approved. The registrar will finalize your enrollment next.\n\nView your assessment here:\n" . abs_url('5-enrollment/cor.php?term=' . (int)$selTerm['id']));
            $done++;
        } elseif ($act === 'return' && in_array($r['status'], ['submitted', 'approved'], true)) {
            q("UPDATE registrations SET status = 'returned', note = ? WHERE id = ?", [input('note') ?: null, $rid]);
            audit('registration_returned', 'student', (int)$r['student_id'], ['note' => input('note')]);
            notify_student((int)$r['student_id'], 'Your registration was returned', 'Your adviser returned your registration for changes.' . (input('note') ? "\nNote: " . input('note') : '') . "\n\nUpdate your classes and submit again here:\n" . abs_url('5-enrollment/enroll.php'));
            $done++;
        } elseif ($act === 'register' && $isRegistrar && in_array($r['status'], ['approved', 'submitted'], true)) {
            if (active_holds((int)$r['student_id'])) { $blocked++; continue; }
            if (admission_block(['id' => $r['student_id'], 'status' => $r['student_status']])) { $blocked++; continue; }
            if (!student_enrollments((int)$r['student_id'], (int)$selTerm['id'])) { $blocked++; continue; }
            $cor = sprintf('COR-%s-%06d', preg_replace('/\D/', '', substr($selTerm['school_year'], 0, 4)) . ($selTerm['semester'] === '1st' ? '1' : ($selTerm['semester'] === '2nd' ? '2' : 'S')), $rid);
            q("UPDATE registrations SET status = 'registered', registered_by = ?, registered_at = ?, cor_no = ? WHERE id = ?", [$user['id'], now_sql(), $cor, $rid]);
            audit('registration_finalized', 'student', (int)$r['student_id'], ['cor' => $cor]);
            notify_student((int)$r['student_id'], 'You are officially enrolled', 'You are officially enrolled for ' . term_label($selTerm) . ". Your Certificate of Registration number is $cor.\n\nPrint your Certificate of Registration here:\n" . abs_url('5-enrollment/cor.php?term=' . (int)$selTerm['id']));
            $done++;
        }
    }
    flash($done ? 'ok' : 'info', $done ? "Updated $done registration" . ($done === 1 ? '' : 's') . '.' . ($blocked ? " ($blocked skipped due to holds, unverified documents, or empty load.)" : '') : 'Nothing changed. Students with holds or incomplete admission documents cannot be finalized.');
    redirect('5-enrollment/registrations.php?term=' . $selTerm['id'] . '&show=' . urlencode(input('show', 'todo')));
}

$show = input('show', 'todo');
$where = 'r.term_id = ?'; $p = [$selTerm['id']];
if (!$isRegistrar) { $where .= ' AND (s.adviser_user_id = ?' . ($user['role'] === 'chair' ? ' OR s.program_id = ?' : '') . ')'; $p[] = $user['id']; if ($user['role'] === 'chair') $p[] = $user['program_id'] ?? 0; }
$statusFilter = ['todo' => $isRegistrar ? "('approved')" : "('submitted')", 'submitted' => "('submitted')", 'approved' => "('approved')", 'registered' => "('registered')", 'returned' => "('returned')", 'all' => null][$show] ?? null;
if ($statusFilter) $where .= " AND r.status IN $statusFilter";
$rows = q_all("SELECT r.*, s.student_no, s.first_name, s.last_name, s.year_level, s.adviser_user_id, s.program_id, p.code AS program_code, a.name AS adviser_name,
                      (SELECT COUNT(*) FROM holds h WHERE h.student_id = s.id AND h.cleared_at IS NULL) AS holds,
                      (SELECT COALESCE(SUM(c.units),0) FROM enrollments en JOIN sections se ON se.id = en.section_id JOIN courses c ON c.id = se.course_id WHERE en.student_id = s.id AND en.status = 'enrolled' AND se.term_id = r.term_id) AS units,
                      (SELECT group_concat(c.code, ', ') FROM enrollments en JOIN sections se ON se.id = en.section_id JOIN courses c ON c.id = se.course_id WHERE en.student_id = s.id AND en.status = 'enrolled' AND se.term_id = r.term_id) AS courses
               FROM registrations r JOIN students s ON s.id = r.student_id LEFT JOIN programs p ON p.id = s.program_id LEFT JOIN users a ON a.id = s.adviser_user_id
               WHERE $where ORDER BY r.submitted_at LIMIT 500", $p);
$counts = array_column(q_all("SELECT status, COUNT(*) n FROM registrations WHERE term_id = ? GROUP BY status", [$selTerm['id']]), 'n', 'status');

page_header('Registrations', 'admin');
page_hero('Registrations', '', term_label($selTerm) . ' · ' . (int)($counts['submitted'] ?? 0) . ' waiting for advisers · ' . (int)($counts['approved'] ?? 0) . ' ready for the registrar · ' . (int)($counts['registered'] ?? 0) . ' officially enrolled');
?>
<div class="wrap page">
  <section class="panel overlap" style="margin-top:-56px">
    <form method="post"><?= csrf_field() ?><input type="hidden" name="term" value="<?= (int)$selTerm['id'] ?>"><input type="hidden" name="show" value="<?= e($show) ?>">
    <div class="panel-head"><h2><?= $isRegistrar ? 'Ready to finalize' : 'Waiting for your approval' ?></h2>
      <div class="panel-tools">
        <label class="sr-only" for="term">Term</label><select id="term" onchange="location.href='?term='+this.value+'&show=<?= e(urlencode($show)) ?>'"><?= select_options(terms_map() ?: ['' => 'No terms'], $selTerm['id']) ?></select>
        <label class="sr-only" for="show">Show</label><select id="show" onchange="location.href='?term=<?= (int)$selTerm['id'] ?>&show='+this.value"><?= select_options(['todo' => $isRegistrar ? 'Ready to finalize' : 'Waiting for me', 'submitted' => 'Waiting for adviser', 'approved' => 'Approved by adviser', 'registered' => 'Officially enrolled', 'returned' => 'Returned', 'all' => 'All'], $show) ?></select>
        <?php if (!$isRegistrar): ?><button class="btn btn-red btn-sm" name="action" value="approve"><?= icon('check') ?> Approve selected</button><?php endif; ?>
        <?php if ($isRegistrar): ?><button class="btn btn-red btn-sm" name="action" value="register"><?= icon('check') ?> Officially enroll selected</button><?php endif; ?>
      </div></div>
    <div class="table-wrap"><table class="data">
      <thead><tr><th style="width:36px"><label class="sr-only" for="all">Select all</label><input id="all" type="checkbox" onclick="document.querySelectorAll('.pick').forEach(c=>c.checked=this.checked)"></th><th>Student</th><th>Classes</th><th class="num">Units</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php if (!$rows): ?><tr class="empty-row"><td colspan="6">Nothing here right now.</td></tr>
      <?php else: foreach ($rows as $r): ?>
        <tr>
          <td><label class="sr-only" for="c<?= $r['id'] ?>">Select <?= e($r['first_name']) ?></label><input id="c<?= $r['id'] ?>" class="pick" type="checkbox" name="ids[]" value="<?= $r['id'] ?>"></td>
          <td><b style="color:var(--ink)"><?= e("{$r['last_name']}, {$r['first_name']}") ?></b><br><small class="muted"><?= e($r['student_no']) ?> · <?= e($r['program_code'] ?: '—') ?> <?= (int)$r['year_level'] ?> · adviser <?= e($r['adviser_name'] ?: 'none') ?></small></td>
          <td><small><?= e($r['courses'] ?: 'No classes') ?></small></td>
          <td class="num"><?= units_fmt($r['units']) ?></td>
          <td><?= reg_chip($r) ?><?= $r['holds'] ? ' <span class="chip red">Hold</span>' : '' ?><?= $r['cor_no'] ? '<br><small class="muted">' . e($r['cor_no']) . '</small>' : '' ?></td>
          <td class="num"><?php if (in_array($r['status'], ['submitted', 'approved'], true)): ?><button class="btn btn-ghost btn-sm" name="action" value="return" formaction="?id=<?= $r['id'] ?>" onclick="var n=prompt('Note for the student (what to change):');if(n===null)return false;this.form.note.value=n;document.querySelectorAll('.pick').forEach(c=>c.checked=c.value==='<?= $r['id'] ?>')"><?= icon('left') ?> Return</button><?php endif; ?>
            <?php if ($isRegistrar && $r['status'] === 'registered'): ?><a class="btn btn-ghost btn-sm" href="<?= url('5-enrollment/cor.php?student=' . $r['student_id']) ?>"><?= icon('print') ?> COR</a><?php endif; ?></td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table></div>
    <input type="hidden" name="note" value="">
    </form>
  </section>
</div>
<?php page_footer();
