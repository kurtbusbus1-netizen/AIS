<?php
// Student side: pick a class and evaluate its instructor. Answers are saved without the student's name.
require __DIR__ . '/../shared/student_init.php';
require __DIR__ . '/../shared/evaluation.php';
verify_csrf();

$openTerm = eval_open_term();
$classes = $openTerm ? eval_student_classes((int)$student['id'], (int)$openTerm['id']) : [];
$byId = [];
foreach ($classes as $c) $byId[(int)$c['section_id']] = $c;

// Answers typed so far (kept when the form is shown again with an error)
$stickyR = is_array($_POST['r'] ?? null) ? array_filter($_POST['r'], 'is_string') : [];
$stickyC = is_array($_POST['c'] ?? null) ? array_filter($_POST['c'], 'is_string') : [];

$sectionId = (int)input('section');
$current = $byId[$sectionId] ?? null;
$error = null;

if ($sectionId && !$current && $openTerm) {
    flash('error', 'That class is not on your list for this evaluation.');
    redirect('7-faculty-evaluation/evaluate.php');
}

if ($current && is_post()) {
    $ratings = is_array($_POST['r'] ?? null) ? $_POST['r'] : [];
    $comments = is_array($_POST['c'] ?? null) ? $_POST['c'] : [];
    $error = eval_submit((int)$student['id'], $sectionId, $ratings, $comments);
    if ($error === null) {
        flash('ok', 'Thank you. Your evaluation of ' . $current['course_code'] . ' was submitted anonymously.');
        redirect('7-faculty-evaluation/evaluate.php');
    }
    if ($error === 'You already evaluated this class.') { flash('info', $error); redirect('7-faculty-evaluation/evaluate.php'); }
}

$doneCount = count(array_filter($classes, fn($c) => (int)$c['done'] > 0));

page_header('Evaluate my instructors', 'student');
page_hero('Faculty', 'evaluation', $openTerm ? term_label($openTerm) . ' · your answers are anonymous' : 'Not open right now');
echo eval_styles();
?>
<div class="wrap page">
<?php if (!$openTerm): ?>
  <section class="panel"><div class="panel-body"><p class="muted" style="margin:0">Faculty evaluation is not open right now. The registrar opens it near the end of the term, so check back then.</p></div></section>

<?php elseif ($current && !((int)$current['done'])): $questions = eval_questions(); ?>
  <section class="panel">
    <div class="panel-head"><h2><?= e($current['course_code']) ?> · <?= e($current['course_title']) ?></h2>
      <span class="muted">Section <?= e($current['section_code']) ?> · <?= e(eval_instructor_name($current)) ?></span></div>
    <div class="panel-body">
      <div class="notice info" style="margin-top:0"><b>Your answers are anonymous.</b> Your instructor and the school see only combined results, and only after enough students have answered. You can submit once per class and cannot change it afterward.</div>
      <?php if ($error): ?><div class="notice bad"><?= e($error) ?></div><?php endif; ?>
      <?php if (!$questions): ?><p class="muted">There are no evaluation questions yet. Please ask the registrar.</p>
      <?php else: ?>
      <form method="post" novalidate>
        <?= csrf_field() ?><input type="hidden" name="section" value="<?= $sectionId ?>">
        <?php $lastCat = null; foreach ($questions as $qn): $qid = (int)$qn['id'];
            if ($qn['category'] !== $lastCat) { echo '<div class="eval-cat">' . e($qn['category']) . '</div>'; $lastCat = $qn['category']; } ?>
        <div class="eval-q">
          <?php if ($qn['kind'] === 'rating'): ?>
            <fieldset style="border:0;padding:0;margin:0"><legend style="padding:0"><p><?= e($qn['text']) ?></p></legend>
              <div class="rate">
              <?php foreach (EVAL_SCALE as $val => $label): ?>
                <label><input type="radio" name="r[<?= $qid ?>]" value="<?= $val ?>" required<?= (string)($stickyR[$qid] ?? '') === (string)$val ? ' checked' : '' ?>><span><b><?= $val ?></b><?= e($label) ?></span></label>
              <?php endforeach; ?>
              </div>
            </fieldset>
          <?php else: ?>
            <div class="field"><label for="c-<?= $qid ?>"><?= e($qn['text']) ?> <span class="muted" style="font-weight:400">(optional)</span></label>
              <textarea id="c-<?= $qid ?>" name="c[<?= $qid ?>]" maxlength="<?= EVAL_COMMENT_MAX ?>"><?= e($stickyC[$qid] ?? '') ?></textarea></div>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>
        <div style="display:flex;gap:10px;margin-top:20px;flex-wrap:wrap">
          <button class="btn btn-red btn-lg" type="submit"><?= icon('check') ?> Submit evaluation</button>
          <a class="btn btn-ghost btn-lg" href="<?= url('7-faculty-evaluation/evaluate.php') ?>">Cancel</a>
        </div>
      </form>
      <?php endif; ?>
    </div>
  </section>

<?php else: ?>
  <div class="stats">
    <div class="stat"><small>Your classes</small><b><?= count($classes) ?></b><span><?= e(term_label($openTerm)) ?></span></div>
    <div class="stat"><small>Evaluated</small><b><?= $doneCount ?></b><span>Submitted</span></div>
    <div class="stat"><small>Still to do</small><b><?= count($classes) - $doneCount ?></b><span>Takes about 2 minutes each</span></div>
  </div>
  <section class="panel" style="margin-top:24px">
    <div class="panel-head"><h2>Classes to evaluate</h2></div>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Course</th><th>Section</th><th>Instructor</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php if (!$classes): ?><tr class="empty-row"><td colspan="5">You are not enrolled in any classes this term.</td></tr>
      <?php else: foreach ($classes as $c): ?>
        <tr>
          <td><b style="color:var(--ink)"><?= e($c['course_code']) ?></b><br><small class="muted"><?= e($c['course_title']) ?></small></td>
          <td><?= e($c['section_code']) ?></td>
          <td><?= e(eval_instructor_name($c)) ?></td>
          <td><?= (int)$c['done'] ? '<span class="chip green">Submitted</span>' : '<span class="chip amber">To do</span>' ?></td>
          <td><?php if (!(int)$c['done']): ?><a class="btn btn-red btn-sm" href="<?= url('7-faculty-evaluation/evaluate.php?section=' . (int)$c['section_id']) ?>">Evaluate <?= icon('arrow') ?></a><?php endif; ?></td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table></div>
  </section>
<?php endif; ?>
</div>
<?php page_footer();
