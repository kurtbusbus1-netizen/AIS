<?php
// Results of faculty evaluation. Registrar: everything. Chair: classes of their program. Instructor: their own classes.
// Nothing is shown for a class until at least EVAL_MIN_RESPONSES students have answered, so no single student can be picked out.
$ALLOWED = ['admin', 'super_admin', 'chair', 'instructor'];
require __DIR__ . '/../shared/admin_init.php';
require __DIR__ . '/../shared/evaluation.php';

$latest = (int)q_val("SELECT term_id FROM eval_responses ORDER BY id DESC LIMIT 1");
$openTerm = eval_open_term();
$termId = (int)(input('term') ?: ($openTerm['id'] ?? ($latest ?: ($term['id'] ?? 0))));
$selTerm = $termId ? q_one("SELECT * FROM terms WHERE id = ?", [$termId]) : null;
$period = $selTerm ? eval_period($termId) : null;
[$pKey, $pChip, $pLabel] = eval_period_status($period);

$sections = $selTerm ? eval_sections_for($user, $termId) : [];
$byId = [];
foreach ($sections as $s) $byId[(int)$s['id']] = $s;

$sectionId = (int)input('section');
$sec = $byId[$sectionId] ?? null;
if ($sectionId && !$sec) { flash('error', 'You do not have results for that class.'); redirect('7-faculty-evaluation/results.php?term=' . $termId); }

$min = EVAL_MIN_RESPONSES;
$rate = fn($r, $e) => $e > 0 ? round($r / $e * 100) : 0;
$canShow = fn(int $n) => $n >= $min;

// ---------- Class list view ----------
$rows = [];
foreach ($sections as $s) {
    $ids = [(int)$s['id']];
    $n = (int)$s['responses'];
    $avg = $canShow($n) ? eval_overall($ids) : null;
    $rows[] = ['s' => $s, 'n' => $n, 'avg' => $avg, 'rate' => $rate($n, (int)$s['enrolled'])];
}

if (!$sec && input('export') === 'csv') {
    send_csv('faculty-evaluation-' . $termId . '.csv', ['Course', 'Title', 'Section', 'Instructor', 'Enrolled', 'Responses', 'Response rate %', 'Average (1-5)', 'Rating'],
        array_map(fn($r) => [$r['s']['course_code'], $r['s']['course_title'], $r['s']['section_code'], eval_instructor_name($r['s']), $r['s']['enrolled'], $r['n'], $r['rate'],
            $r['avg'] !== null ? number_format($r['avg'], 2) : 'Hidden (fewer than ' . $min . ' responses)', $r['avg'] !== null ? eval_rating_label($r['avg']) : ''], $rows));
}

// Per-instructor summary (registrar and chair; an instructor sees only themselves anyway)
$people = [];
foreach ($rows as $r) {
    $s = $r['s'];
    $key = $s['instructor_user_id'] ? 'u' . $s['instructor_user_id'] : 'n' . strtolower(trim((string)$s['instructor']));
    $people[$key]['name'] = eval_instructor_name($s);
    $people[$key]['ids'][] = (int)$s['id'];
    $people[$key]['classes'] = ($people[$key]['classes'] ?? 0) + 1;
    $people[$key]['n'] = ($people[$key]['n'] ?? 0) + $r['n'];
    $people[$key]['enrolled'] = ($people[$key]['enrolled'] ?? 0) + (int)$s['enrolled'];
}
foreach ($people as &$p) $p['avg'] = $canShow($p['n']) ? eval_overall($p['ids']) : null;
unset($p);
uasort($people, fn($a, $b) => strcmp($a['name'], $b['name']));

$totalN = array_sum(array_column($rows, 'n'));
$totalEnrolled = array_sum(array_map(fn($r) => (int)$r['s']['enrolled'], $rows));
$allAvg = $canShow($totalN) ? eval_overall(array_keys($byId)) : null;

page_header('Evaluation results', 'admin');
$roleNote = eval_is_registrar($user) ? 'All classes' : ($user['role'] === 'chair' ? 'Classes of your program' : 'Your classes');
page_hero('Evaluation', 'results', ($selTerm ? term_label($selTerm) : 'No term') . ' · ' . $roleNote);
echo eval_styles();

