<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
define('STORAGE_DIR', APP_ROOT . '/storage');
define('CONFIG_FILE', STORAGE_DIR . '/config.php');
define('APP_VERSION', '3.0.0');
define('SCHEMA_VERSION', 1);

require __DIR__ . '/lists.php';
require __DIR__ . '/helpers.php';
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/crypto.php';
require __DIR__ . '/domain.php';

function config(?string $key = null, $default = null)
{
    static $cfg = null;
    if ($cfg === null) {
        $cfg = is_file(CONFIG_FILE) ? (require CONFIG_FILE) : [];
    }
    if ($key === null) {
        return $cfg;
    }
    return $cfg[$key] ?? $default;
}

function is_installed(): bool
{
    return is_file(CONFIG_FILE);
}

function send_security_headers(): void
{
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(self "https://meet.jit.si"), microphone=(self "https://meet.jit.si")');
}

function apply_timezone(): void
{
    $tz = setting('timezone', 'Asia/Dhaka');
    if (!@date_default_timezone_set($tz)) {
        date_default_timezone_set('Asia/Dhaka');
    }
}
