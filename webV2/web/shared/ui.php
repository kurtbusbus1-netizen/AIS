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
    ];
    return '<svg class="icon ' . $cls . '" viewBox="0 0 24 24" aria-hidden="true">' . ($p[$name] ?? '') . '</svg>';
}

function page_header(string $title, string $area = 'public'): void
{
    $u = current_user();
    $path = current_path();
    if (!$u) {
        $nav = '<a class="btn btn-red" href="' . url('1-accounts/login.php') . '">Log in ' . icon('login') . '</a>
                <a class="btn btn-red" href="' . url('1-accounts/register.php') . '">Student sign up ' . icon('arrow') . '</a>';
    } else {
        $nav = '<a class="header-link' . ($area !== 'public' && $path !== 'account.php' ? ' active' : '') . '" href="' . url(home_for($u)) . '">' . ($u['role'] === 'student' ? 'My portal' : 'Admin') . '</a>
                <a class="header-user' . ($path === 'account.php' ? ' active' : '') . '" href="' . url('1-accounts/account.php') . '" title="My account (' . e($u['email']) . ')">' . icon('user') . e(explode(' ', $u['name'])[0])
                . ($u['role'] !== 'student' ? ' <span class="role-tag">' . e(ROLE_LABELS[$u['role']]) . '</span>' : '') . '</a>
                <form method="post" action="' . url('1-accounts/logout.php') . '" class="inline">' . csrf_field() . '
                  <button class="btn btn-red" type="submit">' . icon('logout') . ' Log out</button></form>';
    }
    // Admins search student records from the header
    $search = ($u && $u['role'] !== 'student') ? '
          <form class="search" role="search" action="' . url('2-student-records/students.php') . '">
            ' . icon('search') . '
            <label class="sr-only" for="q">Search students</label>
            <input id="q" name="q" type="search" placeholder="Search students by name or number" value="' . e($_GET['q'] ?? '') . '" autocomplete="off">
          </form>' : '';
    ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title) ?> | <?= e(app_name()) ?></title>
  <link rel="icon" href="<?= url('shared/favicon.svg') ?>" type="image/svg+xml">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700;800&family=Barlow:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= url('shared/css/styles.css') ?>">
</head>
<body class="area-<?= e($area) ?>">
  <header class="site-header">
    <div class="wrap">
      <?php // Logged in: the logo goes to that account's dashboard. Guests: the front page. ?>
      <a class="brand" href="<?= url($u ? home_for($u) : 'index.php') ?>" aria-label="<?= e(app_name()) ?> <?= $u ? 'dashboard' : 'home' ?>">
        <?= logo_svg(40) ?>
        <span class="brand-text"><strong>Student Information System</strong><small><b>SIS</b> · <?= e(school_name()) ?></small></span>
      </a>
      <?= $search ?>
      <nav class="header-actions" aria-label="Main"><?= $nav ?></nav>
    </div>
  </header>
  <?php
    if ($area === 'admin') {
        $items = [
            '2-student-records/dashboard.php' => 'Dashboard', '2-student-records/students.php' => 'Students',
            '3-courses-grades/courses.php' => 'Courses and grades',
            '4-classes-scheduling/sections.php' => 'Classes and schedules', '6-terms-programs/terms.php' => 'Terms and programs',
        ];
        if ($u && $u['role'] === 'super_admin') $items['1-accounts/users.php'] = 'Accounts';
        subnav($items, $path);
    }
    if ($area === 'student') subnav([
        '2-student-records/overview.php' => 'Overview', '5-enrollment/enroll.php' => 'Enrollment',
        '4-classes-scheduling/schedule.php' => 'Schedule', '3-courses-grades/records.php' => 'Grades',
    ], $path);
    $flashes = take_flashes();
    if ($flashes) {
        echo '<div class="wrap flash-wrap">';
        foreach ($flashes as [$type, $msg]) echo '<div class="notice ' . ($type === 'error' ? 'bad' : ($type === 'info' ? 'info' : 'ok')) . '" role="status">' . e($msg) . '</div>';
        echo '</div>';
    }
    echo '<main id="main">';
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
    echo '<section class="dash-hero"><div class="wrap"><div><h1><span class="gold">' . e($gold) . '</span> ' . e($rest) . '</h1>'
        . ($sub ? '<p>' . e($sub) . '</p>' : '') . '</div>' . ($actions ? '<div class="hero-actions">' . $actions . '</div>' : '') . '</div></section>';
}

/** Sub-tabs under the "Courses and grades" menu tab. Courses live in module 3, grade entry in module 6. */
function courses_grades_tabs(string $active): void
{
    $tabs = ['courses' => ['3-courses-grades/courses.php', 'Courses'], 'grades' => ['3-courses-grades/grades.php', 'Grades']];
    echo '<div class="panel overlap sub-tabs"><nav class="tabs" aria-label="Courses and grades">';
    foreach ($tabs as $key => [$href, $label]) {
        echo '<a class="tab' . ($key === $active ? ' active" aria-current="page' : '') . '" href="' . url($href) . '">' . e($label) . '</a>';
    }
    echo '</nav></div>';
}

function page_footer(): void
{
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
  <script src="<?= url('shared/js/app.js') ?>"></script>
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
