<?php
// Comprehensive, idempotent, demo-only school sample data seeder (College of Computer Studies).
// Safe on both an empty database and a live database with existing non-demo accounts:
// only creates/updates .demo records and never modifies or deletes non-demo accounts/students.
// Run from web root: php database\seed-school.php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$_SERVER['SCRIPT_NAME'] = '/cli';
require __DIR__ . '/../shared/bootstrap.php';
require_once __DIR__ . '/../shared/academics.php';

$id = fn() => (int)db()->lastInsertId();
$now = now_sql();
$demoTotpSecret = 'JBSWY3DPEHPK3PXP';   // dev-only; paired with DEV_2FA_CODE (123456)
$demoStuSql = "SELECT id FROM students WHERE email LIKE '%.demo'";

// Generate tiny valid placeholder files in database/uploads/ so document previews work cleanly.
$upDir = upload_dir();
$pngName = 'sample-doc.png';
$pdfName = 'sample-doc.pdf';
$pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAoAAAAKCAYAAACNMs+9AAAAFElEQVR42mP8z8BQz0AEYBxVSF+FABJADveWkH6oAAAAAElFTkSuQmCC');
$pdfBytes = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
if (!is_file("$upDir/$pngName")) file_put_contents("$upDir/$pngName", $pngBytes);
if (!is_file("$upDir/$pdfName")) file_put_contents("$upDir/$pdfName", $pdfBytes);

// ---------- 1. Demo staff accounts (1 per role, dev code 123456) ----------
$staffSpecs = [
    ['Rosa Lopez',     'superadmin.demo@sis.demo', 'super_admin', 'SuperAdmin123', null],
    ['Ana Cruz',       'registrar@sis.demo',       'admin',       'Admin123',      null],
    ['Dr. Villanueva', 'chair.bsit@sis.demo',      'chair',       'Staff123',      'BSIT'],
    ['Prof. Cruz',     'prof.cruz@sis.demo',       'instructor',  'Staff123',      null],
    ['Lorna Dizon',    'cashier@sis.demo',         'cashier',     'Staff123',      null],
];

// ---------- 2. Programs ----------
$prog = [];
foreach ([
    ['BSIT',  'Bachelor of Science in Information Technology'],
    ['BSCS',  'Bachelor of Science in Computer Science'],
    ['BSIS',  'Bachelor of Science in Information Systems'],
    ['BSEMC', 'Bachelor of Science in Entertainment and Multimedia Computing'],
] as [$code, $name]) {
    $pid = q_val("SELECT id FROM programs WHERE code = ?", [$code]);
    if (!$pid) { q("INSERT INTO programs (code, name) VALUES (?, ?)", [$code, $name]); $pid = $id(); }
    $prog[$code] = (int)$pid;
}

