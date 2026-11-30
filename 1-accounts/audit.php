<?php
// Audit log: who did what, when, and from where. Registrar and super admin can read it; nobody can edit it.
require __DIR__ . '/../shared/admin_init.php';

$who = input('who'); $act = input('act'); $from = input('from'); $to = input('to');
$where = ['1']; $p = [];
if ($who !== '') { $where[] = '(a.user_name LIKE ? OR u.email LIKE ?)'; $p[] = "%$who%"; $p[] = "%$who%"; }
if ($act !== '') { $where[] = 'a.action = ?'; $p[] = $act; }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $where[] = 'a.created_at >= ?'; $p[] = "$from 00:00:00"; }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) { $where[] = 'a.created_at <= ?'; $p[] = "$to 23:59:59"; }
$sqlWhere = implode(' AND ', $where);
$page = max(1, (int)input('page', '1')); $per = 50;
$total = (int)q_val("SELECT COUNT(*) FROM audit_log a LEFT JOIN users u ON u.id = a.user_id WHERE $sqlWhere", $p);
$sql = "SELECT a.*, u.email FROM audit_log a LEFT JOIN users u ON u.id = a.user_id WHERE $sqlWhere ORDER BY a.id DESC";

if (input('export') === 'csv') {
    audit('audit_exported');
    send_csv('audit-log-' . date('Ymd') . '.csv', ['When', 'User', 'Email', 'Action', 'Record', 'Record ID', 'Details', 'IP'],
        array_map(fn($r) => [$r['created_at'], $r['user_name'], $r['email'], $r['action'], $r['entity'], $r['entity_id'], $r['details'], $r['ip']], q_all("$sql LIMIT 20000", $p)));
}
$rows = q_all("$sql LIMIT $per OFFSET " . (($page - 1) * $per), $p);
$actions = array_column(q_all("SELECT DISTINCT action FROM audit_log ORDER BY action"), 'action');
$qs = fn(array $extra) => '?' . http_build_query(array_merge(['who' => $who, 'act' => $act, 'from' => $from, 'to' => $to], $extra));

page_header('Audit log', 'admin');
page_hero('Audit', 'log', number_format($total) . ' recorded actions. Grade changes, record edits, logins, holds, payments, and account changes are all kept here.');
?>
<div class="wrap page">
  <section class="panel overlap" style="margin-top:-56px">
    <form class="panel-body" method="get">
      <div class="form-grid" style="grid-template-columns:repeat(auto-fit,minmax(170px,1fr))">
        <div class="field"><label for="who">Person</label><input id="who" name="who" value="<?= e($who) ?>" placeholder="Name or email"></div>
        <div class="field"><label for="act">Action</label><select id="act" name="act"><?= select_options(['' => 'All actions'] + array_combine($actions, array_map(fn($a) => ucfirst(str_replace('_', ' ', $a)), $actions)), $act) ?></select></div>
        <div class="field"><label for="from">From</label><input id="from" name="from" type="date" value="<?= e($from) ?>"></div>
        <div class="field"><label for="to">To</label><input id="to" name="to" type="date" value="<?= e($to) ?>"></div>
      </div>
      <div class="form-actions"><a class="btn btn-ghost" href="<?= url('1-accounts/audit.php') . $qs(['export' => 'csv']) ?>"><?= icon('download') ?> CSV</a><button class="btn btn-red"><?= icon('filter') ?> Filter</button></div>
    </form>
  </section>
  <section class="panel" style="margin-top:24px">
    <div class="table-wrap"><table class="data">
      <thead><tr><th>When</th><th>Who</th><th>Action</th><th>Record</th><th>Details</th><th>IP</th></tr></thead>
      <tbody>
      <?php if (!$rows): ?><tr class="empty-row"><td colspan="6">Nothing matches these filters.</td></tr>
      <?php else: foreach ($rows as $r): $d = $r['details'] ? json_decode($r['details'], true) : null; ?>
        <tr>
          <td><small><?= e(date('M j, Y', strtotime($r['created_at']))) ?></small><br><code><?= e(date('g:i:sa', strtotime($r['created_at']))) ?></code></td>
          <td><b style="color:var(--ink)"><?= e($r['user_name'] ?: 'System') ?></b><?= $r['email'] ? '<br><small class="muted">' . e($r['email']) . '</small>' : '' ?></td>
          <td><span class="chip gray"><?= e(str_replace('_', ' ', $r['action'])) ?></span></td>
          <td><?php if ($r['entity'] === 'student' && $r['entity_id']): ?><a href="<?= url('2-student-records/student.php?id=' . $r['entity_id']) ?>">Student #<?= (int)$r['entity_id'] ?></a>
              <?php elseif ($r['entity']): ?><?= e(ucfirst($r['entity'])) ?> #<?= (int)$r['entity_id'] ?><?php endif; ?></td>
          <td><small><?php if (is_array($d)) foreach ($d as $k => $v) echo '<b>' . e(str_replace('_', ' ', $k)) . ':</b> ' . e(is_scalar($v) ? (is_bool($v) ? ($v ? 'yes' : 'no') : $v) : json_encode($v)) . '<br>'; ?></small></td>
          <td><code><?= e($r['ip']) ?></code></td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table></div>
    <?php if ($total > $per): $pages = (int)ceil($total / $per); ?>
    <div class="panel-body pager" style="display:flex;gap:10px;align-items:center;justify-content:flex-end">
      <?php if ($page > 1): ?><a class="btn btn-ghost btn-sm" href="<?= url('1-accounts/audit.php') . $qs(['page' => $page - 1]) ?>"><?= icon('left') ?> Newer</a><?php endif; ?>
      <span class="muted">Page <?= $page ?> of <?= $pages ?></span>
      <?php if ($page < $pages): ?><a class="btn btn-ghost btn-sm" href="<?= url('1-accounts/audit.php') . $qs(['page' => $page + 1]) ?>">Older <?= icon('right') ?></a><?php endif; ?>
    </div>
    <?php endif; ?>
  </section>
</div>
<?php page_footer();
