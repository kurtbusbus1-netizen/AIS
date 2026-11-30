<?php
// Advisees: the students an instructor or chair advises, with their load, standing, holds, and registration status.
require __DIR__ . '/../shared/bootstrap.php';
require __DIR__ . '/../shared/academics.php';
$user = require_role(['instructor', 'chair', 'admin', 'super_admin']);
$term = current_term();
$rows = q_all("SELECT s.*, p.code AS program_code,
                      (SELECT COUNT(*) FROM holds h WHERE h.student_id = s.id AND h.cleared_at IS NULL) AS holds,
                      (SELECT status FROM registrations r WHERE r.student_id = s.id AND r.term_id = ?) AS reg_status,
                      (SELECT COALESCE(SUM(c.units), 0) FROM enrollments en JOIN sections se ON se.id = en.section_id JOIN courses c ON c.id = se.course_id
                        WHERE en.student_id = s.id AND en.status = 'enrolled' AND se.term_id = ?) AS units
               FROM students s LEFT JOIN programs p ON p.id = s.program_id
               WHERE s.adviser_user_id = ? ORDER BY s.year_level, s.last_name", [$term['id'] ?? 0, $term['id'] ?? 0, $user['id']]);
$waiting = count(array_filter($rows, fn($r) => $r['reg_status'] === 'submitted'));
page_header('My advisees', area_for($user));
page_hero('My', 'advisees', count($rows) . ' students' . ($term ? ' · ' . term_label($term) : '') . ($waiting ? " · $waiting registration" . ($waiting > 1 ? 's' : '') . ' waiting for you' : ''),
    $waiting ? '<a class="btn btn-gold" href="' . url('5-enrollment/registrations.php') . '">' . icon('check') . ' Review registrations</a>' : '');
?>
<div class="wrap page">
  <section class="panel overlap" style="margin-top:-56px">
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Student</th><th>Year</th><th>Cumulative GWA</th><th class="num">Units this term</th><th>Registration</th><th>Holds</th></tr></thead>
      <tbody>
      <?php if (!$rows): ?><tr class="empty-row"><td colspan="6">No students are assigned to you yet. The registrar assigns advisers on each student's record.</td></tr>
      <?php else: foreach ($rows as $s): $g = gwa(student_enrollments((int)$s['id'])); ?>
        <tr>
          <td><b style="color:var(--ink)"><?= e("{$s['last_name']}, {$s['first_name']}") ?></b><br><small class="muted"><?= e($s['student_no']) ?> · <?= e($s['email']) ?></small></td>
          <td><?= e($s['program_code'] ?: '—') ?> <?= (int)$s['year_level'] ?><?= (int)$s['is_graduating'] ? ' <span class="chip blue">Graduating</span>' : '' ?></td>
          <td><?= $g !== null ? number_format($g, 2) : '—' ?></td>
          <td class="num"><?= units_fmt($s['units']) ?></td>
          <td><?= reg_chip($s['reg_status'] ? ['status' => $s['reg_status']] : null) ?></td>
          <td><?= $s['holds'] ? '<span class="chip red">' . (int)$s['holds'] . '</span>' : '<span class="muted">None</span>' ?></td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table></div>
  </section>
</div>
<?php page_footer();
