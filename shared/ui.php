<?php
// Shared layout pieces: logo, icons, header, footer, sub-navigation.

/**
 * SIS badge logo (designed in Canva, redrawn as SVG): a rounded square holding a graduation cap,
 * an open book with circuit lines, and gold data pixels. The white tile keeps it readable on any background.
 */
function logo_svg(int $size = 40, bool $onDark = true): string
{
    return <<<SVG
<svg class="logo" width="{$size}" height="{$size}" viewBox="0 0 48 48" aria-hidden="true">
  <rect x="2" y="2" width="44" height="44" rx="10" fill="#ffffff" stroke="#750113" stroke-width="3"/>
  <path d="M24 8.5 39 14.6 24 20.7 9 14.6Z" fill="#750113"/>
  <path d="M15.2 17.4v4.4c0 2 3.9 3.6 8.8 3.6s8.8-1.6 8.8-3.6v-4.4L24 21Z" fill="#750113"/>
  <path d="M36 15.6v5.6" stroke="#ffc72c" stroke-width="1.6" stroke-linecap="round"/>
  <circle cx="36" cy="22.4" r="1.5" fill="#ffc72c"/>
  <rect x="38.8" y="18.2" width="2.2" height="2.2" fill="#ffc72c"/>
  <rect x="41.2" y="20.4" width="2.2" height="2.2" fill="#ffc72c"/>
  <rect x="38.8" y="22.6" width="2.2" height="2.2" fill="#ffc72c"/>
  <path d="M9.5 27.5c4.4-1.6 9.4-1.2 14.5 1.7 5.1-2.9 10.1-3.3 14.5-1.7M9.5 31.2c4.4-1.6 9.4-1.2 14.5 1.7 5.1-2.9 10.1-3.3 14.5-1.7M24 29.2v8.4" fill="none" stroke="#750113" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
  <path d="M19.5 34.6v3.6M24 37.6v1.6M28.5 34.6v3.6" stroke="#750113" stroke-width="1.6" stroke-linecap="round"/>
  <circle cx="19.5" cy="39.6" r="1.5" fill="none" stroke="#750113" stroke-width="1.3"/>
  <circle cx="24" cy="40.6" r="1.5" fill="none" stroke="#750113" stroke-width="1.3"/>
  <circle cx="28.5" cy="39.6" r="1.5" fill="none" stroke="#750113" stroke-width="1.3"/>
</svg>
SVG;
}

