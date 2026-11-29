<?php
declare(strict_types=1);

function e(mixed $v): string
{
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $page = '', array $params = []): string
{
    $q = $page !== '' ? ['p' => $page] + $params : $params;
    return 'index.php' . ($q ? '?' . http_build_query($q) : '');
}

function redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $t = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($t) || !hash_equals(csrf_token(), $t)) {
        http_response_code(419);
        exit('Your session expired. Go back, refresh the page and try again.');
    }
}

function flash(?string $msg = null, string $type = 'ok'): ?array
{
    if ($msg !== null) {
        $_SESSION['flash'] = ['msg' => $msg, 'type' => $type];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function post(string $k, string $default = ''): string
{
    $v = $_POST[$k] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'cli'), 0, 45);
}

function render(string $view, array $data = [], ?string $layout = 'layout'): void
{
    extract($data, EXTR_SKIP);
    ob_start();
    require APP_DIR . '/views/' . $view . '.php';
    $content = ob_get_clean();
    if ($layout === null) {
        echo $content;
        return;
    }
    require APP_DIR . '/views/' . $layout . '.php';
}

function risk_band(?int $score): array
{
    if ($score === null) {
        return ['key' => 'pending', 'label' => 'Pending'];
    }
    return match (true) {
        $score >= 80 => ['key' => 'low', 'label' => 'Low risk'],
        $score >= 60 => ['key' => 'moderate', 'label' => 'Moderate risk'],
        $score >= 40 => ['key' => 'elevated', 'label' => 'Elevated risk'],
        default => ['key' => 'high', 'label' => 'High risk'],
    };
}

function subject_label(string $type): string
{
    return ['company' => 'Company', 'individual' => 'Individual', 'website' => 'Website'][$type] ?? ucfirst($type);
}

function status_label(string $s): string
{
    return [
        'queued' => 'Queued', 'screening' => 'Screening', 'review' => 'In review',
        'approved' => 'Approved', 'rejected' => 'Rejected', 'escalated' => 'Escalated',
        'error' => 'Needs attention',
    ][$s] ?? ucfirst($s);
}

function fmt_date(?string $d, bool $time = false): string
{
    if (!$d) {
        return '—';
    }
    $ts = strtotime($d);
    return $ts ? date($time ? 'j M Y, H:i' : 'j M Y', $ts) : '—';
}

function json_out(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

function normalize_domain(string $input): ?string
{
    $input = trim(strtolower($input));
    if ($input === '') {
        return null;
    }
    if (!preg_match('#^[a-z]+://#', $input)) {
        $input = 'https://' . $input;
    }
    $host = parse_url($input, PHP_URL_HOST);
    if (!is_string($host) || !preg_match('/^(?=.{1,253}$)([a-z0-9-]{1,63}\.)+[a-z]{2,63}$/', $host)) {
        return null;
    }
    return preg_replace('/^www\./', '', $host);
}

function app_log(string $msg): void
{
    @file_put_contents(STORAGE_DIR . '/logs/app.log', '[' . now() . '] ' . $msg . "\n", FILE_APPEND);
}

/** Minutes without progress after which a running screening is treated as stopped. */
const STALE_SCREENING_MINUTES = 15;

/**
 * A screening whose server request died (timeout, restart, upload of new files) would
 * otherwise stay "screening" forever. If nothing has moved for STALE_SCREENING_MINUTES,
 * mark it as needing attention so it can be re-screened. Returns the possibly updated case.
 */
function recover_stale_screening(array $case): array
{
    if (($case['status'] ?? '') !== 'screening') {
        return $case;
    }
    $last = strtotime((string) $case['updated_at']) ?: 0;
    $pf = STORAGE_DIR . '/logs/progress-' . (int) $case['id'] . '.json';
    clearstatcache(true, $pf);
    if (is_file($pf)) {
        $last = max($last, (int) filemtime($pf));
    }
    if (time() - $last < STALE_SCREENING_MINUTES * 60) {
        return $case;
    }
    $msg = 'The screening stopped before it finished (the server request ended). Click Re-screen to run it again.';
    update('cases', (int) $case['id'], ['status' => 'error', 'screen_error' => $msg, 'updated_at' => now()]);
    app_log('case ' . (int) $case['id'] . ' marked stale after ' . STALE_SCREENING_MINUTES . ' min without progress');
    return ['status' => 'error', 'screen_error' => $msg] + $case;
}