$termTools = '<form class="panel-tools" method="get"><label class="sr-only" for="term">Term</label><select id="term" name="term" onchange="this.form.submit()">'
    . select_options(terms_map() ?: ['' => 'No terms'], $termId) . '</select></form>';
?>
<div class="wrap page">
<?php if ($sec): $ids = [(int)$sec['id']]; $n = (int)$sec['responses']; $visible = $canShow($n); ?>
  <p style="margin:0 0 16px"><a class="btn btn-ghost btn-sm" href="<?= url('7-faculty-evaluation/results.php?term=' . $termId) ?>"><?= icon('left') ?> All classes</a></p>
  <div class="stats">
    <div class="stat"><small>Class</small><b style="font-size:24px;line-height:1.4"><?= e($sec['course_code']) ?> · <?= e($sec['section_code']) ?></b><span><?= e(eval_instructor_name($sec)) ?></span></div>
    <div class="stat"><small>Responses</small><b><?= $n ?></b><span>of <?= (int)$sec['enrolled'] ?> enrolled (<?= $rate($n, (int)$sec['enrolled']) ?>%)</span></div>
    <div class="stat"><small>Overall rating</small><b><?= $visible && ($ov = eval_overall($ids)) !== null ? number_format($ov, 2) : '—' ?></b><span><?= $visible ? 'Out of 5.00' : 'Hidden for now' ?></span></div>
    <div class="stat"><small>Result</small><b style="font-size:22px;line-height:1.6"><?= $visible ? eval_rating_chip($ov ?? null) : '<span class="chip gray">Not enough answers</span>' ?></b><span><?= e($sec['course_title']) ?></span></div>
  </div>

  <?php if (!$visible): ?>
  <div class="notice info" style="margin-top:24px"><b>Results are hidden for now.</b> To keep students anonymous, a class's results appear once at least <?= $min ?> students have answered. This class has <?= $n ?>.</div>
  <?php else:
      $stats = eval_question_stats($ids);
      $questions = eval_questions(false);
      $ratingQs = array_values(array_filter($questions, fn($x) => $x['kind'] === 'rating' && isset($stats[(int)$x['id']])));
      $commentQs = array_values(array_filter($questions, fn($x) => $x['kind'] === 'comment'));
      $cats = [];
      foreach ($ratingQs as $x) $cats[$x['category']][] = $x;
  ?>
  <?php foreach ($cats as $cat => $qs):
      $catAvg = array_sum(array_map(fn($x) => (float)$stats[(int)$x['id']]['avg'], $qs)) / count($qs); ?>
  <section class="panel" style="margin-top:24px">
    <div class="panel-head"><h2><?= e($cat) ?></h2><span class="muted">Average <b style="color:var(--ink)"><?= number_format($catAvg, 2) ?></b></span></div>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Question</th><th>Average</th><th>Answers (5 to 1)</th></tr></thead>
      <tbody>
      <?php foreach ($qs as $x): $st = $stats[(int)$x['id']]; ?>
        <tr><td><?= e($x['text']) ?></td><td><?= eval_score_bar((float)$st['avg']) ?></td>
            <td><small class="muted"><?= (int)$st['c5'] ?> · <?= (int)$st['c4'] ?> · <?= (int)$st['c3'] ?> · <?= (int)$st['c2'] ?> · <?= (int)$st['c1'] ?></small></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </section>
  <?php endforeach; ?>

  <?php foreach ($commentQs as $x): $cm = eval_comments($ids, (int)$x['id']); ?>
  <section class="panel" style="margin-top:24px">
    <div class="panel-head"><h2><?= e($x['text']) ?></h2><span class="muted"><?= count($cm) ?> comment<?= count($cm) === 1 ? '' : 's' ?>, listed alphabetically</span></div>
    <div class="panel-body">
      <?php if (!$cm): ?><p class="muted" style="margin:0">No comments.</p>
      <?php else: ?><ul class="comment-list"><?php foreach ($cm as $c): ?><li><?= e($c) ?></li><?php endforeach; ?></ul><?php endif; ?>
    </div>
  </section>
  <?php endforeach; ?>
  <?php endif; ?>