function icon(string $name, string $cls = ''): string
{
    static $p = [
        'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'pin' => '<path d="M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/>',
        'arrow' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'left' => '<path d="m15 6-6 6 6 6"/>',
        'right' => '<path d="m9 6 6 6-6 6"/>',
        'share' => '<circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.6 13.5 6.8 4M15.4 6.5l-6.8 4"/>',
        'filter' => '<path d="M4 6h16M7 12h10M10 18h4"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'users' => '<circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0M16 4a4 4 0 0 1 0 8M22 21a7 7 0 0 0-4-6.3"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'x' => '<path d="M6 6l12 12M18 6 6 18"/>',
        'check' => '<path d="m5 12 5 5 9-10"/>',
        'trash' => '<path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/>',
        'download' => '<path d="M12 4v11M7 10l5 5 5-5M5 20h14"/>',
        'ticket' => '<path d="M3 8a2 2 0 0 0 0 4v4h18v-4a2 2 0 0 1 0-4V4H3z"/><path d="M13 4v16"/>',
        'pause' => '<path d="M8 5v14M16 5v14"/>',
        'play' => '<path d="m7 4 13 8-13 8z"/>',
        'login' => '<path d="M10 17l5-5-5-5M15 12H3M14 3h6v18h-6"/>',
        'logout' => '<path d="M14 17l5-5-5-5M19 12H8M10 3H4v18h6"/>',
        'edit' => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13 7 4 4"/>',
        'book' => '<path d="M4 5c3-1.5 5.5-1.3 8 .5 2.5-1.8 5-2 8-.5v14c-3-1.5-5.5-1.3-8 .5-2.5-1.8-5-2-8-.5Z"/><path d="M12 5.5V20"/>',
        'cap' => '<path d="M2 9l10-5 10 5-10 5z"/><path d="M6 11v5c3 2 9 2 12 0v-5M22 9v6"/>',
        'grid' => '<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/>',
        'print' => '<path d="M7 9V3h10v6M7 17H4v-7h16v7h-3"/><rect x="7" y="14" width="10" height="7"/>',
        'key' => '<circle cx="8" cy="15" r="4"/><path d="m11 12 9-9M17 6l3 3M15 8l2 2"/>',
        'shield' => '<path d="M12 3 20 6v6c0 5-3.5 8.5-8 9.5C7.5 20.5 4 17 4 12V6Z"/>',
        'refresh' => '<path d="M20 11a8 8 0 0 0-14.6-4.5L4 8M4 4v4h4M4 13a8 8 0 0 0 14.6 4.5L20 16M20 20v-4h-4"/>',
        'dashboard' => '<rect x="3" y="3" width="7" height="9" rx="1.6"/><rect x="14" y="3" width="7" height="5" rx="1.6"/><rect x="14" y="12" width="7" height="9" rx="1.6"/><rect x="3" y="16" width="7" height="5" rx="1.6"/>',
        'layers' => '<path d="m12 3 9 5-9 5-9-5z"/><path d="m3 13 9 5 9-5"/>',
        'door' => '<path d="M5 21V4a1 1 0 0 1 1-1h9l4 2v16"/><path d="M3 21h18M12 12h.01"/>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h10"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2.5v2M12 19.5v2M4.6 4.6 6 6M18 18l1.4 1.4M2.5 12h2M19.5 12h2M4.6 19.4 6 18M18 6l1.4-1.4"/>',
        'moon' => '<path d="M20.5 13.2A8.5 8.5 0 1 1 10.8 3.5a6.6 6.6 0 0 0 9.7 9.7z"/>',
        'panel' => '<rect x="3" y="4" width="18" height="16" rx="2.6"/><path d="M9 4v16"/>',
        'qr' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3zM20 14v.01M14 20h.01M17 20h4v-3"/>',
        'mod-projects' => '<rect x="7" y="2.5" width="6" height="3" rx="1"/><path d="M7 4H5a1.8 1.8 0 0 0-1.8 1.8v13.4A1.8 1.8 0 0 0 5 21h6.2M13 4h2a1.8 1.8 0 0 1 1.8 1.8v4.7"/><path d="M5.8 8.7l1 1 1.8-1.9M10.4 9h4M5.8 12.7l1 1 1.8-1.9M10.4 13h3M5.8 16.7l1 1 1.8-1.9M10.4 17h1.4"/><circle cx="17.3" cy="17.3" r="3.4" fill="var(--tt-bg)" stroke="none"/><circle cx="17.3" cy="17.3" r="2.7"/><circle cx="17.3" cy="17.3" r="1"/><path d="M17.3 13.4v1.1M17.3 20.1v1.1M13.4 17.3h1.1M20.1 17.3h1.1M14.5 14.5l.8.8M19.3 19.3l.8.8M20.1 14.5l-.8.8M15.3 19.3l-.8.8"/>',
        'mod-syllabus' => '<rect x="3" y="5" width="4.2" height="14.5" rx="0.8"/><path d="M3 8h4.2M3 16.5h4.2"/><path d="M7.2 5V3.5h4.4v16H7.2"/><path d="M9.4 7.5v6"/><path d="M11.6 6.5h4.1v13h-4.1"/><path d="M13.2 9.5h1M13.2 11.5h1"/><path d="M15.7 8h2.6v6"/><path d="M13.2 17.4l2.4 2.4 4.9-5.2" stroke="var(--tt-bg)" stroke-width="4.2"/><path d="M13.2 17.4l2.4 2.4 4.9-5.2" stroke-width="2.1"/>',
        'mod-gradebook' => '<path d="M2.5 5.5A1.5 1.5 0 0 1 4 4h6.5c.8 0 1.5.7 1.5 1.5v13.5c0-.6-.7-1-1.5-1H4a1.5 1.5 0 0 1-1.5-1.5V5.5z"/><path d="M21.5 5.5A1.5 1.5 0 0 0 20 4h-6.5c-.8 0-1.5.7-1.5 1.5v13.5c0-.6.7-1 1.5-1H20a1.5 1.5 0 0 0 1.5-1.5V5.5z"/><path d="M5 8h4.2M5 11h4.2M5 14h3.2"/><path d="M14.2 8l1 1 1.8-1.8M14.2 11.4l1 1 1.8-1.8"/><path d="M15.4 16.8l5-5 1.7 1.7-5 5-2.2.5.5-2.2z" fill="var(--tt-bg)" stroke="var(--tt-bg)" stroke-width="3.2"/><path d="M15.4 16.8l5-5 1.7 1.7-5 5-2.2.5.5-2.2z" fill="var(--tt-bg)"/>',
    ];
    return '<svg class="icon ' . $cls . '" viewBox="0 0 24 24" aria-hidden="true">' . ($p[$name] ?? '') . '</svg>';
}

