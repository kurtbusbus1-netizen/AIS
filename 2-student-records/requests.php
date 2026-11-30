<?php
// Correction requests: a student asks to fix a detail in their record; the registrar approves (and the change is applied) or rejects.
require __DIR__ . '/../shared/bootstrap.php';
require __DIR__ . '/../shared/academics.php';
$user = require_role(['student', 'admin', 'super_admin']);
verify_csrf();

$fmtRequestVal = function (string $field, ?string $val): string {
    if ($val === null || $val === '') return '(empty)';
    if ($field === 'birthdate') {
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $val);
        if ($dt && $dt->format('Y-m-d') === $val) return $dt->format('M j, Y');
    }
    return $val;
};

if ($user['role'] === 'student') {
    $student = current_student();
    if (!$student) render_error(403, 'Your account is not linked to a student record.');
    $sid = (int)$student['id'];
    $today = date('Y-m-d');
    $errors = [];
    if (is_post() && input('action') === 'request') {
        $field = input('field'); $new = input('new_value');
        if (!isset(PROFILE_FIELDS[$field])) $errors['field'] = 'Pick what to correct.';
        if ($new === '') $errors['new_value'] = 'Enter the correct value.';
        elseif ($field === 'email' && !filter_var($new, FILTER_VALIDATE_EMAIL)) $errors['new_value'] = 'Enter a valid email address.';
        elseif ($field === 'birthdate') {
            $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $new);
            $validDate = $dt && $dt->format('Y-m-d') === $new;
            if (!$validDate || $new < '1900-01-01') $errors['new_value'] = 'Enter a valid birthdate (year 1900 or later).';
            elseif ($new > $today) $errors['new_value'] = 'Birthdate cannot be in the future.';
        }
        if (mb_strlen(input('reason')) < 5) $errors['reason'] = 'Say briefly why (for example, "matches my PSA birth certificate").';
        if (!$errors && q_val("SELECT id FROM profile_requests WHERE student_id = ? AND field = ? AND status = 'pending'", [$sid, $field])) $errors['field'] = 'You already have a pending request for this.';
        if ($errors) flash('error', reset($errors));
        else {
            q("INSERT INTO profile_requests (student_id, field, current_value, new_value, reason) VALUES (?, ?, ?, ?, ?)", [$sid, $field, $student[$field], $new, input('reason')]);
            audit('correction_requested', 'student', $sid, ['field' => $field]);
            flash('ok', 'Request sent. The registrar will review it, and you\'ll get an email with the decision.');
            redirect('2-student-records/requests.php');
        }
    }
    $fieldMeta = [
        ''           => ['type' => 'text',  'placeholder' => '',                                                'hint' => 'Pick what needs correcting first.'],
        'first_name' => ['type' => 'text',  'placeholder' => 'e.g. Juan',                                       'hint' => 'Use the exact spelling on your official record.'],
        'last_name'  => ['type' => 'text',  'placeholder' => 'e.g. Juan',                                       'hint' => 'Use the exact spelling on your official record.'],
        'birthdate'  => ['type' => 'date',  'placeholder' => '', 'min' => '1900-01-01', 'max' => $today,        'hint' => 'Pick your birthday from the calendar.'],
        'phone'      => ['type' => 'tel',   'placeholder' => 'e.g. 09171234567',                                'hint' => 'Enter your active mobile or telephone number.'],
        'address'    => ['type' => 'text',  'placeholder' => 'e.g. 123 Rizal St., Brgy. San Jose, Quezon City', 'hint' => 'Include street, barangay, and city.'],
        'email'      => ['type' => 'email', 'placeholder' => 'e.g. juan.delacruz@gmail.com',                    'hint' => 'Enter a valid email address you can access.'],
    ];
    $selField = $_POST['field'] ?? '';
    $meta = $fieldMeta[$selField] ?? $fieldMeta[''];
    $mine = q_all("SELECT * FROM profile_requests WHERE student_id = ? ORDER BY id DESC", [$sid]);
    page_header('Correction requests', 'student');
    page_hero('Correction', 'requests', 'Ask the registrar to fix your name, birthdate, contact details, or address. Bring the supporting document if asked.');
    ?>
    <div class="wrap page">
      <div class="two-col overlap">
        <section class="panel">
          <div class="panel-head"><h2>New request</h2></div>
          <form method="post" class="panel-body" novalidate><?= csrf_field() ?><input type="hidden" name="action" value="request">
            <div class="field<?= isset($errors['field']) ? ' invalid' : '' ?>"><label for="field">What needs correcting</label><select id="field" name="field"><?= select_options(['' => 'Choose'] + PROFILE_FIELDS, $selField) ?></select><span class="err"><?= e($errors['field'] ?? '') ?></span></div>
            <div class="field<?= isset($errors['new_value']) ? ' invalid' : '' ?>" style="margin-top:12px"><label for="new_value">Correct value</label><input id="new_value" name="new_value" type="<?= e($meta['type']) ?>" value="<?= old('new_value') ?>"<?= $meta['placeholder'] !== '' ? ' placeholder="' . e($meta['placeholder']) . '"' : '' ?><?= isset($meta['min']) ? ' min="' . e($meta['min']) . '" max="' . e($meta['max']) . '"' : '' ?>><span class="hint" id="new_value_hint"><?= e($meta['hint']) ?></span><span class="err"><?= e($errors['new_value'] ?? '') ?></span></div>
            <div class="field<?= isset($errors['reason']) ? ' invalid' : '' ?>" style="margin-top:12px"><label for="reason">Reason</label><input id="reason" name="reason" placeholder="e.g. Typo in my birth certificate" value="<?= old('reason') ?>"><span class="err"><?= e($errors['reason'] ?? '') ?></span></div>
            <div class="form-actions"><button class="btn btn-red"><?= icon('share') ?> Send request</button></div>
          </form>
        </section>
        <section class="panel">
          <div class="panel-head"><h2>Your requests</h2></div>
          <div class="table-wrap"><table class="data">
            <thead><tr><th>Change</th><th>Status</th></tr></thead>
            <tbody>
            <?php if (!$mine): ?><tr class="empty-row"><td colspan="2">No requests yet.</td></tr>
            <?php else: foreach ($mine as $r): ?>
              <tr id="req-<?= (int)$r['id'] ?>"><td><b style="color:var(--ink)"><?= e(PROFILE_FIELDS[$r['field']] ?? $r['field']) ?></b><br><small class="muted"><?= e($fmtRequestVal($r['field'], $r['current_value'])) ?> → <?= e($fmtRequestVal($r['field'], $r['new_value'])) ?></small></td>
                <td><span class="chip <?= ['pending' => 'amber', 'approved' => 'green', 'rejected' => 'red'][$r['status']] ?>"><?= e(ucfirst($r['status'])) ?></span><?= $r['review_note'] ? '<br><small>' . e($r['review_note']) . '</small>' : '' ?></td></tr>
            <?php endforeach; endif; ?>
            </tbody>
          </table></div>
        </section>
      </div>
    </div>
    <script>
    (function () {
      var meta = <?= json_encode($fieldMeta, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
      var sel = document.getElementById('field');
      var inp = document.getElementById('new_value');
      var hint = document.getElementById('new_value_hint');
      if (!sel || !inp || !hint) return;
      function apply(clear) {
        var m = meta[sel.value] || meta[''];
        if (clear) inp.value = '';
        inp.type = m.type;
        inp.placeholder = m.placeholder || '';
        if (m.min) inp.min = m.min; else inp.removeAttribute('min');
        if (m.max) inp.max = m.max; else inp.removeAttribute('max');
        hint.textContent = m.hint;
      }
      sel.addEventListener('change', function () { apply(true); });
      apply(false);
    })();
    </script>
    <?php
    page_footer();
    exit;
}