<?php else: ?>
  <div class="stats">
    <div class="stat"><small>Evaluation status</small><b style="font-size:24px;line-height:1.4"><?= e($pLabel) ?></b><span><?= $period && !empty($period['closes_on']) ? 'Closes ' . e(fmt_date($period['closes_on'], 'M j, Y')) : 'For this term' ?></span></div>
    <div class="stat"><small>Responses</small><b><?= $totalN ?></b><span>of <?= $totalEnrolled ?> possible (<?= $rate($totalN, $totalEnrolled) ?>%)</span></div>
    <div class="stat"><small>Overall rating</small><b><?= $allAvg !== null ? number_format($allAvg, 2) : '—' ?></b><span><?= $allAvg !== null ? e(eval_rating_label($allAvg)) : 'Needs ' . $min . '+ responses' ?></span></div>
    <div class="stat"><small>Classes</small><b><?= count($rows) ?></b><span><?= count(array_filter($rows, fn($r) => $canShow($r['n']))) ?> with results showing</span></div>
  </div>

  <div class="notice info" style="margin-top:24px">Results stay hidden for a class until at least <?= $min ?> students have answered, so no one can tell who said what. Comments are listed alphabetically, not in the order they were sent.</div>

  <?php if (count($people) > 1 || eval_is_registrar($user)): ?>
  <section class="panel" style="margin-top:24px">
    <div class="panel-head"><h2>By instructor</h2></div>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Instructor</th><th class="num">Classes</th><th class="num">Responses</th><th>Average</th><th>Result</th></tr></thead>
      <tbody>
      <?php if (!$people): ?><tr class="empty-row"><td colspan="5">No classes in this term.</td></tr>
      <?php else: foreach ($people as $p): ?>
        <tr><td><b style="color:var(--ink)"><?= e($p['name']) ?></b></td><td class="num"><?= (int)$p['classes'] ?></td>
            <td class="num"><?= (int)$p['n'] ?> / <?= (int)$p['enrolled'] ?></td><td><?= eval_score_bar($p['avg']) ?></td>
            <td><?= $p['avg'] !== null ? eval_rating_chip($p['avg']) : '<span class="chip gray">Hidden</span>' ?></td></tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table></div>
  </section>
  <?php endif; ?>

  <section class="panel" style="margin-top:24px">
    <div class="panel-head"><h2>By class</h2>
      <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap"><?= $termTools ?>
        <a class="btn btn-ghost btn-sm" href="<?= url('7-faculty-evaluation/results.php?' . http_build_query(['term' => $termId, 'export' => 'csv'])) ?>"><?= icon('download') ?> CSV</a></div></div>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Class</th><th>Instructor</th><th class="num">Responses</th><th>Average</th><th></th></tr></thead>
      <tbody>
      <?php if (!$rows): ?><tr class="empty-row"><td colspan="5">No classes to show for this term.</td></tr>
      <?php else: foreach ($rows as $r): $s = $r['s']; ?>
        <tr><td><b style="color:var(--ink)"><?= e($s['course_code']) ?></b> · <?= e($s['section_code']) ?><br><small class="muted"><?= e($s['course_title']) ?></small></td>
            <td><?= e(eval_instructor_name($s)) ?></td>
            <td class="num"><?= $r['n'] ?> / <?= (int)$s['enrolled'] ?><br><small class="muted"><?= $r['rate'] ?>%</small></td>
            <td><?= $r['avg'] !== null ? eval_score_bar($r['avg']) : '<span class="chip gray">' . ($r['n'] >= $min ? 'No ratings' : 'Hidden') . '</span>' ?></td>
            <td><a class="btn btn-ghost btn-sm" href="<?= url('7-faculty-evaluation/results.php?' . http_build_query(['term' => $termId, 'section' => (int)$s['id']])) ?>">Details <?= icon('arrow') ?></a></td></tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table></div>
  </section>
<?php endif; ?>
</div>
<?php page_footer();
