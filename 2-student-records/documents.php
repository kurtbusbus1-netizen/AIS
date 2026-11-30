<?php
// Admission documents. Students upload their requirements; the registrar verifies or rejects each one.
require __DIR__ . '/../shared/bootstrap.php';
require __DIR__ . '/../shared/academics.php';
$user = require_role(['student', 'admin', 'super_admin']);
verify_csrf();
$isStudent = $user['role'] === 'student';

if ($isStudent) {
    $student = current_student();
    if (!$student) render_error(403, 'Your account is not linked to a student record.');
    $sid = (int)$student['id'];
    if (is_post() && input('action') === 'upload') {
        // One form for all rows: file[<doc_type>]. Each picked file is checked and saved on its own.
        $files = $_FILES['file'] ?? null;
        $picked = 0;
        foreach (is_array($files['error'] ?? null) ? $files['error'] : [] as $type => $err) {
            if ($err === UPLOAD_ERR_NO_FILE) continue;
            $picked++;
            $f = ['name' => $files['name'][$type], 'tmp_name' => $files['tmp_name'][$type], 'error' => $err, 'size' => $files['size'][$type]];
            $label = DOC_TYPES[$type] ?? null;
            $cur = $label ? q_one("SELECT * FROM student_documents WHERE student_id = ? AND doc_type = ?", [$sid, $type]) : null;
            if (!$label) flash('error', 'Pick which document this is.');
            elseif ($cur && $cur['status'] === 'verified') flash('error', "$label is already verified.");
            elseif ($f['error'] !== UPLOAD_ERR_OK) flash('error', in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? "$label: the file is too large. The limit is 5 MB." : "$label could not be uploaded. Try again.");
            elseif ($f['size'] > UPLOAD_MAX_BYTES) flash('error', "$label: the file is too large. The limit is 5 MB.");
            else {
                $mime = detect_upload_mime($f['tmp_name']);   // trust the file's contents, not its name
                if (!isset(UPLOAD_TYPES[$mime])) { flash('error', "$label: " . $f['name'] . " is really a " . strtoupper(explode('/', (string)$mime)[1] ?? 'unknown') . " file inside, not a PDF, JPG, PNG, or WEBP. Open it and save or screenshot it as JPG or PNG, then upload again."); continue; }
                $stored = bin2hex(random_bytes(16)) . '.' . UPLOAD_TYPES[$mime];
                if (!move_uploaded_file($f['tmp_name'], upload_dir() . '/' . $stored)) { flash('error', "$label could not be saved. Try again."); continue; }
                $name = mb_substr(preg_replace('/[^\w.\- ()]/u', '_', basename($f['name'])), 0, 120);
                if ($cur) {
                    @unlink(upload_dir() . '/' . $cur['stored_name']);
                    q("UPDATE student_documents SET filename = ?, stored_name = ?, mime = ?, size = ?, status = 'pending', note = NULL, uploaded_at = ?, reviewed_by = NULL, reviewed_at = NULL WHERE id = ?", [$name, $stored, $mime, $f['size'], now_sql(), $cur['id']]);
                } else {
                    q("INSERT INTO student_documents (student_id, doc_type, filename, stored_name, mime, size) VALUES (?, ?, ?, ?, ?, ?)", [$sid, $type, $name, $stored, $mime, $f['size']]);
                }
                audit('document_uploaded', 'student', $sid, ['type' => $type]);
                flash('ok', "$label uploaded. The registrar will review it.");
            }
        }
        if (!$picked) flash('error', 'Choose at least one file to upload.');
        redirect('2-student-records/documents.php');
    }
    $docs = [];
    foreach (q_all("SELECT * FROM student_documents WHERE student_id = ?", [$sid]) as $d) $docs[$d['doc_type']] = $d;
    $verified = count(array_filter(REQUIRED_DOCS, fn($k) => ($docs[$k]['status'] ?? '') === 'verified'));

    page_header('My documents', 'student');
    page_hero('My', 'documents', "$verified of " . count(REQUIRED_DOCS) . ' required documents verified. Upload clear scans or photos (PDF, JPG, PNG, or WEBP, up to 5 MB).');
    ?>
    <div class="wrap page">
      <section class="panel overlap" style="margin-top:-56px">
        <form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="action" value="upload">
        <div class="table-wrap"><table class="data">
          <thead><tr><th>Document</th><th>Status</th><th>File</th><th>Upload</th></tr></thead>
          <tbody><?php foreach (DOC_TYPES as $k => $label): $d = $docs[$k] ?? null; ?>
            <tr id="doc-<?= e($k) ?>">
              <td><b style="color:var(--ink)"><?= e($label) ?></b><br><small class="muted"><?= in_array($k, REQUIRED_DOCS, true) ? 'Required' : 'Only if it applies to you' ?></small></td>
              <td><?= $d ? '<span class="chip ' . ['pending' => 'amber', 'verified' => 'green', 'rejected' => 'red'][$d['status']] . '">' . ['pending' => 'Being reviewed', 'verified' => 'Verified', 'rejected' => 'Upload again'][$d['status']] . '</span>' . ($d['note'] ? '<br><small>' . e($d['note']) . '</small>' : '') : '<span class="chip gray">Not uploaded</span>' ?></td>
              <td><?= $d ? '<a href="' . url('2-student-records/document.php?id=' . $d['id']) . '">' . e($d['filename']) . '</a><br><small class="muted">' . e(date('M j, Y', strtotime($d['uploaded_at']))) . '</small>' : '' ?></td>
              <td><?php if (!$d || $d['status'] !== 'verified'): ?>
                <label class="sr-only" for="f<?= $k ?>"><?= $d ? 'Replacement file' : 'File' ?> for <?= e($label) ?></label><input id="f<?= $k ?>" type="file" name="file[<?= $k ?>]" accept=".pdf,.jpg,.jpeg,.png,.webp" style="max-width:220px">
              <?php else: ?><span class="muted"><?= icon('check') ?> Done</span><?php endif; ?></td>
            </tr>
          <?php endforeach; ?></tbody>
        </table></div>
        <div class="form-actions" style="padding:12px 16px"><button class="btn btn-red btn-sm"><?= icon('plus') ?> Upload selected files</button></div>
        </form>
      </section>
    </div>
    <?php
    page_footer();
    exit;
}

