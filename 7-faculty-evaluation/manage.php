<?php
// Registrar's side of faculty evaluation: open or close the evaluation for a term, and manage the question list.
require __DIR__ . '/../shared/admin_init.php';
require __DIR__ . '/../shared/evaluation.php';

$errors = [];
$kinds = ['rating' => 'Rating (1 to 5)', 'comment' => 'Written comment'];

if (is_post()) {
    $act = input('action');
    switch ($act) {
        case 'open_period': {
            $termId = (int)input('term_id');
            $closes = input('closes_on');
            if (!q_val("SELECT id FROM terms WHERE id = ?", [$termId])) { flash('error', 'Pick a term.'); break; }
            if ($closes !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $closes) || strtotime($closes) === false)) { flash('error', 'Use a valid closing date.'); break; }
            if ($closes !== '' && $closes < date('Y-m-d')) { flash('error', 'The closing date cannot be in the past.'); break; }
            if (!eval_questions()) { flash('error', 'Add at least one active question before opening an evaluation.'); break; }
            q("INSERT INTO eval_periods (term_id, is_open, closes_on, opened_at) VALUES (?, 1, ?, ?)
               ON CONFLICT(term_id) DO UPDATE SET is_open = 1, closes_on = excluded.closes_on, opened_at = excluded.opened_at",
              [$termId, $closes === '' ? null : $closes, now_sql()]);
            audit('eval.open', 'term', $termId, ['closes_on' => $closes ?: null]);
            flash('ok', 'Evaluation is open for students.');
            break;
        }
        case 'close_period': {
            $termId = (int)input('term_id');
            q("UPDATE eval_periods SET is_open = 0 WHERE term_id = ?", [$termId]);
            audit('eval.close', 'term', $termId);
            flash('ok', 'Evaluation closed. Students can no longer submit.');
            break;
        }
        case 'q_add':
        case 'q_edit': {
            $id = (int)input('id');
            $cat = input('category'); $text = input('text'); $kind = input('kind', 'rating'); $order = input('sort_order', '0');
            if ($cat === '' || mb_strlen($cat) > 60) { flash('error', 'Enter a category (up to 60 characters).'); break; }
            if ($text === '' || mb_strlen($text) > 300) { flash('error', 'Enter the question (up to 300 characters).'); break; }
            if (!preg_match('/^-?\d{1,5}$/', $order)) $order = '0';
            if ($act === 'q_add') {
                if (!isset($kinds[$kind])) $kind = 'rating';
                q("INSERT INTO eval_questions (category, text, kind, sort_order) VALUES (?, ?, ?, ?)", [$cat, $text, $kind, (int)$order]);
                audit('eval.question_add', 'eval_question', (int)db()->lastInsertId());
                flash('ok', 'Question added.');
            } else {
                if (!q_val("SELECT id FROM eval_questions WHERE id = ?", [$id])) { flash('error', 'That question was not found.'); break; }
                q("UPDATE eval_questions SET category = ?, text = ?, sort_order = ? WHERE id = ?", [$cat, $text, (int)$order, $id]);
                audit('eval.question_edit', 'eval_question', $id);
                flash('ok', 'Question saved.');
            }
            break;
        }
        case 'q_toggle': {
            $id = (int)input('id');
            q("UPDATE eval_questions SET is_active = 1 - is_active WHERE id = ?", [$id]);
            audit('eval.question_toggle', 'eval_question', $id);
            flash('ok', 'Question updated.');
            break;
        }
        case 'q_delete': {
            $id = (int)input('id');
            if (q_val("SELECT 1 FROM eval_answers WHERE question_id = ? LIMIT 1", [$id])) { flash('error', 'This question already has answers, so it can only be hidden, not deleted.'); break; }
            q("DELETE FROM eval_questions WHERE id = ?", [$id]);
            audit('eval.question_delete', 'eval_question', $id);
            flash('ok', 'Question deleted.');
            break;
        }
    }
    redirect('7-faculty-evaluation/manage.php');
}