/** Side-rail navigation, grouped by the system's 6 modules. Each entry: [path, label, icon]. */
function rail_items(array $u): array
{
    $mine = [['1-accounts/account.php', 'My account', 'user']];
    switch ($u['role']) {
        case 'student':
            return [
                'Attendance' => [['7-attendance/my.php', 'My attendance', 'qr'], ['7-attendance/checkin.php', 'Check in', 'check']],
                'Student records' => [['2-student-records/overview.php', 'My portal', 'dashboard'], ['2-student-records/documents.php', 'My documents', 'panel'], ['2-student-records/requests.php', 'Correction requests', 'edit']],
                'Enrollment' => [['5-enrollment/enroll.php', 'Enroll in classes', 'plus'], ['5-enrollment/cor.php', 'Registration and fees', 'ticket']],
                'Classes and scheduling' => [['4-classes-scheduling/schedule.php', 'My schedule', 'clock'], ['4-classes-scheduling/exams.php', 'Exam schedule', 'calendar']],
                'Courses and grades' => [['3-courses-grades/records.php', 'My grades', 'cap'], ['3-courses-grades/checklist.php', 'Curriculum checklist', 'check'], ['3-courses-grades/transcript.php', 'Transcript', 'print']],
                'Faculty evaluation' => [['7-faculty-evaluation/evaluate.php', 'Evaluate my instructors', 'check']],
                'Accounts' => $mine,
            ];
        case 'instructor':
            return [
                'Attendance' => [['7-attendance/attendance.php', 'QR attendance', 'qr']],
                'Courses and grades' => [['3-courses-grades/grades.php', 'My classes and grades', 'cap']],
                'Student records' => [['2-student-records/advisees.php', 'My advisees', 'users']],
                'Classes and scheduling' => [['4-classes-scheduling/exams.php', 'Exam schedule', 'calendar']],
                'Faculty evaluation' => [['7-faculty-evaluation/results.php', 'My evaluations', 'grid']],
                'Accounts' => $mine,
            ];
        case 'chair':
            return [
                'Attendance' => [['7-attendance/attendance.php', 'QR attendance', 'qr']],
                'Courses and grades' => [['3-courses-grades/grades.php', 'Grades to approve', 'cap'], ['3-courses-grades/standing.php', "Standing and dean's list", 'layers']],
                'Student records' => [['2-student-records/advisees.php', 'My advisees', 'users']],
                'Enrollment' => [['5-enrollment/registrations.php', 'Registrations', 'ticket']],
                'Classes and scheduling' => [['4-classes-scheduling/rooms.php', 'Rooms and instructors', 'door'], ['4-classes-scheduling/exams.php', 'Exam schedule', 'calendar']],
                'Faculty evaluation' => [['7-faculty-evaluation/results.php', 'Faculty evaluations', 'grid']],
                'Accounts' => $mine,
            ];
        case 'cashier':
            return [
                'Enrollment' => [['5-enrollment/payments.php', 'Payments', 'ticket']],
                'Student records' => [['2-student-records/holds.php', 'Holds', 'pause']],
                'Accounts' => $mine,
            ];
    }
    $accounts = [['1-accounts/audit.php', 'Audit log', 'shield'], ['1-accounts/account.php', 'My account', 'user']];
    if ($u['role'] === 'super_admin') array_unshift($accounts, ['1-accounts/users.php', 'Staff accounts', 'key'], ['1-accounts/outbox.php', 'Mail outbox', 'share']);
    return [
        'Attendance' => [['7-attendance/attendance.php', 'QR attendance', 'qr']],
        'Student records' => [['2-student-records/dashboard.php', 'Dashboard', 'dashboard'], ['2-student-records/students.php', 'Students', 'users'], ['2-student-records/documents.php', 'Documents', 'panel'], ['2-student-records/requests.php', 'Correction requests', 'edit'], ['2-student-records/holds.php', 'Holds', 'pause']],
        'Courses and grades' => [['3-courses-grades/courses.php', 'Courses', 'book'], ['3-courses-grades/grades.php', 'Grades', 'cap'], ['3-courses-grades/curricula.php', 'Curricula', 'grid'], ['3-courses-grades/standing.php', "Standing and dean's list", 'layers']],
        'Classes and scheduling' => [['4-classes-scheduling/sections.php', 'Classes and schedules', 'calendar'], ['4-classes-scheduling/rooms.php', 'Rooms and instructors', 'door'], ['4-classes-scheduling/exams.php', 'Exam schedule', 'clock']],
        'Enrollment' => [['5-enrollment/registrations.php', 'Registrations', 'ticket'], ['5-enrollment/windows.php', 'Enlistment schedule', 'clock'], ['5-enrollment/payments.php', 'Payments', 'download']],
        'Terms and programs' => [['6-terms-programs/terms.php', 'Terms and programs', 'layers'], ['6-terms-programs/reports.php', 'Reports', 'grid']],
        'Faculty evaluation' => [['7-faculty-evaluation/manage.php', 'Periods and questions', 'edit'], ['7-faculty-evaluation/results.php', 'Results', 'grid']],
        'Accounts' => $accounts,
    ];
}

