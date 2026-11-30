<?php
// Academic standing for a term: dean's list, good standing, and probation, from approved grades.
$ALLOWED = ['admin', 'super_admin', 'chair'];
require __DIR__ . '/../shared/admin_init.php';
$gradedTermId = (int)q_val("SELECT s.term_id FROM sections s JOIN terms t ON t.id = s.term_id JOIN enrollments e ON e.section_id = s.id
                              WHERE s.grades_status = 'approved' AND e.grade IS NOT NULL AND e.status = 'enrolled'
                              GROUP BY s.term_id ORDER BY t.end_date DESC LIMIT 1");
$termId = (int)(input('term') ?: ($gradedTermId ?: ($term['id'] ?? 0)));
$selTerm = $termId ? q_one("SELECT * FROM terms WHERE id = ?", [$termId]) : null;
$prog = $user['role'] === 'chair' ? (int)$user['program_id'] : (int)input('program');
$show = input('show', 'deans');

$rows = $selTerm ? q_all("SELECT st.id, st.student_no, st.first_name, st.last_name, st.year_level, p.code AS program_code, en.grade, c.units, s.grades_status
                          FROM enrollments en JOIN sections s ON s.id = en.section_id JOIN courses c ON c.id = s.course_id
                          JOIN students st ON st.id = en.student_id LEFT JOIN programs p ON p.id = st.program_id
                          WHERE s.term_id = ? AND en.status = 'enrolled' AND (? = 0 OR st.program_id = ?)", [$termId, $prog, $prog]) : [];
$by = [];
foreach ($rows as $r) $by[$r['id']][] = $r;
$list = [];
foreach ($by as $sid => $rs) {
    [$c, $label, $g] = term_standing(released_grades($rs));
    $list[] = ['id' => $sid, 'name' => "{$rs[0]['last_name']}, {$rs[0]['first_name']}", 'no' => $rs[0]['student_no'], 'program' => $rs[0]['program_code'], 'year' => $rs[0]['year_level'], 'chip' => $c, 'label' => $label, 'gwa' => $g, 'units' => array_sum(array_column($rs, 'units'))];
}
$counts = array_count_values(array_column($list, 'label'));
$wantMap = ['deans' => "Dean's list", 'probation' => 'Probation', 'good' => 'Good standing', 'all' => null];
$want = array_key_exists($show, $wantMap) ? $wantMap[$show] : "Dean's list";
$shown = array_values(array_filter($list, fn($x) => $want === null || $x['label'] === $want));
usort($shown, fn($a, $b) => [$a['gwa'] ?? 9, $a['name']] <=> [$b['gwa'] ?? 9, $b['name']]);

if (input('export') === 'csv') send_csv('standing-' . $termId . '-' . $show . '.csv', ['Student no.', 'Name', 'Program', 'Year', 'Units', 'Term GWA', 'Standing'],
    array_map(fn($x) => [$x['no'], $x['name'], $x['program'], $x['year'], $x['units'], $x['gwa'] !== null ? number_format($x['gwa'], 2) : '', $x['label']], $shown));

page_header("Standing and dean's list", 'admin');
page_hero('Academic', 'standing', ($selTerm ? term_label($selTerm) : 'No term') . " · Dean's list: term GWA 1.75 or better, no grade below 2.50, at least 15 units, all grades approved");
?>
<div class="wrap page">
  <div class="stats">
    <div class="stat"><small>Dean's list</small><b><?= (int)($counts["Dean's list"] ?? 0) ?></b><span>students</span></div>
    <div class="stat"><small>Good standing</small><b><?= (int)($counts['Good standing'] ?? 0) ?></b><span>students</span></div>
    <div class="stat"><small>Probation</small><b><?= (int)($counts['Probation'] ?? 0) ?></b><span>failed half their units or more</span></div>
    <div class="stat"><small>No grades yet</small><b><?= (int)($counts['No grades yet'] ?? 0) ?></b><span>waiting for approval</span></div>
  </div>
  <section class="panel" style="margin-top:24px">
    <div class="panel-head"><h2><?= e($want ?? 'All students') ?></h2>
      <form class="panel-tools" method="get">
        <label class="sr-only" for="term">Term</label><select id="term" name="term" onchange="this.form.submit()"><?= select_options(terms_map() ?: ['' => 'No terms'], $termId) ?></select>
        <?php if ($user['role'] !== 'chair'): ?><label class="sr-only" for="program">Program</label><select id="program" name="program" onchange="this.form.submit()"><?= select_options(['0' => 'All programs'] + programs_map(), $prog) ?></select><?php endif; ?>
        <label class="sr-only" for="show">Show</label><select id="show" name="show" onchange="this.form.submit()"><?= select_options(['deans' => "Dean's list", 'good' => 'Good standing', 'probation' => 'Probation', 'all' => 'Everyone'], $show) ?></select>
        <a class="btn btn-ghost btn-sm" href="<?= url('3-courses-grades/standing.php?' . http_build_query(['term' => $termId, 'program' => $prog, 'show' => $show, 'export' => 'csv'])) ?>"><?= icon('download') ?> CSV</a>
      </form></div>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Student</th><th>Program</th><th class="num">Units</th><th class="num">Term GWA</th><th>Standing</th></tr></thead>
      <tbody>
      <?php if (!$shown): ?><tr class="empty-row"><td colspan="5">No students in this list.</td></tr>
      <?php else: foreach ($shown as $x): ?>
        <tr><td><b style="color:var(--ink)"><?= e($x['name']) ?></b><br><small class="muted"><?= e($x['no']) ?></small></td><td><?= e($x['program'] ?: '—') ?> <?= (int)$x['year'] ?></td>
          <td class="num"><?= units_fmt($x['units']) ?></td><td class="num"><b><?= $x['gwa'] !== null ? number_format($x['gwa'], 2) : '—' ?></b></td><td><span class="chip <?= $x['chip'] ?>"><?= e($x['label']) ?></span></td></tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table></div>
  </section>
</div>
<?php page_footer();
