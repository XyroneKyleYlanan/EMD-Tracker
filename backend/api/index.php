<?php

/*
 * The online version starts here, on Vercel. On a computer (start.command,
 * start.bat, office mode) this file isn't used.
 *
 * Vercel lets the app write only to /tmp, and empties it all the time, so only
 * Laravel's working files live there (LARAVEL_STORAGE_PATH=/tmp/storage).
 * Uploaded files and backups go to the private storage (FILESYSTEM_DISK=s3).
 */

$storage = getenv('LARAVEL_STORAGE_PATH') ?: '/tmp/storage';
foreach (['app/private', 'app/public', 'framework/cache/data', 'framework/views', 'logs', 'fonts'] as $dir) {
    if (! is_dir("{$storage}/{$dir}")) {
        mkdir("{$storage}/{$dir}", 0755, true);
    }
}

// Vercel installs the add-ons without making Laravel's list of them, so Laravel
// makes it on the first request, in the one folder it may write to.
foreach (['APP_PACKAGES_CACHE' => 'packages.php', 'APP_SERVICES_CACHE' => 'services.php'] as $name => $file) {
    $_ENV[$name] = $_SERVER[$name] = "{$storage}/framework/{$file}";
    putenv("{$name}={$_ENV[$name]}");
}

// The database requires an encrypted connection; its certificate comes from the
// DB_CA_CERT setting and is saved where MYSQL_ATTR_SSL_CA points.
$certificate = getenv('DB_CA_CERT');
$certificatePath = getenv('MYSQL_ATTR_SSL_CA');
if ($certificate && $certificatePath && ! is_file($certificatePath)) {
    file_put_contents($certificatePath, $certificate);
}

// Laravel works out its base address from where the entry file is. This one is
// in /api, which would make /api/login look like the page /login, so Laravel is
// told it runs from public/index.php at the root, as it does everywhere else.
$_SERVER['SCRIPT_FILENAME'] = __DIR__.'/../public/index.php';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';

require __DIR__.'/../public/index.php';
