<?php
// Weekly timetable for one room or one instructor in a term.
require __DIR__ . '/../shared/admin_init.php';

$termId = (int)(input('term') ?: ($term['id'] ?? 0));
$selTerm = $termId ? q_one("SELECT * FROM terms WHERE id = ?", [$termId]) : null;
$by = input('by') === 'instructor' ? 'instructor' : 'room';
$rooms = $termId ? array_column(q_all("SELECT DISTINCT room FROM sections WHERE term_id = ? AND room IS NOT NULL AND room <> '' ORDER BY room", [$termId]), 'room') : [];
$teachers = $termId ? array_column(q_all("SELECT DISTINCT instructor FROM sections WHERE term_id = ? AND instructor IS NOT NULL AND instructor <> '' ORDER BY instructor", [$termId]), 'instructor') : [];
$list = $by === 'room' ? $rooms : $teachers;
$pick = input('name') ?: ($list[0] ?? '');
$rows = $pick !== '' ? term_sections($termId, "s.$by = ?", [$pick]) : [];
foreach ($rows as &$r) $r['section_code'] = $r['code'];
unset($r);

page_header('Room schedule', 'admin');
page_hero($by === 'room' ? 'Room' : 'Instructor', 'schedule', $selTerm ? term_label($selTerm) : 'No term selected',
    '<button class="btn btn-red" data-print>' . icon('print') . ' Print</button>');
?>
<div class="wrap page">
  <section class="panel overlap">
    <div class="panel-head">
      <form class="inline-form no-print" method="get" style="flex:1">
        <div class="field"><label for="term">Term</label><select id="term" name="term" onchange="this.form.submit()"><?= select_options(terms_map() ?: ['' => 'No terms'], $termId) ?></select></div>
        <div class="field"><label for="by">View by</label><select id="by" name="by" onchange="this.form.name.value='';this.form.submit()"><?= select_options(['room' => 'Room', 'instructor' => 'Instructor'], $by) ?></select></div>
        <div class="field" style="flex:2 1 200px"><label for="name"><?= $by === 'room' ? 'Room' : 'Instructor' ?></label><select id="name" name="name" onchange="this.form.submit()"><?= select_options($list ? array_combine($list, $list) : ['' => 'None yet'], $pick) ?></select></div>
      </form>
      <a class="btn btn-ghost no-print" href="<?= url('4-classes-scheduling/sections.php?term=' . $termId) ?>"><?= icon('left') ?> All classes</a>
    </div>
    <div class="panel-body">
      <h2 class="section-title" style="font-size:26px;margin-bottom:14px"><?= e($pick ?: 'Nothing to show') ?></h2>
      <?php if (!$rows): ?><p class="muted" style="margin:0">No classes scheduled<?= $pick ? ' for ' . e($pick) : '' ?> in this term.</p>
      <?php else: ?><?= render_timetable($rows) ?><?php endif; ?>
    </div>
  </section>
</div>
<?php page_footer();
