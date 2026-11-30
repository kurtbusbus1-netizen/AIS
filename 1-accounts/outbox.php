<?php
// Mail outbox: every email the system sent (or would send when mail is off). Super admin only.
require __DIR__ . '/../shared/admin_init.php';
if (!is_super_admin()) render_error(403, 'Only the super admin can read the mail outbox.');
global $CONFIG;
$open = (int)input('id');
$q = input('q');
$rows = q_all("SELECT id, to_email, subject, status, created_at FROM mail_outbox WHERE (? = '' OR to_email LIKE ? OR subject LIKE ?) ORDER BY id DESC LIMIT 200", [$q, "%$q%", "%$q%"]);
$msg = $open ? q_one("SELECT * FROM mail_outbox WHERE id = ?", [$open]) : null;

page_header('Mail outbox', 'admin');
page_hero('Mail', 'outbox', mail_transport_configured($CONFIG['mail']) ? 'Real email sending is configured. Demo (.demo/.local) and logged messages appear here.' : 'No live mail transport is configured in shared/smtp.local.php. Messages are kept here so you can see what students would receive.');
?>
<div class="wrap page">
  <div class="two-col overlap">
    <section class="panel">
      <div class="panel-head"><h2>Messages</h2>
        <form class="panel-tools" method="get"><label class="sr-only" for="q">Search mail</label><input id="q" name="q" type="search" value="<?= e($q) ?>" placeholder="Recipient or subject"><button class="btn btn-crimson btn-sm"><?= icon('search') ?></button></form></div>
      <div class="table-wrap"><table class="data">
        <thead><tr><th>Sent</th><th>To</th><th>Subject</th></tr></thead>
        <tbody>
        <?php if (!$rows): ?><tr class="empty-row"><td colspan="3">No messages yet.</td></tr>
        <?php else: foreach ($rows as $r): ?>
          <tr<?= $r['id'] == $open ? ' class="just-saved"' : '' ?>>
            <td><small><?= e(date('M j, g:ia', strtotime($r['created_at']))) ?></small></td>
            <td><?= e($r['to_email']) ?></td>
            <td><a href="<?= url('1-accounts/outbox.php?id=' . $r['id'] . ($q !== '' ? '&q=' . urlencode($q) : '')) ?>"><?= e($r['subject']) ?></a></td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table></div>
    </section>
    <section class="panel">
      <div class="panel-head"><h2><?= $msg ? e($msg['subject']) : 'Open a message' ?></h2><?= $msg ? '<span class="chip ' . ($msg['status'] === 'sent' ? 'green' : 'gray') . '">' . e(ucfirst($msg['status'])) . '</span>' : '' ?></div>
      <div class="panel-body">
        <?php if ($msg): ?>
          <dl class="kv"><dt>To</dt><dd><?= e($msg['to_email']) ?></dd><dt>Sent</dt><dd><?= e(date('M j, Y g:ia', strtotime($msg['created_at']))) ?></dd></dl>
          <pre style="white-space:pre-wrap;font-family:var(--font);font-size:15px;line-height:1.6;margin:16px 0 0"><?= e(preg_replace('#(token=)[a-f0-9]{8}[a-f0-9]+#', '$1••••••••', $msg['body'])) ?></pre>
        <?php else: ?><p class="muted" style="margin:0">Pick a message on the left to read it. Reset links are hidden here.</p><?php endif; ?>
      </div>
    </section>
  </div>
</div>
<?php page_footer();
