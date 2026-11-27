# Student Information System

PHP + SQLite system for student records, enrollment, class schedules, and grades. No XAMPP or MySQL needed.

## How to run

1. Double-click **`start.bat`** in this folder.
2. Your browser opens **http://localhost:8080**. Keep the black window open while you use the app; close it to stop.

`start.bat` uses XAMPP's `php.exe` if it's installed (the XAMPP control panel isn't needed), otherwise any PHP 8.1+ on your PATH. If you have neither, install PHP from https://windows.php.net/download/ first.

From VS Code: open this folder, then run `.\start.bat` in the terminal.

## First login

- Super admin email: `superadmin@sis.local`
- Starting password: `ChangeMe123` (set in `shared/config.php`)

You must choose a new password at the first login. If the database already has accounts, use the password that was set.

## Accounts

| Role | How the account is made | Can do |
| --- | --- | --- |
| Super admin | Built in | Everything admins do, plus create admins and reset or deactivate any login (Accounts tab) |
| Admin (registrar) | Created by a super admin | Students, courses, terms, classes and schedules, enrollment, grades |
| Student | Signs up on "Student sign up" | Enroll, see their weekly schedule, view grades and GWA |

Student numbers are assigned automatically (`YYYY-00001`).

## The 6 modules

Each module has its own folder: Accounts, Student records, Courses and grades, Classes and scheduling, Enrollment, and Terms and programs. The Courses and grades tab has a Courses sub-tab and a Grades sub-tab. All of them share the same database and the `shared/` core.

| # | Folder | Module | Pages |
| --- | --- | --- | --- |
| 1 | `1-accounts/` | Accounts and security | login, register (student sign-up), logout, account (change password), users (super admin accounts), auth.php (login rules) |
| 2 | `2-student-records/` | Student records | dashboard (admin home), students (list, add), student (detail, edit), overview (student home) |
| 3 | `3-courses-grades/` | Courses and grades | courses (courses and prerequisites), grades (admin grade entry: every class with progress, and a grade sheet per class), records (student grades by term, GWA, printable) |
| 4 | `4-classes-scheduling/` | Classes and scheduling | sections (offer classes), section (meeting times, roster), rooms (room and instructor timetable), schedule (student weekly schedule) |
| 5 | `5-enrollment/` | Enrollment | enroll (offerings, enroll, drop). Rules are in `shared/academics.php`. |
| 6 | `6-terms-programs/` | Terms and programs | terms (terms, enrollment window, programs) |
| | `shared/` | Shared core | bootstrap (database, sessions, helpers), config, ui (layout, logo, menus), academics (enrollment and schedule rules), css, js |
| | `database/` | Database | `sis.sqlite` (the data), `schema.sql`, `seed-demo.php` |

## Where grades come from

Admins enter final grades under **Courses and grades → Grades**: pick a class, choose each student's grade, press **Save grades**, then press it again when it asks "Are you sure?". You go back to the class list afterwards. Grades can also be entered on a class's roster or on a student's page. Students see them on their **Grades** page with term and cumulative GWA.

## Database

All data is in `database/sis.sqlite`. To start fresh, close `start.bat`, delete `sis.sqlite`, and start again: a new empty database with the built-in super admin is created automatically.

To view the data, use **DB Browser for SQLite** (free) or a VS Code SQLite extension.

### Sample data

The included `sis.sqlite` already has sample data: 4 programs, 16 courses, 22 students, and 20 classes for the current term. No grades yet: the current term is the first one, so admins enter grades as the term goes on.

Sample logins:

| Role | Name | Email | Password |
| --- | --- | --- | --- |
| Super admin | Rosa Lopez | `superadmin.demo@sis.demo` | `SuperAdmin123` |
| Admin (registrar) | Ana Cruz | `registrar@sis.demo` | `Admin123` |
| Admin (records officer) | Ben Ramos | `records@sis.demo` | `Admin123` |
| Student | Maria Santos (BSIT, year 2) | `maria.santos@student.demo` | `Student123` |
| Student | John Dela Cruz (BSIT, year 2) | `john.delacruz@student.demo` | `Student123` |
| Student | Paolo Garcia (BSCS, year 2) | `paolo.garcia@student.demo` | `Student123` |
| Student | Kim Navarro (BSEMC, year 1) | `kim.navarro@student.demo` | `Student123` |
| Student | Lea Mendoza (BSIT, year 1) | `lea.mendoza@student.demo` | `Student123` |
| Student | Andrea Villanueva (BSIS, year 1) | `andrea.villanueva@student.demo` | `Student123` |

These are sample passwords for testing. Delete or deactivate these accounts (super admin → Accounts) before using the system for real.

To add the same sample data to another database (it keeps existing records and skips anything that already exists):

```
php database\seed-sample.php
```

## Colors

Every text and background color pair scores at least 12:1 contrast, the "Super" rating on coolors.co's contrast checker. Keep new colors at 12:1 or higher.
