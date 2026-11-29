<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
define('APP_DIR', __DIR__);
define('STORAGE_DIR', APP_ROOT . '/storage');
define('APP_VERSION', '0.2.1');

require APP_ROOT . '/vendor/autoload.php';
require APP_DIR . '/helpers.php';
require APP_DIR . '/db.php';
require APP_DIR . '/auth.php';
foreach (glob(APP_DIR . '/services/*.php') as $f) {
    require $f;
}

/**
 * Config lookup order:
 *  1. ../diligence-config.php (one level above the web root - safest on SiteGround)
 *  2. app/config.php (protected by app/.htaccess)
 */
function config_path(): ?string
{
    foreach ([dirname(APP_ROOT) . '/diligence-config.php', APP_DIR . '/config.php'] as $p) {
        if (is_file($p)) {
            return $p;
        }
    }
    return null;
}

function config(?string $key = null, mixed $default = null): mixed
{
    static $cfg = null;
    if ($cfg === null) {
        $p = config_path();
        $cfg = $p ? (require $p) : [];
    }
    if ($key === null) {
        return $cfg;
    }
    $v = $cfg;
    foreach (explode('.', $key) as $part) {
        if (!is_array($v) || !array_key_exists($part, $v)) {
            return $default;
        }
        $v = $v[$part];
    }
    return $v;
}

date_default_timezone_set((string) config('timezone', 'Europe/Malta'));

if (PHP_SAPI !== 'cli') {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name('otbdd');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}