/** The layered wave background (after GC-LAMP's login), drawn in the SIS reds. Decorative only. */
function wave_bg(string $cls = ''): string
{
    return '<div class="waves ' . $cls . '" aria-hidden="true"><svg viewBox="0 0 1600 900" preserveAspectRatio="xMidYMid slice">'
        . '<path class="w1" d="M690 900C640 640 760 330 1010 240C1200 175 1400 200 1470 150C1482 92 1470 40 1460 0H1600V900Z"/>'
        . '<path class="w2" d="M1050 900C1020 720 1150 560 1320 430C1460 322 1540 160 1600 60V900Z"/>'
        . '<path class="w3" d="M1462 0C1482 120 1470 172 1458 188C1520 172 1570 152 1600 140V0Z"/>'
        . '<path class="w4" d="M0 760C90 720 170 740 230 800C270 840 300 870 310 900H0Z"/>'
        . '</svg></div>';
}

function area_for(array $u): string { return $u['role'] === 'student' ? 'student' : 'admin'; }

function user_initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $first = $parts[0] ?? ''; $last = count($parts) > 1 ? end($parts) : '';
    return strtoupper(mb_substr($first, 0, 1) . mb_substr($last, 0, 1));
}

function page_header(string $title, string $area = 'public'): void
{
    $u = current_user();
    $path = current_path();
    $inApp = $u && $area !== 'public';
    $GLOBALS['__sis_in_app'] = $inApp;
    ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title) ?> | <?= e(app_name()) ?></title>
  <link rel="icon" href="<?= url('shared/favicon.svg') ?>" type="image/svg+xml">
  <script>
    // Apply the saved theme before the page paints, so dark mode never flashes white.
    (function () { var d = document.documentElement; d.dataset.theme = localStorage.getItem("sis-theme") || "light"; d.dataset.design = "3"; })();
  </script>
  <link rel="preload" href="<?= url('shared/fonts/manrope-latin.woff2') ?>" as="font" type="font/woff2" crossorigin>
  <link rel="stylesheet" href="<?= url('shared/css/styles.css') ?>?v=7">
