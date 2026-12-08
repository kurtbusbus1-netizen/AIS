<?php
// Schema upgrades. Each step runs once, in order, and the version is stored in app_meta.
// Existing databases upgrade themselves the first time any page loads after an update.

function meta_get(string $k, ?string $default = null): ?string
{
    return q_val("SELECT value FROM app_meta WHERE key = ?", [$k]) ?? $default;
}
function meta_set(string $k, string $v): void
{
    q("INSERT INTO app_meta (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value", [$k, $v]);
}

function has_column(string $table, string $col): bool
{
    foreach (q_all("PRAGMA table_info($table)") as $c) if ($c['name'] === $col) return true;
    return false;
}

function run_migrations(): void
{
    db()->exec("CREATE TABLE IF NOT EXISTS app_meta (key TEXT PRIMARY KEY, value TEXT)");
    $v = (int)meta_get('schema_version', '0');
    $steps = [1 => 'migration_official_v1', 2 => 'migration_demo_extras', 3 => 'migration_email_verification', 4 => 'migration_logic_indexes', 5 => 'migration_faculty_evaluation', 6 => 'migration_attendance'];
    foreach ($steps as $n => $fn) {
        if ($v >= $n) continue;
        // Table rebuilds need foreign keys off (they can't be toggled inside a transaction)
        db()->exec('PRAGMA foreign_keys = OFF');
        tx_begin();
        try {
            $fn();
            meta_set('schema_version', (string)$n);
            tx_commit();
        } catch (Throwable $ex) {
            tx_rollback();
            db()->exec('PRAGMA foreign_keys = ON');
            throw $ex;
        }
        db()->exec('PRAGMA foreign_keys = ON');
        $v = $n;
    }
}

