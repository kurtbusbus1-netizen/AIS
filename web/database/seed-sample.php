<?php
// Adds a moderate set of sample data on top of whatever is already in the database:
// programs, courses, students, last semester (with grades), and classes for the current term.
// Existing records are kept; anything that already exists (same code or email) is skipped.
// Run from the web folder:  php database\seed-sample.php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$_SERVER['SCRIPT_NAME'] = '/cli';
require __DIR__ . '/../shared/bootstrap.php';
require __DIR__ . '/../shared/academics.php';

$log = [];
$id = fn() => (int)db()->lastInsertId();

tx_begin();
try {
    // ---------- Programs ----------
    $prog = [];
    foreach ([
        ['BSIT', 'Bachelor of Science in Information Technology'],
        ['BSCS', 'Bachelor of Science in Computer Science'],
        ['BSIS', 'Bachelor of Science in Information Systems'],
        ['BSEMC', 'Bachelor of Science in Entertainment and Multimedia Computing'],
    ] as [$code, $name]) {
        $existing = q_val("SELECT id FROM programs WHERE code = ?", [$code]);
        if (!$existing) { q("INSERT INTO programs (code, name) VALUES (?, ?)", [$code, $name]); $existing = $id(); $log[] = "program $code"; }
        $prog[$code] = (int)$existing;
    }

    // ---------- Courses ----------
    $c = [];
    foreach ([
        ['GE101', 'Purposive Communication', 3, null], ['GE102', 'Mathematics in the Modern World', 3, null],
        ['GE103', 'Understanding the Self', 3, null], ['PE101', 'Physical Fitness and Wellness', 2, null],
        ['NSTP1', 'National Service Training Program 1', 3, null],
        ['IT101', 'Introduction to Computing', 3, 'BSIT'], ['IT102', 'Computer Programming 1', 3, 'BSIT'],
        ['IT201', 'Computer Programming 2', 3, 'BSIT'], ['IT202', 'Data Structures and Algorithms', 3, 'BSIT'],
        ['IT203', 'Database Management Systems', 3, 'BSIT'], ['IT204', 'Web Systems and Technologies', 3, 'BSIT'],
        ['IT205', 'Networking 1', 3, 'BSIT'],
        ['CS101', 'Discrete Structures', 3, 'BSCS'], ['CS102', 'Design and Analysis of Algorithms', 3, 'BSCS'],
        ['IS101', 'Fundamentals of Information Systems', 3, 'BSIS'],
        ['EMC101', 'Introduction to Multimedia', 3, 'BSEMC'],
    ] as [$code, $title, $units, $p]) {
        $existing = q_val("SELECT id FROM courses WHERE code = ?", [$code]);
        if (!$existing) {
            q("INSERT INTO courses (code, title, units, program_id) VALUES (?, ?, ?, ?)", [$code, $title, $units, $p ? $prog[$p] : null]);
            $existing = $id(); $log[] = "course $code";
        }
        $c[$code] = (int)$existing;
    }
    foreach ([['IT201', 'IT102'], ['IT202', 'IT201'], ['IT203', 'IT102'], ['IT204', 'IT102'], ['IT205', 'IT101'], ['CS102', 'CS101']] as [$course, $req]) {
        q("INSERT OR IGNORE INTO course_prerequisites (course_id, prereq_course_id) VALUES (?, ?)", [$c[$course], $c[$req]]);
    }

    // ---------- Terms ----------
    $current = current_term();
    if (!$current) {
        q("INSERT INTO terms (school_year, semester, start_date, end_date, is_current, enrollment_open) VALUES ('2026-2027', '1st', '2026-08-10', '2026-12-18', 1, 1)");
        $current = current_term();
    }
    [$y1] = explode('-', $current['school_year']);
    $prevSy = ($y1 - 1) . '-' . $y1;
    $prevId = q_val("SELECT id FROM terms WHERE school_year = ? AND semester = '2nd'", [$prevSy]);
    if (!$prevId) {
        q("INSERT INTO terms (school_year, semester, start_date, end_date, is_current, enrollment_open) VALUES (?, '2nd', ?, ?, 0, 0)", [$prevSy, "$y1-01-12", "$y1-05-29"]);
        $prevId = $id(); $log[] = "term 2nd Semester $prevSy";
    }
    $curId = (int)$current['id'];

    // ---------- Students (6 with logins, password Student123) ----------
    $hash = password_hash('Student123', PASSWORD_DEFAULT);
    $people = [
        // first, last, program, year, status, login?
        ['Maria', 'Santos', 'BSIT', 2, 'active', true], ['John', 'Dela Cruz', 'BSIT', 2, 'active', true],
        ['Aira', 'Reyes', 'BSIT', 2, 'active', false], ['Paolo', 'Garcia', 'BSCS', 2, 'active', true],
        ['Kim', 'Navarro', 'BSEMC', 1, 'active', true], ['Lea', 'Mendoza', 'BSIT', 1, 'active', true],
        ['Carlo', 'Bautista', 'BSIT', 1, 'active', false], ['Andrea', 'Villanueva', 'BSIS', 1, 'active', true],
        ['Miguel', 'Ramos', 'BSCS', 1, 'active', false], ['Sofia', 'Aquino', 'BSIT', 2, 'active', false],
        ['Rafael', 'Torres', 'BSIS', 2, 'active', false], ['Bianca', 'Flores', 'BSEMC', 2, 'active', false],
        ['Joshua', 'Castillo', 'BSIT', 1, 'active', false], ['Nicole', 'Ramirez', 'BSCS', 1, 'active', false],
        ['Gabriel', 'Mercado', 'BSIT', 2, 'active', false], ['Patricia', 'Domingo', 'BSIS', 1, 'active', false],
        ['Daniel', 'Soriano', 'BSEMC', 1, 'active', false], ['Isabel', 'Pascual', 'BSIT', 1, 'active', false],
        ['Mark', 'Velasco', 'BSIT', 4, 'graduated', false], ['Jasmine', 'Cortez', 'BSCS', 2, 'inactive', false],
    ];
    $stu = [];
    foreach ($people as [$fn, $ln, $p, $yl, $status, $login]) {
        $email = strtolower(str_replace(' ', '', "$fn.$ln")) . '@student.demo';
        $sid = q_val("SELECT id FROM students WHERE email = ?", [$email]);
        if (!$sid) {
            $uid = null;
            if ($login && !q_val("SELECT id FROM users WHERE email = ?", [$email])) {
                q("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, 'student')", ["$fn $ln", $email, $hash]);
                $uid = $id();
            }
            [$sid] = insert_student(['user_id' => $uid, 'first_name' => $fn, 'last_name' => $ln, 'email' => $email,
                                     'phone' => '09' . random_int(100000000, 999999999), 'program_id' => $prog[$p],
                                     'year_level' => $yl, 'status' => $status]);
            $log[] = "student $fn $ln";
        }
        $stu["$fn $ln"] = ['id' => (int)$sid, 'program' => $p, 'year' => $yl, 'status' => $status];
    }

    // ---------- Sections ----------
    // [course, term, section, instructor, room, capacity, [[day, start, end], ...]]
    $mkSection = function ($course, $termId, $code, $inst, $room, $cap, $meet) use ($c, $id, &$log) {
        $existing = q_val("SELECT id FROM sections WHERE course_id = ? AND term_id = ? AND code = ?", [$c[$course], $termId, $code]);
        if ($existing) return (int)$existing;
        q("INSERT INTO sections (course_id, term_id, code, instructor, room, capacity) VALUES (?, ?, ?, ?, ?, ?)", [$c[$course], $termId, $code, $inst, $room, $cap]);
        $sid = $id();
        foreach ($meet as [$d, $s, $e]) {
            if ($clash = meeting_clash($sid, $d, "$s:00", "$e:00")) { $log[] = "skipped a $course meeting: $clash"; continue; }
            q("INSERT INTO section_meetings (section_id, day, start_time, end_time) VALUES (?, ?, ?, ?)", [$sid, $d, "$s:00", "$e:00"]);
        }
        $log[] = "class $course $code";
        return $sid;
    };

    // Last semester (finished, graded)
    $prev = [
        'IT101' => $mkSection('IT101', $prevId, 'BSIT-1A', 'Prof. Ramos', 'Lab 1', 40, [[1, '08:00', '09:30'], [3, '08:00', '09:30']]),
        'IT102' => $mkSection('IT102', $prevId, 'BSIT-1A', 'Prof. Cruz', 'Lab 2', 40, [[2, '10:00', '11:30'], [4, '10:00', '11:30']]),
        'GE101' => $mkSection('GE101', $prevId, 'GEN-1A', 'Prof. Lim', 'Room 201', 45, [[5, '13:00', '16:00']]),
        'CS101' => $mkSection('CS101', $prevId, 'BSCS-1A', 'Prof. Bautista', 'Room 203', 40, [[2, '13:00', '14:30'], [4, '13:00', '14:30']]),
        'IS101' => $mkSection('IS101', $prevId, 'BSIS-1A', 'Prof. Villanueva', 'Room 204', 40, [[1, '13:00', '14:30'], [3, '13:00', '14:30']]),
        'EMC101' => $mkSection('EMC101', $prevId, 'BSEMC-1A', 'Prof. Reyes', 'Lab 4', 35, [[2, '08:00', '09:30'], [4, '08:00', '09:30']]),
    ];

    // Current term (your existing IT101 BSIT-1A class is kept)
    $cur = [
        'IT102' => $mkSection('IT102', $curId, 'BSIT-1A', 'Prof. Cruz', 'Lab 2', 40, [[2, '10:00', '11:30'], [4, '10:00', '11:30']]),
        'GE102' => $mkSection('GE102', $curId, 'GEN-1A', 'Prof. Lim', 'Room 201', 45, [[5, '08:00', '11:00']]),
        'GE103' => $mkSection('GE103', $curId, 'GEN-1A', 'Prof. Aquino', 'Room 202', 45, [[3, '13:00', '14:30'], [5, '13:00', '14:30']]),
        'PE101' => $mkSection('PE101', $curId, 'GEN-1A', 'Coach Navarro', 'Gymnasium', 50, [[6, '08:00', '10:00']]),
        'NSTP1' => $mkSection('NSTP1', $curId, 'GEN-1A', 'Prof. Soriano', 'AVR', 60, [[6, '13:00', '16:00']]),
        'IT201' => $mkSection('IT201', $curId, 'BSIT-2A', 'Prof. Cruz', 'Lab 2', 40, [[1, '10:00', '11:30'], [3, '10:00', '11:30']]),
        'IT203' => $mkSection('IT203', $curId, 'BSIT-2A', 'Prof. Santos', 'Lab 3', 35, [[2, '13:00', '14:30'], [4, '13:00', '14:30']]),
        'IT204A' => $mkSection('IT204', $curId, 'BSIT-2A', 'Prof. Reyes', 'Lab 1', 35, [[1, '13:00', '14:30'], [3, '15:00', '16:30']]),
        'IT204B' => $mkSection('IT204', $curId, 'BSIT-2B', 'Prof. Reyes', 'Lab 1', 35, [[2, '08:00', '09:30'], [4, '08:00', '09:30']]),
        'IT205' => $mkSection('IT205', $curId, 'BSIT-2A', 'Prof. Garcia', 'Lab 4', 30, [[2, '15:00', '16:30'], [4, '15:00', '16:30']]),
        'CS102' => $mkSection('CS102', $curId, 'BSCS-2A', 'Prof. Bautista', 'Room 203', 40, [[1, '08:00', '09:30'], [3, '08:00', '09:30']]),
        'IS101' => $mkSection('IS101', $curId, 'BSIS-1A', 'Prof. Villanueva', 'Room 204', 40, [[2, '10:00', '11:30'], [4, '10:00', '11:30']]),
        'EMC101' => $mkSection('EMC101', $curId, 'BSEMC-1A', 'Prof. Dizon', 'Lab 4', 35, [[1, '15:00', '16:30'], [3, '15:00', '16:30']]),
        // Your existing IT101 class (returned as-is if it already exists)
        'IT101' => $mkSection('IT101', $curId, 'BSIT-1A', 'Prof. Marlon', 'Lab 1', 40, [[1, '08:00', '09:30']]),
    ];

    // ---------- Last semester grades (2nd-year students) ----------
    $grades = [
        'Maria Santos'    => ['IT101' => '1.50', 'IT102' => '1.25', 'GE101' => '1.75'],
        'John Dela Cruz'  => ['IT101' => '2.25', 'IT102' => '2.00', 'GE101' => '2.50'],
        'Aira Reyes'      => ['IT101' => '1.75', 'IT102' => '3.00', 'GE101' => '2.00'],
        'Sofia Aquino'    => ['IT101' => '1.25', 'IT102' => '1.50', 'GE101' => '1.25'],
        'Gabriel Mercado' => ['IT101' => '2.75', 'IT102' => '5.00', 'GE101' => '2.25'],
        'Paolo Garcia'    => ['CS101' => '1.75', 'GE101' => '2.00'],
        'Jasmine Cortez'  => ['CS101' => 'INC', 'GE101' => '2.75'],
        'Rafael Torres'   => ['IS101' => '2.00', 'GE101' => '1.75'],
        'Bianca Flores'   => ['EMC101' => '1.50', 'GE101' => '1.50'],
    ];
    foreach ($grades as $name => $list) {
        foreach ($list as $course => $g) {
            q("INSERT OR IGNORE INTO enrollments (student_id, section_id, grade) VALUES (?, ?, ?)", [$stu[$name]['id'], $prev[$course], $g]);
        }
    }

    // ---------- Current term enrollments (through the normal rules) ----------
    $plan = [
        'BSIT-1' => ['IT101', 'IT102', 'GE102', 'GE103', 'PE101', 'NSTP1'],
        'BSCS-1' => ['GE102', 'GE103', 'PE101', 'NSTP1'],
        'BSIS-1' => ['IS101', 'GE102', 'GE103', 'PE101'],
        'BSEMC-1' => ['EMC101', 'GE102', 'GE103', 'PE101'],
        'BSIT-2' => ['IT201', 'IT203', 'IT204A', 'IT205', 'GE102'],
        'BSCS-2' => ['CS102', 'GE102', 'GE103'],
        'BSIS-2' => ['GE102', 'GE103', 'PE101'],
        'BSEMC-2' => ['GE102', 'GE103'],
    ];
    $enrolled = 0; $refused = [];
    tx_commit();   // enroll_student() runs its own transaction for each enrollment
    foreach ($stu as $name => $s) {
        if ($s['status'] !== 'active') continue;
        foreach ($plan[$s['program'] . '-' . min(2, $s['year'])] ?? [] as $key) {
            if (q_val("SELECT 1 FROM enrollments WHERE student_id = ? AND section_id = ?", [$s['id'], $cur[$key]])) continue;
            $err = enroll_student($s['id'], $cur[$key], true);
            $err ? $refused[] = "$name: $err" : $enrolled++;
        }
    }
} catch (Throwable $ex) {
    tx_rollback();
    fwrite(STDERR, 'Stopped, nothing partial was saved from this step: ' . $ex->getMessage() . "\n");
    exit(1);
}

echo "Added:\n  " . implode("\n  ", $log ?: ['(nothing new)']) . "\n";
echo "Current-term enrollments added: $enrolled\n";
if ($refused) echo "Refused by the enrollment rules (expected for a realistic mix):\n  " . implode("\n  ", $refused) . "\n";
echo "Sample students with logins use the password Student123 (for example maria.santos@student.demo).\n";
