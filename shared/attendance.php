<?php
// QR attendance helpers: rotating QR tokens and short codes, check-in rules, and attendance summaries.
// The QR on the instructor's screen changes every ATT_WINDOW seconds, so a photo of it sent to a friend
// stops working within a minute. Students check in by scanning it with their phone camera (it opens
// 7-attendance/checkin.php) or by typing the 6-character code shown under it.
require_once __DIR__ . '/qr.php';

const ATT_WINDOW = 20;            // seconds each QR and code stays on screen
const ATT_QR_GRACE = 1;           // earlier windows a scanned QR still counts for (slow page loads)
const ATT_CODE_GRACE = 2;         // earlier windows a typed code still counts for (typing takes longer)
const ATT_CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';   // no 0/O or 1/I/L to misread
const ATT_LOW_RATE = 80;          // attendance below this percent is flagged

const ATT_STATUS = [
    'present' => ['green', 'Present'],
    'late'    => ['amber', 'Late'],
    'absent'  => ['red', 'Absent'],
    'excused' => ['blue', 'Excused'],
];
const ATT_METHOD = ['qr' => 'QR scan', 'code' => 'Typed code', 'card' => 'Card scan', 'manual' => 'Marked by teacher', 'auto' => 'No check-in'];

function att_chip(?string $status): string
{
    if (!$status) return '<span class="chip gray">Not yet</span>';
    [$c, $l] = ATT_STATUS[$status] ?? ['gray', ucfirst($status)];
    return '<span class="chip ' . $c . '">' . $l . '</span>';
}

function att_window(?int $t = null): int { return intdiv($t ?? time(), ATT_WINDOW); }
function att_seconds_left(): int { return ATT_WINDOW - time() % ATT_WINDOW; }

/** Token placed in the QR link for one time window. */
function att_token(array $sess, int $w): string
{
    return substr(hash_hmac('sha256', "qr|{$sess['id']}|$w", $sess['secret']), 0, 16);
}

/** 6-character code shown under the QR for one time window. */
function att_code(array $sess, int $w): string
{
    $h = hash_hmac('sha256', "code|{$sess['id']}|$w", $sess['secret'], true);
    $out = '';
    for ($i = 0; $i < 6; $i++) $out .= ATT_CODE_ALPHABET[ord($h[$i]) % strlen(ATT_CODE_ALPHABET)];
    return $out;
}

function att_token_ok(array $sess, string $token): bool
{
    $now = att_window();
    for ($w = $now; $w >= $now - ATT_QR_GRACE; $w--) if (hash_equals(att_token($sess, $w), $token)) return true;
    return false;
}

function att_code_ok(array $sess, string $code): bool
{
    $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
    $now = att_window();
    for ($w = $now; $w >= $now - ATT_CODE_GRACE; $w--) if (hash_equals(att_code($sess, $w), $code)) return true;
    return false;
}

/**
 * Base address for the link inside the QR. Phones can't open "localhost", so when the teacher is
 * viewing the app on this computer, the link uses this computer's network address instead.
 */
function att_public_base(): string
{
    $scheme = is_https_request() ? 'https' : 'http';
    $host = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? 'localhost')));
    if (!preg_match('/^(\[[0-9a-f:]+\]|[a-z0-9.-]+)(:\d{1,5})?$/', $host)) $host = 'localhost';
    if (defined('APP_URL') && APP_URL !== '') return rtrim(APP_URL, '/');
    if (preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d{1,5})?$/', $host, $m)) {
        // Use the active tunnel URL when available so QR codes work from any phone over HTTPS
        $f = APP_ROOT . '/../tools/PUBLIC-URL.txt';
        if (is_file($f) && ($pub = trim((string)@file_get_contents($f))) !== '') return rtrim($pub, '/');
        $ip = att_lan_ip();
        if ($ip) $host = $ip . ($m[2] ?? '');
    }
    return $scheme . '://' . $host . base_url();
}

