<?php
require __DIR__ . '/../shared/admin_init.php';

$errors = [];
// Adding student records is for admins (registrar). The super admin manages accounts, not student records.
$canAdd = !is_super_admin();
if (is_post() && input('action') === 'create') {
    if (!$canAdd) { flash('error', 'The super admin can\'t add students. Students sign up themselves, or an admin (registrar) adds them.'); redirect('2-student-records/students.php'); }
    [$d, $errors] = student_form_input();
    if (!$errors) {
        [$id, $no] = insert_student($d);
        flash('ok', "Added {$d['first_name']} {$d['last_name']} as student no. $no. When they sign up with {$d['email']}, their login links to this record.");
        redirect('2-student-records/student.php?id=' . $id);
    }
}

$search = input('q');
$prog = input('program');
$status = input('status_filter');
$year = input('year');
$page = max(1, (int)input('page', '1'));
$per = 25;

$where = ['1'];
$p = [];
if ($search !== '') { $where[] = "(s.student_no LIKE ? OR s.first_name LIKE ? OR s.last_name LIKE ? OR s.email LIKE ? OR (s.first_name || ' ' || s.last_name) LIKE ?)"; array_push($p, ...array_fill(0, 5, "%$search%")); }
if (ctype_digit($prog)) { $where[] = 's.program_id = ?'; $p[] = (int)$prog; }
if (isset(STUDENT_STATUSES[$status])) { $where[] = 's.status = ?'; $p[] = $status; }
if (ctype_digit($year)) { $where[] = 's.year_level = ?'; $p[] = (int)$year; }
$w = implode(' AND ', $where);
$total = (int)q_val("SELECT COUNT(*) FROM students s WHERE $w", $p);
$termId = $term['id'] ?? 0;
$rows = q_all("SELECT s.*, pr.code AS program_code,
                 (SELECT COALESCE(SUM(c.units), 0) FROM enrollments en JOIN sections se ON se.id = en.section_id JOIN courses c ON c.id = se.course_id
                   WHERE en.student_id = s.id AND en.status = 'enrolled' AND se.term_id = ?) AS term_units
               FROM students s LEFT JOIN programs pr ON pr.id = s.program_id
               WHERE $w ORDER BY s.last_name, s.first_name LIMIT $per OFFSET " . (($page - 1) * $per), array_merge([$termId], $p));
$pages = max(1, (int)ceil($total / $per));
$qs = fn($n) => url('2-student-records/students.php?' . http_build_query(array_filter(['q' => $search, 'program' => $prog, 'status_filter' => $status, 'year' => $year, 'page' => $n])));

page_header('Students', 'admin');
page_hero('Student', 'records', "$total student" . ($total === 1 ? '' : 's') . ($search !== '' ? " matching \"$search\"" : ''),
    $canAdd ? '<button class="btn btn-red btn-lg" data-modal="newStudent">' . icon('plus') . ' Add student</button>' : '');
?>
<div class="wrap page">
  <section class="panel overlap">
    <div class="panel-head">
      <form class="inline-form" method="get" style="flex:1">
        <div class="field" style="flex:2 1 220px"><label for="fq">Search</label><input id="fq" name="q" type="search" value="<?= e($search) ?>" placeholder="Name, student number, or email"></div>
        <div class="field"><label for="fp">Program</label><select id="fp" name="program"><?= select_options(['' => 'All'] + programs_map(), $prog) ?></select></div>
        <div class="field"><label for="fy">Year</label><select id="fy" name="year"><?= select_options(['' => 'All', 1 => '1st', 2 => '2nd', 3 => '3rd', 4 => '4th', 5 => '5th'], $year) ?></select></div>
        <div class="field"><label for="fs">Status</label><select id="fs" name="status_filter"><?= select_options(['' => 'All'] + STUDENT_STATUSES, $status) ?></select></div>
        <button class="btn btn-crimson"><?= icon('filter') ?> Apply</button>
        <a class="btn btn-ghost" href="<?= url('2-student-records/students.php') ?>">Clear</a>
      </form>
    </div>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Student no.</th><th>Name</th><th>Program</th><th>Year</th><th>Status</th><th>Login</th><th class="num">Units this term</th></tr></thead>
      <tbody>
      <?php if (!$rows): ?><tr class="empty-row"><td colspan="7"><?= $total === 0 && $search === '' ? 'No student records yet. Add your first student.' : 'No students match these filters.' ?></td></tr>
      <?php else: foreach ($rows as $s): ?>
        <tr>
          <td><code><?= e($s['student_no']) ?></code></td>
          <td><a href="<?= url('2-student-records/student.php?id=' . $s['id']) ?>"><b style="color:var(--ink)"><?= e("{$s['last_name']}, {$s['first_name']}") ?></b></a><br><small class="muted"><?= e($s['email']) ?></small></td>
          <td><?= e($s['program_code'] ?: '—') ?></td>
          <td><?= (int)$s['year_level'] ?></td>
          <td><span class="chip <?= ['active' => 'green', 'graduated' => 'blue', 'inactive' => 'gray', 'dropped' => 'red'][$s['status']] ?>"><?= e(STUDENT_STATUSES[$s['status']]) ?></span></td>
          <td><?= $s['user_id'] ? '<span class="chip green">Active</span>' : '<span class="chip gray">Not yet</span>' ?></td>
          <td class="num"><?= units_fmt($s['term_units']) ?></td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table></div>
    <?php if ($pages > 1): ?>
    <div class="panel-head" style="border-top:1px solid var(--line);border-bottom:0">
      <span class="muted">Page <?= $page ?> of <?= $pages ?></span>
      <div class="panel-tools">
        <?php if ($page > 1): ?><a class="btn btn-ghost btn-sm" href="<?= $qs($page - 1) ?>"><?= icon('left') ?> Previous</a><?php endif; ?>
        <?php if ($page < $pages): ?><a class="btn btn-ghost btn-sm" href="<?= $qs($page + 1) ?>">Next <?= icon('right') ?></a><?php endif; ?>
      </div>
    </div>
    <?php endif; ?>
  </section>
</div>

<?php if ($canAdd): ?>
<div class="modal" id="newStudent" role="dialog" aria-modal="true" aria-labelledby="newStudentTitle"<?= ($errors || input('new')) ? ' data-open' : '' ?>>
  <div class="modal-box" style="width:min(820px,100%)">
    <div class="modal-head"><h2 id="newStudentTitle">Add student</h2><button class="btn btn-ghost btn-icon" data-close aria-label="Close"><?= icon('x') ?></button></div>
    <form method="post" novalidate>
      <?= csrf_field() ?><input type="hidden" name="action" value="create">
      <div class="modal-body" style="padding-top:18px"><?= student_fields([], $errors, true) ?></div>
      <div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Cancel</button><button class="btn btn-red">Add student</button></div>
    </form>
  </div>
</div>
<?php endif; ?>
<?php page_footer();
