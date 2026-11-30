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

## Accounts and roles

Everyone sees only their own work. The side menu changes with the role.

| Role | How the account is made | Can do |
| --- | --- | --- |
| Super admin | Built in | Everything the registrar does, plus staff accounts, roles, resetting two-factor login, the mail outbox |
| Registrar (`admin`) | Super admin creates it | Students, CSV import, documents, correction requests, holds, courses, curricula, classes, rooms, exams, enlistment schedule, registrations, terms, reports, audit log |
| Department chair | Super admin creates it, with a program | Approves grade sheets for their program, advises students, approves registrations, dean's list |
| Instructor | Super admin creates it | Enters and submits grades for their own classes, advises students, sees exam schedule |
| Cashier | Super admin creates it | Posts payments with OR numbers, places and clears Accounting holds |
| Student | Signs up on "Student sign up" (or imported, then signs up) | Enroll, waitlists, submit registration, COR and fees, schedule, exams, grades, checklist, transcript, documents, correction requests |

Demo staff (password `Staff123`, added automatically when the demo data is present): `prof.cruz@sis.demo` and `prof.reyes@sis.demo` (instructors), `chair.bsit@sis.demo` (BSIT chair), `cashier@sis.demo` (cashier).

**Security.** Every staff login needs two-factor login (Google Authenticator, Microsoft Authenticator, Authy). At first login staff scan a setup key; after that each login asks for the 6-digit code. Students may turn it on under My account. Everyone accepts the privacy notice (Data Privacy Act, RA 10173) once. Other protections: password reset by email (1-hour link), "Log out everywhere", automatic logout after 30 idle minutes, lockout per account and network (one student's typos never lock out a whole campus Wi-Fi), an audit log of every grade change, record edit, hold, payment and login.

Server settings (environment variables, optional):

| Variable | Effect |
| --- | --- |
| `SIS_STAFF_2FA=0` | Turn off required two-factor login for staff (only for demos). |
| `SIS_FORCE_HTTPS=1` | Redirect to HTTPS and send HSTS. Use this on the real server. |
| `SIS_DEBUG=1` | Show PHP errors on the page. Otherwise users see a friendly page with an error ID, and details go to `database/logs/`. |

## The 6 modules

| # | Folder | Module | Pages |
| --- | --- | --- | --- |
| 1 | `1-accounts/` | Accounts and security | login, twofactor, forgot, reset, privacy, export (student data download), register, account, users (staff and roles), audit (audit log), outbox (emails) |
| 2 | `2-student-records/` | Student records | dashboard (office queues), students, student (record, holds, adviser, curriculum, documents, status history), import (CSV), documents, document (secure download), requests (corrections), holds, advisees, overview (student home with to-do list) |
| 3 | `3-courses-grades/` | Courses and grades | courses, grades (instructor entry → chair approval → locked), records, transcript (with verification code), checklist, curricula, standing (dean's list, probation) |
| 4 | `4-classes-scheduling/` | Classes and scheduling | sections (offer, copy a term, publish), section, rooms (timetables and room seats), exams (midterm and final), schedule |
| 5 | `5-enrollment/` | Enrollment | enroll (staggered slots, holds, waitlist, submit registration), registrations (adviser approval, official enrollment with COR number), cor (Certificate of Registration and fees), windows (enlistment schedule), payments (cashier) |
| 6 | `6-terms-programs/` | Terms and programs | terms (calendar: add/drop and grade deadlines, fees, overload units, INC months, close term), reports (enrollment by program and year, classes, collections, CSV) |
| | `verify.php` | Public | Anyone can check a COR or transcript verification code |
| | `shared/` | Shared core | bootstrap, config, ui, academics (enrollment rules), portal (holds, slots, waitlist, fees, standing), migrate (database upgrades), css, js |
| | `database/` | Database | `sis.sqlite`, `uploads/` (student documents, never served directly), `logs/` |

## How enrollment works

1. The registrar publishes the term's class schedule and, optionally, sets enlistment slots (for example 4th years on day 1, 3rd years on day 2).
2. During their slot a student with no holds picks classes. Prerequisites, conflicts, unit limits (plus overload for graduating students) and seats are checked. A full class offers a waitlist; when someone drops, the first eligible student on it is enrolled automatically and emailed.
3. The student submits the registration. Their adviser approves it (or returns it with a note). Without an adviser it goes straight to the registrar.
4. The registrar officially enrolls the student, which issues a COR number. The COR shows the fee assessment and payments and has a verification code.

## Where grades come from

The instructor enters grades for their class under **Grades**, saves as they go, then presses **Submit for approval**. The department chair approves (which locks the sheet and emails students) or returns it. Students see a grade only after approval. To change an approved grade, the registrar enters a reason; the change is logged in the audit log and the student is emailed. An INC not completed within the term's allowed months becomes 5.00 automatically. Closing a term locks all its records.

## Handling 8,000 students

Tested with 8,000 students on Apache (XAMPP): 8,000 of 8,000 logged in and browsed with no errors, and 8,000 of 8,000 enrolled on "enrollment day" with 200 at the same moment, with no class over capacity. A 500-student rush for the last seats filled the class exactly. Use Apache (XAMPP) for real use; `start.bat` (PHP's built-in server) is for one person testing. SQLite is kept: writes wait and retry instead of failing, and enlistment slots spread the load.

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

## Before deploying

- In `shared/config.php`, remove `DEV_2FA_CODE` (or set it to `''`) so staff accounts only accept real authenticator app codes.
- **Email setup (Google Apps Script):** paste `SIS-mailer-Code.gs` into `script.google.com` (`Code.gs`) with `KEY` matching `apps_script_key` in `shared/smtp.local.php`, run `testSend` once to authorize Gmail, then **Deploy → New deployment → Web app** (**Execute as: Me**, **Who has access: Anyone**) and paste the `/exec` URL into `apps_script_url` in `shared/smtp.local.php` (or `SIS_APPS_SCRIPT_URL` / `SIS_APPS_SCRIPT_KEY`). `.demo` / `.local` addresses still go to the Mail outbox.
- Delete or deactivate the sample accounts listed above (`superadmin.demo@sis.demo`, `registrar@sis.demo`, etc.) and change the built-in `superadmin@sis.local` password.

To add the same sample data to another database (it keeps existing records and skips anything that already exists):

```
php database\seed-sample.php
```

## Colors

Every text and background color pair scores at least 12:1 contrast, the "Super" rating on coolors.co's contrast checker. Keep new colors at 12:1 or higher.
