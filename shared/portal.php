<?php
// Official-portal rules shared by every module: holds, enlistment windows, deadlines, waitlists,
// fees, registration, verification codes, academic standing, and staff permissions on classes.

const DOC_TYPES = [
    'psa' => 'PSA birth certificate',
    'form138' => 'Form 138 (high school report card)',
    'good_moral' => 'Certificate of good moral character',
    'photo' => '2x2 ID photo',
    'transfer' => 'Honorable dismissal / TOR (transferees only)',
];
const REQUIRED_DOCS = ['psa', 'form138', 'good_moral', 'photo'];
const HOLD_OFFICES = ['Registrar' => 'Registrar', 'Accounting' => 'Accounting', 'Library' => 'Library', 'Guidance' => 'Guidance', 'Clinic' => 'Clinic'];
const PROFILE_FIELDS = ['first_name' => 'First name', 'last_name' => 'Last name', 'birthdate' => 'Birthdate', 'phone' => 'Contact number', 'address' => 'Address', 'email' => 'Email'];
const UPLOAD_MAX_BYTES = 5 * 1024 * 1024;
const UPLOAD_TYPES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

function upload_dir(): string
{
    $d = APP_ROOT . '/database/uploads';
    if (!is_dir($d)) @mkdir($d, 0770, true);
    // Apache: never serve the database folder directly (PHP's built-in server uses router.php for the same)
    $ht = APP_ROOT . '/database/.htaccess';
    if (!is_file($ht)) @file_put_contents($ht, "Require all denied\nDeny from all\n");
    return $d;
}

// ---------- Holds ----------
function active_holds(int $studentId): array
{
    return q_all("SELECT * FROM holds WHERE student_id = ? AND cleared_at IS NULL ORDER BY created_at", [$studentId]);
}
function hold_message(array $holds): string
{
    return 'You have ' . (count($holds) === 1 ? 'a hold' : count($holds) . ' holds') . ' from ' . implode(', ', array_unique(array_column($holds, 'office')))
        . '. Settle ' . (count($holds) === 1 ? 'it' : 'them') . ' before enrolling.';
}
function place_hold(int $studentId, string $office, string $reason, ?float $amount, int $by): void
{
    q("INSERT INTO holds (student_id, office, reason, amount, created_by) VALUES (?, ?, ?, ?, ?)", [$studentId, $office, $reason, $amount, $by]);
    audit('hold_placed', 'student', $studentId, ['office' => $office, 'reason' => $reason]);
    notify_student($studentId, "A hold was placed on your account ($office)", "The $office office placed a hold on your account:\n\n$reason" . ($amount ? "\nAmount: " . money($amount) : '') . "\n\nYou can't enroll until it is cleared. Visit the $office office and check your portal status here:\n" . abs_url('2-student-records/overview.php'));
}

// ---------- Notifications ----------
function notify_student(int $studentId, string $subject, string $body): void
{
    $s = q_one("SELECT s.first_name, COALESCE(u.email, s.email) AS email FROM students s LEFT JOIN users u ON u.id = s.user_id WHERE s.id = ?", [$studentId]);
    if ($s) send_mail($s['email'], $subject, "Hi {$s['first_name']},\n\n$body\n\n" . school_name() . ' · ' . app_name());
}

// ---------- Term & admission rules ----------
function effective_add_drop_deadline(?array $t): ?string
{
    if (!$t) return null;
    if (!empty($t['add_drop_deadline'])) return $t['add_drop_deadline'];
    if (empty($t['start_date'])) return null;
    $d = date('Y-m-d', strtotime($t['start_date'] . ' +14 days'));
    return (!empty($t['end_date']) && $d > $t['end_date']) ? $t['end_date'] : $d;
}
function term_not_started(?array $t): bool { return $t && !empty($t['start_date']) && date('Y-m-d') < $t['start_date']; }
function term_ended(?array $t): bool { return $t && !empty($t['end_date']) && date('Y-m-d') > $t['end_date']; }
function term_closed(?array $t): bool { return $t && (!empty($t['closed_at']) || term_ended($t)); }
function add_drop_passed(?array $t): bool { $d = effective_add_drop_deadline($t); return $d !== null && date('Y-m-d') > $d; }
function grade_deadline_passed(?array $t): bool { return $t && !empty($t['grade_deadline']) && date('Y-m-d') > $t['grade_deadline']; }