<?php foreach (['shared', 'design-3-aurora'] as $css): ?>
  <link rel="stylesheet" href="<?= url('shared/css/designs/' . $css . '.css') ?>?v=3">
<?php endforeach; ?>
</head>
<body class="area-<?= e($area) ?><?= $inApp ? ' in-app' : '' ?>">
<a class="skip" href="#main">Skip to content</a>
<?php if ($inApp):
    $parents = ['student.php' => 'students.php', 'section.php' => 'sections.php'];
    $current = $parents[$path] ?? $path;
    $isStaff = in_array($u['role'], ['admin', 'super_admin'], true);   // the student search is for the registrar's office
?>
<?= wave_bg('app-waves') ?>
<div class="app" id="app">
  <aside class="rail" id="rail" aria-label="Main navigation">
    <a class="rail-brand" href="<?= url(home_for($u)) ?>" aria-label="<?= e(app_name()) ?> home">
      <?= logo_svg(40) ?>
      <span><b>SIS</b><small><?= e(school_name()) ?></small></span>
    </a>
    <nav class="rail-nav">
      <?php foreach (rail_items($u) as $group => $items): $groupOn = in_array($current, array_map(fn($i) => basename($i[0]), $items), true); ?>
        <div class="nav-sec<?= $groupOn ? ' is-current' : '' ?>">
        <div class="nav-group"><?= e($group) ?></div>
        <div class="nav-sec-items">
        <?php foreach ($items as [$href, $label, $ico]): $on = basename($href) === $current; ?>
          <a class="nav-item" href="<?= url($href) ?>"<?= $on ? ' aria-current="page"' : '' ?>><?= icon($ico) ?><span><?= e($label) ?></span></a>
        <?php endforeach; ?>
        </div></div>
      <?php endforeach; ?>
    </nav>
    <div class="rail-foot">
      <button class="nav-item" type="button" data-theme-toggle><?= icon('moon') ?><span data-theme-label>Dark mode</span></button>
      <form method="post" action="<?= url('1-accounts/logout.php') ?>" class="inline"><?= csrf_field() ?>
        <button class="nav-item" type="submit"><?= icon('logout') ?><span>Log out</span></button></form>
    </div>
  </aside>
  <div class="scrim" data-rail-close hidden></div>
  <div class="main">
    <header class="topbar">
      <button class="icon-btn only-mobile" type="button" data-rail-open aria-label="Open menu" aria-controls="rail"><?= icon('menu') ?></button>
      <?php if ($isStaff): ?>
      <form class="search" role="search" action="<?= url('2-student-records/students.php') ?>">
        <?= icon('search') ?>
        <label class="sr-only" for="q">Search students</label>
        <input id="q" name="q" type="search" placeholder="Search students by name or number" value="<?= e($_GET['q'] ?? '') ?>" autocomplete="off">
      </form>
      <?php else: ?>
      <span class="top-title"><?= e($title) ?></span>
      <?php endif; ?>
      <div class="top-actions">
        <button class="icon-btn" type="button" data-theme-toggle aria-label="Switch to dark mode"><?= icon('moon') ?></button>
        <a class="profile-chip<?= $path === 'account.php' ? ' active' : '' ?>" href="<?= url('1-accounts/account.php') ?>" title="My account (<?= e($u['email']) ?>)">
          <span class="avatar sm"><?= e(user_initials($u['name'])) ?></span>
          <span class="who"><b><?= e($u['name']) ?></b><small><?= e(ROLE_LABELS[$u['role']] ?? 'Student') ?></small></span>
        </a>
      </div>
    </header>
