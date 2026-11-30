<?php
// Staggered enlistment: give each year level (or program) its own time slot so 8,000 students don't all enroll in the same minute.
require __DIR__ . '/../shared/admin_init.php';
$termId = (int)(input('term') ?: ($term['id'] ?? 0));
$selTerm = $termId ? q_one("SELECT * FROM terms WHERE id = ?", [$termId]) : null;

if (is_post() && $selTerm) {
    if (term_closed($selTerm)) {
        flash('error', 'This term is closed. Enlistment slots cannot be changed.');
        redirect('5-enrollment/windows.php?term=' . $termId);
    }
    $maxClose = effective_add_drop_deadline($selTerm);
    if (input('action') === 'add') {
        $a = str_replace('T', ' ', input('opens_at')); $b = str_replace('T', ' ', input('closes_at'));
        if (input('label') === '' || !strtotime($a) || !strtotime($b) || $b <= $a) flash('error', 'Give the slot a name and a closing time after its opening time.');
        elseif ($maxClose && date('Y-m-d', strtotime($b)) > $maxClose) flash('error', 'Enlistment slot must close on or before the add/drop deadline (' . fmt_date($maxClose, 'M j, Y') . ').');
        else {
            q("INSERT INTO enlistment_windows (term_id, label, year_level, program_id, opens_at, closes_at) VALUES (?, ?, ?, ?, ?, ?)",
              [$termId, input('label'), ctype_digit(input('year_level')) ? (int)input('year_level') : null, ctype_digit(input('program_id')) ? (int)input('program_id') : null, date('Y-m-d H:i:s', strtotime($a)), date('Y-m-d H:i:s', strtotime($b))]);
            audit('enlistment_window_added', 'term', $termId, ['label' => input('label')]);
            flash('ok', 'Enlistment slot added.');
        }
    }
    if (input('action') === 'delete') { q("DELETE FROM enlistment_windows WHERE id = ? AND term_id = ?", [(int)input('id'), $termId]); flash('ok', 'Slot removed.'); }
    if (input('action') === 'preset') {
        // Seniors first: 4th year day 1, 3rd year day 2, and so on, 8am to 8pm
        $start = strtotime(input('start_date') ?: 'tomorrow');
        $lastDay = date('Y-m-d', strtotime('+3 day', $start));
        if ($maxClose && $lastDay > $maxClose) {
            flash('error', 'Preset slots would run past the add/drop deadline (' . fmt_date($maxClose, 'M j, Y') . '). Pick an earlier start date.');
        } else {
            tx_begin();
            foreach ([4, 3, 2, 1] as $i => $yl) {
                $day = date('Y-m-d', strtotime("+$i day", $start));
                q("INSERT INTO enlistment_windows (term_id, label, year_level, opens_at, closes_at) VALUES (?, ?, ?, ?, ?)", [$termId, ['', '1st', '2nd', '3rd', '4th'][$yl] . ' year', $yl, "$day 08:00:00", "$day 20:00:00"]);
            }
            tx_commit();
            flash('ok', 'Added one day per year level, seniors first. Adjust as needed.');
        }
    }
    redirect('5-enrollment/windows.php?term=' . $termId);
}
$wins = $selTerm ? q_all("SELECT w.*, p.code AS program_code FROM enlistment_windows w LEFT JOIN programs p ON p.id = w.program_id WHERE w.term_id = ? ORDER BY w.opens_at", [$termId]) : [];
$now = now_sql();

page_header('Enlistment schedule', 'admin');
page_hero('Enlistment', 'schedule', ($selTerm ? term_label($selTerm) : 'No term') . ($wins ? ' · students can enlist only during their slot' : ' · no slots: everyone can enlist while enrollment is open'));
?>
<div class="wrap page">
  <div class="two-col overlap">
    <section class="panel">
      <div class="panel-head"><h2>Slots</h2>
        <form class="panel-tools" method="get"><label class="sr-only" for="term">Term</label><select id="term" name="term" onchange="this.form.submit()"><?= select_options(terms_map() ?: ['' => 'No terms'], $termId) ?></select></form></div>
      <div class="table-wrap"><table class="data">
        <thead><tr><th>Slot</th><th>Who</th><th>Opens</th><th>Closes</th><th></th></tr></thead>
        <tbody>
        <?php if (!$wins): ?><tr class="empty-row"><td colspan="5">No slots. Add them so year levels enlist on different days.</td></tr>
        <?php else: foreach ($wins as $w): $live = $w['opens_at'] <= $now && $now <= $w['closes_at']; ?>
          <tr><td><b style="color:var(--ink)"><?= e($w['label']) ?></b> <?= $live ? '<span class="chip green">Open now</span>' : ($w['closes_at'] < $now ? '<span class="chip gray">Ended</span>' : '') ?></td>
            <td><?= $w['year_level'] ? 'Year ' . (int)$w['year_level'] : 'All years' ?> · <?= e($w['program_code'] ?: 'All programs') ?></td>
            <td><?= e(date('M j, g:ia', strtotime($w['opens_at']))) ?></td><td><?= e(date('M j, g:ia', strtotime($w['closes_at']))) ?></td>
            <td class="num"><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="term" value="<?= $termId ?>"><input type="hidden" name="id" value="<?= $w['id'] ?>"><button class="btn btn-ghost btn-sm btn-icon" aria-label="Remove <?= e($w['label']) ?>"><?= icon('trash') ?></button></form></td></tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table></div>
    </section>
    <div>
      <section class="panel">
        <div class="panel-head"><h2>Add a slot</h2></div>
        <form method="post" class="panel-body"><?= csrf_field() ?><input type="hidden" name="action" value="add"><input type="hidden" name="term" value="<?= $termId ?>">
          <div class="field"><label for="label">Name</label><input id="label" name="label" placeholder="4th year BSIT"></div>
          <div class="form-grid" style="margin-top:12px">
            <div class="field"><label for="year_level">Year level</label><select id="year_level" name="year_level"><?= select_options(['' => 'All years', 1 => '1st', 2 => '2nd', 3 => '3rd', 4 => '4th', 5 => '5th'], '') ?></select></div>
            <div class="field"><label for="program_id">Program</label><select id="program_id" name="program_id"><?= select_options(['' => 'All programs'] + programs_map(), '') ?></select></div>
            <div class="field"><label for="opens_at">Opens</label><input id="opens_at" name="opens_at" type="datetime-local"></div>
            <div class="field"><label for="closes_at">Closes</label><input id="closes_at" name="closes_at" type="datetime-local"></div>
          </div>
          <div class="form-actions"><button class="btn btn-red btn-sm"><?= icon('plus') ?> Add slot</button></div>
        </form>
      </section>
      <section class="panel" style="margin-top:24px">
        <div class="panel-head"><h2>Quick setup</h2></div>
        <form method="post" class="panel-body"><?= csrf_field() ?><input type="hidden" name="action" value="preset"><input type="hidden" name="term" value="<?= $termId ?>">
          <p style="margin-top:0">One day per year level, seniors first, 8am to 8pm.</p>
          <div class="field"><label for="start_date">Starting</label><input id="start_date" name="start_date" type="date" value="<?= date('Y-m-d', strtotime('tomorrow')) ?>"></div>
          <div class="form-actions"><button class="btn btn-ghost btn-sm"><?= icon('calendar') ?> Add 4 slots</button></div>
        </form>
      </section>
    </div>
  </div>
</div>
<?php page_footer();