/** This computer's address on the local network (Wi-Fi or LAN), or null. */
function att_lan_ip(): ?string
{
    $ips = @gethostbynamel((string)gethostname()) ?: [];
    usort($ips, fn($a, $b) => att_ip_rank($a) <=> att_ip_rank($b));
    foreach ($ips as $ip) if (att_ip_rank($ip) < 9) return $ip;
    return null;
}
function att_ip_rank(string $ip): int
{
    if (str_starts_with($ip, '192.168.')) return 0;
    if (str_starts_with($ip, '10.')) return 1;
    if (preg_match('/^172\.(1[6-9]|2\d|3[01])\./', $ip)) return 2;
    return 9;   // loopback, link-local and public addresses aren't useful here
}

function att_is_local_view(): bool
{
    return (bool)preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/i', (string)($_SERVER['HTTP_HOST'] ?? ''));
}

// ---------- Personal attendance cards (scanned by the teacher's webcam, works offline) ----------
// The card holds "SA1-<student id>-<signature>". The signature is made with a secret kept in the database,
// so nobody can make a card for another student by typing their number into a QR generator.

function att_card_secret(): string
{
    $s = meta_get('att_card_secret');
    if (!$s) { $s = bin2hex(random_bytes(32)); meta_set('att_card_secret', $s); }
    return $s;
}

function att_card_sig(int $studentId, int $rev): string
{
    return substr(base32_encode_bytes(hash_hmac('sha256', "card|$studentId|$rev", att_card_secret(), true)), 0, 10);
}

/** Text inside a student's attendance card QR. $student needs id and att_card_rev. */
function att_card_payload(array $student): string
{
    return 'SA1-' . (int)$student['id'] . '-' . att_card_sig((int)$student['id'], (int)($student['att_card_rev'] ?? 1));
}

/** The student a scanned card belongs to, or [null, reason]. */
function att_card_student(string $text): array
{
    if (!preg_match('/^SA1-(\d{1,10})-([A-Z2-7]{10})$/', strtoupper(trim($text)), $m)) return [null, 'This QR code is not a student attendance card.'];
    $st = q_one("SELECT * FROM students WHERE id = ?", [(int)$m[1]]);
    if (!$st) return [null, 'This card belongs to a student who is no longer in the system.'];
    if (!hash_equals(att_card_sig((int)$st['id'], (int)$st['att_card_rev']), $m[2])) return [null, "This card for {$st['first_name']} {$st['last_name']} no longer works (a new card was made). Ask for the new card."];
    return [$st, null];
}

/** Makes a new card for the student; the old one stops working. */
function att_card_reissue(int $studentId): void
{
    q("UPDATE students SET att_card_rev = att_card_rev + 1 WHERE id = ?", [$studentId]);
    audit('attendance_card_reissued', 'student', $studentId);
}

/** One printable card. */
function att_card_html(array $st): string
{
    $name = trim("{$st['first_name']} {$st['last_name']}");
    $prog = trim(($st['program_code'] ?? '') . (!empty($st['year_level']) ? ' ' . (int)$st['year_level'] . (['', 'st', 'nd', 'rd'][(int)$st['year_level']] ?? 'th') . ' year' : ''));
    return '<div class="card"><div class="qr">' . QrCode::svg(att_card_payload($st), 'Attendance card for ' . $name) . '</div>'
        . '<div class="info"><small>' . e(school_name()) . '</small><b class="kind">ATTENDANCE CARD</b>'
        . '<b class="name">' . e($name) . '</b><span>' . e($st['student_no']) . '</span>' . ($prog !== '' ? '<span>' . e($prog) . '</span>' : '')
        . '<em>Show this code to the class webcam to check in.</em></div></div>';
}

function att_checkin_url(array $sess): string
{
    return att_public_base() . '/7-attendance/checkin.php?s=' . $sess['id'] . '&t=' . att_token($sess, att_window());
}

