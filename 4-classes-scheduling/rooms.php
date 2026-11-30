<?php
// Weekly timetable for one room or one instructor in a term, plus the list of rooms and their seats.
$ALLOWED = ['admin', 'super_admin', 'chair'];
require __DIR__ . '/../shared/admin_init.php';
$canManage = in_array($user['role'], ['admin', 'super_admin'], true);
if (is_post() && $canManage) {
    if (input('action') === 'add_room') {
        $name = input('room_name'); $cap = (int)input('room_capacity');
        if ($name === '' || $cap < 1) flash('error', 'Enter the room name and how many seats it has.');
        else {
            q("INSERT INTO rooms (name, capacity, building) VALUES (?, ?, ?) ON CONFLICT (name) DO UPDATE SET capacity = excluded.capacity, building = excluded.building", [$name, $cap, input('building') ?: null]);
            audit('room_saved', null, null, ['room' => $name, 'capacity' => $cap]);
            flash('ok', "$name saved with $cap seats.");
        }
    }
    if (input('action') === 'delete_room') { q("DELETE FROM rooms WHERE id = ?", [(int)input('room_id')]); flash('ok', 'Room removed from the list. Classes keep their room name.'); }
    redirect('4-classes-scheduling/rooms.php?term=' . (int)input('term') . '#room-list-panel');
}
$roomList = q_all("SELECT r.*, (SELECT MAX(s.capacity) FROM sections s WHERE s.room = r.name COLLATE NOCASE) AS biggest FROM rooms r ORDER BY r.building, r.name");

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

  <section class="panel no-print" id="room-list-panel" style="margin-top:24px">
    <div class="panel-head"><div><h2>Rooms</h2><p class="muted" style="margin:2px 0 0;font-size:13px">A class can't have more students than its room has seats.</p></div></div>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Room</th><th>Building</th><th class="num">Seats</th><th class="num">Largest class</th><th></th></tr></thead>
      <tbody>
      <?php if (!$roomList): ?><tr class="empty-row"><td colspan="5">No rooms listed yet.</td></tr>
      <?php else: foreach ($roomList as $rm): ?>
        <tr><td><b style="color:var(--ink)"><?= e($rm['name']) ?></b></td><td><?= e($rm['building'] ?: '—') ?></td><td class="num"><?= (int)$rm['capacity'] ?></td>
          <td class="num"><?= $rm['biggest'] ? (int)$rm['biggest'] . ((int)$rm['biggest'] > (int)$rm['capacity'] ? ' <span class="chip red">Over</span>' : '') : '—' ?></td>
          <td class="num"><?php if ($canManage): ?><form method="post" class="inline" data-confirm="Remove <?= e($rm['name']) ?> from the room list?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_room"><input type="hidden" name="term" value="<?= $termId ?>"><input type="hidden" name="room_id" value="<?= $rm['id'] ?>"><button class="btn btn-ghost btn-sm btn-icon" aria-label="Remove <?= e($rm['name']) ?>"><?= icon('trash') ?></button></form><?php endif; ?></td></tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table></div>
    <?php if ($canManage): ?>
    <form method="post" class="panel-body inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="add_room"><input type="hidden" name="term" value="<?= $termId ?>">
      <div class="field"><label for="room_name">Room</label><input id="room_name" name="room_name" placeholder="Lab 3"></div>
      <div class="field"><label for="building">Building</label><input id="building" name="building" placeholder="Main building"></div>
      <div class="field" style="max-width:120px"><label for="room_capacity">Seats</label><input id="room_capacity" name="room_capacity" type="number" min="1" value="40"></div>
      <button class="btn btn-red"><?= icon('plus') ?> Save room</button>
    </form>
    <?php endif; ?>
  </section>
</div>
<?php page_footer();
