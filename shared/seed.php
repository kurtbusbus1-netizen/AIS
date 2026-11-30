<?php
// Optional demo data, loaded only when the admin ticks the box during setup.

function seed_demo(): void
{
    $id = fn() => (int)db()->lastInsertId();

    // Programs
    $prog = [];
    foreach ([['BSIT', 'Bachelor of Science in Information Technology'], ['BSCS', 'Bachelor of Science in Computer Science'], ['BSEMC', 'Bachelor of Science in Entertainment and Multimedia Computing']] as [$code, $name]) {
        q("INSERT INTO programs (code, name) VALUES (?, ?)", [$code, $name]);
        $prog[$code] = $id();
    }

    // Terms: last semester (finished) and the current one (enrollment open)
    $y = (int)date('Y');
    $m = (int)date('n');
    $sy = $m >= 8 ? "$y-" . ($y + 1) : ($y - 1) . "-$y";
    [$a, $b] = explode('-', $sy);
    $prevSy = ($a - 1) . "-$a";
    q("INSERT INTO terms (school_year, semester, start_date, end_date, is_current, enrollment_open) VALUES (?, '2nd', ?, ?, 0, 0)", [$prevSy, "$a-01-12", "$a-05-30"]);
    $prevTerm = $id();
    q("INSERT INTO terms (school_year, semester, start_date, end_date, is_current, enrollment_open) VALUES (?, '1st', ?, ?, 1, 1)", [$sy, "$a-08-11", "$a-12-19"]);
    $curTerm = $id();

    // Courses
    $c = [];
    $courses = [
        ['GE101', 'Purposive Communication', 3, null], ['GE102', 'Mathematics in the Modern World', 3, null],
        ['IT101', 'Introduction to Computing', 3, 'BSIT'], ['IT102', 'Computer Programming 1', 3, 'BSIT'],
        ['IT201', 'Computer Programming 2', 3, 'BSIT'], ['IT202', 'Data Structures and Algorithms', 3, 'BSIT'],
        ['IT203', 'Database Management Systems', 3, 'BSIT'], ['IT204', 'Web Systems and Technologies', 3, 'BSIT'],
        ['IT205', 'Networking 1', 3, 'BSIT'], ['PE101', 'Physical Fitness', 2, null],
    ];
    foreach ($courses as [$code, $title, $units, $p]) {
        q("INSERT INTO courses (code, title, units, program_id) VALUES (?, ?, ?, ?)", [$code, $title, $units, $p ? $prog[$p] : null]);
        $c[$code] = $id();
    }
    foreach ([['IT201', 'IT102'], ['IT202', 'IT201'], ['IT203', 'IT102'], ['IT204', 'IT102']] as [$course, $req]) {
        q("INSERT INTO course_prerequisites VALUES (?, ?)", [$c[$course], $c[$req]]);
    }

    // Sections with schedules: [course, term, code, instructor, room, capacity, [[day, start, end], ...]]
    $sec = [];
    $sections = [
        ['IT101', $prevTerm, 'BSIT-1A', 'Prof. Ramos', 'Lab 1', 40, [[1, '08:00', '09:30'], [3, '08:00', '09:30']]],
        ['IT102', $prevTerm, 'BSIT-1A', 'Prof. Cruz', 'Lab 2', 40, [[2, '10:00', '11:30'], [4, '10:00', '11:30']]],
        ['GE101', $prevTerm, 'BSIT-1A', 'Prof. Lim', 'Room 201', 45, [[5, '13:00', '16:00']]],
        ['IT201', $curTerm, 'BSIT-2A', 'Prof. Cruz', 'Lab 2', 40, [[1, '08:00', '09:30'], [3, '08:00', '09:30']]],
        ['IT203', $curTerm, 'BSIT-2A', 'Prof. Santos', 'Lab 3', 35, [[2, '13:00', '14:30'], [4, '13:00', '14:30']]],
        ['IT204', $curTerm, 'BSIT-2A', 'Prof. Reyes', 'Lab 1', 35, [[1, '10:00', '11:30'], [3, '10:00', '11:30']]],
        ['IT204', $curTerm, 'BSIT-2B', 'Prof. Reyes', 'Lab 1', 35, [[2, '08:00', '09:30'], [4, '08:00', '09:30']]],
        ['GE102', $curTerm, 'BSIT-2A', 'Prof. Lim', 'Room 204', 45, [[5, '08:00', '11:00']]],
        ['IT205', $curTerm, 'BSIT-2A', 'Prof. Garcia', 'Lab 4', 30, [[2, '15:00', '16:30'], [4, '15:00', '16:30']]],
        ['PE101', $curTerm, 'BSIT-2A', 'Coach Navarro', 'Gymnasium', 50, [[6, '08:00', '10:00']]],
        ['IT101', $curTerm, 'BSIT-1A', 'Prof. Ramos', 'Lab 1', 40, [[1, '13:00', '14:30'], [3, '13:00', '14:30']]],
        ['IT102', $curTerm, 'BSIT-1A', 'Prof. Cruz', 'Lab 2', 40, [[2, '10:00', '11:30'], [4, '10:00', '11:30']]],
    ];
    foreach ($sections as $i => [$course, $term, $code, $inst, $room, $cap, $meet]) {
        q("INSERT INTO sections (course_id, term_id, code, instructor, room, capacity) VALUES (?, ?, ?, ?, ?, ?)", [$c[$course], $term, $code, $inst, $room, $cap]);
        $sec[$i] = $id();
        foreach ($meet as [$d, $s, $e]) q("INSERT INTO section_meetings (section_id, day, start_time, end_time) VALUES (?, ?, ?, ?)", [$sec[$i], $d, "$s:00", "$e:00"]);
    }

    // Students with accounts (password: Student123)
    $hash = password_hash('Student123', PASSWORD_DEFAULT);
    $students = [
        ['2024-00101', 'Maria', 'Santos', 'maria.santos@student.demo', 'BSIT', 2],
        ['2024-00102', 'John', 'Dela Cruz', 'john.delacruz@student.demo', 'BSIT', 2],
        ['2024-00103', 'Aira', 'Reyes', 'aira.reyes@student.demo', 'BSIT', 2],
        ['2025-00201', 'Paolo', 'Garcia', 'paolo.garcia@student.demo', 'BSCS', 1],
        ['2025-00202', 'Kim', 'Navarro', 'kim.navarro@student.demo', 'BSEMC', 1],
    ];
    $stu = [];
    foreach ($students as [$no, $fn, $ln, $email, $p, $yl]) {
        q("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, 'student')", ["$fn $ln", $email, $hash]);
        $uid = $id();
        q("INSERT INTO students (user_id, student_no, first_name, last_name, email, program_id, year_level, phone) VALUES (?, ?, ?, ?, ?, ?, ?, ?)", [$uid, $no, $fn, $ln, $email, $prog[$p], $yl, '0917' . random_int(1000000, 9999999)]);
        $stu[] = $id();
    }

    // Past grades for the 2nd-year students, current enrollments for some
    $pastGrades = [['1.50', '1.75', '1.25'], ['2.25', '2.00', '1.75'], ['1.75', '3.00', '2.00']];
    foreach ([0, 1, 2] as $s) {
        foreach ([0, 1, 2] as $k) q("INSERT INTO enrollments (student_id, section_id, grade) VALUES (?, ?, ?)", [$stu[$s], $sec[$k], $pastGrades[$s][$k]]);
    }
    foreach ([[0, [3, 4, 5, 7]], [1, [3, 6]], [3, [10, 11]]] as [$s, $list]) {
        foreach ($list as $k) q("INSERT INTO enrollments (student_id, section_id) VALUES (?, ?)", [$stu[$s], $sec[$k]]);
    }
}