// ---------- Registrar ----------
if (is_post() && in_array(input('action'), ['approve', 'reject'], true)) {
    $r = q_one("SELECT * FROM profile_requests WHERE id = ? AND status = 'pending'", [(int)input('id')]);
    if ($r) {
        $ok = input('action') === 'approve';
        tx_begin();
        if ($ok && isset(PROFILE_FIELDS[$r['field']])) {
            q("UPDATE students SET {$r['field']} = ? WHERE id = ?", [$r['new_value'], $r['student_id']]);   // field is from the fixed list above
            if (in_array($r['field'], ['first_name', 'last_name'], true)) q("UPDATE users SET name = (SELECT first_name || ' ' || last_name FROM students WHERE id = ?) WHERE id = (SELECT user_id FROM students WHERE id = ?)", [$r['student_id'], $r['student_id']]);
        }
        q("UPDATE profile_requests SET status = ?, reviewed_by = ?, reviewed_at = ?, review_note = ? WHERE id = ?", [$ok ? 'approved' : 'rejected', $user['id'], now_sql(), input('note') ?: null, $r['id']]);
        tx_commit();
        audit($ok ? 'correction_approved' : 'correction_rejected', 'student', (int)$r['student_id'], ['field' => $r['field'], 'from' => $r['current_value'], 'to' => $r['new_value']]);
        notify_student((int)$r['student_id'], 'Your correction request was ' . ($ok ? 'approved' : 'not approved'),
            PROFILE_FIELDS[$r['field']] . ': ' . ($ok ? "now \"{$r['new_value']}\"." : 'no change.')
            . (input('note') ? "\nNote from the registrar: " . input('note') : '')
            . ($ok ? "\n\nView your request status here:\n" : "\n\nReview or submit a new request here:\n")
            . abs_url('2-student-records/requests.php#req-' . (int)$r['id']));
        flash('ok', $ok ? 'Approved and applied to the record.' : 'Request rejected.');
    }
    redirect('2-student-records/requests.php');
}
$rows = q_all("SELECT r.*, s.student_no, s.first_name, s.last_name FROM profile_requests r JOIN students s ON s.id = r.student_id
               ORDER BY (r.status = 'pending') DESC, r.id DESC LIMIT 200");
$pending = count(array_filter($rows, fn($r) => $r['status'] === 'pending'));
page_header('Correction requests', 'admin');
page_hero('Correction', 'requests', "$pending waiting for a decision. Approving applies the change to the student record and logs it.");
?>
<div class="wrap page">
  <section class="panel overlap">
    <div class="table-wrap"><table class="data">
      <thead><tr><th>Student</th><th>Change</th><th>Reason</th><th>Decision</th></tr></thead>
      <tbody>
      <?php if (!$rows): ?><tr class="empty-row"><td colspan="4">No correction requests yet.</td></tr>
      <?php else: foreach ($rows as $r): ?>
        <tr>
          <td><a href="<?= url('2-student-records/student.php?id=' . $r['student_id']) ?>"><b style="color:var(--ink)"><?= e("{$r['last_name']}, {$r['first_name']}") ?></b></a><br><small class="muted"><?= e($r['student_no']) ?> · <?= e(date('M j', strtotime($r['created_at']))) ?></small></td>
          <td><b><?= e(PROFILE_FIELDS[$r['field']] ?? $r['field']) ?></b><br><small><?= e($fmtRequestVal($r['field'], $r['current_value'])) ?> → <b style="color:var(--ink)"><?= e($fmtRequestVal($r['field'], $r['new_value'])) ?></b></small></td>
          <td><small><?= e($r['reason']) ?></small></td>
          <td><?php if ($r['status'] === 'pending'): ?>
            <form method="post" class="inline-form" style="gap:6px"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>">
              <label class="sr-only" for="rn<?= $r['id'] ?>">Note</label><input id="rn<?= $r['id'] ?>" name="note" placeholder="Note (optional)" style="max-width:180px">
              <button class="btn btn-red btn-sm" name="action" value="approve"><?= icon('check') ?> Approve</button><button class="btn btn-ghost btn-sm" name="action" value="reject"><?= icon('x') ?> Reject</button></form>
          <?php else: ?><span class="chip <?= $r['status'] === 'approved' ? 'green' : 'red' ?>"><?= e(ucfirst($r['status'])) ?></span><?php endif; ?></td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table></div>
  </section>
</div>
<?php page_footer();
