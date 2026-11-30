-- Student Information System schema (SQLite)
-- The app runs this automatically the first time it starts and creates database/sis.sqlite.
-- The built-in super admin comes from shared/config.php.

PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS users (
  id                   INTEGER PRIMARY KEY AUTOINCREMENT,
  name                 TEXT    NOT NULL,
  email                TEXT    NOT NULL UNIQUE,
  password_hash        TEXT    NOT NULL,
  role                 TEXT    NOT NULL DEFAULT 'student' CHECK (role IN ('super_admin','admin','student')),
  is_active            INTEGER NOT NULL DEFAULT 1,
  must_change_password INTEGER NOT NULL DEFAULT 0,
  last_login_at        TEXT    NULL,
  created_at           TEXT    NOT NULL DEFAULT (datetime('now','localtime'))
);

CREATE TABLE IF NOT EXISTS login_attempts (
  id           INTEGER PRIMARY KEY AUTOINCREMENT,
  email        TEXT NOT NULL,
  ip           TEXT NOT NULL,
  attempted_at TEXT NOT NULL DEFAULT (datetime('now','localtime'))
);
CREATE INDEX IF NOT EXISTS idx_attempts ON login_attempts (email, ip, attempted_at);

CREATE TABLE IF NOT EXISTS programs (
  id   INTEGER PRIMARY KEY AUTOINCREMENT,
  code TEXT NOT NULL UNIQUE,
  name TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS students (
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id     INTEGER NULL UNIQUE REFERENCES users(id) ON DELETE SET NULL,
  student_no  TEXT    NOT NULL UNIQUE,
  first_name  TEXT    NOT NULL,
  last_name   TEXT    NOT NULL,
  email       TEXT    NOT NULL,
  phone       TEXT    NULL,
  birthdate   TEXT    NULL,
  address     TEXT    NULL,
  program_id  INTEGER NULL REFERENCES programs(id) ON DELETE SET NULL,
  year_level  INTEGER NOT NULL DEFAULT 1,
  status      TEXT    NOT NULL DEFAULT 'active' CHECK (status IN ('active','inactive','graduated','dropped')),
  created_at  TEXT    NOT NULL DEFAULT (datetime('now','localtime'))
);

CREATE TABLE IF NOT EXISTS terms (
  id              INTEGER PRIMARY KEY AUTOINCREMENT,
  school_year     TEXT    NOT NULL,                 -- e.g. 2026-2027
  semester        TEXT    NOT NULL CHECK (semester IN ('1st','2nd','Summer')),
  start_date      TEXT    NOT NULL,
  end_date        TEXT    NOT NULL,
  is_current      INTEGER NOT NULL DEFAULT 0,
  enrollment_open INTEGER NOT NULL DEFAULT 0,
  max_units       REAL    NOT NULL DEFAULT 26.0,
  UNIQUE (school_year, semester)
);

CREATE TABLE IF NOT EXISTS courses (
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  code        TEXT    NOT NULL UNIQUE,
  title       TEXT    NOT NULL,
  units       REAL    NOT NULL DEFAULT 3.0,
  description TEXT    NULL,
  program_id  INTEGER NULL REFERENCES programs(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS course_prerequisites (
  course_id        INTEGER NOT NULL REFERENCES courses(id) ON DELETE CASCADE,
  prereq_course_id INTEGER NOT NULL REFERENCES courses(id) ON DELETE CASCADE,
  PRIMARY KEY (course_id, prereq_course_id)
);

CREATE TABLE IF NOT EXISTS sections (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  course_id  INTEGER NOT NULL REFERENCES courses(id) ON DELETE CASCADE,
  term_id    INTEGER NOT NULL REFERENCES terms(id) ON DELETE CASCADE,
  code       TEXT    NOT NULL,                       -- e.g. BSIT-2A
  instructor TEXT    NULL,
  room       TEXT    NULL,
  capacity   INTEGER NOT NULL DEFAULT 40,
  UNIQUE (course_id, term_id, code)
);

CREATE TABLE IF NOT EXISTS section_meetings (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  section_id INTEGER NOT NULL REFERENCES sections(id) ON DELETE CASCADE,
  day        INTEGER NOT NULL,                       -- 1 = Monday ... 7 = Sunday
  start_time TEXT    NOT NULL,                       -- HH:MM:SS
  end_time   TEXT    NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_meet ON section_meetings (day, start_time, end_time);

CREATE TABLE IF NOT EXISTS enrollments (
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  student_id  INTEGER NOT NULL REFERENCES students(id) ON DELETE CASCADE,
  section_id  INTEGER NOT NULL REFERENCES sections(id) ON DELETE CASCADE,
  status      TEXT    NOT NULL DEFAULT 'enrolled' CHECK (status IN ('enrolled','dropped')),
  grade       TEXT    NULL,                          -- 1.00-5.00, INC, DRP
  enrolled_at TEXT    NOT NULL DEFAULT (datetime('now','localtime')),
  updated_at  TEXT    NULL,
  UNIQUE (student_id, section_id)
);