/** Dynamic lifecycle status computed from dates and flags: [key, chip_class, label]. */
function term_status_info(array $t): array
{
    if (term_closed($t)) return ['closed', 'red', !empty($t['closed_at']) ? 'Closed' : 'Ended · Closed'];
    if (term_not_started($t)) {
        return !empty($t['enrollment_open']) ? ['enlistment', 'green', 'Enlistment open'] : ['upcoming', 'blue', 'Upcoming'];
    }
    if (!empty($t['enrollment_open']) && !add_drop_passed($t)) return ['enlistment', 'green', 'Enlistment open'];
    return ['ongoing', 'blue', 'Classes ongoing'];
}

/** Term students should self-enroll into right now: current term if open, otherwise the next open pre-enlistment term. */
function enrollment_term(): ?array
{
    $cur = current_term();
    if ($cur && !term_closed($cur) && !empty($cur['enrollment_open']) && !add_drop_passed($cur)) return $cur;
    foreach (q_all("SELECT * FROM terms WHERE closed_at IS NULL AND end_date >= ? AND enrollment_open = 1 ORDER BY start_date ASC", [date('Y-m-d')]) as $t) {
        if (!add_drop_passed($t)) return $t;
    }
    return $cur;
}

/** Admission document readiness check against REQUIRED_DOCS. */
function admission_status(int $studentId): array
{
    $docs = array_column(q_all("SELECT doc_type, status FROM student_documents WHERE student_id = ?", [$studentId]), 'status', 'doc_type');
    $need = count(REQUIRED_DOCS);
    $verified = 0; $pending = 0; $rejected = 0; $missingLabels = [];
    foreach (REQUIRED_DOCS as $k) {
        $st = $docs[$k] ?? 'missing';
        if ($st === 'verified') $verified++;
        else {
            if ($st === 'pending') $pending++;
            elseif ($st === 'rejected') $rejected++;
            $missingLabels[] = DOC_TYPES[$k];
        }
    }
    $ok = $verified === $need;
    $reason = $ok ? null : "$verified of $need required documents verified — upload or wait for registrar verification before enrolling.";
    return ['ok' => $ok, 'verified' => $verified, 'needed' => $need, 'pending' => $pending, 'rejected' => $rejected, 'missing_labels' => $missingLabels, 'reason' => $reason];
}

/** Non-null reason if a student is not officially admitted to self-enroll. */
function admission_block(array $student): ?string
{
    if (($student['status'] ?? '') !== 'active') return 'Only active students can enroll.';
    return admission_status((int)$student['id'])['reason'];
}

/** Unit limit for this student: graduating students may take the term's overload on top. */
function unit_limit(array $student, array $term): float
{
    return (float)$term['max_units'] + ((int)($student['is_graduating'] ?? 0) ? (float)($term['overload_units'] ?? 0) : 0);
}

/**
 * Staggered enlistment: when a term has windows, a student may enlist only during a window that matches
 * their year level and program. Returns null when allowed, or the reason.
 */
function enlistment_block(array $student, array $term): ?string
{
    if (term_closed($term)) return term_ended($term) ? 'This term has already ended and is closed.' : 'This term is closed.';
    if (!$term['enrollment_open']) return 'Enrollment for this term is closed.';
    if (add_drop_passed($term)) return 'The adding and dropping period ended on ' . fmt_date(effective_add_drop_deadline($term), 'F j') . '.';
    $wins = q_all("SELECT * FROM enlistment_windows WHERE term_id = ? ORDER BY opens_at", [$term['id']]);
    if (!$wins) return null;
    $now = now_sql(); $mine = [];
    foreach ($wins as $w) {
        if ($w['year_level'] && (int)$w['year_level'] !== (int)$student['year_level']) continue;
        if ($w['program_id'] && (int)$w['program_id'] !== (int)$student['program_id']) continue;
        if ($w['opens_at'] <= $now && $now <= $w['closes_at']) return null;
        $mine[] = $w;
    }
    $next = array_values(array_filter($mine, fn($w) => $w['opens_at'] > $now));
    if ($next) return 'Your enlistment schedule (' . $next[0]['label'] . ') opens ' . date('M j, g:ia', strtotime($next[0]['opens_at'])) . '.';
    return $mine ? 'Your enlistment schedule has ended. Ask the registrar for late enlistment.' : 'There is no enlistment schedule for your year level yet.';
}

