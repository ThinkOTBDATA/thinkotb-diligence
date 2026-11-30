<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
define('APP_DIR', __DIR__);
define('STORAGE_DIR', APP_ROOT . '/storage');
define('APP_VERSION', '0.6.0');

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
        // Keys saved from the Setup status page (storage/settings.json, not web-readable) fill in what the config file leaves empty.
        $local = json_decode((string) @file_get_contents(local_settings_path()), true);
        if (is_array($local)) {
            $cfg = array_replace_recursive($cfg, array_filter_recursive($local));
        }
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

function local_settings_path(): string
{
    return STORAGE_DIR . '/settings.json';
}

function array_filter_recursive(array $a): array
{
    foreach ($a as $k => $v) {
        if (is_array($v)) {
            $a[$k] = array_filter_recursive($v);
        }
        if ($a[$k] === '' || $a[$k] === null || $a[$k] === []) {
            unset($a[$k]);
        }
    }
    return $a;
}

/** Save settings entered on the Setup status page, e.g. ['registries' => ['companies_house_key' => '...']]. */
function save_local_settings(array $values): void
{
    $cur = json_decode((string) @file_get_contents(local_settings_path()), true);
    $next = array_replace_recursive(is_array($cur) ? $cur : [], $values);
    file_put_contents(local_settings_path(), json_encode($next, JSON_PRETTY_PRINT), LOCK_EX);
    @chmod(local_settings_path(), 0600);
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
