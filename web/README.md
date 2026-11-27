# Student Information System (web)

Open it in XAMPP at **http://localhost/web/**

## How to run

1. Put this `web` folder in `C:\xampp\htdocs\` (so you have `C:\xampp\htdocs\web\index.php`).
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Open **http://localhost/web/**. The first visit creates the `sis_db` database and the built-in super admin automatically.

The super admin's starting email and password are in `shared/config.php`. You must change the password at the first login.

## Modules

Every module has its own folder. They all share the same database and the `shared/` core, so they work as one system.

| # | Folder | Module | Pages |
| --- | --- | --- | --- |
| 1 | `1-accounts/` | Accounts and security | login, register (student sign-up), logout, account (change password), users (super admin: admins and logins), auth.php (login rules) |
| 2 | `2-student-records/` | Student records | dashboard (admin home), students (list and add), student (detail and edit), overview (student home) |
| 3 | `3-programs-courses/` | Programs and courses | courses (courses and prerequisites). Programs are managed on the Terms page. |
| 4 | `4-terms-scheduling/` | Terms and class scheduling | terms (terms, enrollment window, programs), sections (offer classes), section (meeting times, roster, grade entry), rooms (room and instructor timetable), schedule (student weekly schedule) |
| 5 | `5-enrollment/` | Enrollment | enroll (offerings, enroll, drop). The rules are in `shared/academics.php`. |
| 6 | `6-grades-records/` | Grades and academic records | records (grades by term, GWA, printable) |
| | `shared/` | Shared core (used by all) | bootstrap (database, sessions, helpers), config, ui (layout, logo, menus), academics (enrollment and schedule rules), css, js, favicon |
| | `database/` | Database | schema.sql, seed-demo.php (optional sample data) |

## Optional demo data

To load sample programs, courses, classes, and students into an **empty** database:

```
C:\xampp\php\php.exe C:\xampp\htdocs\web\database\seed-demo.php
```

Demo students log in with emails like `maria.santos@student.demo` and the password `Student123`.