function att_session(int $id): ?array
{
    return q_one("SELECT a.*, s.code AS section_code, s.instructor, s.instructor_user_id, s.room, s.term_id,
                         c.code AS course_code, c.title AS course_title, c.program_id AS course_program_id
                  FROM attendance_sessions a JOIN sections s ON s.id = a.section_id JOIN courses c ON c.id = s.course_id
                  WHERE a.id = ?", [$id]);
}

/** Is the student enrolled (not dropped) in the session's class? */
function att_enrolled(int $studentId, int $sectionId): bool
{
    return (bool)q_val("SELECT 1 FROM enrollments WHERE student_id = ? AND section_id = ? AND status = 'enrolled'", [$studentId, $sectionId]);
}

/**
 * Records a student's check-in. Returns [ok, message, status].
 * Present until the late cut-off, late after it. A teacher's "excused" is never overwritten.
 */
function att_check_in(array $sess, array $student, string $method): array
{
    if ($sess['closed_at']) return [false, 'Attendance for this class has already ended. Ask your instructor to mark you.', null];
    if (!att_enrolled((int)$student['id'], (int)$sess['section_id'])) return [false, "You aren't enrolled in {$sess['course_code']} {$sess['section_code']}, so you can't check in to it.", null];

    $cutoff = strtotime($sess['started_at']) + (int)$sess['late_after_minutes'] * 60;
    $status = time() > $cutoff ? 'late' : 'present';
    tx_begin();
    $cur = q_one("SELECT * FROM attendance_records WHERE session_id = ? AND student_id = ?", [$sess['id'], $student['id']]);
    if ($cur && $cur['status'] !== 'absent') {
        tx_commit();
        $when = $cur['checked_in_at'] ? ' at ' . fmt_time($cur['checked_in_at']) : '';
        return [true, 'You are already marked ' . strtolower(ATT_STATUS[$cur['status']][1]) . $when . '.', $cur['status']];
    }
    if ($cur) {
        q("UPDATE attendance_records SET status = ?, method = ?, checked_in_at = ?, ip = ?, marked_by = NULL, updated_at = ? WHERE id = ?",
          [$status, $method, now_sql(), client_ip(), now_sql(), $cur['id']]);
    } else {
        q("INSERT INTO attendance_records (session_id, student_id, status, method, checked_in_at, ip) VALUES (?, ?, ?, ?, ?, ?)",
          [$sess['id'], $student['id'], $status, $method, now_sql(), client_ip()]);
    }
    tx_commit();
    audit('attendance_checkin', 'student', (int)$student['id'], ['session' => (int)$sess['id'], 'class' => "{$sess['course_code']} {$sess['section_code']}", 'status' => $status, 'method' => $method]);
    return [true, $status === 'late' ? "Checked in, but you're late (after " . date('g:ia', $cutoff) . ').' : "You're checked in. Welcome to class!", $status];
}

/** Ends a session: everyone enrolled who didn't check in is marked absent. Returns how many. */
function att_close_session(array $sess, int $byUserId): int
{
    tx_begin();
    $missing = q_all("SELECT en.student_id FROM enrollments en
                      WHERE en.section_id = ? AND en.status = 'enrolled'
                        AND NOT EXISTS (SELECT 1 FROM attendance_records r WHERE r.session_id = ? AND r.student_id = en.student_id)",
                     [$sess['section_id'], $sess['id']]);
    foreach ($missing as $m) q("INSERT INTO attendance_records (session_id, student_id, status, method, marked_by) VALUES (?, ?, 'absent', 'auto', ?)", [$sess['id'], $m['student_id'], $byUserId]);
    q("UPDATE attendance_sessions SET closed_at = ? WHERE id = ?", [now_sql(), $sess['id']]);
    tx_commit();
    return count($missing);
}

/** Session roster: every enrolled student with their record (if any), plus anyone recorded who has since dropped. */
function att_roster(array $sess): array
{
    return q_all("SELECT st.id AS student_id, st.student_no, st.first_name, st.last_name,
                         r.status, r.method, r.checked_in_at, r.updated_at, en.status AS enrollment_status
                  FROM students st
                  LEFT JOIN enrollments en ON en.student_id = st.id AND en.section_id = ?
                  LEFT JOIN attendance_records r ON r.student_id = st.id AND r.session_id = ?
                  WHERE (en.status = 'enrolled' OR r.id IS NOT NULL)
                  ORDER BY CASE WHEN r.checked_in_at IS NULL THEN 1 ELSE 0 END, r.checked_in_at DESC, st.last_name, st.first_name",
                 [$sess['section_id'], $sess['id']]);
}

function att_counts(array $roster): array
{
    $c = ['present' => 0, 'late' => 0, 'absent' => 0, 'excused' => 0, 'pending' => 0, 'total' => count($roster)];
    foreach ($roster as $r) $c[$r['status'] ?? 'pending']++;
    return $c;
}

/** Percent attended: present + late over sessions that count (excused ones don't). Null when nothing counts yet. */
function att_rate(int $present, int $late, int $absent): ?int
{
    $den = $present + $late + $absent;
    return $den ? (int)round(($present + $late) / $den * 100) : null;
}

function att_rate_html(?int $rate): string
{
    if ($rate === null) return '<span class="muted">—</span>';
    $cls = $rate < ATT_LOW_RATE ? 'red' : ($rate < 90 ? 'amber' : 'green');
    return '<span class="chip ' . $cls . '">' . $rate . '%</span>';
}

/** Per-student totals for one class. Keyed by student id. */
function att_section_summary(int $sectionId): array
{
    $rows = q_all("SELECT st.id AS student_id, st.student_no, st.first_name, st.last_name, en.status AS enrollment_status,
                          SUM(CASE WHEN r.status = 'present' THEN 1 ELSE 0 END) AS present,
                          SUM(CASE WHEN r.status = 'late' THEN 1 ELSE 0 END) AS late,
                          SUM(CASE WHEN r.status = 'absent' THEN 1 ELSE 0 END) AS absent,
                          SUM(CASE WHEN r.status = 'excused' THEN 1 ELSE 0 END) AS excused
                   FROM students st
                   LEFT JOIN enrollments en ON en.student_id = st.id AND en.section_id = ?
                   LEFT JOIN attendance_records r ON r.student_id = st.id AND r.session_id IN (SELECT id FROM attendance_sessions WHERE section_id = ?)
                   WHERE en.status = 'enrolled' OR r.id IS NOT NULL
                   GROUP BY st.id ORDER BY st.last_name, st.first_name", [$sectionId, $sectionId]);
    $out = [];
    foreach ($rows as $r) {
        foreach (['present', 'late', 'absent', 'excused'] as $k) $r[$k] = (int)$r[$k];
        $r['rate'] = att_rate($r['present'], $r['late'], $r['absent']);
        $out[(int)$r['student_id']] = $r;
    }
    return $out;
}

/** Table rows for the live roster (also sent by live.php so the list updates without reloading). */
function att_roster_rows(array $sess, array $roster, bool $canEdit): string
{
    if (!$roster) return '<tr class="empty-row"><td colspan="3">No students are enrolled in this class.</td></tr>';
    $opts = ['' => 'Change…', 'present' => 'Present', 'late' => 'Late', 'absent' => 'Absent', 'excused' => 'Excused'];
    $h = '';
    foreach ($roster as $r) {
        $dropped = $r['enrollment_status'] !== 'enrolled';
        $when = $r['checked_in_at'] ? date('g:i:s a', strtotime($r['checked_in_at'])) : '';
        $how = $r['method'] ? (ATT_METHOD[$r['method']] ?? $r['method']) : '';
        $h .= '<tr><td><b style="color:var(--ink)">' . e("{$r['last_name']}, {$r['first_name']}") . '</b>' . ($dropped ? ' <span class="chip gray">Dropped</span>' : '')
            . '<br><small class="muted">' . e($r['student_no']) . '</small></td>'
            . '<td>' . att_chip($r['status']) . ($when || $how ? '<br><small class="muted">' . e(trim("$when · $how", ' ·')) . '</small>' : '') . '</td>'
            . '<td class="num">';
        if ($canEdit) {
            $h .= '<form method="post" class="inline" action="' . url('7-attendance/attendance.php') . '">' . csrf_field()
                . '<input type="hidden" name="action" value="mark"><input type="hidden" name="session" value="' . (int)$sess['id'] . '">'
                . '<input type="hidden" name="student" value="' . (int)$r['student_id'] . '">'
                . '<label class="sr-only" for="mk' . (int)$r['student_id'] . '">Mark ' . e($r['first_name']) . '</label>'
                . '<select id="mk' . (int)$r['student_id'] . '" name="status" class="att-mark" onchange="if(this.value)this.form.submit()">' . select_options($opts, '') . '</select></form>';
        }
        $h .= '</td></tr>';
    }
    return $h;
}
