<?php
declare(strict_types=1);

function current_user(): ?array
{
    static $u = false;
    if ($u === false) {
        $u = null;
        if (!empty($_SESSION['uid'])) {
            $u = row('SELECT id, name, email, role FROM users WHERE id = ? AND active = 1', [$_SESSION['uid']]);
        }
    }
    return $u;
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        redirect(url('login'));
    }
    return $u;
}

function can(string $ability): bool
{
    $role = current_user()['role'] ?? '';
    return match ($ability) {
        'admin' => $role === 'admin',
        'edit' => in_array($role, ['admin', 'analyst'], true),
        'view' => in_array($role, ['admin', 'analyst', 'viewer'], true),
        default => false,
    };
}

function require_can(string $ability): void
{
    if (!can($ability)) {
        http_response_code(403);
        exit('You do not have permission to do that.');
    }
}

function attempt_login(string $email, string $password): bool
{
    $recent = row("SELECT COUNT(*) AS n FROM audit_log WHERE action = 'login_failed' AND ip = ? AND created_at > ?",
        [client_ip(), date('Y-m-d H:i:s', time() - 900)]);
    if (($recent['n'] ?? 0) >= 8) {
        return false;
    }
    $u = row('SELECT * FROM users WHERE email = ? AND active = 1', [strtolower($email)]);
    if (!$u || !password_verify($password, $u['password_hash'])) {
        audit('login_failed', null, $email);
        return false;
    }
    session_regenerate_id(true);
    $_SESSION['uid'] = (int) $u['id'];
    update('users', (int) $u['id'], ['last_login' => now()]);
    audit('login');
    return true;
}
