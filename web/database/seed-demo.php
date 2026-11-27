<?php
// Optional: loads demo programs, terms, courses, classes, and students into an EMPTY database.
// Run from the project folder:
//   C:\xampp\php\php.exe C:\xampp\htdocs\web\database\seed-demo.php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$_SERVER['SCRIPT_NAME'] = '/cli';
require __DIR__ . '/../shared/bootstrap.php';
require __DIR__ . '/../shared/seed.php';

if ((int)q_val("SELECT COUNT(*) FROM students") || (int)q_val("SELECT COUNT(*) FROM courses")) {
    fwrite(STDERR, "The database already has students or courses. Demo data is only loaded into an empty database.\n");
    exit(1);
}

tx_begin();
seed_demo();
tx_commit();
echo "Demo data loaded into " . basename($CONFIG['db']['path']) . ".
";
echo "Demo students log in with emails like maria.santos@student.demo and the password Student123.\n";
