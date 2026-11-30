<?php
// Bulk import of student records from a CSV file (for example the admissions office's list of new students).
// Nothing is saved unless every row is valid.
require __DIR__ . '/../shared/admin_init.php';

const IMPORT_COLS = ['first_name', 'last_name', 'email', 'program', 'year_level', 'birthdate', 'phone', 'address'];

if (input('template') === '1') {
    send_csv('student-import-template.csv', IMPORT_COLS, [['Juan', 'Dela Cruz', 'juan.delacruz@example.com', 'BSIT', '1', '2007-05-14', '09171234567', 'Olongapo City']]);
}

$problems = []; $done = null;
if (is_post() && isset($_FILES['csv'])) {
    $f = $_FILES['csv'];
    if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] === 0) $problems[] = 'Choose a CSV file to upload.';
    elseif ($f['size'] > 2 * 1024 * 1024) $problems[] = 'The file is larger than 2 MB. Split it into smaller files.';
    else {
        $fh = fopen($f['tmp_name'], 'r');
        $head = fgetcsv($fh) ?: [];
        $head = array_map(fn($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string)$h))), $head);
        foreach (['first_name', 'last_name', 'email'] as $need) if (!in_array($need, $head, true)) $problems[] = "The first row must include a \"$need\" column.";
        $progs = array_change_key_case(array_flip(programs_map()), CASE_UPPER);
        $rows = []; $seen = []; $line = 1;
        while (!$problems && ($cells = fgetcsv($fh)) !== false) {
            $line++;
            if (count(array_filter($cells, fn($c) => trim((string)$c) !== '')) === 0) continue;
            $r = [];
            foreach ($head as $i => $h) $r[$h] = trim((string)($cells[$i] ?? ''));
            $email = strtolower($r['email'] ?? '');
            $err = [];
            if (($r['first_name'] ?? '') === '' || ($r['last_name'] ?? '') === '') $err[] = 'name is missing';
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $err[] = 'email is not valid';
            elseif (isset($seen[$email])) $err[] = "email repeats row {$seen[$email]}";
            elseif (q_val("SELECT id FROM students WHERE email = ?", [$email])) $err[] = 'a student with this email already exists';
            $prog = strtoupper($r['program'] ?? '');
            if ($prog !== '' && !isset($progs[$prog])) $err[] = "program \"$prog\" doesn't exist";
            $yl = $r['year_level'] ?? '1';
            if ($yl === '') $yl = '1';
            if (!ctype_digit($yl) || $yl < 1 || $yl > 6) $err[] = 'year level must be 1 to 6';
            $bd = $r['birthdate'] ?? '';
            if ($bd !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $bd)) $err[] = 'birthdate must look like 2007-05-14';
            if ($err) { $problems[] = "Row $line: " . implode(', ', $err) . '.'; if (count($problems) >= 25) { $problems[] = 'Stopped after 25 problems.'; break; } continue; }
            $seen[$email] = $line;
            $rows[] = ['first_name' => $r['first_name'], 'last_name' => $r['last_name'], 'email' => $email, 'program_id' => $prog !== '' ? (int)$progs[$prog] : null,
                       'year_level' => (int)$yl, 'birthdate' => $bd ?: null, 'phone' => ($r['phone'] ?? '') ?: null, 'address' => ($r['address'] ?? '') ?: null];
            if (count($rows) > 5000) { $problems[] = 'Import at most 5,000 students per file.'; break; }
        }
        fclose($fh);
        if (!$problems && !$rows) $problems[] = 'The file has no student rows.';
        if (!$problems) {
            tx_begin();
            try {
                $first = null; $last = null;
                foreach ($rows as $d) { [, $no] = insert_student($d); $first ??= $no; $last = $no; }
                tx_commit();
            } catch (Throwable $ex) { tx_rollback(); throw $ex; }
            audit('students_imported', null, null, ['count' => count($rows), 'numbers' => "$first to $last"]);
            $done = [count($rows), $first, $last];
        }
    }
}

page_header('Import students', 'admin');
page_hero('Import', 'students', 'Add many student records at once from a spreadsheet saved as CSV.', '<a class="btn btn-outline-light" href="' . url('2-student-records/students.php') . '">' . icon('left') . ' Students</a>');
?>
<div class="wrap page">
  <div class="two-col overlap">
    <section class="panel">
      <div class="panel-head"><h2>Upload a CSV file</h2></div>
      <div class="panel-body">
        <?php if ($done): ?><div class="notice ok" style="margin-top:0">Imported <?= number_format($done[0]) ?> students, numbered <?= e($done[1]) ?> to <?= e($done[2]) ?>. They can now sign up with their email to get a login.</div><?php endif; ?>
        <?php if ($problems): ?><div class="notice bad" style="margin-top:0"><b>Nothing was imported.</b> Fix these rows and upload again:<ul style="margin:8px 0 0;padding-left:20px"><?php foreach ($problems as $p) echo '<li>' . e($p) . '</li>'; ?></ul></div><?php endif; ?>
        <form method="post" enctype="multipart/form-data"><?= csrf_field() ?>
          <div class="field"><label for="csv">CSV file</label><input id="csv" name="csv" type="file" accept=".csv,text/csv" required></div>
          <div class="form-actions"><a class="btn btn-ghost" href="<?= url('2-student-records/import.php?template=1') ?>"><?= icon('download') ?> Template</a><button class="btn btn-red"><?= icon('plus') ?> Import</button></div>
        </form>
      </div>
    </section>
    <section class="panel">
      <div class="panel-head"><h2>Columns</h2></div>
      <div class="panel-body">
        <p style="margin-top:0">The first row names the columns. <b>first_name</b>, <b>last_name</b>, and <b>email</b> are required.</p>
        <dl class="kv">
          <dt>program</dt><dd>Program code, such as <?= e(implode(', ', array_slice(programs_map(), 0, 3))) ?></dd>
          <dt>year_level</dt><dd>1 to 6 (default 1)</dd>
          <dt>birthdate</dt><dd>YYYY-MM-DD</dd>
          <dt>phone, address</dt><dd>Optional</dd>
        </dl>
        <p class="muted" style="margin:14px 0 0;font-size:13px">Student numbers are assigned automatically. Every row is checked first; if any row has a problem, nothing is saved.</p>
      </div>
    </section>
  </div>
</div>
<?php page_footer();
