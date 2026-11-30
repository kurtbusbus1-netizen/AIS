<?php
require __DIR__ . '/../shared/admin_init.php';

$students = (int)q_val("SELECT COUNT(*) FROM students WHERE status = 'active'");
$withLogin = (int)q_val("SELECT COUNT(*) FROM students WHERE user_id IS NOT NULL");
$sections = $term ? term_sections((int)$term['id']) : [];
$enrolledStudents = $term ? (int)q_val("SELECT COUNT(DISTINCT en.student_id) FROM enrollments en JOIN sections s ON s.id = en.section_id WHERE s.term_id = ? AND en.status = 'enrolled'", [$term['id']]) : 0;
$seats = array_sum(array_column($sections, 'capacity'));
$taken = array_sum(array_column($sections, 'enrolled'));
$nearlyFull = array_values(array_filter($sections, fn($s) => $s['capacity'] > 0 && $s['enrolled'] / $s['capacity'] >= 0.8));
$noSchedule = array_values(array_filter($sections, fn($s) => !$s['meetings']));
$recent = q_all("SELECT en.enrolled_at, st.id AS student_id, st.first_name, st.last_name, st.student_no, c.code, s.code AS section_code
                 FROM enrollments en JOIN students st ON st.id = en.student_id JOIN sections s ON s.id = en.section_id JOIN courses c ON c.id = s.course_id
                 WHERE en.status = 'enrolled' ORDER BY en.enrolled_at DESC LIMIT 8");
$pastUngraded = (int)q_val("SELECT COUNT(*) FROM enrollments en JOIN sections s ON s.id = en.section_id JOIN terms t ON t.id = s.term_id
                            WHERE en.status = 'enrolled' AND en.grade IS NULL AND t.end_date < ?", [date('Y-m-d')]);

// Office queues
$queues = array_filter([
    ['2-student-records/documents.php', (int)q_val("SELECT COUNT(*) FROM student_documents WHERE status = 'pending'"), 'documents to verify', 'Uploaded admission requirements'],
    ['2-student-records/requests.php', (int)q_val("SELECT COUNT(*) FROM profile_requests WHERE status = 'pending'"), 'correction requests', 'Students asking to fix their records'],
    ['5-enrollment/registrations.php', $term ? (int)q_val("SELECT COUNT(*) FROM registrations WHERE term_id = ? AND status = 'approved'", [$term['id']]) : 0, 'registrations ready to finalize', 'Approved by advisers'],
    ['3-courses-grades/grades.php?status=submitted', $term ? (int)q_val("SELECT COUNT(*) FROM sections WHERE term_id = ? AND grades_status = 'submitted'", [$term['id']]) : 0, 'grade sheets waiting for a chair', 'Submitted by instructors'],
    ['2-student-records/holds.php', (int)q_val("SELECT COUNT(*) FROM holds WHERE cleared_at IS NULL"), 'active holds', 'Students blocked from enrolling'],
], fn($q) => $q[1] > 0);

$counts = [
    'programs' => (int)q_val("SELECT COUNT(*) FROM programs"),
    'courses'  => (int)q_val("SELECT COUNT(*) FROM courses"),
    'terms'    => (int)q_val("SELECT COUNT(*) FROM terms"),
];

page_header('Admin dashboard', 'admin');
page_hero(is_super_admin() ? 'Super admin' : 'Registrar', 'dashboard', $term ? term_label($term) . ($term['enrollment_open'] ? ' · Enrollment open' : ' · Enrollment closed') : 'No current term set',
    is_super_admin()
        ? '<a class="btn btn-red btn-lg" href="' . url('1-accounts/users.php') . '">' . icon('users') . ' Manage accounts</a>'
        : '<a class="btn btn-red btn-lg" href="' . url('2-student-records/students.php?new=1') . '">' . icon('plus') . ' Add student</a>');
?>
<div class="wrap page">
  <div class="stats">
    <div class="stat"><small>Active students</small><b><?= $students ?></b><span><?= $withLogin ?> with an account</span></div>
    <div class="stat"><small>Enrolled this term</small><b><?= $enrolledStudents ?></b><span><?= $term ? 'students with at least one class' : 'no current term' ?></span></div>
    <div class="stat"><small>Classes offered</small><b><?= count($sections) ?></b><span><?= count($noSchedule) ?> without a schedule</span></div>
    <div class="stat"><small>Seats filled</small><b><?= $seats ? round($taken / $seats * 100) : 0 ?>%</b><span><?= $taken ?> of <?= $seats ?> seats</span></div>
  </div>

  <?php if (!$counts['terms'] || !$counts['programs'] || !$counts['courses']): ?>
  <section class="panel" style="margin-top:24px">
    <div class="panel-head"><h2>Get started</h2></div>
    <div class="panel-body">
      <ul class="today-list">
        <li><span class="time"><?= $counts['terms'] ? icon('check') : '1' ?></span><div><b><a href="<?= url('6-terms-programs/terms.php') ?>">Add a term and mark it current</a></b><small>For example, 1st Semester 2026-2027. Open enrollment when you're ready.</small></div></li>
        <li><span class="time"><?= $counts['programs'] ? icon('check') : '2' ?></span><div><b><a href="<?= url('6-terms-programs/terms.php#programs') ?>">Add your programs</a></b><small>BSIT, BSCS, and so on.</small></div></li>
        <li><span class="time"><?= $counts['courses'] ? icon('check') : '3' ?></span><div><b><a href="<?= url('3-courses-grades/courses.php') ?>">Add courses and prerequisites</a></b><small>Course code, title, and units.</small></div></li>
        <li><span class="time">4</span><div><b><a href="<?= url('4-classes-scheduling/sections.php') ?>">Offer classes and set schedules</a></b><small>Sections, rooms, instructors, and meeting times.</small></div></li>
        <?php if (!is_super_admin()): ?>
        <li><span class="time">5</span><div><b><a href="<?= url('2-student-records/students.php?new=1') ?>">Add student records</a></b><small>Optional. Students can also sign up themselves, and sign-up links to a record with the same email. Student numbers are assigned automatically.</small></div></li>
        <?php else: ?>
        <li><span class="time">5</span><div><b><a href="<?= url('1-accounts/users.php') ?>">Create admin accounts for the registrar</a></b><small>Admins add student records. Students can also sign up themselves.</small></div></li>
        <?php endif; ?>
      </ul>
    </div>
  </section>
  <?php endif; ?>

  <div class="two-col even" style="margin-top:24px">
    <section class="panel">
      <div class="panel-head"><h2>Recent enrollments</h2></div>
      <div class="table-wrap"><table class="data">
        <thead><tr><th>Student</th><th>Class</th><th>When</th></tr></thead>
        <tbody>
        <?php if (!$recent): ?><tr class="empty-row"><td colspan="3">No enrollments yet.</td></tr>
        <?php else: foreach ($recent as $r): ?>
          <tr><td><a href="<?= url('2-student-records/student.php?id=' . $r['student_id']) ?>"><b style="color:var(--ink)"><?= e("{$r['last_name']}, {$r['first_name']}") ?></b></a><br><small class="muted"><?= e($r['student_no']) ?></small></td>
              <td><?= e("{$r['code']} {$r['section_code']}") ?></td><td><small class="muted"><?= date('M j, g:ia', strtotime($r['enrolled_at'])) ?></small></td></tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table></div>
    </section>

    <div>
      <section class="panel">
        <div class="panel-head"><h2>Needs attention</h2></div>
        <div class="panel-body">
          <ul class="today-list">
            <?php foreach ($queues as [$href, $n, $label, $sub]): ?><li><span class="chip amber"><?= number_format($n) ?></span><div><b><a href="<?= url($href) ?>"><?= e(ucfirst($label)) ?></a></b><small><?= e($sub) ?></small></div></li><?php endforeach; ?>
            <?php if ($pastUngraded): ?><li><span class="chip amber"><?= $pastUngraded ?></span><div><b><a href="<?= url('3-courses-grades/grades.php') ?>">Ungraded enrollments in past terms</a></b><small>Open Grades to enter them.</small></div></li><?php endif; ?>
            <?php foreach (array_slice($noSchedule, 0, 4) as $s): ?>
              <li><span class="chip gray">No schedule</span><div><b><a href="<?= url('4-classes-scheduling/section.php?id=' . $s['id']) ?>"><?= e("{$s['course_code']} {$s['code']}") ?></a></b><small>Add meeting days and times.</small></div></li>
            <?php endforeach; ?>
            <?php foreach (array_slice($nearlyFull, 0, 4) as $s): ?>
              <li><span class="chip <?= $s['enrolled'] >= $s['capacity'] ? 'red' : 'amber' ?>"><?= (int)$s['enrolled'] ?>/<?= (int)$s['capacity'] ?></span><div><b><a href="<?= url('4-classes-scheduling/section.php?id=' . $s['id']) ?>"><?= e("{$s['course_code']} {$s['code']}") ?></a></b><small><?= $s['enrolled'] >= $s['capacity'] ? 'Full. Consider opening another section.' : 'Almost full.' ?></small></div></li>
            <?php endforeach; ?>
            <?php if (!$queues && !$pastUngraded && !$noSchedule && !$nearlyFull): ?><li><div><b>All clear</b><small>Nothing needs your attention right now.</small></div></li><?php endif; ?>
          </ul>
        </div>
      </section>
    </div>
  </div>
</div>
<?php page_footer();