/** Drops are allowed only while enrollment is open, the term isn't closed/ended, add/drop hasn't passed, and registration isn't locked. */
function drop_block(array $student, array $term): ?string
{
    if (term_closed($term)) return term_ended($term) ? 'This term has ended and is closed.' : 'This term is closed.';
    if (!$term['enrollment_open']) return 'Enrollment for this term is closed.';
    if (add_drop_passed($term)) return 'The adding and dropping period ended on ' . fmt_date(effective_add_drop_deadline($term), 'F j') . '.';
    return null;
}

/** The student's enlistment window for display, or null. */
function my_window(array $student, int $termId): ?array
{
    return q_one("SELECT * FROM enlistment_windows WHERE term_id = ? AND (year_level IS NULL OR year_level = ?) AND (program_id IS NULL OR program_id = ?)
                  ORDER BY (closes_at < ?) , opens_at LIMIT 1", [$termId, $student['year_level'], $student['program_id'], now_sql()]);
}

// ---------- Waitlist ----------
function waitlist_position(int $sectionId, int $studentId): ?int
{
    $row = q_one("SELECT id FROM waitlist WHERE section_id = ? AND student_id = ?", [$sectionId, $studentId]);
    if (!$row) return null;
    return (int)q_val("SELECT COUNT(*) FROM waitlist WHERE section_id = ? AND id <= ?", [$sectionId, $row['id']]);
}

/** When a seat opens, move the first waitlisted student who meets all gates (admitted, no holds, open term, eligible) into the class. */
function promote_waitlist(int $sectionId): void
{
    $secMeta = q_one("SELECT s.term_id, s.capacity, s.code, c.code AS course_code, c.program_id
                      FROM sections s JOIN courses c ON c.id = s.course_id WHERE s.id = ?", [$sectionId]);
    $termRow = $secMeta ? q_one("SELECT * FROM terms WHERE id = ?", [$secMeta['term_id']]) : null;
    if (!$termRow || term_closed($termRow) || !$termRow['enrollment_open'] || add_drop_passed($termRow)) return;

    foreach (q_all("SELECT w.id, w.student_id FROM waitlist w WHERE w.section_id = ? ORDER BY w.id", [$sectionId]) as $w) {
        $n = (int)q_val("SELECT COUNT(*) FROM enrollments WHERE section_id = ? AND status = 'enrolled'", [$sectionId]);
        if ($n >= (int)$secMeta['capacity']) return;
        $stu = q_one("SELECT * FROM students WHERE id = ?", [(int)$w['student_id']]);
        $err = null;
        if (!$stu) {
            q("DELETE FROM waitlist WHERE id = ?", [$w['id']]);
            continue;
        } elseif ($why = admission_block($stu)) {
            $err = $why;
        } elseif ($h = active_holds((int)$stu['id'])) {
            $err = hold_message($h);
        } elseif (registration_locks(registration((int)$stu['id'], (int)$termRow['id']))) {
            $err = 'Your registration was already submitted or finalized.';
        } elseif (!course_open_to_program($secMeta['program_id'], $stu['program_id'])) {
            $err = "{$secMeta['course_code']} is not offered to your program.";
        } else {
            $err = enroll_student((int)$w['student_id'], $sectionId, true);
        }
        q("DELETE FROM waitlist WHERE id = ?", [$w['id']]);
        if ($err === null) {
            audit('waitlist_promoted', 'section', $sectionId, ['student_id' => (int)$w['student_id']]);
            notify_student((int)$w['student_id'], "You got a seat in {$secMeta['course_code']} {$secMeta['code']}", "A seat opened in {$secMeta['course_code']} {$secMeta['code']} and you were moved from the waitlist into the class. It's on your schedule now.\n\nView or update your classes here:\n" . abs_url('5-enrollment/enroll.php'));
            return;
        }
        notify_student((int)$w['student_id'], "Waitlist update for {$secMeta['course_code']} {$secMeta['code']}", "A seat opened in {$secMeta['course_code']} {$secMeta['code']}, but you couldn't be enrolled: $err\nYou were removed from the waitlist.\n\nCheck your enrollment status here:\n" . abs_url('5-enrollment/enroll.php'));
    }
}

// ---------- Fees and registration ----------
/** Assessment for one term: tuition by units plus miscellaneous fee, minus payments. */
function fee_assessment(int $studentId, array $term): array
{
    $units = (float)q_val("SELECT COALESCE(SUM(c.units), 0) FROM enrollments en JOIN sections s ON s.id = en.section_id JOIN courses c ON c.id = s.course_id
                           WHERE en.student_id = ? AND en.status = 'enrolled' AND s.term_id = ?", [$studentId, $term['id']]);
    $tuition = $units * (float)$term['tuition_per_unit'];
    $misc = $units > 0 ? (float)$term['misc_fee'] : 0.0;
    $paid = (float)q_val("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE student_id = ? AND term_id = ?", [$studentId, $term['id']]);
    return ['units' => $units, 'tuition' => $tuition, 'misc' => $misc, 'total' => $tuition + $misc, 'paid' => $paid, 'balance' => max(0, $tuition + $misc - $paid)];
}

function registration(int $studentId, int $termId): ?array
{
    return q_one("SELECT * FROM registrations WHERE student_id = ? AND term_id = ?", [$studentId, $termId]);
}

const REG_LABELS = ['submitted' => ['amber', 'Waiting for adviser'], 'approved' => ['blue', 'Approved by adviser'], 'registered' => ['green', 'Officially enrolled'], 'returned' => ['red', 'Returned for changes']];
function reg_chip(?array $r): string
{
    if (!$r) return '<span class="chip gray">Not submitted</span>';
    [$c, $l] = REG_LABELS[$r['status']];
    return '<span class="chip ' . $c . '">' . $l . '</span>';
}

/** A registration that is under review or final freezes the student's own add/drop. */
function registration_locks(?array $r): bool { return $r && in_array($r['status'], ['submitted', 'approved', 'registered'], true); }

// ---------- Document verification codes (printed on COR and TOR, checked at verify.php) ----------
function new_verification(string $docType, int $studentId, ?int $termId, string $summary): string
{
    $alpha = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    do {
        $c = '';
        for ($i = 0; $i < 10; $i++) $c .= $alpha[random_int(0, strlen($alpha) - 1)];
        $code = substr($c, 0, 5) . '-' . substr($c, 5);
    } while (q_val("SELECT id FROM verifications WHERE code = ?", [$code]));
    q("INSERT INTO verifications (code, doc_type, student_id, term_id, summary, issued_by) VALUES (?, ?, ?, ?, ?, ?)",
      [$code, $docType, $studentId, $termId, $summary, current_user()['id'] ?? null]);
    return $code;
}
function verify_link(string $code): string
{
    return abs_url('verify.php?code=' . $code);
}

// ---------- Academic standing ----------
/** Term standing from that term's graded rows: Dean's list, good standing, or probation. */
function term_standing(array $rows): array
{
    $numeric = array_filter($rows, fn($r) => $r['grade'] !== null && is_numeric($r['grade']));
    $g = gwa($rows);
    $units = array_sum(array_map(fn($r) => (float)$r['units'], $numeric));
    $failed = array_sum(array_map(fn($r) => (float)$r['units'], array_filter($numeric, fn($r) => (float)$r['grade'] > 3.0)));
    $allGraded = count($numeric) === count($rows) && $rows;
    if ($g === null) return ['gray', 'No grades yet', $g];
    if ($units > 0 && $failed / $units >= 0.5) return ['red', 'Probation', $g];
    if ($allGraded && $units >= 15 && $g <= 1.75 && max(array_map(fn($r) => (float)$r['grade'], $numeric)) <= 2.5) return ['green', "Dean's list", $g];
    return ['blue', 'Good standing', $g];
}

/** INC grades not completed within the term's allowed months become 5.00. Runs at most once a day. */
function expire_incompletes(): void
{
    if (meta_get('inc_check') === date('Y-m-d')) return;
    try {
        $rows = q_all("SELECT en.id, en.student_id, c.code FROM enrollments en JOIN sections s ON s.id = en.section_id JOIN courses c ON c.id = s.course_id JOIN terms t ON t.id = s.term_id
                       WHERE en.grade = 'INC' AND date(t.end_date, '+' || t.inc_months || ' months') < date('now','localtime')");
        foreach ($rows as $r) {
            q("UPDATE enrollments SET grade = '5.00', updated_at = ? WHERE id = ?", [now_sql(), $r['id']]);
            audit('inc_lapsed', 'enrollment', (int)$r['id'], ['course' => $r['code']]);
            notify_student((int)$r['student_id'], "Your INC in {$r['code']} became 5.00", "Your incomplete grade in {$r['code']} was not completed within the allowed time, so it is now 5.00 (failed).\n\nView your academic records here:\n" . abs_url('3-courses-grades/records.php'));
        }
        meta_set('inc_check', date('Y-m-d'));
    } catch (Throwable $ex) { log_error_line('INC check skipped: ' . $ex->getMessage()); }
}

// ---------- Staff permissions on classes ----------
/** Can this user see and grade this class? Registrar: all. Chair: own program's courses. Instructor: own classes. */
function can_handle_section(array $u, array $sec): bool
{
    if (in_array($u['role'], ['admin', 'super_admin'], true)) return true;
    if ((int)($sec['instructor_user_id'] ?? 0) === (int)$u['id']) return true;
    if ($u['role'] === 'chair') return $u['program_id'] && ((int)($sec['course_program_id'] ?? -1) === (int)$u['program_id'] || ($sec['course_program_id'] ?? null) === null);
    return false;
}
const GRADE_STATUS = ['draft' => ['gray', 'Draft'], 'submitted' => ['amber', 'Waiting for chair'], 'approved' => ['green', 'Approved, locked'], 'returned' => ['red', 'Returned']];
function grade_status_chip(?string $s): string { [$c, $l] = GRADE_STATUS[$s ?: 'draft'] ?? GRADE_STATUS['draft']; return '<span class="chip ' . $c . '">' . $l . '</span>'; }

/** Staff who can advise or teach (for selects). */
function faculty_map(): array
{
    $out = [];
    foreach (q_all("SELECT id, name, role FROM users WHERE role IN ('instructor','chair') AND is_active = 1 ORDER BY name") as $r) $out[$r['id']] = $r['name'] . ($r['role'] === 'chair' ? ' (chair)' : '');
    return $out;
}

/** CSV download helper. */
function send_csv(string $filename, array $header, array $rows): never
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $header);
    foreach ($rows as $r) fputcsv($out, array_map(fn($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v, array_values($r)));   // block spreadsheet formula injection
    exit;
}

/** File type from the file's first bytes (works even without PHP's fileinfo extension). */
function detect_upload_mime(string $path): ?string
{
    if (class_exists('finfo')) return (new finfo(FILEINFO_MIME_TYPE))->file($path) ?: null;
    $head = (string)file_get_contents($path, false, null, 0, 8);
    if (str_starts_with($head, '%PDF-')) return 'application/pdf';
    if (str_starts_with($head, "\xFF\xD8\xFF")) return 'image/jpeg';
    if (str_starts_with($head, "\x89PNG\r\n\x1A\n")) return 'image/png';
    return null;
}

/** Students see a grade only after the chair approves the class's grade sheet. */
function released_grades(array $rows): array
{
    foreach ($rows as &$r) if (($r['grades_status'] ?? 'approved') !== 'approved') $r['grade'] = null;
    return $rows;
}

// ---------- Class form helpers: instructor accounts and the room list ----------
/** Instructor picked from staff accounts (so they can grade the class), or a typed name for part-time faculty without a login. */
function instructor_input(): array
{
    $uid = ctype_digit(input('instructor_user_id')) ? (int)input('instructor_user_id') : null;
    if ($uid && ($name = q_val("SELECT name FROM users WHERE id = ? AND role IN ('instructor','chair')", [$uid]))) return [$uid, $name];
    return [null, input('instructor') ?: null];
}
function instructor_fields(?int $uid, ?string $name, string $sp = 'margin-top:12px'): string
{
    $typed = $uid ? '' : (string)$name;
    return '<div class="field" style="' . $sp . '"><label for="instructor_user_id">Instructor</label><select id="instructor_user_id" name="instructor_user_id">'
        . select_options(['' => 'Not listed / type below'] + faculty_map(), $uid ?? '') . '</select><span class="hint">Pick an instructor account so they can enter grades.</span></div>'
        . '<div class="field" style="' . $sp . '"><label for="instructor">Or type a name</label><input id="instructor" name="instructor" value="' . e($typed) . '" placeholder="Prof. Santos"></div>';
}
function rooms_datalist(): string
{
    $h = '<datalist id="room-list">';
    foreach (q_all("SELECT name, capacity FROM rooms ORDER BY name") as $r) $h .= '<option value="' . e($r['name']) . '">' . e($r['name']) . ' · seats ' . (int)$r['capacity'] . '</option>';
    return $h . '</datalist>';
}
/** A class can't be bigger than its room. Returns an error message or null. */
function room_capacity_problem(?string $room, int $cap): ?string
{
    if (!$room) return null;
    $r = q_one("SELECT name, capacity FROM rooms WHERE name = ?", [$room]);
    return $r && $cap > (int)$r['capacity'] ? "{$r['name']} only seats {$r['capacity']}." : null;
}
