<?php
// Academic records, enrollment rules, and schedule helpers.
require_once __DIR__ . '/portal.php';

/** A course with no program is general education (open to all); otherwise only its own program's students. */
function course_open_to_program($courseProgramId, $studentProgramId): bool
{
    return $courseProgramId === null || $courseProgramId === '' || (int)$courseProgramId === (int)$studentProgramId;
}

/** Sections for a term with course info and enrolled counts. */
function term_sections(int $termId, string $extraWhere = '1', array $params = []): array
{
    $rows = q_all("SELECT s.*, c.code AS course_code, c.title AS course_title, c.units,
                          c.program_id AS course_program_id, p.code AS course_program_code,
                          (SELECT COUNT(*) FROM enrollments en WHERE en.section_id = s.id AND en.status = 'enrolled') AS enrolled
                   FROM sections s JOIN courses c ON c.id = s.course_id LEFT JOIN programs p ON p.id = c.program_id
                   WHERE s.term_id = ? AND $extraWhere
                   ORDER BY c.code, s.code", array_merge([$termId], $params));
    $meet = section_meetings(array_column($rows, 'id'));
    foreach ($rows as &$r) $r['meetings'] = $meet[$r['id']] ?? [];
    return $rows;
}

/** A student's enrollments (all terms, or one term), newest term first. */
function student_enrollments(int $studentId, ?int $termId = null, bool $includeDropped = false): array
{
    $sql = "SELECT en.*, s.code AS section_code, s.instructor, s.room, s.term_id, s.grades_status,
                   c.id AS course_id, c.code AS course_code, c.title AS course_title, c.units,
                   t.school_year, t.semester, t.start_date
            FROM enrollments en
            JOIN sections s ON s.id = en.section_id
            JOIN courses c ON c.id = s.course_id
            JOIN terms t ON t.id = s.term_id
            WHERE en.student_id = ?";
    $p = [$studentId];
    if ($termId) { $sql .= " AND s.term_id = ?"; $p[] = $termId; }
    if (!$includeDropped) $sql .= " AND en.status = 'enrolled'";
    $sql .= " ORDER BY t.start_date DESC, c.code";
    $rows = q_all($sql, $p);
    $meet = section_meetings(array_column($rows, 'section_id'));
    foreach ($rows as &$r) $r['meetings'] = $meet[$r['section_id']] ?? [];
    return $rows;
}

function group_by_term(array $rows): array
{
    $out = [];
    foreach ($rows as $r) $out[$r['term_id']][] = $r;
    return $out;
}

function units_total(array $rows): float { return array_sum(array_map(fn($r) => (float)$r['units'], $rows)); }

/** Course IDs a student has passed (numeric grade 3.00 or better). */
function passed_course_ids(int $studentId): array
{
    return array_map('intval', array_column(q_all(
        "SELECT DISTINCT s.course_id FROM enrollments en JOIN sections s ON s.id = en.section_id
         WHERE en.student_id = ? AND en.status = 'enrolled' AND s.grades_status = 'approved' AND en.grade GLOB '[0-9]*' AND CAST(en.grade AS REAL) <= 3.0",
        [$studentId]), 'course_id'));
}

/** Two sets of meetings overlap if any pair shares a day and overlapping times. */
function meetings_conflict(array $a, array $b): bool
{
    foreach ($a as $x) foreach ($b as $y) {
        if ((int)$x['day'] === (int)$y['day'] && $x['start_time'] < $y['end_time'] && $y['start_time'] < $x['end_time']) return true;
    }
    return false;
}

/**
 * Enrolls a student in a section. Returns null on success or a readable reason.
 * Admins can enroll even when the term's enrollment window is closed.
 */
function enroll_student(int $studentId, int $sectionId, bool $byAdmin = false): ?string
{
    tx_begin();
    try {
        $sec = q_one("SELECT s.*, c.code AS course_code, c.units, c.program_id AS course_program_id, p.code AS course_program_code,
                             t.enrollment_open, t.max_units, t.overload_units, t.closed_at, t.start_date, t.end_date, t.add_drop_deadline, t.id AS t_id
                      FROM sections s JOIN courses c ON c.id = s.course_id JOIN terms t ON t.id = s.term_id
                      LEFT JOIN programs p ON p.id = c.program_id
                      WHERE s.id = ?", [$sectionId]);
        if (!$sec) return fail('That class no longer exists.');
        $student = q_one("SELECT * FROM students WHERE id = ?", [$studentId]);
        if (!$student) return fail('Student not found.');
        if ($student['status'] !== 'active') return fail('Only active students can enroll.');
        if (term_closed($sec)) return fail('This term is closed. Its records can no longer change.');
        if (!$byAdmin) {
            if ($adm = admission_block($student)) return fail($adm);
            $termRow = q_one("SELECT * FROM terms WHERE id = ?", [$sec['term_id']]);
            if ($why = enlistment_block($student, $termRow)) return fail($why);
            if ($h = active_holds($studentId)) return fail(hold_message($h));
            if (registration_locks(registration($studentId, (int)$sec['term_id']))) return fail('Your registration was already submitted. Ask your adviser to return it if you need changes.');
        }
        // Students take their own program's courses plus general education (courses with no program).
        // Admins may still place a student in another program's course on purpose.
        if (!$byAdmin && !course_open_to_program($sec['course_program_id'], $student['program_id'])) {
            return fail("{$sec['course_code']} is for {$sec['course_program_code']} students only.");
        }

        $current = student_enrollments($studentId, (int)$sec['term_id']);
        foreach ($current as $r) {
            if ((int)$r['section_id'] === $sectionId) return fail("You're already enrolled in {$sec['course_code']} {$sec['code']}.");
            if ((int)$r['course_id'] === (int)$sec['course_id']) return fail("Already enrolled in another section of {$sec['course_code']} ({$r['section_code']}).");
        }

        $enrolled = (int)q_val("SELECT COUNT(*) FROM enrollments WHERE section_id = ? AND status = 'enrolled'", [$sectionId]);
        if ($enrolled >= (int)$sec['capacity']) return fail("{$sec['course_code']} {$sec['code']} is full.");

        $units = units_total($current) + (float)$sec['units'];
        $limit = unit_limit($student, $sec);
        if ($units > $limit) return fail("This would bring the load to {$units} units. The limit is {$limit}" . ((int)$student['is_graduating'] ? ' (with the graduating overload).' : '.'));

        $passed = passed_course_ids($studentId);
        if (in_array((int)$sec['course_id'], $passed, true)) return fail("{$sec['course_code']} was already passed.");
        $needed = [];
        foreach (q_all("SELECT p.prereq_course_id, c.code FROM course_prerequisites p JOIN courses c ON c.id = p.prereq_course_id WHERE p.course_id = ?", [$sec['course_id']]) as $p) {
            if (!in_array((int)$p['prereq_course_id'], $passed, true)) $needed[] = $p['code'];
        }
        if ($needed) return fail("{$sec['course_code']} requires passing " . implode(', ', $needed) . ' first.');

        $meet = section_meetings([$sectionId])[$sectionId] ?? [];
        foreach ($current as $r) {
            if (meetings_conflict($meet, $r['meetings'])) return fail("Schedule conflict with {$r['course_code']} {$r['section_code']} (" . meetings_text($r['meetings']) . ").");
        }

        // Re-use a previously dropped row if there is one
        $existing = q_one("SELECT id FROM enrollments WHERE student_id = ? AND section_id = ?", [$studentId, $sectionId]);
        if ($existing) q("UPDATE enrollments SET status = 'enrolled', grade = NULL, enrolled_at = ? WHERE id = ?", [now_sql(), $existing['id']]);
        else q("INSERT INTO enrollments (student_id, section_id) VALUES (?, ?)", [$studentId, $sectionId]);
        q("DELETE FROM waitlist WHERE student_id = ? AND section_id IN (SELECT id FROM sections WHERE course_id = ? AND term_id = ?)", [$studentId, $sec['course_id'], $sec['term_id']]);
        tx_commit();
        return null;
    } catch (Throwable $ex) {
        tx_rollback();
        throw $ex;
    }
}

function fail(string $msg): string
{
    tx_rollback();
    return $msg;
}

/** Drops a class and gives the seat to the first student on its waitlist. */
function drop_enrollment(int $enrollmentId): void
{
    $sectionId = (int)q_val("SELECT section_id FROM enrollments WHERE id = ?", [$enrollmentId]);
    q("UPDATE enrollments SET status = 'dropped', updated_at = ? WHERE id = ?", [now_sql(), $enrollmentId]);
    if ($sectionId) {
        try { promote_waitlist($sectionId); } catch (Throwable $ex) { log_error_line('Waitlist promotion skipped: ' . $ex->getMessage()); }
    }
}

/** Checks a proposed meeting against other classes in the same term that share the room or instructor. */
function meeting_clash(int $sectionId, int $day, string $start, string $end): ?string
{
    $sec = q_one("SELECT * FROM sections WHERE id = ?", [$sectionId]);
    $rows = q_all("SELECT s.id, s.code, s.room, s.instructor, c.code AS course_code, m.start_time, m.end_time
                   FROM section_meetings m JOIN sections s ON s.id = m.section_id JOIN courses c ON c.id = s.course_id
                   WHERE s.term_id = ? AND m.day = ? AND m.start_time < ? AND ? < m.end_time",
                  [$sec['term_id'], $day, $end, $start]);
    foreach ($rows as $r) {
        $label = "{$r['course_code']} {$r['code']} (" . fmt_range($r['start_time'], $r['end_time']) . ')';
        if ((int)$r['id'] === $sectionId) return 'This class already meets at that time.';
        if ($sec['room'] && strcasecmp((string)$r['room'], $sec['room']) === 0) return "{$sec['room']} is already booked by $label.";
        if ($sec['instructor'] && strcasecmp((string)$r['instructor'], $sec['instructor']) === 0) return "{$sec['instructor']} already teaches $label.";
    }
    return null;
}

/** Renders a Mon-Sat weekly grid. Each row needs course_code, section_code/code, room, meetings. */
function render_timetable(array $rows): string
{
    $startHour = 7; $endHour = 21; $pxPerHour = 56;
    foreach ($rows as $r) foreach ($r['meetings'] as $m) {
        $startHour = min($startHour, (int)substr($m['start_time'], 0, 2));
        $endHour = max($endHour, (int)ceil(((int)substr($m['end_time'], 0, 2) * 60 + (int)substr($m['end_time'], 3, 2)) / 60));
    }
    $height = ($endHour - $startHour) * $pxPerHour;
    $colors = ['', 'alt', 'alt2'];
    $courseColor = [];
    foreach ($rows as $r) $courseColor[$r['course_code']] ??= $colors[count($courseColor) % 3];

    $h = '<div class="timetable" role="table" aria-label="Weekly class schedule"><div class="tt-head"></div>';
    foreach ([1, 2, 3, 4, 5, 6] as $d) $h .= '<div class="tt-head">' . DAYS[$d] . '</div>';
    $h .= '<div class="tt-times" style="height:' . $height . 'px">';
    for ($hr = $startHour + 1; $hr < $endHour; $hr++) $h .= '<span style="top:' . (($hr - $startHour) * $pxPerHour) . 'px">' . date('ga', mktime($hr, 0)) . '</span>';
    $h .= '</div>';
    foreach ([1, 2, 3, 4, 5, 6] as $d) {
        $h .= '<div class="tt-col" style="height:' . $height . 'px;background-size:100% ' . $pxPerHour . 'px">';
        foreach ($rows as $r) foreach ($r['meetings'] as $m) {
            if ((int)$m['day'] !== $d) continue;
            $top = ((int)substr($m['start_time'], 0, 2) - $startHour + (int)substr($m['start_time'], 3, 2) / 60) * $pxPerHour;
            $len = (strtotime($m['end_time']) - strtotime($m['start_time'])) / 3600 * $pxPerHour;
            $h .= '<div class="tt-block ' . $courseColor[$r['course_code']] . '" style="top:' . round($top) . 'px;height:' . round($len - 2) . 'px" title="' . e($r['course_title'] ?? '') . '">'
                . '<b>' . e($r['course_code']) . '</b>' . e(fmt_range($m['start_time'], $m['end_time'])) . '<br>' . e($r['room'] ?? '') . '</div>';
        }
        $h .= '</div>';
    }
    return $h . '</div>';
}