/** Official-portal schema: roles, holds, documents, audit log, calendar, curricula, waitlists, registrations, and more. */
function migration_official_v1(): void
{
    $x = fn(string $sql) => db()->exec($sql);

    // Users: new staff roles, two-factor login, "log out everywhere", privacy consent, chair's program
    if (!has_column('users', 'session_version')) {
        $x("CREATE TABLE users_new (
            id                   INTEGER PRIMARY KEY AUTOINCREMENT,
            name                 TEXT    NOT NULL,
            email                TEXT    NOT NULL UNIQUE,
            password_hash        TEXT    NOT NULL,
            role                 TEXT    NOT NULL DEFAULT 'student' CHECK (role IN ('super_admin','admin','chair','instructor','cashier','student')),
            is_active            INTEGER NOT NULL DEFAULT 1,
            must_change_password INTEGER NOT NULL DEFAULT 0,
            last_login_at        TEXT    NULL,
            created_at           TEXT    NOT NULL DEFAULT (datetime('now','localtime')),
            program_id           INTEGER NULL REFERENCES programs(id) ON DELETE SET NULL,
            totp_secret          TEXT    NULL,
            totp_enabled         INTEGER NOT NULL DEFAULT 0,
            session_version      INTEGER NOT NULL DEFAULT 1,
            privacy_accepted_at  TEXT    NULL
        )");
        $x("INSERT INTO users_new (id, name, email, password_hash, role, is_active, must_change_password, last_login_at, created_at)
            SELECT id, name, email, password_hash, role, is_active, must_change_password, last_login_at, created_at FROM users");
        $x("DROP TABLE users");
        $x("ALTER TABLE users_new RENAME TO users");
    }

    // Students: leave of absence and shifted statuses, adviser, curriculum version, graduating flag
    if (!has_column('students', 'adviser_user_id')) {
        $x("CREATE TABLE students_new (
            id              INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id         INTEGER NULL UNIQUE REFERENCES users(id) ON DELETE SET NULL,
            student_no      TEXT    NOT NULL UNIQUE,
            first_name      TEXT    NOT NULL,
            last_name       TEXT    NOT NULL,
            email           TEXT    NOT NULL,
            phone           TEXT    NULL,
            birthdate       TEXT    NULL,
            address         TEXT    NULL,
            program_id      INTEGER NULL REFERENCES programs(id) ON DELETE SET NULL,
            year_level      INTEGER NOT NULL DEFAULT 1,
            status          TEXT    NOT NULL DEFAULT 'active' CHECK (status IN ('active','inactive','loa','shifted','graduated','dropped')),
            created_at      TEXT    NOT NULL DEFAULT (datetime('now','localtime')),
            adviser_user_id INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
            curriculum_id   INTEGER NULL,
            is_graduating   INTEGER NOT NULL DEFAULT 0
        )");
        $x("INSERT INTO students_new (id, user_id, student_no, first_name, last_name, email, phone, birthdate, address, program_id, year_level, status, created_at)
            SELECT id, user_id, student_no, first_name, last_name, email, phone, birthdate, address, program_id, year_level, status, created_at FROM students");
        $x("DROP TABLE students");
        $x("ALTER TABLE students_new RENAME TO students");
    }

    // Academic calendar and term rules
    foreach ([
        'add_drop_deadline TEXT NULL', 'grade_deadline TEXT NULL', 'inc_months INTEGER NOT NULL DEFAULT 12',
        'schedule_published INTEGER NOT NULL DEFAULT 1', 'overload_units REAL NOT NULL DEFAULT 3',
        'tuition_per_unit REAL NOT NULL DEFAULT 0', 'misc_fee REAL NOT NULL DEFAULT 0', 'closed_at TEXT NULL',
    ] as $col) {
        if (!has_column('terms', strtok($col, ' '))) $x("ALTER TABLE terms ADD COLUMN $col");
    }
    // Instructor accounts on classes and the grade submission workflow
    foreach ([
        'instructor_user_id INTEGER NULL', "grades_status TEXT NOT NULL DEFAULT 'draft'",
        'grades_submitted_at TEXT NULL', 'grades_submitted_by INTEGER NULL', 'grades_approved_at TEXT NULL', 'grades_approved_by INTEGER NULL',
    ] as $col) {
        if (!has_column('sections', strtok($col, ' '))) $x("ALTER TABLE sections ADD COLUMN $col");
    }

    $x("CREATE TABLE IF NOT EXISTS audit_log (
        id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NULL, user_name TEXT NULL, action TEXT NOT NULL,
        entity TEXT NULL, entity_id INTEGER NULL, details TEXT NULL, ip TEXT NULL,
        created_at TEXT NOT NULL DEFAULT (datetime('now','localtime')))");
    $x("CREATE INDEX IF NOT EXISTS idx_audit_time ON audit_log (created_at)");
    $x("CREATE INDEX IF NOT EXISTS idx_audit_entity ON audit_log (entity, entity_id)");

    $x("CREATE TABLE IF NOT EXISTS password_resets (
        id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
        token_hash TEXT NOT NULL UNIQUE, expires_at TEXT NOT NULL, used_at TEXT NULL,
        created_at TEXT NOT NULL DEFAULT (datetime('now','localtime')))");

    $x("CREATE TABLE IF NOT EXISTS mail_outbox (
        id INTEGER PRIMARY KEY AUTOINCREMENT, to_email TEXT NOT NULL, subject TEXT NOT NULL, body TEXT NOT NULL,
        status TEXT NOT NULL DEFAULT 'logged', created_at TEXT NOT NULL DEFAULT (datetime('now','localtime')))");

    $x("CREATE TABLE IF NOT EXISTS holds (
        id INTEGER PRIMARY KEY AUTOINCREMENT, student_id INTEGER NOT NULL REFERENCES students(id) ON DELETE CASCADE,
        office TEXT NOT NULL, reason TEXT NOT NULL, amount REAL NULL,
        created_by INTEGER NULL, created_at TEXT NOT NULL DEFAULT (datetime('now','localtime')),
        cleared_by INTEGER NULL, cleared_at TEXT NULL, clear_note TEXT NULL)");
    $x("CREATE INDEX IF NOT EXISTS idx_holds_student ON holds (student_id, cleared_at)");

    $x("CREATE TABLE IF NOT EXISTS student_documents (
        id INTEGER PRIMARY KEY AUTOINCREMENT, student_id INTEGER NOT NULL REFERENCES students(id) ON DELETE CASCADE,
        doc_type TEXT NOT NULL, filename TEXT NOT NULL, stored_name TEXT NOT NULL, mime TEXT NOT NULL, size INTEGER NOT NULL,
        status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','verified','rejected')), note TEXT NULL,
        uploaded_at TEXT NOT NULL DEFAULT (datetime('now','localtime')), reviewed_by INTEGER NULL, reviewed_at TEXT NULL)");

    $x("CREATE TABLE IF NOT EXISTS profile_requests (
        id INTEGER PRIMARY KEY AUTOINCREMENT, student_id INTEGER NOT NULL REFERENCES students(id) ON DELETE CASCADE,
        field TEXT NOT NULL, current_value TEXT NULL, new_value TEXT NOT NULL, reason TEXT NULL,
        status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','approved','rejected')),
        created_at TEXT NOT NULL DEFAULT (datetime('now','localtime')), reviewed_by INTEGER NULL, reviewed_at TEXT NULL, review_note TEXT NULL)");

    $x("CREATE TABLE IF NOT EXISTS status_history (
        id INTEGER PRIMARY KEY AUTOINCREMENT, student_id INTEGER NOT NULL REFERENCES students(id) ON DELETE CASCADE,
        old_status TEXT NULL, new_status TEXT NOT NULL, note TEXT NULL, changed_by INTEGER NULL,
        changed_at TEXT NOT NULL DEFAULT (datetime('now','localtime')))");

    $x("CREATE TABLE IF NOT EXISTS rooms (
        id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL UNIQUE COLLATE NOCASE, capacity INTEGER NOT NULL, building TEXT NULL)");

    $x("CREATE TABLE IF NOT EXISTS exam_schedules (
        id INTEGER PRIMARY KEY AUTOINCREMENT, section_id INTEGER NOT NULL REFERENCES sections(id) ON DELETE CASCADE,
        kind TEXT NOT NULL CHECK (kind IN ('midterm','final')), exam_date TEXT NOT NULL, start_time TEXT NOT NULL, end_time TEXT NOT NULL,
        room TEXT NULL, UNIQUE (section_id, kind))");

    $x("CREATE TABLE IF NOT EXISTS enlistment_windows (
        id INTEGER PRIMARY KEY AUTOINCREMENT, term_id INTEGER NOT NULL REFERENCES terms(id) ON DELETE CASCADE,
        label TEXT NOT NULL, year_level INTEGER NULL, program_id INTEGER NULL REFERENCES programs(id) ON DELETE CASCADE,
        opens_at TEXT NOT NULL, closes_at TEXT NOT NULL)");

    $x("CREATE TABLE IF NOT EXISTS waitlist (
        id INTEGER PRIMARY KEY AUTOINCREMENT, section_id INTEGER NOT NULL REFERENCES sections(id) ON DELETE CASCADE,
        student_id INTEGER NOT NULL REFERENCES students(id) ON DELETE CASCADE,
        created_at TEXT NOT NULL DEFAULT (datetime('now','localtime')), UNIQUE (section_id, student_id))");

    $x("CREATE TABLE IF NOT EXISTS registrations (
        id INTEGER PRIMARY KEY AUTOINCREMENT, student_id INTEGER NOT NULL REFERENCES students(id) ON DELETE CASCADE,
        term_id INTEGER NOT NULL REFERENCES terms(id) ON DELETE CASCADE,
        status TEXT NOT NULL DEFAULT 'submitted' CHECK (status IN ('submitted','approved','registered','returned')),
        note TEXT NULL, submitted_at TEXT NOT NULL DEFAULT (datetime('now','localtime')),
        approved_by INTEGER NULL, approved_at TEXT NULL, registered_by INTEGER NULL, registered_at TEXT NULL, cor_no TEXT NULL,
        UNIQUE (student_id, term_id))");

    $x("CREATE TABLE IF NOT EXISTS payments (
        id INTEGER PRIMARY KEY AUTOINCREMENT, student_id INTEGER NOT NULL REFERENCES students(id) ON DELETE CASCADE,
        term_id INTEGER NOT NULL REFERENCES terms(id) ON DELETE CASCADE, amount REAL NOT NULL, or_no TEXT NOT NULL,
        method TEXT NOT NULL DEFAULT 'Cash', note TEXT NULL, received_by INTEGER NULL,
        received_at TEXT NOT NULL DEFAULT (datetime('now','localtime')))");

    $x("CREATE TABLE IF NOT EXISTS curricula (
        id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER NOT NULL REFERENCES programs(id) ON DELETE CASCADE,
        name TEXT NOT NULL, effective_year INTEGER NOT NULL, UNIQUE (program_id, name))");
    $x("CREATE TABLE IF NOT EXISTS curriculum_courses (
        id INTEGER PRIMARY KEY AUTOINCREMENT, curriculum_id INTEGER NOT NULL REFERENCES curricula(id) ON DELETE CASCADE,
        course_id INTEGER NOT NULL REFERENCES courses(id) ON DELETE CASCADE, year_level INTEGER NOT NULL,
        semester TEXT NOT NULL CHECK (semester IN ('1st','2nd','Summer')), UNIQUE (curriculum_id, course_id))");

    $x("CREATE TABLE IF NOT EXISTS verifications (
        id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT NOT NULL UNIQUE, doc_type TEXT NOT NULL,
        student_id INTEGER NOT NULL REFERENCES students(id) ON DELETE CASCADE, term_id INTEGER NULL,
        summary TEXT NOT NULL, issued_by INTEGER NULL, issued_at TEXT NOT NULL DEFAULT (datetime('now','localtime')))");

    // Indexes that matter under load (enrollment day)
    $x("CREATE INDEX IF NOT EXISTS idx_enr_section ON enrollments (section_id, status)");
    $x("CREATE INDEX IF NOT EXISTS idx_enr_student ON enrollments (student_id, status)");
    $x("CREATE INDEX IF NOT EXISTS idx_sections_term ON sections (term_id)");
    $x("CREATE INDEX IF NOT EXISTS idx_students_user ON students (user_id)");

    // Existing rooms become managed rooms (capacity from the largest class using them)
    foreach (q_all("SELECT room, MAX(capacity) AS cap FROM sections WHERE room IS NOT NULL AND room <> '' GROUP BY room COLLATE NOCASE") as $r) {
        q("INSERT OR IGNORE INTO rooms (name, capacity) VALUES (?, ?)", [$r['room'], max(40, (int)$r['cap'])]);
    }
    // Every existing grade sheet that already has grades counts as approved, so nothing gets re-opened
    $x("UPDATE sections SET grades_status = 'approved' WHERE id IN (SELECT section_id FROM enrollments WHERE grade IS NOT NULL)");
}

/** Demo accounts for the new roles, and a sample curriculum, only on databases that hold the sample data. */
function migration_demo_extras(): void
{
    if (!q_val("SELECT id FROM users WHERE email = 'registrar@sis.demo'")) return;
    $hash = password_hash('Staff123', PASSWORD_DEFAULT);
    $bsit = q_val("SELECT id FROM programs WHERE code = 'BSIT'");
    foreach ([
        ['Prof. Cruz', 'prof.cruz@sis.demo', 'instructor', null],
        ['Prof. Reyes', 'prof.reyes@sis.demo', 'instructor', null],
        ['Dr. Villanueva', 'chair.bsit@sis.demo', 'chair', $bsit],
        ['Lorna Dizon', 'cashier@sis.demo', 'cashier', null],
    ] as [$name, $email, $role, $prog]) {
        if (!q_val("SELECT id FROM users WHERE email = ?", [$email])) {
            q("INSERT INTO users (name, email, password_hash, role, program_id) VALUES (?, ?, ?, ?, ?)", [$name, $email, $hash, $role, $prog]);
        }
    }
    // Classes taught by these instructors are linked to their accounts
    foreach (q_all("SELECT id, name FROM users WHERE role IN ('instructor','chair')") as $u) {
        q("UPDATE sections SET instructor_user_id = ? WHERE instructor_user_id IS NULL AND instructor = ?", [$u['id'], $u['name']]);
    }
    // The chair advises the BSIT students
    if ($chair = q_val("SELECT id FROM users WHERE email = 'chair.bsit@sis.demo'")) {
        q("UPDATE students SET adviser_user_id = ? WHERE adviser_user_id IS NULL AND program_id = ?", [$chair, $bsit]);
    }
    // A sample BSIT curriculum built from the BSIT and general-education courses
    if ($bsit && !q_val("SELECT id FROM curricula WHERE program_id = ?", [$bsit])) {
        q("INSERT INTO curricula (program_id, name, effective_year) VALUES (?, 'BSIT 2024', 2024)", [$bsit]);
        $cid = (int)db()->lastInsertId();
        foreach (q_all("SELECT id, code FROM courses WHERE program_id = ? OR program_id IS NULL ORDER BY code", [$bsit]) as $c) {
            if (!preg_match('/(\d)(\d)\d$/', $c['code'], $m)) continue;
            $year = max(1, min(4, (int)$m[1]));
            $sem = (int)$m[2] % 2 === 1 ? '1st' : '2nd';
            q("INSERT OR IGNORE INTO curriculum_courses (curriculum_id, course_id, year_level, semester) VALUES (?, ?, ?, ?)", [$cid, $c['id'], $year, $sem]);
        }
        q("UPDATE students SET curriculum_id = ? WHERE program_id = ? AND curriculum_id IS NULL", [$cid, $bsit]);
    }
}

/** Student email verification codes (sign-up and login). */
function migration_email_verification(): void
{
    $x = fn(string $sql) => db()->exec($sql);
    if (!has_column('users', 'email_verified_at')) {
        $x("ALTER TABLE users ADD COLUMN email_verified_at TEXT NULL");
        // Existing student accounts are already active; only new sign-ups start unverified
        $x("UPDATE users SET email_verified_at = COALESCE(last_login_at, created_at) WHERE role = 'student' AND email_verified_at IS NULL");
    }
    $x("CREATE TABLE IF NOT EXISTS email_codes (
        id          INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id     INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
        purpose     TEXT    NOT NULL CHECK (purpose IN ('signup','login')),
        code_hash   TEXT    NOT NULL,
        attempts    INTEGER NOT NULL DEFAULT 0,
        expires_at  TEXT    NOT NULL,
        used_at     TEXT    NULL,
        created_at  TEXT    NOT NULL DEFAULT (datetime('now','localtime'))
    )");
    $x("CREATE INDEX IF NOT EXISTS idx_email_codes_user ON email_codes (user_id, purpose, used_at)");
}

/** Integrity indexes added safely when existing data has no conflicts. */
function migration_logic_indexes(): void
{
    if (!q_val("SELECT 1 FROM payments GROUP BY or_no HAVING COUNT(*) > 1 LIMIT 1")) {
        db()->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_payments_or_no ON payments (or_no)");
    }
}

/** Faculty evaluation (module 7): periods per term, a question bank, and anonymous responses. */
function migration_faculty_evaluation(): void
{
    $x = fn(string $sql) => db()->exec($sql);
    $x("CREATE TABLE IF NOT EXISTS eval_periods (
        id          INTEGER PRIMARY KEY AUTOINCREMENT,
        term_id     INTEGER NOT NULL UNIQUE REFERENCES terms(id) ON DELETE CASCADE,
        is_open     INTEGER NOT NULL DEFAULT 0,
        closes_on   TEXT    NULL,
        opened_at   TEXT    NULL,
        created_at  TEXT    NOT NULL DEFAULT (datetime('now','localtime'))
    )");
    $x("CREATE TABLE IF NOT EXISTS eval_questions (
        id          INTEGER PRIMARY KEY AUTOINCREMENT,
        category    TEXT    NOT NULL,
        text        TEXT    NOT NULL,
        kind        TEXT    NOT NULL DEFAULT 'rating' CHECK (kind IN ('rating','comment')),
        sort_order  INTEGER NOT NULL DEFAULT 0,
        is_active   INTEGER NOT NULL DEFAULT 1
    )");
    // Who has evaluated which class (never what they answered), so nobody evaluates a class twice
    $x("CREATE TABLE IF NOT EXISTS eval_submissions (
        id           INTEGER PRIMARY KEY AUTOINCREMENT,
        student_id   INTEGER NOT NULL REFERENCES students(id) ON DELETE CASCADE,
        section_id   INTEGER NOT NULL REFERENCES sections(id) ON DELETE CASCADE,
        term_id      INTEGER NOT NULL,
        submitted_at TEXT    NOT NULL DEFAULT (datetime('now','localtime')),
        UNIQUE (student_id, section_id)
    )");
    // What was answered (no student id, date only), so answers cannot be traced back to a student
    $x("CREATE TABLE IF NOT EXISTS eval_responses (
        id                 INTEGER PRIMARY KEY AUTOINCREMENT,
        section_id         INTEGER NOT NULL REFERENCES sections(id) ON DELETE CASCADE,
        term_id            INTEGER NOT NULL,
        instructor_user_id INTEGER NULL,
        instructor_name    TEXT    NULL,
        created_on         TEXT    NOT NULL
    )");
    $x("CREATE TABLE IF NOT EXISTS eval_answers (
        response_id INTEGER NOT NULL REFERENCES eval_responses(id) ON DELETE CASCADE,
        question_id INTEGER NOT NULL REFERENCES eval_questions(id),
        rating      INTEGER NULL CHECK (rating IS NULL OR (rating BETWEEN 1 AND 5)),
        comment     TEXT    NULL,
        PRIMARY KEY (response_id, question_id)
    )");
    $x("CREATE INDEX IF NOT EXISTS idx_eval_resp_section ON eval_responses (section_id)");
    $x("CREATE INDEX IF NOT EXISTS idx_eval_sub_section ON eval_submissions (section_id)");

    // Starter questions (the registrar can edit, add, hide, or reorder them)
    if (!(int)q_val("SELECT COUNT(*) FROM eval_questions")) {
        $qs = [
            ['Teaching and subject mastery', 'The instructor shows a strong understanding of the subject.', 'rating'],
            ['Teaching and subject mastery', 'The instructor explains lessons clearly and in an organized way.', 'rating'],
            ['Teaching and subject mastery', 'The instructor connects lessons to real situations and examples.', 'rating'],
            ['Communication', 'The instructor communicates clearly and listens to questions.', 'rating'],
            ['Communication', 'The instructor gives feedback that helps me improve.', 'rating'],
            ['Class management', 'The instructor starts and ends class on time.', 'rating'],
            ['Class management', 'The instructor uses class time well and follows the course outline.', 'rating'],
            ['Fairness and assessment', 'Exams, quizzes, and requirements match what was taught.', 'rating'],
            ['Fairness and assessment', 'The instructor grades fairly and returns results on time.', 'rating'],
            ['Professionalism', 'The instructor treats students with respect.', 'rating'],
            ['Professionalism', 'The instructor is available for consultation when needed.', 'rating'],
            ['Comments', 'What does the instructor do well?', 'comment'],
            ['Comments', 'What could the instructor do better?', 'comment'],
        ];
        foreach ($qs as $i => [$cat, $text, $kind]) {
            q("INSERT INTO eval_questions (category, text, kind, sort_order) VALUES (?, ?, ?, ?)", [$cat, $text, $kind, ($i + 1) * 10]);
        }
    }
}

/** QR attendance: a session per class meeting, one record per student per session, and personal QR cards. */
function migration_attendance(): void
{
    $x = fn(string $sql) => db()->exec($sql);
    $x("CREATE TABLE IF NOT EXISTS attendance_sessions (
        id                 INTEGER PRIMARY KEY AUTOINCREMENT,
        section_id         INTEGER NOT NULL REFERENCES sections(id) ON DELETE CASCADE,
        meeting_date       TEXT    NOT NULL,                      -- YYYY-MM-DD
        topic              TEXT    NULL,
        late_after_minutes INTEGER NOT NULL DEFAULT 15,
        secret             TEXT    NOT NULL,                      -- signs the rotating QR tokens
        opened_by          INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
        started_at         TEXT    NOT NULL DEFAULT (datetime('now','localtime')),
        closed_at          TEXT    NULL
    )");
    $x("CREATE INDEX IF NOT EXISTS idx_att_sessions_section ON attendance_sessions (section_id, meeting_date)");
    $x("CREATE TABLE IF NOT EXISTS attendance_records (
        id            INTEGER PRIMARY KEY AUTOINCREMENT,
        session_id    INTEGER NOT NULL REFERENCES attendance_sessions(id) ON DELETE CASCADE,
        student_id    INTEGER NOT NULL REFERENCES students(id) ON DELETE CASCADE,
        status        TEXT    NOT NULL CHECK (status IN ('present','late','absent','excused')),
        method        TEXT    NOT NULL DEFAULT 'qr' CHECK (method IN ('qr','code','card','manual','auto')),
        checked_in_at TEXT    NULL,
        marked_by     INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
        ip            TEXT    NULL,
        updated_at    TEXT    NOT NULL DEFAULT (datetime('now','localtime')),
        UNIQUE (session_id, student_id)
    )");
    $x("CREATE INDEX IF NOT EXISTS idx_att_records_student ON attendance_records (student_id)");
    // Personal attendance cards: raising the number makes a lost card stop working
    if (!has_column('students', 'att_card_rev')) $x("ALTER TABLE students ADD COLUMN att_card_rev INTEGER NOT NULL DEFAULT 1");
}