<?php else: ?>
  <header class="site-header">
    <div class="wrap">
      <a class="brand" href="<?= url($u ? home_for($u) : 'index.php') ?>" aria-label="<?= e(app_name()) ?> <?= $u ? 'dashboard' : 'home' ?>">
        <?= logo_svg(40) ?>
        <span class="brand-text"><strong>Student Information System</strong><small><b>SIS</b> · <?= e(school_name()) ?></small></span>
      </a>
      <nav class="header-actions" aria-label="Main">
        <?php if ($u): ?>
          <a class="btn btn-ghost-light" href="<?= url(home_for($u)) ?>"><?= $u['role'] === 'student' ? 'My portal' : 'Staff portal' ?></a>
          <form method="post" action="<?= url('1-accounts/logout.php') ?>" class="inline"><?= csrf_field() ?><button class="btn btn-red" type="submit"><?= icon('logout') ?> Log out</button></form>
        <?php else: ?>
          <a class="btn btn-ghost-light<?= $path === 'login.php' ? ' active' : '' ?>" href="<?= url('1-accounts/login.php') ?>"><?= icon('login') ?> Log in</a>
          <a class="btn btn-gold" href="<?= url('1-accounts/register.php') ?>">Student sign up <?= icon('arrow') ?></a>
        <?php endif; ?>
        <button class="icon-btn on-dark" type="button" data-theme-toggle aria-label="Switch to dark mode"><?= icon('moon') ?></button>
      </nav>
    </div>
  </header>
<?php endif;
    $flashes = take_flashes();
    if ($flashes) {
        echo '<div class="wrap flash-wrap">';
        foreach ($flashes as [$type, $msg]) echo '<div class="notice ' . ($type === 'error' ? 'bad' : ($type === 'info' ? 'info' : 'ok')) . '" role="status">' . e($msg) . '</div>';
        echo '</div>';
    }
    echo '<main id="main" tabindex="-1">';
}

function subnav(array $items, string $current): void
{
    // Pages that belong under a parent tab (matched by file name, which is unique across modules)
    $parents = ['student.php' => 'students.php', 'section.php' => 'sections.php', 'rooms.php' => 'sections.php', 'grades.php' => 'courses.php'];
    $current = $parents[$current] ?? $current;
    echo '<nav class="subnav" aria-label="Section"><div class="wrap">';
    foreach ($items as $path => $label) {
        $active = basename($path) === $current ? ' class="active" aria-current="page"' : '';
        echo '<a href="' . url($path) . '"' . $active . '>' . e($label) . '</a>';
    }
    echo '</div></nav>';
}

function page_hero(string $gold, string $rest, string $sub = '', string $actions = ''): void
{
    echo '<div class="wrap"><section class="dash-hero"><div><h1><span class="gold">' . e($gold) . '</span> ' . e($rest) . '</h1>'
        . ($sub ? '<p>' . e($sub) . '</p>' : '') . '</div>' . ($actions ? '<div class="hero-actions">' . $actions . '</div>' : '') . '</section></div>';
}

/** Sub-tabs under the "Courses and grades" menu tab. Courses live in module 3, grade entry in module 6. */
function courses_grades_tabs(string $active): void
{
    $tabs = ['courses' => ['3-courses-grades/courses.php', 'Courses'], 'grades' => ['3-courses-grades/grades.php', 'Grades'], 'curricula' => ['3-courses-grades/curricula.php', 'Curricula'], 'standing' => ['3-courses-grades/standing.php', 'Standing']];
    echo '<div class="panel overlap sub-tabs"><nav class="tabs" aria-label="Courses and grades">';
    foreach ($tabs as $key => [$href, $label]) {
        echo '<a class="tab' . ($key === $active ? ' active" aria-current="page' : '') . '" href="' . url($href) . '">' . e($label) . '</a>';
    }
    echo '</nav></div>';
}

