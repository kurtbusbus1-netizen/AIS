<?php
// Router for PHP's built-in web server (used by start.bat).
// Blocks private files (the database, internal PHP, docs), then lets PHP serve everything else normally.
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');

$private =
    str_starts_with($path, '/database/')                       // the SQLite file, schema, seed script
    || preg_match('#^/shared/.*\.php$#i', $path)               // internal PHP (config, bootstrap, smtp.local.php, ...)
    || $path === '/1-accounts/auth.php'
    || $path === '/router.php'
    || preg_match('#/\.#', $path)                              // dotfiles/dirs (.htaccess, .gitignore, ...)
    || preg_match('#\.(md|bat|sh|gs|pdf|sql|sqlite|sqlite-wal|sqlite-shm|log)$#i', $path)
    || preg_match('#\.local\.php$#i', $path);

if ($private) {
    http_response_code(403);
    exit('Forbidden');
}
return false;   // serve the requested file or run the requested PHP page