$terms = q_all("SELECT * FROM terms ORDER BY start_date DESC");
$questions = eval_questions(false);
$answered = array_flip(array_map('intval', array_column(q_all("SELECT DISTINCT question_id FROM eval_answers"), 'question_id')));

$openTerm = eval_open_term();
$submitted = $openTerm ? (int)q_val("SELECT COUNT(*) FROM eval_submissions WHERE term_id = ?", [$openTerm['id']]) : 0;
$possible = $openTerm ? (int)q_val("SELECT COUNT(*) FROM enrollments en JOIN sections s ON s.id = en.section_id WHERE s.term_id = ? AND en.status = 'enrolled'", [$openTerm['id']]) : 0;
$activeQ = count(array_filter($questions, fn($x) => (int)$x['is_active']));

page_header('Faculty evaluation', 'admin');
page_hero('Faculty', 'evaluation', 'Open an evaluation for a term, choose the questions students answer, then read the results. Answers are anonymous.',
    '<a class="btn btn-red" href="' . url('7-faculty-evaluation/results.php') . '">' . icon('grid') . ' View results</a>');
echo eval_styles();
?>
<div class="wrap page">
  <div class="stats">
    <div class="stat"><small>Evaluation open for</small><b style="font-size:24px;line-height:1.4"><?= $openTerm ? e(term_label($openTerm)) : 'No term' ?></b><span><?= $openTerm ? 'Students can submit now' : 'Open a term below' ?></span></div>
    <div class="stat"><small>Submitted</small><b><?= $submitted ?></b><span>of <?= $possible ?> class evaluations possible</span></div>
    <div class="stat"><small>Completion</small><b><?= $possible ? round($submitted / $possible * 100) . '%' : '—' ?></b><span>For the open term</span></div>
    <div class="stat"><small>Active questions</small><b><?= $activeQ ?></b><span>Shown to students</span></div>
  </div>

  <div class="notice info" style="margin-top:24px">
    <b>How anonymity works.</b> The system remembers <i>that</i> a student evaluated a class (so they cannot do it twice) but not <i>what</i> they answered.
    Answers carry no student name or time. Results and comments stay hidden until at least <?= EVAL_MIN_RESPONSES ?> students have answered a class.
  </div>

  <section class="panel" style="margin-top:24px">
    <div class="panel-head"><h2>Evaluation periods</h2></div>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Term</th><th>Status</th><th class="num">Submitted</th><th>Closing date</th><th></th></tr></thead>
      <tbody>
      <?php if (!$terms): ?><tr class="empty-row"><td colspan="5">No terms yet. Add a term first in Terms and programs.</td></tr>
      <?php else: foreach ($terms as $t):
          $p = eval_period((int)$t['id']); [$sk, $sc, $sl] = eval_period_status($p);
          $n = (int)q_val("SELECT COUNT(*) FROM eval_submissions WHERE term_id = ?", [$t['id']]); ?>
        <tr>
          <td><b style="color:var(--ink)"><?= e(term_label($t)) ?></b><?= $t['is_current'] ? ' <span class="chip blue">Current</span>' : '' ?></td>
          <td><span class="chip <?= $sc ?>"><?= e($sl) ?></span></td>
          <td class="num"><?= $n ?></td>
          <td>
            <form method="post" class="inline" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
              <?= csrf_field() ?><input type="hidden" name="action" value="open_period"><input type="hidden" name="term_id" value="<?= (int)$t['id'] ?>">
              <label class="sr-only" for="closes-<?= (int)$t['id'] ?>">Closing date</label>
              <input id="closes-<?= (int)$t['id'] ?>" type="date" name="closes_on" value="<?= e($p['closes_on'] ?? '') ?>" min="<?= date('Y-m-d') ?>" style="height:38px">
              <button class="btn btn-red btn-sm" type="submit"><?= $sk === 'open' ? 'Update date' : ($p ? 'Reopen' : 'Open') ?></button>
            </form>
          </td>
          <td>
            <?php if ($sk === 'open'): ?>
            <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="close_period"><input type="hidden" name="term_id" value="<?= (int)$t['id'] ?>">
              <button class="btn btn-ghost btn-sm" type="submit">Close</button></form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table></div>
  </section>

  <section class="panel" style="margin-top:24px">
    <div class="panel-head"><h2>Questions</h2><span class="muted">Ratings use a 1 to 5 scale: 5 = strongly agree, 1 = strongly disagree</span></div>
    <div class="panel-body">
      <?php if (!$questions): ?><p class="muted" style="margin:0">No questions yet. Add one below.</p><?php endif; ?>
      <?php foreach ($questions as $qn): $locked = isset($answered[(int)$qn['id']]); ?>
      <form method="post" class="eval-q">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$qn['id'] ?>">
        <div class="form-grid" style="margin-top:0;grid-template-columns:minmax(0,1fr) minmax(0,2.4fr) 90px">
          <div class="field"><label for="cat-<?= (int)$qn['id'] ?>">Category</label><input id="cat-<?= (int)$qn['id'] ?>" name="category" value="<?= e($qn['category']) ?>" maxlength="60" required></div>
          <div class="field"><label for="txt-<?= (int)$qn['id'] ?>">Question <span class="chip <?= $qn['kind'] === 'rating' ? 'blue' : 'gray' ?>"><?= e($kinds[$qn['kind']]) ?></span><?= (int)$qn['is_active'] ? '' : ' <span class="chip amber">Hidden</span>' ?></label>
            <input id="txt-<?= (int)$qn['id'] ?>" name="text" value="<?= e($qn['text']) ?>" maxlength="300" required></div>
          <div class="field"><label for="ord-<?= (int)$qn['id'] ?>">Order</label><input id="ord-<?= (int)$qn['id'] ?>" name="sort_order" type="number" value="<?= (int)$qn['sort_order'] ?>"></div>
        </div>
        <div style="display:flex;gap:8px;margin-top:10px;flex-wrap:wrap">
          <button class="btn btn-red btn-sm" type="submit" name="action" value="q_edit">Save</button>
          <button class="btn btn-ghost btn-sm" type="submit" name="action" value="q_toggle"><?= (int)$qn['is_active'] ? 'Hide' : 'Show' ?></button>
          <?php if (!$locked): ?><button class="btn btn-ghost btn-sm" type="submit" name="action" value="q_delete" onclick="return confirm('Delete this question?')"><?= icon('trash') ?> Delete</button>
          <?php else: ?><span class="muted" style="align-self:center;font-size:12px">Has answers, so it can only be hidden</span><?php endif; ?>
        </div>
      </form>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="panel" style="margin-top:24px">
    <div class="panel-head"><h2>Add a question</h2></div>
    <form method="post" class="panel-body">
      <?= csrf_field() ?><input type="hidden" name="action" value="q_add">
      <div class="form-grid" style="margin-top:0">
        <div class="field"><label for="n-cat">Category</label><input id="n-cat" name="category" maxlength="60" placeholder="Communication" required></div>
        <div class="field"><label for="n-kind">Type</label><select id="n-kind" name="kind"><?= select_options($kinds, 'rating') ?></select></div>
        <div class="field full"><label for="n-text">Question</label><input id="n-text" name="text" maxlength="300" placeholder="The instructor is approachable." required></div>
        <div class="field"><label for="n-ord">Order</label><input id="n-ord" name="sort_order" type="number" value="<?= (count($questions) + 1) * 10 ?>"><span class="hint">Lower numbers come first.</span></div>
      </div>
      <button class="btn btn-red" type="submit" style="margin-top:16px"><?= icon('plus') ?> Add question</button>
    </form>
  </section>
</div>
<?php page_footer();