// ---------- Registrar: review queue ----------
if (is_post() && in_array(input('action'), ['verify', 'reject'], true)) {
    $d = q_one("SELECT * FROM student_documents WHERE id = ?", [(int)input('id')]);
    if ($d) {
        $st = input('action') === 'verify' ? 'verified' : 'rejected';
        if ($st === 'rejected' && mb_strlen(input('note')) < 3) flash('error', 'Tell the student why it was rejected.');
        else {
            q("UPDATE student_documents SET status = ?, note = ?, reviewed_by = ?, reviewed_at = ? WHERE id = ?", [$st, input('note') ?: null, $user['id'], now_sql(), $d['id']]);
            audit('document_' . $st, 'student', (int)$d['student_id'], ['type' => $d['doc_type']]);
            if ($st === 'rejected') notify_student((int)$d['student_id'], 'Please upload your ' . DOC_TYPES[$d['doc_type']] . ' again', 'The registrar could not accept the file you uploaded: ' . input('note') . "\n\nUpload a new file here:\n" . abs_url('2-student-records/documents.php#doc-' . $d['doc_type']));
            flash('ok', DOC_TYPES[$d['doc_type']] . ($st === 'verified' ? ' verified.' : ' rejected. The student was emailed.'));
        }
    }
    redirect('2-student-records/documents.php' . (input('student') ? '?student=' . (int)input('student') : ''));
}
$only = max(0, (int)input('student'));
$shows = ['pending' => 'Waiting for review', 'rejected' => 'Rejected', 'verified' => 'Verified', 'all' => 'All'];
$show = input('show', 'pending');
if (!isset($shows[$show])) $show = 'pending';
$pending = (int)q_val("SELECT COUNT(*) FROM student_documents WHERE status = 'pending'");
page_header('Documents', 'admin');
page_hero('Student', 'documents', "$pending waiting for review");
?>
<div class="wrap page">
  <section class="panel overlap">
  <?php if ($only):
      $stud = q_one("SELECT s.id, s.student_no, s.first_name, s.last_name, s.year_level, pr.code AS program_code
                     FROM students s LEFT JOIN programs pr ON pr.id = s.program_id WHERE s.id = ?", [$only]);
      $rows = q_all("SELECT * FROM student_documents WHERE student_id = ?
                     ORDER BY CASE status WHEN 'pending' THEN 0 WHEN 'rejected' THEN 1 ELSE 2 END, uploaded_at DESC", [$only]);
  ?>
    <div class="panel-head">
      <div>
        <h2><?= $stud ? e("{$stud['last_name']}, {$stud['first_name']}") : 'Student documents' ?></h2>
        <?php if ($stud): ?><p class="muted"><?= e($stud['student_no'] . ($stud['program_code'] ? ' · ' . $stud['program_code'] : '') . ($stud['year_level'] ? ' · Year ' . (int)$stud['year_level'] : '')) ?></p><?php endif; ?>
      </div>
      <div class="panel-tools">
        <a class="btn btn-ghost btn-sm" href="<?= url('2-student-records/documents.php') ?>"><?= icon('left') ?> Back to queue</a>
        <?php if ($stud): ?><a class="btn btn-ghost btn-sm" href="<?= url('2-student-records/student.php?id=' . (int)$stud['id']) ?>"><?= icon('user') ?> Student record</a><?php endif; ?>
      </div>
    </div>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Document</th><th>File</th><th>Decision</th></tr></thead>
      <tbody>
      <?php if (!$rows): ?><tr class="empty-row"><td colspan="3">Nothing here.</td></tr>
      <?php else: foreach ($rows as $d):
          $docUrl = url('2-student-records/document.php?id=' . (int)$d['id']);
          $isImg = str_starts_with((string)$d['mime'], 'image/');
      ?>
        <tr>
          <td><?= e(DOC_TYPES[$d['doc_type']] ?? $d['doc_type']) ?><br><span class="chip <?= ['pending' => 'amber', 'verified' => 'green', 'rejected' => 'red'][$d['status']] ?>"><?= e(ucfirst($d['status'])) ?></span></td>
          <td>
            <?php if ($isImg): ?>
              <div style="display:flex;align-items:center;gap:10px">
                <a href="<?= $docUrl ?>" target="_blank" rel="noopener" style="flex:none"><img src="<?= $docUrl ?>" alt="<?= e($d['filename']) ?>" loading="lazy" style="width:52px;height:52px;object-fit:cover;border-radius:8px;border:1px solid var(--line);display:block"></a>
                <div><a href="<?= $docUrl ?>" target="_blank" rel="noopener"><?= e($d['filename']) ?></a><br><small class="muted"><?= number_format($d['size'] / 1024) ?> KB · <?= e(date('M j', strtotime($d['uploaded_at']))) ?></small></div>
              </div>
            <?php else: ?>
              <a href="<?= $docUrl ?>" target="_blank" rel="noopener"><?= icon('download') ?> <?= e($d['filename']) ?></a><br><small class="muted"><?= number_format($d['size'] / 1024) ?> KB · <?= e(date('M j', strtotime($d['uploaded_at']))) ?></small>
            <?php endif; ?>
          </td>
          <td><form method="post" class="inline-form" style="gap:6px"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$d['id'] ?>"><input type="hidden" name="student" value="<?= $only ?>">
            <label class="sr-only" for="n<?= (int)$d['id'] ?>">Note</label><input id="n<?= (int)$d['id'] ?>" name="note" placeholder="Note (needed to reject)" value="<?= e($d['note'] ?? '') ?>" style="max-width:200px">
            <button class="btn btn-red btn-sm" name="action" value="verify"><?= icon('check') ?> Verify</button><button class="btn btn-ghost btn-sm" name="action" value="reject"><?= icon('x') ?> Reject</button></form></td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table></div>
  <?php else:
      $page = max(1, (int)input('page', '1'));
      $per = 25;
      $total = (int)q_val("SELECT COUNT(DISTINCT student_id) FROM student_documents WHERE (? = 'all' OR status = ?)", [$show, $show]);
      $pages = max(1, (int)ceil($total / $per));
      if ($page > $pages) $page = $pages;
      $offset = ($page - 1) * $per;
      $rows = q_all("SELECT s.id, s.student_no, s.first_name, s.last_name, s.year_level, pr.code AS program_code,
                            COUNT(d.id) AS doc_count, MAX(d.uploaded_at) AS latest_at
                     FROM student_documents d
                     JOIN students s ON s.id = d.student_id
                     LEFT JOIN programs pr ON pr.id = s.program_id
                     WHERE (? = 'all' OR d.status = ?)
                     GROUP BY s.id
                     ORDER BY latest_at DESC, s.last_name, s.first_name
                     LIMIT $per OFFSET $offset", [$show, $show]);
      $chipCls = ['pending' => 'amber', 'rejected' => 'red', 'verified' => 'green', 'all' => 'blue'][$show];
      $qs = fn(int $p) => url('2-student-records/documents.php?' . http_build_query(['show' => $show, 'page' => $p]));
  ?>
    <div class="panel-head"><h2>Review queue</h2>
      <form class="panel-tools" method="get"><label class="sr-only" for="show">Show</label>
        <select id="show" name="show" onchange="this.form.submit()"><?= select_options($shows, $show) ?></select></form></div>
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Student</th><th>Program</th><th>Documents</th><th>Latest upload</th><th class="num">Action</th></tr></thead>
      <tbody>
      <?php if (!$rows): ?><tr class="empty-row"><td colspan="5">Nothing here.</td></tr>
      <?php else: foreach ($rows as $r):
          $cnt = (int)$r['doc_count'];
          $cntLabel = $show === 'pending' ? "$cnt waiting" : ($show === 'all' ? "$cnt " . ($cnt === 1 ? 'document' : 'documents') : "$cnt $show");
          $revUrl = url('2-student-records/documents.php?student=' . (int)$r['id']);
      ?>
        <tr>
          <td><a href="<?= $revUrl ?>"><b style="color:var(--ink)"><?= e("{$r['last_name']}, {$r['first_name']}") ?></b></a><br><small class="muted"><?= e($r['student_no']) ?></small></td>
          <td><?= e(($r['program_code'] ?: '—') . ($r['year_level'] ? ' · Yr ' . (int)$r['year_level'] : '')) ?></td>
          <td><span class="chip <?= $chipCls ?>"><?= e($cntLabel) ?></span></td>
          <td><?= e(date('M j, Y', strtotime($r['latest_at']))) ?></td>
          <td class="num"><a class="btn btn-red btn-sm" href="<?= $revUrl ?>">Review <?= icon('right') ?></a></td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table></div>
    <?php if ($pages > 1): ?>
    <div class="panel-head" style="border-top:1px solid var(--line);border-bottom:0">
      <span class="muted">Page <?= $page ?> of <?= $pages ?></span>
      <div class="panel-tools">
        <?php if ($page > 1): ?><a class="btn btn-ghost btn-sm" href="<?= $qs($page - 1) ?>"><?= icon('left') ?> Previous</a><?php endif; ?>
        <?php if ($page < $pages): ?><a class="btn btn-ghost btn-sm" href="<?= $qs($page + 1) ?>">Next <?= icon('right') ?></a><?php endif; ?>
      </div>
    </div>
    <?php endif; ?>
  <?php endif; ?>
  </section>
</div>
<?php page_footer();