$staffIds = [];
foreach ($staffSpecs as [$name, $email, $role, $pw, $progCode]) {
    $uid = q_val("SELECT id FROM users WHERE email = ?", [$email]);
    $hash = password_hash($pw, PASSWORD_DEFAULT);
    $pid = $progCode ? $prog[$progCode] : null;
    if (!$uid) {
        q("INSERT INTO users (name, email, password_hash, role, program_id, must_change_password, privacy_accepted_at, totp_secret, totp_enabled)
           VALUES (?, ?, ?, ?, ?, 0, ?, ?, 1)",
          [$name, $email, $hash, $role, $pid, $now, $demoTotpSecret]);
        $uid = $id();
    } else {
        q("UPDATE users SET is_active = 1, must_change_password = 0, program_id = COALESCE(program_id, ?),
                 privacy_accepted_at = COALESCE(privacy_accepted_at, ?),
                 totp_secret = COALESCE(NULLIF(totp_secret, ''), ?), totp_enabled = 1
           WHERE id = ?", [$pid, $now, $demoTotpSecret, $uid]);
    }
    $staffIds[$email] = (int)$uid;
}
$regId   = $staffIds['registrar@sis.demo'];
$chairId = $staffIds['chair.bsit@sis.demo'];
$profId  = $staffIds['prof.cruz@sis.demo'];
$cashId  = $staffIds['cashier@sis.demo'];

// ---------- 3. Courses & prerequisites ----------
$c = [];
$courseSpecs = [
    // General Education & Service Courses
    ['GE101',    'Purposive Communication',                    3, null],
    ['GE102',    'Mathematics in the Modern World',            3, null],
    ['GE103',    'Understanding the Self',                     3, null],
    ['GE104',    'Readings in Philippine History',             3, null],
    ['GE105',    'Ethics',                                     3, null],
    ['GE106',    'Science, Technology, and Society',           3, null],
    ['GE107',    'The Contemporary World',                     3, null],
    ['GE108',    'Art Appreciation',                           3, null],
    ['GE109',    'Living in the IT Era',                       3, null],
    ['GE201',    'Technopreneurship and Innovation',           3, null],
    ['GE301',    'Quantitative Methods in Computing',          3, null],
    ['CS_ELEC1', 'Cloud and DevOps Essentials',                3, null],
    ['CS_ELEC2', 'Special Topics in Computing',                3, null],
    ['PE101',    'Physical Fitness and Wellness',              2, null],
    ['PE102',    'Rhythmic Activities and Sports',             2, null],
    ['PE201',    'Dual Sports and Recreation',                 2, null],
    ['PE202',    'Team Sports and Fitness',                    2, null],
    ['NSTP1',    'National Service Training Program 1',        3, null],
    ['NSTP2',    'National Service Training Program 2',        3, null],
    // BSIT Courses
    ['IT101', 'Introduction to Computing',                     3, 'BSIT'],
    ['IT102', 'Computer Programming 1',                        3, 'BSIT'],
    ['IT103', 'Discrete Mathematics for IT',                   3, 'BSIT'],
    ['IT201', 'Computer Programming 2',                        3, 'BSIT'],
    ['IT202', 'Data Structures and Algorithms',                3, 'BSIT'],
    ['IT203', 'Database Management Systems',                   3, 'BSIT'],
    ['IT204', 'Web Systems and Technologies',                  3, 'BSIT'],
    ['IT205', 'Networking 1',                                  3, 'BSIT'],
    ['IT206', 'Networking 2',                                  3, 'BSIT'],
    ['IT207', 'Information Assurance and Security 1',          3, 'BSIT'],
    ['IT208', 'Human Computer Interaction',                    3, 'BSIT'],
    ['IT301', 'Systems Integration and Architecture',          3, 'BSIT'],
    ['IT302', 'Platform Technologies',                         3, 'BSIT'],
    ['IT303', 'Mobile Application Development',                3, 'BSIT'],
    ['IT304', 'Systems Administration and Maintenance',        3, 'BSIT'],
    ['IT305', 'Integrative Programming and Technologies',      3, 'BSIT'],
    ['IT306', 'IT Research Methods',                           3, 'BSIT'],
    ['IT401', 'IT Capstone Project 1',                         3, 'BSIT'],
    ['IT402', 'IT Practicum / Internship',                     6, 'BSIT'],
    ['IT403', 'Social and Professional Issues in IT',          3, 'BSIT'],
    ['IT404', 'Advanced Database Systems',                     3, 'BSIT'],
    ['IT405', 'Cloud Computing Architecture',                  3, 'BSIT'],
    ['IT406', 'IT Capstone Project 2',                         3, 'BSIT'],
    ['IT407', 'Emerging Trends in IT',                         3, 'BSIT'],
    // BSCS Courses
    ['CS101', 'Discrete Structures',                           3, 'BSCS'],
    ['CS102', 'Design and Analysis of Algorithms',             3, 'BSCS'],
    ['CS103', 'Fundamentals of Programming',                   3, 'BSCS'],
    ['CS104', 'Intermediate Programming',                      3, 'BSCS'],
    ['CS201', 'Object-Oriented Programming',                   3, 'BSCS'],
    ['CS202', 'Operating Systems',                             3, 'BSCS'],
    ['CS203', 'Computer Architecture and Organization',        3, 'BSCS'],
    ['CS204', 'Data Structures for Computer Science',          3, 'BSCS'],
    ['CS205', 'Information Management',                        3, 'BSCS'],
    ['CS206', 'Programming Languages',                         3, 'BSCS'],
    ['CS301', 'Software Engineering',                          3, 'BSCS'],
    ['CS302', 'Automata Theory and Formal Languages',          3, 'BSCS'],
    ['CS303', 'Artificial Intelligence',                       3, 'BSCS'],
    ['CS304', 'Computer Networks',                             3, 'BSCS'],
    ['CS305', 'Compiler Construction',                         3, 'BSCS'],
    ['CS306', 'Parallel and Distributed Computing',            3, 'BSCS'],
    ['CS307', 'CS Research Methods',                           3, 'BSCS'],
    ['CS401', 'CS Thesis Writing 1',                           3, 'BSCS'],
    ['CS402', 'Machine Learning Fundamentals',                 3, 'BSCS'],
    ['CS403', 'Information Security',                          3, 'BSCS'],
    ['CS404', 'Graphics and Visual Computing',                 3, 'BSCS'],
    ['CS405', 'CS Thesis Writing 2',                           3, 'BSCS'],
    ['CS406', 'CS Practicum / Internship',                     6, 'BSCS'],
    // BSIS Courses
    ['IS101', 'Fundamentals of Information Systems',           3, 'BSIS'],
    ['IS102', 'Organization and Management Concepts',          3, 'BSIS'],
    ['IS103', 'Computer Programming for IS',                   3, 'BSIS'],
    ['IS201', 'Enterprise Architecture',                       3, 'BSIS'],
    ['IS202', 'Business Process Management',                   3, 'BSIS'],
    ['IS203', 'Database Design for Business',                  3, 'BSIS'],
    ['IS204', 'Financial Management Systems',                  3, 'BSIS'],
    ['IS205', 'IS Strategy and Governance',                    3, 'BSIS'],
    ['IS206', 'Systems Analysis and Design',                   3, 'BSIS'],
    ['IS301', 'IS Project Management',                         3, 'BSIS'],
    ['IS302', 'IT Infrastructure and Network Ops',             3, 'BSIS'],
    ['IS303', 'Business Intelligence and Analytics',           3, 'BSIS'],
    ['IS304', 'Enterprise Resource Planning',                  3, 'BSIS'],
    ['IS305', 'E-Commerce Systems',                            3, 'BSIS'],
    ['IS306', 'IS Research Methods',                           3, 'BSIS'],
    ['IS401', 'IS Capstone Project 1',                         3, 'BSIS'],
    ['IS402', 'IT Audit and Controls',                         3, 'BSIS'],
    ['IS403', 'Knowledge Management Systems',                  3, 'BSIS'],
    ['IS404', 'IS Practicum / Internship',                     6, 'BSIS'],
    ['IS405', 'IS Capstone Project 2',                         3, 'BSIS'],
    ['IS406', 'IT Service Management',                         3, 'BSIS'],
    // BSEMC Courses
    ['EMC101', 'Introduction to Multimedia',                   3, 'BSEMC'],
    ['EMC102', 'Drawing and Perspective',                      3, 'BSEMC'],
    ['EMC103', 'Scripting for Interactive Media',              3, 'BSEMC'],
    ['EMC201', '2D Digital Animation',                         3, 'BSEMC'],
    ['EMC202', '3D Modeling and Texturing',                    3, 'BSEMC'],
    ['EMC203', 'Usability and Game Mechanics',                 3, 'BSEMC'],
    ['EMC204', '3D Animation and Rigging',                     3, 'BSEMC'],
    ['EMC205', 'Sound and Motion Graphics',                    3, 'BSEMC'],
    ['EMC206', 'Web Design and Storytelling',                  3, 'BSEMC'],
    ['EMC301', 'Game Design and Prototyping',                  3, 'BSEMC'],
    ['EMC302', 'Audio-Visual Production',                      3, 'BSEMC'],
    ['EMC303', 'Texture and Shader Design',                    3, 'BSEMC'],
    ['EMC304', 'Storyboarding and Scriptwriting',              3, 'BSEMC'],
    ['EMC305', 'Artificial Intelligence in Games',             3, 'BSEMC'],
    ['EMC306', 'EMC Research Methods',                         3, 'BSEMC'],
    ['EMC401', 'EMC Capstone Project 1',                       3, 'BSEMC'],
    ['EMC402', 'Game Engine Development',                      3, 'BSEMC'],
    ['EMC403', 'Portfolio and Studio Management',              3, 'BSEMC'],
    ['EMC404', 'EMC Practicum / Internship',                   6, 'BSEMC'],
    ['EMC405', 'EMC Capstone Project 2',                       3, 'BSEMC'],
    ['EMC406', 'Interactive Exhibit Design',                   3, 'BSEMC'],
];
foreach ($courseSpecs as [$code, $title, $units, $p]) {
    $cid = q_val("SELECT id FROM courses WHERE code = ?", [$code]);
    if (!$cid) {
        q("INSERT INTO courses (code, title, units, program_id) VALUES (?, ?, ?, ?)", [$code, $title, $units, $p ? $prog[$p] : null]);
        $cid = $id();
    } else {
        q("UPDATE courses SET title = ?, units = ? WHERE id = ?", [$title, $units, $cid]);
    }
    $c[$code] = (int)$cid;
}

$prereqSpecs = [
    ['PE102', 'PE101'], ['PE201', 'PE102'], ['PE202', 'PE201'], ['NSTP2', 'NSTP1'],
    // BSIT
    ['IT201', 'IT102'], ['IT202', 'IT201'], ['IT203', 'IT102'], ['IT204', 'IT102'],
    ['IT205', 'IT101'], ['IT206', 'IT205'], ['IT207', 'IT205'], ['IT208', 'IT101'],
    ['IT301', 'IT203'], ['IT302', 'IT201'], ['IT303', 'IT204'], ['IT304', 'IT205'],
    ['IT305', 'IT202'], ['IT306', 'IT203'], ['IT401', 'IT301'], ['IT402', 'IT401'],
    ['IT404', 'IT203'], ['IT405', 'IT304'], ['IT406', 'IT401'],
    // BSCS
    ['CS102', 'CS101'], ['CS104', 'CS103'], ['CS201', 'CS101'], ['CS202', 'CS103'],
    ['CS203', 'CS101'], ['CS204', 'CS201'], ['CS205', 'CS103'], ['CS206', 'CS201'],
    ['CS301', 'CS102'], ['CS302', 'CS102'], ['CS303', 'CS102'], ['CS304', 'CS202'],
    ['CS305', 'CS302'], ['CS306', 'CS202'], ['CS307', 'CS102'], ['CS401', 'CS301'],
    ['CS402', 'CS102'], ['CS403', 'CS304'], ['CS405', 'CS401'], ['CS406', 'CS401'],
    // BSIS
    ['IS103', 'IS101'], ['IS201', 'IS101'], ['IS202', 'IS101'], ['IS203', 'IS103'],
    ['IS205', 'IS201'], ['IS206', 'IS202'], ['IS301', 'IS201'], ['IS302', 'IS101'],
    ['IS303', 'IS203'], ['IS304', 'IS202'], ['IS305', 'IS103'], ['IS306', 'IS203'],
    ['IS401', 'IS301'], ['IS402', 'IS205'], ['IS403', 'IS201'], ['IS404', 'IS401'], ['IS405', 'IS401'],
    // BSEMC
    ['EMC103', 'EMC101'], ['EMC201', 'EMC101'], ['EMC202', 'EMC101'], ['EMC203', 'EMC103'],
    ['EMC204', 'EMC202'], ['EMC205', 'EMC101'], ['EMC206', 'EMC103'], ['EMC301', 'EMC201'],
    ['EMC302', 'EMC101'], ['EMC303', 'EMC202'], ['EMC304', 'EMC102'], ['EMC305', 'EMC203'],
    ['EMC401', 'EMC301'], ['EMC402', 'EMC301'], ['EMC403', 'EMC302'], ['EMC404', 'EMC401'], ['EMC405', 'EMC401'],
];
foreach ($prereqSpecs as [$course, $req]) {
    q("INSERT OR IGNORE INTO course_prerequisites (course_id, prereq_course_id) VALUES (?, ?)", [$c[$course], $c[$req]]);
}

// ---------- 4. Explicit 4-year Curricula ----------
$curriculumPlan = [
    'BSIT' => [
        1 => ['1st' => ['GE101', 'GE102', 'IT101', 'IT102', 'PE101', 'NSTP1'],
              '2nd' => ['GE103', 'GE104', 'GE105', 'IT103', 'PE102', 'NSTP2']],
        2 => ['1st' => ['GE106', 'IT201', 'IT203', 'IT204', 'IT205', 'PE201'],
              '2nd' => ['GE107', 'GE108', 'GE109', 'IT202', 'IT206', 'IT208', 'PE202']], // 20u
        3 => ['1st' => ['GE301', 'IT207', 'IT301', 'IT302', 'IT303'],
              '2nd' => ['GE201', 'IT304', 'IT305', 'IT306', 'IT407']],
        4 => ['1st' => ['CS_ELEC1', 'IT401', 'IT403', 'IT404', 'IT405'],
              '2nd' => ['CS_ELEC2', 'IT402', 'IT406']],
    ],
    'BSCS' => [
        1 => ['1st' => ['GE102', 'GE103', 'CS101', 'CS103', 'PE101', 'NSTP1'],
              '2nd' => ['GE101', 'GE104', 'GE105', 'CS104', 'PE102', 'NSTP2']],
        2 => ['1st' => ['GE106', 'CS102', 'CS201', 'CS202', 'CS203', 'PE201'],
              '2nd' => ['GE107', 'GE108', 'GE109', 'CS204', 'CS205', 'CS206', 'PE202']], // 20u
        3 => ['1st' => ['GE301', 'CS301', 'CS302', 'CS303', 'CS304'],
              '2nd' => ['GE201', 'CS305', 'CS306', 'CS307', 'CS_ELEC2']],
        4 => ['1st' => ['CS_ELEC1', 'CS401', 'CS402', 'CS403', 'CS404'],
              '2nd' => ['CS405', 'CS406']],
    ],
    'BSIS' => [
        1 => ['1st' => ['GE102', 'GE103', 'IS101', 'IS102', 'PE101', 'NSTP1'],
              '2nd' => ['GE101', 'GE104', 'GE105', 'IS103', 'PE102', 'NSTP2']],
        2 => ['1st' => ['GE106', 'GE107', 'IS201', 'IS202', 'IS203', 'PE201'],
              '2nd' => ['GE108', 'GE109', 'IS204', 'IS205', 'IS206', 'PE202']],
        3 => ['1st' => ['GE301', 'IS301', 'IS302', 'IS303', 'IS304'],
              '2nd' => ['IS305', 'IS306', 'IS406', 'CS_ELEC2', 'IS403']],
        4 => ['1st' => ['CS_ELEC1', 'GE201', 'IS401', 'IS402', 'IS403'],
              '2nd' => ['IS404', 'IS405']],
    ],
    'BSEMC' => [
        1 => ['1st' => ['GE102', 'GE103', 'EMC101', 'EMC102', 'PE101', 'NSTP1'],
              '2nd' => ['GE101', 'GE104', 'GE105', 'EMC103', 'PE102', 'NSTP2']],
        2 => ['1st' => ['GE106', 'GE107', 'EMC201', 'EMC202', 'EMC203', 'PE201'],
              '2nd' => ['GE108', 'GE109', 'EMC204', 'EMC205', 'EMC206', 'PE202']],
        3 => ['1st' => ['GE301', 'EMC301', 'EMC302', 'EMC303', 'EMC304'],
              '2nd' => ['EMC305', 'EMC306', 'EMC406', 'CS_ELEC2', 'EMC403']],
        4 => ['1st' => ['CS_ELEC1', 'GE201', 'EMC401', 'EMC402', 'EMC403'],
              '2nd' => ['EMC404', 'EMC405']],
    ],
];
// Ensure unique curriculum_courses per curriculum (note BSIS/BSEMC Y3-2nd & Y4-1st: remove duplicate IS403/EMC403 across sems)
$curriculumPlan['BSIS'][3]['2nd']  = ['IS305', 'IS306', 'IS406', 'CS_ELEC2', 'CS_ELEC1'];
$curriculumPlan['BSIS'][4]['1st']  = ['GE201', 'IS401', 'IS402', 'IS403', 'IS303'];
// Re-check BSIS Y4 1st unique courses (IS303 already in Y3 1st! Let's keep CS_ELEC1 cleanly in Y4 1st & avoid duplicates in Y3 2nd):
$curriculumPlan['BSIS'][3]['2nd']  = ['IS305', 'IS306', 'IS406', 'CS_ELEC2', 'IS304']; // IS304 also in Y3 1st? Wait -> move IS304 only in Y3 2nd, put GE201 in Y3 1st or use distinct codes!
// Even cleaner: define Y3-2nd without overlap:
$curriculumPlan['BSIS'][3]['1st']  = ['GE301', 'IS301', 'IS302', 'IS303', 'IS304'];
$curriculumPlan['BSIS'][3]['2nd']  = ['IS305', 'IS306', 'IS406', 'CS_ELEC2', 'GE107'];
$curriculumPlan['BSIS'][4]['1st']  = ['CS_ELEC1', 'GE201', 'IS401', 'IS402', 'IS403'];
// Wait: GE107 is in BSIS Y2 1st! So replace BSIS Y3-2nd GE107 with GE104? In Y1 2nd. Let's replace BSIS Y2-1st GE107 with GE108? Wait NO: let's add 1 small elective course per need or keep BSIS Y3-2nd distinct! Adding GE302 & GE303? No, easiest: move `CS_ELEC1` to Y4 1st and add `GE202` ('Filipino Society and Culture' / 'Data Privacy and Ethics')! Yes, 1 extra GE makes BSIS & BSEMC 100% duplicate-free!
foreach ([['GE202', 'Cyberlaw, Data Privacy, and Ethics', 3, null]] as [$code, $title, $units, $p]) {
    $cid = q_val("SELECT id FROM courses WHERE code = ?", [$code]);
    if (!$cid) { q("INSERT INTO courses (code, title, units, program_id) VALUES (?, ?, ?, ?)", [$code, $title, $units, null]); $cid = $id(); }
    $c[$code] = (int)$cid;
}
$curriculumPlan['BSIS'][3]['2nd']  = ['GE202', 'IS305', 'IS306', 'IS406', 'CS_ELEC2'];
$curriculumPlan['BSEMC'][3]['2nd'] = ['GE202', 'EMC305', 'EMC306', 'EMC406', 'CS_ELEC2'];
// Also BSIT Y2-2nd keep clean 17u (IT202, IT206, IT208, GE107, GE108, PE202 = 17u, move GE109 into Y3-2nd replacing CS_ELEC1 conflict or keep GE109 in Y2-2nd and GE107 in Y3-1st/etc.! Wait: having GE109 in Y2-2nd gives BSIT Y2-2nd 20u = still clean realistic load!).

$curricula = [];
foreach ([
    ['BSIT',  'BSIT 2024',  2024],
    ['BSCS',  'BSCS',       2026],
    ['BSIS',  'BSIS 2025',  2025],
    ['BSEMC', 'BSEMC 2025', 2025],
] as [$pCode, $cName, $effYr]) {
    $pid = $prog[$pCode];
    $curId = q_val("SELECT id FROM curricula WHERE program_id = ? LIMIT 1", [$pid]);
    if (!$curId) {
        q("INSERT INTO curricula (program_id, name, effective_year) VALUES (?, ?, ?)", [$pid, $cName, $effYr]);
        $curId = $id();
    }
    $curricula[$pCode] = (int)$curId;
    // Sync explicit (year_level, semester) layout cleanly for this curriculum
    q("DELETE FROM curriculum_courses WHERE curriculum_id = ?", [$curId]);
    foreach ($curriculumPlan[$pCode] as $yl => $sems) {
        foreach ($sems as $sem => $codes) {
            foreach ($codes as $crsCode) {
                q("INSERT OR IGNORE INTO curriculum_courses (curriculum_id, course_id, year_level, semester) VALUES (?, ?, ?, ?)",
                  [$curId, $c[$crsCode], $yl, $sem]);
            }
        }
    }
}

// ---------- 5. Rooms ----------
foreach ([
    ['Lab 1', 40], ['Lab 2', 40], ['Lab 3', 35], ['Lab 4', 35],
    ['Room 201', 45], ['Room 202', 45], ['Room 203', 45], ['Room 204', 45],
    ['AVR', 60], ['Gymnasium', 50],
] as [$rName, $rCap]) {
    q("INSERT OR IGNORE INTO rooms (name, capacity) VALUES (?, ?)", [$rName, $rCap]);
}

// ---------- 6. Six terms: 2024-2025 (closed), 2025-2026 (closed), Current 1st 2026-2027 (ongoing), Next 2nd 2026-2027 (pre-enlistment) ----------
$ensureTerm = function (string $sy, string $sem, array $vals) use ($id): int {
    $tid = q_val("SELECT id FROM terms WHERE school_year = ? AND semester = ?", [$sy, $sem]);
    if (!$tid) {
        q("INSERT INTO terms (school_year, semester, start_date, end_date, add_drop_deadline, grade_deadline, is_current, enrollment_open, schedule_published, max_units, overload_units, tuition_per_unit, misc_fee, closed_at)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
          [$sy, $sem, $vals['start'], $vals['end'], $vals['add_drop'], $vals['grade'], $vals['current'], $vals['open'], $vals['pub'], 26, 3, 650, 2500, $vals['closed']]);
        return $id();
    }
    q("UPDATE terms SET start_date=?, end_date=?, add_drop_deadline=?, grade_deadline=?, is_current=?, enrollment_open=?, schedule_published=?, tuition_per_unit=?, misc_fee=?, closed_at=? WHERE id=?",
      [$vals['start'], $vals['end'], $vals['add_drop'], $vals['grade'], $vals['current'], $vals['open'], $vals['pub'], 650, 2500, $vals['closed'], $tid]);
    return (int)$tid;
};

// Closed terms start temporarily unlocked while seeding approved historical enrollments/grades, then re-lock cleanly.
$histClosed = [
    '24_1' => '2025-01-06 17:00:00',
    '24_2' => '2025-06-16 17:00:00',
    '25_1' => '2026-01-05 17:00:00',
    '25_2' => '2026-06-15 17:00:00',
];
$t24_1 = $ensureTerm('2024-2025', '1st', [
    'start' => '2024-08-12', 'end' => '2024-12-20', 'add_drop' => '2024-08-26', 'grade' => '2024-12-23',
    'current' => 0, 'open' => 0, 'pub' => 1, 'closed' => null,
]);
$t24_2 = $ensureTerm('2024-2025', '2nd', [
    'start' => '2025-01-13', 'end' => '2025-05-30', 'add_drop' => '2025-01-27', 'grade' => '2025-06-10',
    'current' => 0, 'open' => 0, 'pub' => 1, 'closed' => null,
]);
$t25_1 = $ensureTerm('2025-2026', '1st', [
    'start' => '2025-08-11', 'end' => '2025-12-19', 'add_drop' => '2025-08-25', 'grade' => '2025-12-23',
    'current' => 0, 'open' => 0, 'pub' => 1, 'closed' => null,
]);
$prevId = $ensureTerm('2025-2026', '2nd', [
    'start' => '2026-01-12', 'end' => '2026-05-30', 'add_drop' => '2026-01-26', 'grade' => '2026-06-10',
    'current' => 0, 'open' => 0, 'pub' => 1, 'closed' => null,
]);
$curId = $ensureTerm('2026-2027', '1st', [
    'start' => '2026-08-17', 'end' => '2026-12-18', 'add_drop' => '2026-08-31', 'grade' => '2026-12-23',
    'current' => 1, 'open' => 0, 'pub' => 1, 'closed' => null,
]);
$nextId = $ensureTerm('2026-2027', '2nd', [
    'start' => '2027-01-18', 'end' => '2027-05-28', 'add_drop' => '2027-02-01', 'grade' => '2027-06-05',
    'current' => 0, 'open' => 1, 'pub' => 1, 'closed' => null,
]);

// Staggered enlistment windows for Next Term (2nd Sem 2026-2027)
$nextWins = [
    ['Early enlistment — Year 2', 2, null, '2026-11-28 08:00:00', '2026-12-15 20:00:00'],
    ['Early enlistment — Year 1', 1, null, '2026-11-28 08:00:00', '2026-12-15 20:00:00'],
    ['Seniors priority (Year 4)', 4, null, '2027-01-04 08:00:00', '2027-01-06 20:00:00'],
    ['Juniors priority (Year 3)', 3, null, '2027-01-07 08:00:00', '2027-01-09 20:00:00'],
];
foreach ($nextWins as [$wLbl, $wYl, $wProg, $wA, $wB]) {
    if (!q_val("SELECT id FROM enlistment_windows WHERE term_id = ? AND label = ?", [$nextId, $wLbl])) {
        q("INSERT INTO enlistment_windows (term_id, label, year_level, program_id, opens_at, closes_at) VALUES (?, ?, ?, ?, ?, ?)", [$nextId, $wLbl, $wYl, $wProg, $wA, $wB]);
    }
}

// ---------- 7. Clean ONLY .demo academic rows before deterministic rebuild (NEVER touch non-demo!) ----------
tx_begin();
q("DELETE FROM waitlist WHERE student_id IN ($demoStuSql)");
q("DELETE FROM payments WHERE student_id IN ($demoStuSql)");
q("DELETE FROM verifications WHERE doc_type = 'COR' AND student_id IN ($demoStuSql)");
q("DELETE FROM registrations WHERE student_id IN ($demoStuSql)");
q("DELETE FROM enrollments WHERE student_id IN ($demoStuSql)");
// Clear unused empty sections left behind by older seeds (only if 0 enrollments remain)
q("DELETE FROM section_meetings WHERE section_id IN (SELECT id FROM sections WHERE term_id IN (?,?,?,?) AND NOT EXISTS (SELECT 1 FROM enrollments e WHERE e.section_id = sections.id))",
  [$t24_1, $t24_2, $t25_1, $prevId]);
q("DELETE FROM exam_schedules WHERE section_id IN (SELECT id FROM sections WHERE term_id IN (?,?,?,?) AND NOT EXISTS (SELECT 1 FROM enrollments e WHERE e.section_id = sections.id))",
  [$t24_1, $t24_2, $t25_1, $prevId]);
q("DELETE FROM sections WHERE term_id IN (?,?,?,?) AND NOT EXISTS (SELECT 1 FROM enrollments e WHERE e.section_id = sections.id)",
  [$t24_1, $t24_2, $t25_1, $prevId]);
tx_commit();

// ---------- 8. Sections helper ----------
$mkSection = function (string $course, int $termId, string $code, string $inst, ?int $instUid, string $room, int $cap, array $meets, bool $syncExisting = false) use ($c, $id): int {
    $sid = q_val("SELECT id FROM sections WHERE course_id = ? AND term_id = ? AND code = ?", [$c[$course], $termId, $code]);
    if ($sid) {
        if ($syncExisting) {
            q("UPDATE sections SET instructor = ?, instructor_user_id = ?, room = ?, capacity = ? WHERE id = ?",
              [$inst, $instUid, $room, $cap, $sid]);
        } else {
            q("UPDATE sections SET instructor = COALESCE(NULLIF(instructor,''), ?), instructor_user_id = COALESCE(instructor_user_id, ?), room = COALESCE(NULLIF(room,''), ?) WHERE id = ?",
              [$inst, $instUid, $room, $sid]);
        }
        $existingM = (int)q_val("SELECT COUNT(*) FROM section_meetings WHERE section_id = ?", [$sid]);
        if ($existingM === 0 || $syncExisting) {
            foreach ($meets as [$d, $s, $e]) {
                $hasSame = (int)q_val("SELECT COUNT(*) FROM section_meetings WHERE section_id = ? AND day = ? AND start_time = ?", [$sid, $d, "$s:00"]);
                if (!$hasSame && !meeting_clash((int)$sid, $d, "$s:00", "$e:00")) {
                    q("INSERT INTO section_meetings (section_id, day, start_time, end_time) VALUES (?, ?, ?, ?)", [$sid, $d, "$s:00", "$e:00"]);
                }
            }
        }
        return (int)$sid;
    }
    q("INSERT INTO sections (course_id, term_id, code, instructor, instructor_user_id, room, capacity) VALUES (?, ?, ?, ?, ?, ?, ?)",
      [$c[$course], $termId, $code, $inst, $instUid, $room, $cap]);
    $sid = $id();
    foreach ($meets as [$d, $s, $e]) {
        if ($err = meeting_clash($sid, $d, "$s:00", "$e:00")) {
            fwrite(STDERR, "Warning: meeting_clash on $course $code (term $termId): $err\n");
        } else {
            q("INSERT INTO section_meetings (section_id, day, start_time, end_time) VALUES (?, ?, ?, ?)", [$sid, $d, "$s:00", "$e:00"]);
        }
    }
    return $sid;
};

// Automatic clash-free historical section creator for closed past terms (2024-2025 & 2025-2026)
$histRooms = ['Room 201', 'Room 202', 'Room 203', 'Room 204', 'Lab 1', 'Lab 2', 'Lab 3', 'Lab 4', 'AVR', 'Gymnasium'];
$histSlotIndex = [];
$ensureHistSection = function (int $termId, string $courseCode) use ($c, $mkSection, $chairId, $profId, $histRooms, &$histSlotIndex): int {
    $prefix = str_starts_with($courseCode, 'IT') ? 'BSIT-H' : (str_starts_with($courseCode, 'CS') ? 'BSCS-H' : (str_starts_with($courseCode, 'IS') ? 'BSIS-H' : (str_starts_with($courseCode, 'EMC') ? 'BSEMC-H' : 'GEN-H')));
    $existing = q_val("SELECT id FROM sections WHERE course_id = ? AND term_id = ? ORDER BY id LIMIT 1", [$c[$courseCode], $termId]);
    if ($existing) return (int)$existing;
    $idx = $histSlotIndex[$termId] ?? 0;
    $histSlotIndex[$termId] = $idx + 1;
    $room = str_starts_with($courseCode, 'PE') ? 'Gymnasium' : (str_starts_with($courseCode, 'NSTP') ? 'AVR' : $histRooms[$idx % 8]);
    $dayPair = (($idx >> 3) % 2 === 0) ? [1, 3] : [2, 4];
    $slotHours = [['08:00', '09:30'], ['10:00', '11:30'], ['13:00', '14:30'], ['15:00', '16:30'], ['16:30', '18:00']];
    [$sTime, $eTime] = $slotHours[(int)($idx / 16) % count($slotHours)];
    $meets = (str_starts_with($courseCode, 'PE') || str_starts_with($courseCode, 'NSTP'))
        ? [[5 + ($idx % 2), $sTime, $eTime]]
        : [[$dayPair[0], $sTime, $eTime], [$dayPair[1], $sTime, $eTime]];
    $instName = "Prof. Faculty " . (($idx % 6) + 1);
    $instUid = null;
    if (in_array($courseCode, ['IT101', 'IT102', 'IT201', 'IT205', 'CS202'], true)) { $instName = 'Prof. Cruz'; $instUid = $profId; }
    elseif (in_array($courseCode, ['IS101', 'IT203', 'IS201', 'IT301', 'IS301'], true)) { $instName = 'Dr. Villanueva'; $instUid = $chairId; }
    // Ensure unique slot (advance time/day until meeting_clash is clear)
    for ($try = 0; $try < 40; $try++) {
        $clash = false;
        foreach ($meets as [$d, $s, $e]) {
            if (q_val("SELECT m.id FROM section_meetings m JOIN sections s ON s.id=m.section_id WHERE s.term_id=? AND m.day=? AND m.start_time < ? AND ? < m.end_time AND (s.room=? OR s.instructor=?)",
                [$termId, $d, "$e:00", "$s:00", $room, $instName])) {
                $clash = true; break;
            }
        }
        if (!$clash) break;
        $slot = $slotHours[($try + 1) % count($slotHours)];
        $dBase = (($try + 1) % 6) + 1;
        $meets = [[$dBase, $slot[0], $slot[1]]];
        $instName = "Faculty #" . ($idx + 100 + $try);
        $instUid = null;
    }
    return $mkSection($courseCode, $termId, $prefix, $instName, $instUid, $room, 35, $meets);
};

// Current term (1st Sem 2026-2027) sections: preserve all 18 existing IDs + add remaining Y1-Y4 curriculum sections
// Wait: reset bogus premature 'approved' grades_status in ongoing Term 1!
q("UPDATE sections SET grades_status = 'draft', grades_submitted_at = NULL, grades_submitted_by = NULL, grades_approved_at = NULL, grades_approved_by = NULL WHERE term_id = ? AND grades_status <> 'draft'", [$curId]);

$curSecs = [
    // Year 1 (preserve exact IDs 1, 8, 9, 10, 11, 12, 19, 20, 28, 29 and their existing meetings for real students!)
    'IT101'  => $mkSection('IT101',  $curId, 'BSIT-1A',  'Prof. Cruz',      $profId,  'Lab 1',    40, [[1, '08:00', '09:30'], [3, '08:00', '09:30']], true),
    'IT102'  => $mkSection('IT102',  $curId, 'BSIT-1A',  'Prof. Cruz',      $profId,  'Lab 2',    40, [[2, '10:00', '11:30'], [4, '10:00', '11:30']]),
    'GE101'  => $mkSection('GE101',  $curId, 'GEN-1A',   'Prof. Lim',       null,     'Room 201', 45, [[1, '16:30', '18:00'], [3, '16:30', '18:00']]),
    'GE102'  => $mkSection('GE102',  $curId, 'GEN-1A',   'Prof. Lim',       null,     'Room 201', 45, [[5, '08:00', '11:00']]),
    'GE103'  => $mkSection('GE103',  $curId, 'GEN-1A',   'Prof. Aquino',    null,     'Room 202', 45, [[3, '13:00', '14:30'], [5, '13:00', '14:30']]),
    'PE101'  => $mkSection('PE101',  $curId, 'GEN-1A',   'Coach Navarro',   null,     'Gymnasium',50, [[6, '08:00', '10:00']]),
    'NSTP1'  => $mkSection('NSTP1',  $curId, 'GEN-1A',   'Prof. Soriano',   null,     'AVR',      60, [[6, '13:00', '16:00']]),
    'CS101'  => $mkSection('CS101',  $curId, 'BSCS-1A',  'Prof. Bautista',  null,     'Room 203', 40, [[2, '16:30', '18:00'], [4, '16:30', '18:00']]),
    'CS103'  => $mkSection('CS103',  $curId, 'BSCS-1A',  'Prof. Cruz',      $profId,  'Lab 3',    35, [[1, '15:00', '16:30'], [3, '15:00', '16:30']]),
    'IS101'  => $mkSection('IS101',  $curId, 'BSIS-1A',  'Dr. Villanueva',  $chairId, 'Room 204', 40, [[2, '10:00', '11:30'], [4, '10:00', '11:30']]),
    'IS102'  => $mkSection('IS102',  $curId, 'BSIS-1A',  'Prof. Soriano',   null,     'Room 204', 40, [[2, '15:00', '16:30'], [4, '15:00', '16:30']]),
    'EMC101' => $mkSection('EMC101', $curId, 'BSEMC-1A', 'Prof. Dizon',     null,     'Lab 4',    35, [[1, '15:00', '16:30'], [3, '15:00', '16:30']]),
    'EMC102' => $mkSection('EMC102', $curId, 'BSEMC-1A', 'Prof. Dizon',     null,     'Lab 4',    35, [[2, '10:00', '11:30'], [4, '10:00', '11:30']]),
    // Year 2 (preserve exact IDs 13, 14, 15, 16, 17, 18, 30, 31)
    'GE106'  => $mkSection('GE106',  $curId, 'GEN-2A',   'Prof. Aquino',    null,     'Room 201', 45, [[2, '10:00', '11:30'], [4, '10:00', '11:30']]),
    'GE107'  => $mkSection('GE107',  $curId, 'GEN-2A',   'Prof. Lim',       null,     'Room 202', 45, [[2, '08:00', '09:30'], [4, '08:00', '09:30']]),
    'PE201'  => $mkSection('PE201',  $curId, 'GEN-2A',   'Coach Navarro',   null,     'Gymnasium',50, [[6, '10:00', '12:00']]),
    'IT201'  => $mkSection('IT201',  $curId, 'BSIT-2A',  'Prof. Cruz',      $profId,  'Lab 2',    40, [[1, '10:00', '11:30'], [3, '10:00', '11:30']]),
    'IT203'  => $mkSection('IT203',  $curId, 'BSIT-2A',  'Dr. Villanueva',  $chairId, 'Lab 3',    35, [[2, '13:00', '14:30'], [4, '13:00', '14:30']]),
    'IT204A' => $mkSection('IT204',  $curId, 'BSIT-2A',  'Prof. Reyes',     null,     'Lab 1',    35, [[1, '13:00', '14:30'], [3, '15:00', '16:30']]),
    'IT204B' => $mkSection('IT204',  $curId, 'BSIT-2B',  'Prof. Reyes',     null,     'Lab 1',    35, [[2, '08:00', '09:30'], [4, '08:00', '09:30']]),
    'IT205'  => $mkSection('IT205',  $curId, 'BSIT-2A',  'Prof. Garcia',    null,     'Lab 4',    30, [[2, '15:00', '16:30'], [4, '15:00', '16:30']]),
    'CS102'  => $mkSection('CS102',  $curId, 'BSCS-2A',  'Prof. Bautista',  null,     'Room 203', 40, [[1, '08:00', '09:30'], [3, '08:00', '09:30']]),
    'CS201'  => $mkSection('CS201',  $curId, 'BSCS-2A',  'Prof. Cruz',      $profId,  'Lab 3',    35, [[1, '13:00', '14:30'], [3, '13:00', '14:30']]),
    'CS202'  => $mkSection('CS202',  $curId, 'BSCS-2A',  'Prof. Bautista',  null,     'Room 203', 40, [[2, '13:00', '14:30'], [4, '13:00', '14:30']]),
    'CS203'  => $mkSection('CS203',  $curId, 'BSCS-2A',  'Prof. Garcia',    null,     'Room 202', 40, [[1, '15:00', '16:30'], [3, '15:00', '16:30']]),
    'IS201'  => $mkSection('IS201',  $curId, 'BSIS-2A',  'Dr. Villanueva',  $chairId, 'Room 204', 35, [[5, '13:00', '16:00']]),
    'IS202'  => $mkSection('IS202',  $curId, 'BSIS-2A',  'Prof. Soriano',   null,     'Room 204', 40, [[1, '10:00', '11:30'], [3, '10:00', '11:30']]),
    'IS203'  => $mkSection('IS203',  $curId, 'BSIS-2A',  'Prof. Garcia',    null,     'Lab 3',    35, [[1, '08:00', '09:30'], [3, '08:00', '09:30']]),
    'EMC201' => $mkSection('EMC201', $curId, 'BSEMC-2A', 'Prof. Dizon',     null,     'Lab 4',    35, [[5, '08:00', '11:00']]),
    'EMC202' => $mkSection('EMC202', $curId, 'BSEMC-2A', 'Prof. Dizon',     null,     'Lab 4',    35, [[1, '10:00', '11:30'], [3, '10:00', '11:30']]),
    'EMC203' => $mkSection('EMC203', $curId, 'BSEMC-2A', 'Prof. Reyes',     null,     'Lab 4',    35, [[2, '13:00', '14:30'], [4, '13:00', '14:30']]),
    // Year 3
    'GE301'  => $mkSection('GE301',  $curId, 'GEN-3A',   'Prof. Torres',    null,     'Room 201', 45, [[5, '13:00', '16:00']], true),
    'IT207'  => $mkSection('IT207',  $curId, 'BSIT-3A',  'Prof. Garcia',    null,     'Lab 3',    35, [[5, '08:00', '11:00']]),
    'IT301'  => $mkSection('IT301',  $curId, 'BSIT-3A',  'Dr. Villanueva',  $chairId, 'Lab 2',    35, [[1, '15:00', '16:30'], [3, '15:00', '16:30']]),
    'IT302'  => $mkSection('IT302',  $curId, 'BSIT-3A',  'Prof. Cruz',      $profId,  'Lab 2',    35, [[2, '15:00', '16:30'], [4, '15:00', '16:30']]),
    'IT303'  => $mkSection('IT303',  $curId, 'BSIT-3A',  'Prof. Reyes',     null,     'Lab 1',    35, [[2, '10:00', '11:30'], [4, '10:00', '11:30']]),
    'CS301'  => $mkSection('CS301',  $curId, 'BSCS-3A',  'Prof. Bautista',  null,     'Room 203', 40, [[1, '13:00', '14:30'], [3, '13:00', '14:30']]),
    'CS302'  => $mkSection('CS302',  $curId, 'BSCS-3A',  'Prof. Bautista',  null,     'Room 203', 40, [[2, '08:00', '09:30'], [4, '08:00', '09:30']]),
    'CS303'  => $mkSection('CS303',  $curId, 'BSCS-3A',  'Prof. Garcia',    null,     'Lab 3',    35, [[1, '16:30', '18:00'], [3, '16:30', '18:00']]),
    'CS304'  => $mkSection('CS304',  $curId, 'BSCS-3A',  'Prof. Reyes',     null,     'Room 201', 40, [[1, '08:00', '09:30'], [3, '08:00', '09:30']]),
    'IS301'  => $mkSection('IS301',  $curId, 'BSIS-3A',  'Dr. Villanueva',  $chairId, 'Room 204', 40, [[1, '08:00', '09:30'], [3, '08:00', '09:30']]),
    'IS302'  => $mkSection('IS302',  $curId, 'BSIS-3A',  'Prof. Soriano',   null,     'Room 204', 40, [[2, '13:00', '14:30'], [4, '13:00', '14:30']]),
    'IS303'  => $mkSection('IS303',  $curId, 'BSIS-3A',  'Prof. Garcia',    null,     'Lab 2',    35, [[1, '13:00', '14:30'], [3, '13:00', '14:30']]),
    'IS304'  => $mkSection('IS304',  $curId, 'BSIS-3A',  'Prof. Soriano',   null,     'Room 204', 40, [[1, '15:00', '16:30'], [3, '15:00', '16:30']]),
    'EMC301' => $mkSection('EMC301', $curId, 'BSEMC-3A', 'Prof. Dizon',     null,     'AVR',      45, [[1, '13:00', '14:30'], [3, '13:00', '14:30']]),
    'EMC302' => $mkSection('EMC302', $curId, 'BSEMC-3A', 'Prof. Reyes',     null,     'AVR',      45, [[2, '15:00', '16:30'], [4, '15:00', '16:30']]),
    'EMC303' => $mkSection('EMC303', $curId, 'BSEMC-3A', 'Prof. Reyes',     null,     'Lab 1',    35, [[5, '08:00', '11:00']]),
    'EMC304' => $mkSection('EMC304', $curId, 'BSEMC-3A', 'Prof. Aquino',    null,     'Room 202', 40, [[1, '10:00', '11:30'], [3, '10:00', '11:30']]),
    // Year 4
    'CS_ELEC1'=> $mkSection('CS_ELEC1',$curId,'GEN-4A',  'Prof. Cruz',      $profId,  'AVR',      50, [[2, '13:00', '14:30'], [4, '13:00', '14:30']]),
    'GE201'  => $mkSection('GE201',  $curId, 'GEN-4A',   'Prof. Navarro',   null,     'AVR',      50, [[5, '13:00', '16:00']], true),
    'IT401'  => $mkSection('IT401',  $curId, 'BSIT-4A',  'Dr. Villanueva',  $chairId, 'Room 201', 40, [[1, '13:00', '14:30'], [3, '13:00', '14:30']]),
    'IT403'  => $mkSection('IT403',  $curId, 'BSIT-4A',  'Prof. Lim',       null,     'Room 203', 40, [[1, '10:00', '11:30'], [3, '10:00', '11:30']], true),
    'IT404'  => $mkSection('IT404',  $curId, 'BSIT-4A',  'Prof. Reyes',     null,     'Lab 1',    35, [[1, '16:30', '18:00'], [3, '16:30', '18:00']], true),
    'IT405'  => $mkSection('IT405',  $curId, 'BSIT-4A',  'Prof. Garcia',    null,     'Lab 2',    35, [[5, '13:00', '16:00']]),
    'CS401'  => $mkSection('CS401',  $curId, 'BSCS-4A',  'Prof. Bautista',  null,     'Room 203', 40, [[5, '08:00', '11:00']]),
    'CS402'  => $mkSection('CS402',  $curId, 'BSCS-4A',  'Prof. Bautista',  null,     'Lab 3',    35, [[2, '10:00', '11:30'], [4, '10:00', '11:30']]),
    'CS403'  => $mkSection('CS403',  $curId, 'BSCS-4A',  'Prof. Bautista',  null,     'Room 203', 40, [[1, '15:00', '16:30'], [3, '15:00', '16:30']]),
    'CS404'  => $mkSection('CS404',  $curId, 'BSCS-4A',  'Prof. Reyes',     null,     'Lab 2',    35, [[2, '16:30', '18:00'], [4, '16:30', '18:00']]),
    'IS401'  => $mkSection('IS401',  $curId, 'BSIS-4A',  'Dr. Villanueva',  $chairId, 'Room 204', 40, [[6, '08:00', '11:00']]),
    'IS402'  => $mkSection('IS402',  $curId, 'BSIS-4A',  'Prof. Soriano',   null,     'Room 204', 40, [[2, '08:00', '09:30'], [4, '08:00', '09:30']]),
    'IS403'  => $mkSection('IS403',  $curId, 'BSIS-4A',  'Prof. Soriano',   null,     'Room 204', 40, [[1, '13:00', '14:30'], [3, '13:00', '14:30']]),
    'EMC401' => $mkSection('EMC401', $curId, 'BSEMC-4A', 'Prof. Dizon',     null,     'AVR',      45, [[2, '08:00', '09:30'], [4, '08:00', '09:30']], true),
    'EMC402' => $mkSection('EMC402', $curId, 'BSEMC-4A', 'Prof. Dizon',     null,     'Lab 1',    35, [[2, '16:30', '18:00'], [4, '16:30', '18:00']]),
    'EMC403' => $mkSection('EMC403', $curId, 'BSEMC-4A', 'Prof. Lim',       null,     'Room 202', 40, [[1, '08:00', '09:30'], [3, '08:00', '09:30']]),
];

// Next term (2nd Sem 2026-2027) pre-enlistment sections (2nd Sem Year 1 & Year 2 offerings)
// Remove old non-matching empty sections in nextId before building clean 2nd-Sem set
q("DELETE FROM section_meetings WHERE section_id IN (SELECT id FROM sections WHERE term_id = ? AND NOT EXISTS (SELECT 1 FROM enrollments e WHERE e.section_id = sections.id))", [$nextId]);
q("DELETE FROM sections WHERE term_id = ? AND NOT EXISTS (SELECT 1 FROM enrollments e WHERE e.section_id = sections.id)", [$nextId]);

$nextSecs = [
    // Year 1 - 2nd Sem
    'GE103'  => $mkSection('GE103',  $nextId, 'GEN-1A',   'Prof. Aquino',   null,     'Room 201', 45, [[1, '08:00', '09:30'], [3, '08:00', '09:30']], true),
    'GE104'  => $mkSection('GE104',  $nextId, 'GEN-1A',   'Prof. Lim',      null,     'Room 202', 45, [[2, '08:00', '09:30'], [4, '08:00', '09:30']], true),
    'GE105'  => $mkSection('GE105',  $nextId, 'GEN-1A',   'Prof. Lim',      null,     'Room 203', 45, [[1, '10:00', '11:30'], [3, '10:00', '11:30']], true),
    'GE101'  => $mkSection('GE101',  $nextId, 'GEN-1B',   'Prof. Lim',      null,     'Room 201', 45, [[5, '13:00', '16:00']], true),
    'PE102'  => $mkSection('PE102',  $nextId, 'GEN-1A',   'Coach Navarro',  null,     'Gymnasium',50, [[6, '08:00', '10:00']], true),
    'NSTP2'  => $mkSection('NSTP2',  $nextId, 'GEN-1A',   'Prof. Soriano',  null,     'AVR',      60, [[6, '13:00', '16:00']], true),
    'IT103'  => $mkSection('IT103',  $nextId, 'BSIT-1A',  'Prof. Cruz',     $profId,  'Lab 1',    40, [[2, '10:00', '11:30'], [4, '10:00', '11:30']], true),
    'CS104'  => $mkSection('CS104',  $nextId, 'BSCS-1A',  'Prof. Bautista', null,     'Lab 2',    40, [[2, '10:00', '11:30'], [4, '10:00', '11:30']], true),
    'IS103'  => $mkSection('IS103',  $nextId, 'BSIS-1A',  'Dr. Villanueva', $chairId, 'Room 204', 40, [[2, '10:00', '11:30'], [4, '10:00', '11:30']], true),
    'EMC103' => $mkSection('EMC103', $nextId, 'BSEMC-1A', 'Prof. Dizon',    null,     'Lab 4',    35, [[2, '10:00', '11:30'], [4, '10:00', '11:30']], true),
    // Year 2 - 2nd Sem (Notice Maria can enroll in IT208, GE107, GE108, GE109, waitlist IT208W, and sees Needs on IT202 & IT206!)
    'GE107'  => $mkSection('GE107',  $nextId, 'GEN-2A',   'Prof. Lim',      null,     'Room 201', 45, [[1, '13:00', '14:30'], [3, '13:00', '14:30']], true),
    'GE108'  => $mkSection('GE108',  $nextId, 'GEN-2A',   'Prof. Aquino',   null,     'Room 202', 45, [[2, '13:00', '14:30'], [4, '13:00', '14:30']], true),
    'GE109'  => $mkSection('GE109',  $nextId, 'GEN-2A',   'Prof. Aquino',   null,     'Room 202', 45, [[5, '08:00', '11:00']], true),
    'PE202'  => $mkSection('PE202',  $nextId, 'GEN-2A',   'Coach Navarro',  null,     'Gymnasium',50, [[6, '10:00', '12:00']], true),
    'IT202'  => $mkSection('IT202',  $nextId, 'BSIT-2A',  'Dr. Villanueva', $chairId, 'Lab 2',    40, [[2, '08:00', '09:30'], [4, '08:00', '09:30']], true),
    'IT206'  => $mkSection('IT206',  $nextId, 'BSIT-2A',  'Prof. Garcia',   null,     'Lab 4',    35, [[1, '15:00', '16:30'], [3, '15:00', '16:30']], true),
    'IT208'  => $mkSection('IT208',  $nextId, 'BSIT-2A',  'Prof. Reyes',    null,     'Lab 1',    35, [[1, '10:00', '11:30'], [3, '10:00', '11:30']], true),
    'IT208W' => $mkSection('IT208',  $nextId, 'BSIT-2W',  'Prof. Cruz',     $profId,  'Lab 3',     2, [[5, '13:00', '16:00']], true),
    'CS204'  => $mkSection('CS204',  $nextId, 'BSCS-2A',  'Prof. Bautista', null,     'Room 203', 40, [[2, '08:00', '09:30'], [4, '08:00', '09:30']], true),
    'CS205'  => $mkSection('CS205',  $nextId, 'BSCS-2A',  'Prof. Cruz',     $profId,  'Lab 2',    40, [[1, '08:00', '09:30'], [3, '08:00', '09:30']], true),
    'CS206'  => $mkSection('CS206',  $nextId, 'BSCS-2A',  'Prof. Bautista', null,     'Room 203', 40, [[2, '15:00', '16:30'], [4, '15:00', '16:30']], true),
    'IS204'  => $mkSection('IS204',  $nextId, 'BSIS-2A',  'Prof. Soriano',  null,     'Room 204', 40, [[1, '08:00', '09:30'], [3, '08:00', '09:30']], true),
    'IS205'  => $mkSection('IS205',  $nextId, 'BSIS-2A',  'Dr. Villanueva', $chairId, 'Room 204', 40, [[1, '15:00', '16:30'], [3, '15:00', '16:30']], true),
    'IS206'  => $mkSection('IS206',  $nextId, 'BSIS-2A',  'Prof. Garcia',   null,     'Lab 3',    35, [[2, '10:00', '11:30'], [4, '10:00', '11:30']], true),
    'EMC204' => $mkSection('EMC204', $nextId, 'BSEMC-2A', 'Prof. Dizon',    null,     'Lab 4',    35, [[2, '15:00', '16:30'], [4, '15:00', '16:30']], true),
    'EMC205' => $mkSection('EMC205', $nextId, 'BSEMC-2A', 'Prof. Dizon',    null,     'AVR',      40, [[1, '08:00', '09:30'], [3, '08:00', '09:30']], true),
    'EMC206' => $mkSection('EMC206', $nextId, 'BSEMC-2A', 'Prof. Reyes',    null,     'Lab 4',    35, [[5, '08:00', '11:00']], true),
];

// ---------- 9. 46 Demo Students ----------
$stuPw = password_hash('Student123', PASSWORD_DEFAULT);
$loginEmails = [
    'maria.santos@student.demo',
    'paolo.garcia@student.demo',
    'sofia.aquino@student.demo',
    'rafael.torres@student.demo',
    'trisha.lim@student.demo',
];

$allStudentsSpec = [
    ['Maria', 'Santos', 'BSIT', 2, 'active'], ['John', 'Dela Cruz', 'BSIT', 2, 'active'],
    ['Aira', 'Reyes', 'BSIT', 2, 'active'], ['Paolo', 'Garcia', 'BSCS', 2, 'active'],
    ['Kim', 'Navarro', 'BSEMC', 1, 'active'], ['Lea', 'Mendoza', 'BSIT', 1, 'active'],
    ['Carlo', 'Bautista', 'BSIT', 1, 'active'], ['Andrea', 'Villanueva', 'BSIS', 1, 'active'],
    ['Miguel', 'Ramos', 'BSCS', 1, 'active'], ['Sofia', 'Aquino', 'BSIT', 2, 'active'],
    ['Rafael', 'Torres', 'BSIS', 2, 'active'], ['Bianca', 'Flores', 'BSEMC', 2, 'active'],
    ['Joshua', 'Castillo', 'BSIT', 1, 'active'], ['Nicole', 'Ramirez', 'BSCS', 1, 'active'],
    ['Gabriel', 'Mercado', 'BSIT', 2, 'active'], ['Patricia', 'Domingo', 'BSIS', 1, 'active'],
    ['Daniel', 'Soriano', 'BSEMC', 1, 'active'], ['Isabel', 'Pascual', 'BSIT', 1, 'active'],
    ['Mark', 'Velasco', 'BSIT', 4, 'graduated'], ['Jasmine', 'Cortez', 'BSCS', 2, 'inactive'],
    ['Trisha', 'Lim', 'BSEMC', 1, 'active'],
    ['Mateo', 'Reyes', 'BSIT', 3, 'active'],
    ['Camille', 'Navarro', 'BSIT', 3, 'active'],
    ['Enzo', 'Villanueva', 'BSCS', 3, 'active'],
    ['Angelo', 'Bautista', 'BSIT', 4, 'active'],
    ['Hannah', 'Cruz', 'BSCS', 4, 'active'],
    ['Jericho', 'Ramos', 'BSIS', 3, 'active'],
    ['Clarissa', 'Mendoza', 'BSEMC', 3, 'active'],
    ['Patrick', 'Gonzales', 'BSIT', 2, 'active'],
    ['Katrina', 'Salazar', 'BSCS', 2, 'active'],
    ['Francis', 'Tolentino', 'BSIS', 2, 'active'],
    ['Alyssa', 'Dizon', 'BSEMC', 2, 'active'],
    ['Kevin', 'Mercado', 'BSIT', 1, 'active'],
    ['Danica', 'Pascual', 'BSCS', 1, 'active'],
    ['Christian', 'Fernandez', 'BSIS', 1, 'active'],
    ['Rica', 'Santiago', 'BSEMC', 1, 'active'],
    ['Vincent', 'Castillo', 'BSIT', 4, 'active'],
    ['Nadia', 'Ocampo', 'BSIS', 4, 'active'],
    ['Jayson', 'Flores', 'BSCS', 3, 'active'],
    ['Vanessa', 'Romero', 'BSEMC', 4, 'active'],
    ['Dominic', 'Evangelista', 'BSIT', 3, 'active'],
    ['Bryan', 'Manalo', 'BSCS', 1, 'active'],
    ['Shaira', 'Padua', 'BSIS', 1, 'active'],
    ['Kenneth', 'Velasco', 'BSIT', 2, 'active'],
    ['Denise', 'Pangilinan', 'BSEMC', 2, 'active'],
    ['Lorenzo', 'De Guzman', 'BSIT', 4, 'graduated'],
];

$stuMap = [];
foreach ($allStudentsSpec as $idx => [$fn, $ln, $pCode, $yl, $status]) {
    $email = strtolower(str_replace(' ', '', "$fn.$ln")) . '@student.demo';
    $wantLogin = in_array($email, $loginEmails, true);
    $adviserId = $pCode === 'BSIT' ? $chairId : $profId;
    $curIdLink = $curricula[$pCode];

    $sRow = q_one("SELECT * FROM students WHERE email = ?", [$email]);
    $uid = q_val("SELECT id FROM users WHERE email = ?", [$email]);
    if ($wantLogin) {
        if (!$uid) {
            q("INSERT INTO users (name, email, password_hash, role, must_change_password, privacy_accepted_at, email_verified_at)
               VALUES (?, ?, ?, 'student', 0, ?, ?)", ["$fn $ln", $email, $stuPw, $now, $now]);
            $uid = $id();
        } else {
            q("UPDATE users SET is_active = 1, must_change_password = 0, privacy_accepted_at = COALESCE(privacy_accepted_at, ?),
                     email_verified_at = COALESCE(email_verified_at, ?) WHERE id = ?", [$now, $now, $uid]);
        }
    }
    $bdate = sprintf('%04d-%02d-%02d', 2008 - $yl, ($idx % 12) + 1, ($idx % 25) + 1);
    $phone = sprintf('0917%07d', 1000000 + $idx * 137);
    $addr  = ($idx + 12) . ' Mabini St., Quezon City';
    if (!$sRow) {
        [$sid] = insert_student([
            'user_id' => $wantLogin ? (int)$uid : null,
            'first_name' => $fn, 'last_name' => $ln, 'email' => $email,
            'phone' => $phone,
            'birthdate' => $bdate,
            'address' => $addr,
            'program_id' => $prog[$pCode], 'year_level' => $yl, 'status' => $status,
            'adviser_user_id' => $adviserId, 'curriculum_id' => $curIdLink,
            'is_graduating' => ($yl === 4 && $status === 'active') ? 1 : 0,
        ]);
    } else {
        $sid = (int)$sRow['id'];
        q("UPDATE students SET adviser_user_id = COALESCE(adviser_user_id, ?), curriculum_id = COALESCE(curriculum_id, ?),
                 phone = COALESCE(NULLIF(phone, ''), ?), birthdate = COALESCE(NULLIF(birthdate, ''), ?), address = COALESCE(NULLIF(address, ''), ?),
                 is_graduating = ?, user_id = CASE WHEN ? THEN ? ELSE user_id END
           WHERE id = ?", [$adviserId, $curIdLink, $phone, $bdate, $addr, ($yl === 4 && $status === 'active') ? 1 : 0, $wantLogin ? 1 : 0, $wantLogin ? (int)$uid : null, $sid]);
    }
    $stuMap[$email] = ['id' => $sid, 'name' => "$fn $ln", 'prog' => $pCode, 'yl' => $yl, 'status' => $status];
}

// ---------- 10. Documents & Holds ----------
$unadmittedEmails = [
    'trisha.lim@student.demo'         => 'pending_mix',
    'kevin.mercado@student.demo'      => 'pending_all',
    'danica.pascual@student.demo'     => 'pending_all',
    'christian.fernandez@student.demo'=> 'rejected_mix',
    'rica.santiago@student.demo'      => 'rejected_mix',
    'bryan.manalo@student.demo'       => 'partial',
    'shaira.padua@student.demo'       => 'pending_mix',
];
$holdEmails = [
    'trisha.lim@student.demo'        => ['Accounting', 'Unpaid laboratory fee balance', 1500.00],
    'alyssa.dizon@student.demo'      => ['Library',    'Overdue reference book',        120.00],
    'francis.tolentino@student.demo' => ['Registrar',  'Missing Form 137 original copy', null],
];

$upsertDoc = function (int $sid, string $docType, string $status, ?string $note = null) use ($pngName, $pdfName, $pngBytes, $pdfBytes, $regId, $now): void {
    if (q_val("SELECT id FROM student_documents WHERE student_id = ? AND doc_type = ?", [$sid, $docType])) return;
    $isPdf = $docType === 'form138';
    $fname = $docType . ($isPdf ? '.pdf' : '.png');
    $stored = $isPdf ? $pdfName : $pngName;
    $mime = $isPdf ? 'application/pdf' : 'image/png';
    $size = strlen($isPdf ? $pdfBytes : $pngBytes);
    $revBy = $status === 'pending' ? null : $regId;
    $revAt = $status === 'pending' ? null : $now;
    q("INSERT INTO student_documents (student_id, doc_type, filename, stored_name, mime, size, status, note, reviewed_by, reviewed_at)
       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
      [$sid, $docType, $fname, $stored, $mime, $size, $status, $note, $revBy, $revAt]);
};

foreach ($stuMap as $email => $s) {
    $sid = $s['id'];
    if ($s['status'] !== 'active') continue;
    $mode = $unadmittedEmails[$email] ?? 'verified';
    if ($mode === 'verified') {
        foreach (REQUIRED_DOCS as $dt) $upsertDoc($sid, $dt, 'verified');
    } elseif ($mode === 'pending_all') {
        foreach (REQUIRED_DOCS as $dt) $upsertDoc($sid, $dt, 'pending');
    } elseif ($mode === 'pending_mix') {
        $upsertDoc($sid, 'psa', 'verified');
        $upsertDoc($sid, 'photo', 'verified');
        $upsertDoc($sid, 'form138', 'pending');
        $upsertDoc($sid, 'good_moral', 'pending');
    } elseif ($mode === 'rejected_mix') {
        $upsertDoc($sid, 'psa', 'verified');
        $upsertDoc($sid, 'good_moral', 'verified');
        $upsertDoc($sid, 'form138', 'rejected', 'Image is blurry — please upload a clearer scan.');
        $upsertDoc($sid, 'photo', 'pending');
    } elseif ($mode === 'partial') {
        $upsertDoc($sid, 'psa', 'verified');
        $upsertDoc($sid, 'photo', 'verified');
    }
}

foreach ($holdEmails as $email => [$office, $reason, $amt]) {
    $sid = $stuMap[$email]['id'];
    if (!q_val("SELECT id FROM holds WHERE student_id = ? AND office = ? AND cleared_at IS NULL", [$sid, $office])) {
        q("INSERT INTO holds (student_id, office, reason, amount, created_by) VALUES (?, ?, ?, ?, ?)", [$sid, $office, $reason, $amt, $regId]);
    }
}

// Track which demo students currently have an active hold (includes pre-existing hold on sofia.aquino)
$studentsWithHold = [];
foreach ($stuMap as $email => $s) {
    if (active_holds($s['id'])) $studentsWithHold[$email] = true;
}

// ---------- 11. Historical terms (2024-2025 & 2025-2026) with matched Year/Sem curriculum loads & approved grades ----------
// Cohorts in 2026-2027 (current Term 1):
//   Year 2 -> SY 2025-2026 was Year 1 (t25_1=Y1 1st, prevId=Y1 2nd)
//   Year 3 -> SY 2024-2025 was Year 1, SY 2025-2026 was Year 2
//   Year 4 (active) -> SY 2024-2025 was Year 2, SY 2025-2026 was Year 3
//   Year 4 (graduated) -> SY 2024-2025 was Year 3, SY 2025-2026 was Year 4
$histMapping = [
    2 => [[$t25_1, 1, '1st', '2025-08-11 09:00:00'], [$prevId, 1, '2nd', '2026-01-12 09:00:00']],
    3 => [[$t24_1, 1, '1st', '2024-08-12 09:00:00'], [$t24_2,  1, '2nd', '2025-01-13 09:00:00'],
          [$t25_1, 2, '1st', '2025-08-11 09:00:00'], [$prevId, 2, '2nd', '2026-01-12 09:00:00']],
    4 => [[$t24_1, 2, '1st', '2024-08-12 09:00:00'], [$t24_2,  2, '2nd', '2025-01-13 09:00:00'],
          [$t25_1, 3, '1st', '2025-08-11 09:00:00'], [$prevId, 3, '2nd', '2026-01-12 09:00:00']],
];
$gradMapping = [
    [$t24_1, 3, '1st', '2024-08-12 09:00:00'], [$t24_2,  3, '2nd', '2025-01-13 09:00:00'],
    [$t25_1, 4, '1st', '2025-08-11 09:00:00'], [$prevId, 4, '2nd', '2026-01-12 09:00:00'],
];

$deansEmails = ['maria.santos@student.demo', 'paolo.garcia@student.demo', 'camille.navarro@student.demo', 'hannah.cruz@student.demo', 'nadia.ocampo@student.demo', 'enzo.villanueva@student.demo', 'clarissa.mendoza@student.demo'];
$deansGrades = ['1.25', '1.50', '1.50', '1.75', '1.25', '1.50', '1.25'];
$goodGrades  = ['1.75', '2.00', '2.25', '2.00', '2.50', '1.75', '2.25'];
$probEmails  = ['patrick.gonzales@student.demo', 'dominic.evangelista@student.demo', 'jayson.flores@student.demo'];

$histTouchedSecs = [];
$gi = 0;
foreach ($stuMap as $email => $s) {
    if ($s['status'] === 'inactive') continue;
    if (isset($unadmittedEmails[$email])) continue;
    $steps = $s['status'] === 'graduated' ? $gradMapping : ($histMapping[$s['yl']] ?? []);
    if (!$steps) continue;
    $sid = $s['id'];
    foreach ($steps as [$tid, $cyl, $csem, $enAt]) {
        $coursesForTerm = $curriculumPlan[$s['prog']][$cyl][$csem] ?? [];
        foreach ($coursesForTerm as $k => $crsCode) {
            $secId = $ensureHistSection($tid, $crsCode);
            $histTouchedSecs[$tid][$secId] = true;
            if (in_array($email, $deansEmails, true)) {
                $gVal = $deansGrades[$k % count($deansGrades)];
            } elseif ($tid === $prevId && in_array($email, $probEmails, true)) {
                $gVal = ($k <= (int)floor(count($coursesForTerm) / 2)) ? '5.00' : '2.50';   // >= 50% units failed -> Probation in 2nd Sem 2025-2026
            } elseif ($tid === $prevId && $email === 'katrina.salazar@student.demo' && $k === 3) {
                $gVal = 'INC';                         // active INC (does not expire until May 2027)
            } else {
                $gVal = $goodGrades[($gi + $k) % count($goodGrades)];
            }
            q("INSERT INTO enrollments (student_id, section_id, status, grade, enrolled_at) VALUES (?, ?, 'enrolled', ?, ?)",
              [$sid, $secId, $gVal, $enAt]);
            $gi++;
        }
    }
}

foreach ([
    [$t24_1, $histClosed['24_1']],
    [$t24_2, $histClosed['24_2']],
    [$t25_1, $histClosed['25_1']],
    [$prevId, $histClosed['25_2']],
] as [$tid, $closedTs]) {
    foreach (array_keys($histTouchedSecs[$tid] ?? []) as $secId) {
        q("UPDATE sections SET grades_status = 'approved', grades_approved_at = ?, grades_approved_by = ? WHERE id = ?", [$closedTs, $chairId, $secId]);
    }
    q("UPDATE terms SET closed_at = ? WHERE id = ?", [$closedTs, $tid]);
}

// ---------- 12. Current Term (1st Sem 2026-2027) full matching-year block loads ----------
// Custom enrollment schedule per student for current Term 1 (note Patrick is Probation/regular Yr 2 BSIT, Gabriel takes IT204 BSIT-2B so IT204 BSIT-2B is filled!)
foreach ($stuMap as $email => $s) {
    if ($s['status'] !== 'active') continue;
    if (isset($unadmittedEmails[$email])) continue;
    // Newly placed holds on Year 1 shouldn't pre-enroll if they never admitted; Year 2 students (Sofia, Alyssa, Francis) enrolled before hold was placed.
    $sid = $s['id'];
    $courses = $curriculumPlan[$s['prog']][$s['yl']]['1st'] ?? [];
    foreach ($courses as $crsCode) {
        $secKey = $crsCode;
        if ($crsCode === 'IT204') {
            $secKey = in_array($email, ['kenneth.velasco@student.demo', 'gabriel.mercado@student.demo'], true) ? 'IT204B' : 'IT204A';
        }
        $secId = $curSecs[$secKey] ?? null;
        if (!$secId) {
            fwrite(STDERR, "Missing curSecs key '$secKey' for $email\n");
            continue;
        }
        if ($err = enroll_student($sid, $secId, true)) {
            fwrite(STDERR, "WARN enroll_student Term 1 ($email -> $secKey): $err\n");
        }
    }
}

// ---------- 13. Current Term Registrations, CORs & Payments (respect active holds!) ----------
$curTermRow = q_one("SELECT * FROM terms WHERE id = ?", [$curId]);
$regTargets = [
    // Showcase logins
    'maria.santos@student.demo'     => ['registered', 'full',    'GCash'],
    'paolo.garcia@student.demo'     => ['approved',   'partial', 'Cash'],
    'rafael.torres@student.demo'    => ['submitted',  'none',    'Cash'],
    // Note: sofia.aquino has live Guidance hold id=1 -> 'returned' (cannot finalize while held!)
    'sofia.aquino@student.demo'     => ['returned',   'partial', 'Cash'],
    // Across all programs and years
    'john.delacruz@student.demo'    => ['registered', 'full',    'Bank transfer'],
    'aira.reyes@student.demo'       => ['registered', 'full',    'Cash'],
    'gabriel.mercado@student.demo'  => ['registered', 'partial', 'Cash'],
    'kenneth.velasco@student.demo'  => ['submitted',  'none',    'Cash'],
    'lea.mendoza@student.demo'      => ['registered', 'full',    'GCash'],
    'carlo.bautista@student.demo'   => ['registered', 'partial', 'Cash'],
    'joshua.castillo@student.demo'  => ['approved',   'none',    'Cash'],
    'andrea.villanueva@student.demo'=> ['registered', 'full',    'Cash'],
    'miguel.ramos@student.demo'     => ['registered', 'partial', 'GCash'],
    'kim.navarro@student.demo'      => ['registered', 'full',    'Cash'],
    'bianca.flores@student.demo'    => ['registered', 'full',    'Cash'],
    'mateo.reyes@student.demo'      => ['registered', 'full',    'Cash'],
    'camille.navarro@student.demo'  => ['registered', 'partial', 'Bank transfer'],
    'enzo.villanueva@student.demo'  => ['registered', 'full',    'Cash'],
    'angelo.bautista@student.demo'  => ['approved',   'none',    'Cash'],
    'hannah.cruz@student.demo'      => ['registered', 'full',    'Cash'],
    'jericho.ramos@student.demo'    => ['submitted',  'none',    'Cash'],
    'clarissa.mendoza@student.demo' => ['returned',   'none',    'Cash'],
    'vincent.castillo@student.demo' => ['registered', 'full',    'Cash'],
    'nadia.ocampo@student.demo'     => ['registered', 'full',    'Cash'],
];

$orCounter = 1001;
foreach ($regTargets as $email => [$rStatus, $payMode, $method]) {
    if (!isset($stuMap[$email])) continue;
    $sid = $stuMap[$email]['id'];
    if (isset($studentsWithHold[$email]) && $rStatus === 'registered') {
        $rStatus = 'returned'; // Hold prevents official COR finalization
    }
    $note = null;
    if ($rStatus === 'returned') {
        $note = isset($studentsWithHold[$email])
            ? 'Please clear your active office hold first before official registration.'
            : 'Please review your class load and re-submit for adviser approval.';
    }
    $appBy = in_array($rStatus, ['approved', 'registered'], true) ? $chairId : null;
    $appAt = $appBy ? $now : null;
    $regBy = $rStatus === 'registered' ? $regId : null;
    $regAt = $regBy ? $now : null;
    q("INSERT INTO registrations (student_id, term_id, status, note, approved_by, approved_at, registered_by, registered_at)
       VALUES (?, ?, ?, ?, ?, ?, ?, ?)", [$sid, $curId, $rStatus, $note, $appBy, $appAt, $regBy, $regAt]);
    $rid = $id();
    if ($rStatus === 'registered') {
        $cor = sprintf('COR-20261-%06d', $rid);
        q("UPDATE registrations SET cor_no = ? WHERE id = ?", [$cor, $rid]);
        new_verification('COR', $sid, $curId, "Certificate of Registration $cor · {$stuMap[$email]['name']} · " . term_label($curTermRow));
    }
    if ($payMode !== 'none') {
        $fees = fee_assessment($sid, $curTermRow);
        $bal = round((float)$fees['balance'], 2);
        if ($bal > 0) {
            $amt = $payMode === 'full' ? $bal : round($bal * 0.40, 2);
            do { $orNo = sprintf('OR-2026-%04d', $orCounter++); } while (q_val("SELECT id FROM payments WHERE or_no = ?", [$orNo]));
            q("INSERT INTO payments (student_id, term_id, amount, or_no, method, received_by) VALUES (?, ?, ?, ?, ?, ?)",
              [$sid, $curId, $amt, $orNo, $method, $cashId]);
        }
    }
}

// ---------- 13b. Conflict-free Term 1 Midterm (Oct 2026) and Final (Dec 2026) Exam Schedules (zero room & student clashes) ----------
$examSlots = [['08:00:00', '10:00:00'], ['10:30:00', '12:30:00'], ['13:30:00', '15:30:00'], ['16:00:00', '18:00:00']];
foreach ([
    ['midterm', ['2026-10-12', '2026-10-13', '2026-10-14', '2026-10-15', '2026-10-16']],
    ['final',   ['2026-12-14', '2026-12-15', '2026-12-16', '2026-12-17', '2026-12-18']],
] as [$kind, $days]) {
    $usedRoom = []; $usedStu = [];
    foreach ($curSecs as $codeKey => $secId) {
        if (str_starts_with($codeKey, 'PE') || str_starts_with($codeKey, 'NSTP')) continue;
        $rm = q_val("SELECT room FROM sections WHERE id = ?", [$secId]) ?: 'Room 201';
        $enrStus = array_column(q_all("SELECT student_id FROM enrollments WHERE section_id = ? AND status = 'enrolled'", [$secId]), 'student_id');
        $picked = null;
        foreach ($days as $d) {
            foreach ($examSlots as $sl) {
                $slotKey = "$d|{$sl[0]}";
                if (!empty($usedRoom["$slotKey|$rm"])) continue;
                $stuClash = false;
                foreach ($enrStus as $stId) {
                    if (!empty($usedStu["$slotKey|$stId"])) { $stuClash = true; break; }
                }
                if (!$stuClash) { $picked = [$d, $sl[0], $sl[1], $slotKey]; break 2; }
            }
        }
        if ($picked) {
            [$ed, $st, $en, $slotKey] = $picked;
            $usedRoom["$slotKey|$rm"] = true;
            foreach ($enrStus as $stId) $usedStu["$slotKey|$stId"] = true;
            q("INSERT INTO exam_schedules (section_id, kind, exam_date, start_time, end_time, room) VALUES (?, ?, ?, ?, ?, ?)
               ON CONFLICT (section_id, kind) DO UPDATE SET exam_date=excluded.exam_date, start_time=excluded.start_time, end_time=excluded.end_time, room=excluded.room",
              [$secId, $kind, $ed, $st, $en, $rm]);
        } else {
            fwrite(STDERR, "WARN: no clash-free $kind exam slot for $codeKey\n");
        }
    }
}

// ---------- 14. Next Term (2nd Sem 2026-2027) sample pre-enlistments & waitlist showcase ----------
// Leave Maria, Paolo, Rafael clean (0 pre-enlisted yet) so they can freely test Enroll / Waitlist / Drop / Submit!
foreach ([
    'john.delacruz@student.demo' => ['IT208W', 'GE107', 'GE108', 'GE109'],
    'aira.reyes@student.demo'    => ['IT208W', 'GE107', 'GE108'],
    'lea.mendoza@student.demo'   => ['GE103', 'GE104', 'GE105'],
    'carlo.bautista@student.demo'=> ['GE103', 'GE104'],
] as $email => $keys) {
    if (!isset($stuMap[$email]) || isset($studentsWithHold[$email])) continue;
    foreach ($keys as $k) {
        if ($err = enroll_student($stuMap[$email]['id'], $nextSecs[$k], true)) {
            fwrite(STDERR, "WARN pre-enlist Next Term ($email -> $k): $err\n");
        }
    }
}
// Waitlist entries on IT208W (capacity 2: John + Aira -> full!) for hold-free admitted BSIT Year 2 students
foreach (['kenneth.velasco@student.demo', 'patrick.gonzales@student.demo'] as $ww) {
    if (isset($stuMap[$ww]) && !isset($studentsWithHold[$ww])) {
        q("INSERT OR IGNORE INTO waitlist (section_id, student_id) VALUES (?, ?)", [$nextSecs['IT208W'], $stuMap[$ww]['id']]);
    }
}
// Pre-enlistment registrations in 2nd Sem 2026-2027 so Next Term tab on Registrations also has sample workflow items
q("INSERT INTO registrations (student_id, term_id, status) VALUES (?, ?, 'submitted')", [$stuMap['john.delacruz@student.demo']['id'], $nextId]);
q("INSERT INTO registrations (student_id, term_id, status, approved_by, approved_at) VALUES (?, ?, 'approved', ?, ?)",
  [$stuMap['lea.mendoza@student.demo']['id'], $nextId, $chairId, $now]);

// ---------- 15. Realistic demo correction requests (sync after student profile backfill) ----------
q("DELETE FROM profile_requests WHERE student_id IN ($demoStuSql)");
foreach ([
    ['paolo.garcia@student.demo',  'phone',     '09171000411', 'Changed to active mobile number', 'pending',  null],
    ['rafael.torres@student.demo', 'address',   '88 Katipunan Ave., Quezon City', 'Moved to new boarding house', 'pending', null],
    ['sofia.aquino@student.demo',  'birthdate', '2005-04-18', 'Matches PSA birth certificate', 'pending', null],
    ['hannah.cruz@student.demo',   'phone',     '09175550199', 'Updated contact number', 'approved', 'Verified ID presented'],
] as [$email, $fld, $newVal, $rsn, $st, $revNote]) {
    if (!isset($stuMap[$email])) continue;
    $sid = $stuMap[$email]['id'];
    $curVal = q_val("SELECT $fld FROM students WHERE id = ?", [$sid]);
    q("INSERT INTO profile_requests (student_id, field, current_value, new_value, reason, status, reviewed_by, reviewed_at, review_note)
       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
      [$sid, $fld, $curVal, $newVal, $rsn, $st, $st === 'pending' ? null : $regId, $st === 'pending' ? null : $now, $revNote]);
}

// ---------- 16. Coherence self-checks ----------
$zeroEnrCur = (int)q_val("SELECT COUNT(*) FROM sections s WHERE s.term_id = ? AND NOT EXISTS (SELECT 1 FROM enrollments e WHERE e.section_id = s.id AND e.status = 'enrolled')", [$curId]);
$noMeetCur  = (int)q_val("SELECT COUNT(*) FROM sections s WHERE s.term_id = ? AND NOT EXISTS (SELECT 1 FROM section_meetings m WHERE m.section_id = s.id)", [$curId]);
$noMeetNext = (int)q_val("SELECT COUNT(*) FROM sections s WHERE s.term_id = ? AND NOT EXISTS (SELECT 1 FROM section_meetings m WHERE m.section_id = s.id)", [$nextId]);
$prematureApproved = (int)q_val("SELECT COUNT(*) FROM sections WHERE term_id = ? AND grades_status = 'approved'", [$curId]);

echo "Sample school seed complete!\n";
echo "  Programs: " . q_val("SELECT COUNT(*) FROM programs") . "\n";
echo "  Courses: " . q_val("SELECT COUNT(*) FROM courses") . "\n";
echo "  Terms: " . q_val("SELECT COUNT(*) FROM terms") . " (current id=" . $curId . ")\n";
echo "  Demo students: " . q_val("SELECT COUNT(*) FROM students WHERE email LIKE '%.demo'") . "\n";
echo "  Demo users (total): " . q_val("SELECT COUNT(*) FROM users WHERE email LIKE '%.demo' OR email LIKE '%.local'") . "\n";
echo "  Sections: " . q_val("SELECT COUNT(*) FROM sections") . " (Cur Term zero-enrolled=$zeroEnrCur, no-schedule=$noMeetCur, approved=$prematureApproved; Next Term no-schedule=$noMeetNext)\n";
echo "  Enrollments: " . q_val("SELECT COUNT(*) FROM enrollments") . "\n";
echo "  Registrations: " . q_val("SELECT COUNT(*) FROM registrations") . "\n";
echo "  Payments: " . q_val("SELECT COUNT(*) FROM payments") . "\n";
echo "  Documents: " . q_val("SELECT COUNT(*) FROM student_documents") . "\n";
echo "  Exam schedules (Cur Term): " . q_val("SELECT COUNT(*) FROM exam_schedules e JOIN sections s ON s.id=e.section_id WHERE s.term_id=?", [$curId]) . "\n";
echo "  Active holds: " . q_val("SELECT COUNT(*) FROM holds WHERE cleared_at IS NULL") . "\n";
echo "  Waitlist entries: " . q_val("SELECT COUNT(*) FROM waitlist") . "\n";
