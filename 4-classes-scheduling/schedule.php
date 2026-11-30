<?php
require __DIR__ . '/../shared/student_init.php';

$terms = q_all("SELECT DISTINCT t.* FROM terms t JOIN sections s ON s.term_id = t.id JOIN enrollments en ON en.section_id = s.id
                WHERE en.student_id = ? AND en.status = 'enrolled' ORDER BY t.start_date DESC", [$student['id']]);
$termId = (int)(input('term') ?: ($term['id'] ?? ($terms[0]['id'] ?? 0)));
$selected = q_one("SELECT * FROM terms WHERE id = ?", [$termId]);
$rows = $termId ? student_enrollments((int)$student['id'], $termId) : [];
$opts = [];
foreach ($terms as $t) $opts[$t['id']] = term_label($t);
if ($selected && !isset($opts[$selected['id']])) $opts = [$selected['id'] => term_label($selected)] + $opts;

page_header('Schedule', 'student');
page_hero('Class', 'schedule', $selected ? term_label($selected) : 'No term selected',
    '<button class="btn btn-red" data-print>' . icon('print') . ' Print</button>');
?>
<div class="wrap page">
  <section class="panel overlap">
    <div class="panel-head">
      <h2><?= e("{$student['first_name']} {$student['last_name']}") ?> <span class="muted" style="font-family:var(--font);font-weight:400;font-size:15px">· <?= e($student['student_no']) ?></span></h2>
      <?php if (count($opts) > 1): ?>
      <form method="get" class="panel-tools no-print"><label class="sr-only" for="term">Term</label>
        <select id="term" name="term" onchange="this.form.submit()"><?= select_options($opts, $termId) ?></select></form>
      <?php endif; ?>
    </div>
    <div class="panel-body">
      <?php if (!$rows): ?>
        <p class="muted" style="margin:0">No classes for this term.<?= $term && $term['enrollment_open'] ? ' <a href="' . url('5-enrollment/enroll.php') . '">Enroll now</a>.' : '' ?></p>
      <?php else: ?>
        <?= render_timetable($rows) ?>
      <?php endif; ?>
    </div>
  </section>

  <?php if ($rows): ?>
  <section class="panel">
    <div class="panel-head"><h2>Class list</h2><span class="muted"><?= units_fmt(units_total($rows)) ?> units</span></div>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Course</th><th>Section</th><th>Instructor</th><th>Schedule</th><th>Room</th><th class="num">Units</th></tr></thead>
      <tbody><?php foreach ($rows as $r): ?>
        <tr><td><b style="color:var(--ink)"><?= e($r['course_code']) ?></b> <?= e($r['course_title']) ?></td><td><?= e($r['section_code']) ?></td><td><?= e($r['instructor'] ?: 'TBA') ?></td>
            <td><?= e(meetings_text($r['meetings'])) ?></td><td><?= e($r['room'] ?: 'TBA') ?></td><td class="num"><?= units_fmt($r['units']) ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
  </section>
  <?php endif; ?>
</div>
<?php page_footer();
