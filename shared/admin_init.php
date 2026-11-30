<?php
// Common setup for pages under public/admin/.
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/academics.php';

$user = require_role($ALLOWED ?? ['admin', 'super_admin']);   // a page may set $ALLOWED to open it to other staff roles
verify_csrf();
$term = current_term();

function programs_map(): array
{
    $out = [];
    foreach (q_all("SELECT id, code FROM programs ORDER BY code") as $p) $out[$p['id']] = $p['code'];
    return $out;
}

function terms_map(): array
{
    $out = [];
    foreach (q_all("SELECT * FROM terms ORDER BY start_date DESC") as $t) $out[$t['id']] = term_label($t) . ($t['is_current'] ? ' (current)' : '');
    return $out;
}

/** Random temporary password: letters and digits, easy to read aloud. */
function temp_password(): string
{
    $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ';
    $pw = '';
    for ($i = 0; $i < 6; $i++) $pw .= $chars[random_int(0, strlen($chars) - 1)];
    return $pw . random_int(10, 99);
}

const STUDENT_STATUSES = ['active' => 'Active', 'loa' => 'Leave of absence', 'shifted' => 'Shifted program', 'inactive' => 'Inactive', 'graduated' => 'Graduated', 'dropped' => 'Dropped'];

/** Reads and validates the student form. Returns [data, errors]. */
function student_form_input(?int $id = null): array
{
    $d = [
        'student_no' => input('student_no'), 'first_name' => input('first_name'), 'last_name' => input('last_name'),
        'email' => strtolower(input('email')), 'phone' => input('phone'), 'birthdate' => input('birthdate'),
        'address' => input('address'), 'program_id' => input('program_id'), 'year_level' => input('year_level', '1'),
        'status' => input('status', 'active'),
    ];
    $err = [];
    if ($id === null) unset($d['student_no']);   // new students get an automatic number
    elseif (!preg_match('/^[A-Za-z0-9\-]{3,30}$/', $d['student_no'])) $err['student_no'] = 'Use 3 to 30 letters, numbers, or dashes.';
    elseif (q_val("SELECT id FROM students WHERE student_no = ? AND id <> ?", [$d['student_no'], $id ?? 0])) $err['student_no'] = 'That student number is already in use.';
    if ($d['first_name'] === '') $err['first_name'] = 'Enter a first name.';
    if ($d['last_name'] === '') $err['last_name'] = 'Enter a last name.';
    if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $err['email'] = 'Enter a valid email address.';
    if ($d['birthdate'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d['birthdate'])) $err['birthdate'] = 'Use a valid date.';
    if (!ctype_digit($d['year_level']) || $d['year_level'] < 1 || $d['year_level'] > 6) $err['year_level'] = 'Pick a year level.';
    if (!isset(STUDENT_STATUSES[$d['status']])) $d['status'] = 'active';
    $d['program_id'] = ctype_digit($d['program_id']) ? (int)$d['program_id'] : null;
    foreach (['phone', 'birthdate', 'address'] as $k) if ($d[$k] === '') $d[$k] = null;
    return [$d, $err];
}

/**
 * Adds meetings for the chosen days at one time slot after checking room and instructor clashes.
 * Returns a list of error messages (empty when everything was added).
 */
function add_meetings(int $sectionId, array $days, string $start, string $end): array
{
    $days = array_values(array_filter(array_map('intval', $days), fn($d) => isset(DAYS[$d])));
    if (!$days) return ['Pick at least one day.'];
    if (!preg_match('/^\d{2}:\d{2}$/', $start) || !preg_match('/^\d{2}:\d{2}$/', $end) || $end <= $start) return ['The end time must be after the start time.'];
    $start .= ':00'; $end .= ':00';   // stored as HH:MM:SS so time comparisons line up
    $errs = [];
    foreach ($days as $d) if ($c = meeting_clash($sectionId, $d, $start, $end)) $errs[] = DAYS[$d] . ': ' . $c;
    if ($errs) return $errs;
    foreach ($days as $d) q("INSERT INTO section_meetings (section_id, day, start_time, end_time) VALUES (?, ?, ?, ?)", [$sectionId, $d, $start, $end]);
    return [];
}

function day_checkboxes(array $checked = []): string
{
    $h = '<div class="day-picks">';
    foreach ([1, 2, 3, 4, 5, 6] as $d) {
        $h .= '<label><input type="checkbox" name="days[]" value="' . $d . '"' . (in_array($d, $checked) ? ' checked' : '') . '><span>' . DAYS[$d] . '</span></label>';
    }
    return $h . '</div>';
}

function field_err(array $errors, string $k): string
{
    return isset($errors[$k]) ? '<span class="err">' . e($errors[$k]) . '</span>' : '';
}
function inv(array $errors, string $k): string { return isset($errors[$k]) ? ' invalid' : ''; }

/** The student form fields, used on the add modal and the edit page. */
function student_fields(array $v, array $errors, bool $creating = false): string
{
    $val = fn($k) => e($_POST[$k] ?? ($v[$k] ?? ''));
    $prog = ['' => 'No program'] + programs_map();
    $no = $creating
        ? '<div class="field"><label>Student number</label><input value="Automatic (next: ' . e(next_student_no()) . ')" disabled></div>'
        : '<div class="field' . inv($errors, 'student_no') . '"><label for="student_no">Student number</label><input id="student_no" name="student_no" value="' . $val('student_no') . '" required>' . field_err($errors, 'student_no') . '</div>';
    return '<div class="form-grid three">
      ' . $no . '
      <div class="field' . inv($errors, 'first_name') . '"><label for="first_name">First name</label><input id="first_name" name="first_name" value="' . $val('first_name') . '" required>' . field_err($errors, 'first_name') . '</div>
      <div class="field' . inv($errors, 'last_name') . '"><label for="last_name">Last name</label><input id="last_name" name="last_name" value="' . $val('last_name') . '" required>' . field_err($errors, 'last_name') . '</div>
      <div class="field' . inv($errors, 'email') . '"><label for="email">Email</label><input id="email" name="email" type="email" value="' . $val('email') . '" required>' . field_err($errors, 'email') . '</div>
      <div class="field"><label for="phone">Contact number</label><input id="phone" name="phone" value="' . $val('phone') . '"></div>
      <div class="field' . inv($errors, 'birthdate') . '"><label for="birthdate">Birthdate</label><input id="birthdate" name="birthdate" type="date" value="' . $val('birthdate') . '">' . field_err($errors, 'birthdate') . '</div>
      <div class="field"><label for="program_id">Program</label><select id="program_id" name="program_id">' . select_options($prog, $_POST['program_id'] ?? ($v['program_id'] ?? '')) . '</select></div>
      <div class="field' . inv($errors, 'year_level') . '"><label for="year_level">Year level</label><select id="year_level" name="year_level">' . select_options([1 => '1st year', 2 => '2nd year', 3 => '3rd year', 4 => '4th year', 5 => '5th year'], $_POST['year_level'] ?? ($v['year_level'] ?? 1)) . '</select></div>
      <div class="field"><label for="status">Status</label><select id="status" name="status">' . select_options(STUDENT_STATUSES, $_POST['status'] ?? ($v['status'] ?? 'active')) . '</select></div>
      <div class="field full"><label for="address">Address</label><input id="address" name="address" value="' . $val('address') . '"></div>
    </div>';
}