function page_footer(): void
{
    if (!empty($GLOBALS['__sis_in_app'])) {
        ?>
    </main>
    <footer class="app-footer"><span>&copy; <?= date('Y') ?> <?= e(school_name()) ?></span><span>Student Information System</span></footer>
  </div>
</div>
  <div class="toast" role="status" aria-live="polite"></div>
  <script src="<?= url('shared/js/app.js') ?>?v=3"></script>
</body>
</html>
        <?php
        return;
    }
    ?>
  </main>
  <footer class="site-footer">
    <div class="wrap">
      <div class="footer-grid">
        <div>
          <a class="footer-brand" href="<?= url('index.php') ?>"><?= logo_svg(36, false) ?><h3>Student Information System</h3></a>
          <p style="margin-top:14px;max-width:320px">Academic records, enrollment, and class schedules for <?= e(school_name()) ?>.</p>
        </div>
        <div><h3>Students</h3><ul><li><a href="<?= url('5-enrollment/enroll.php') ?>">Enrollment</a></li><li><a href="<?= url('4-classes-scheduling/schedule.php') ?>">Class schedule</a></li><li><a href="<?= url('3-courses-grades/records.php') ?>">Grades</a></li></ul></div>
        <div><h3>Accounts</h3><ul><li><a href="<?= url('1-accounts/login.php') ?>">Log in</a></li><li><a href="<?= url('1-accounts/register.php') ?>">Student sign up</a></li><li><a href="<?= url('1-accounts/account.php') ?>">Change password</a></li></ul></div>
        <div><h3>Staff</h3><ul><li><a href="<?= url('2-student-records/dashboard.php') ?>">Admin dashboard</a></li><li><a href="<?= url('2-student-records/students.php') ?>">Student records</a></li></ul></div>
      </div>
      <div class="footer-bottom"><span>&copy; <?= date('Y') ?> <?= e(school_name()) ?></span><span>Student Information System</span></div>
    </div>
  </footer>
  <div class="toast" role="status" aria-live="polite"></div>
  <script src="<?= url('shared/js/app.js') ?>?v=3"></script>
</body>
</html>
    <?php
}

function render_error(int $code, string $msg): never
{
    http_response_code($code);
    page_header('Error');
    echo '<div class="wrap" style="padding:80px 24px;text-align:center"><h1 class="section-title">' . e($msg) . '</h1><p><a class="btn btn-red" href="' . url('index.php') . '">Go to the home page</a></p></div>';
    page_footer();
    exit;
}

function select_options(array $opts, $selected): string
{
    $h = '';
    foreach ($opts as $v => $label) $h .= '<option value="' . e($v) . '"' . ((string)$v === (string)$selected ? ' selected' : '') . '>' . e($label) . '</option>';
    return $h;
}

function date_badge(string $dt): string
{
    return '<div class="date-badge"><b>' . strtoupper(date('M', strtotime($dt))) . '</b><span>' . date('d', strtotime($dt)) . '</span></div>';
}

/** Shared Aurora 6-digit verification card (used by staff 2FA and student email verification). */
function auth_code_page(array $o): void
{
    page_header($o['page_title']);
    ?>
<section class="auth">
  <?= wave_bg() ?>
  <div class="wrap">
   <div class="auth-shell">
    <div class="auth-copy">
      <?= logo_svg(64) ?>
      <h1><span class="gold"><?= e($o['hero_gold']) ?></span> <?= e($o['hero_rest']) ?></h1>
      <p><?= e($o['hero_sub']) ?></p>
    </div>
    <div class="auth-card">
      <h2>Enter your code</h2>
      <p class="muted"><?= e($o['email']) ?></p>
      <?php if (!empty($o['error'])): ?><div class="notice bad"><?= e($o['error']) ?></div><?php endif; ?>
      <?php if (!empty($o['info'])): ?><div class="notice ok"><?= e($o['info']) ?></div><?php endif; ?>
      <form method="post" novalidate>
        <?= csrf_field() ?><?= $o['hidden'] ?? '' ?>
        <div class="field"><label for="code">6-digit code</label><input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" pattern="[0-9 ]*" required autofocus style="font-family:var(--mono);font-size:22px;letter-spacing:.3em"></div>
        <button class="btn btn-red btn-lg" type="submit">Verify <?= icon('arrow') ?></button>
      </form>
      <div class="auth-switch"><?= $o['footer_html'] ?></div>
    </div>
   </div>
  </div>
</section>
    <?php
    page_footer();
}
