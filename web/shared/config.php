<?php
// App settings.
return [
    // SQLite database file. It's created automatically the first time the app runs.
    // No MySQL or XAMPP needed. Keep it inside database/, which the web server never serves.
    'db' => [
        'path' => getenv('SIS_DB_PATH') ?: __DIR__ . '/../database/sis.sqlite',
    ],
    'app' => [
        'name'     => 'Student Information System',
        'school'   => 'College of Computer Studies',
        'timezone' => 'Asia/Manila',
    ],
    // Built-in super admin, created automatically the first time the site runs.
    // The password must be changed at the first login.
    'super_admin' => [
        'name'     => 'Super Admin',
        'email'    => 'superadmin@sis.local',
        'password' => 'ChangeMe123',
    ],
];
