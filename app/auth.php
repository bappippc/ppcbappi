<?php

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || (($_SERVER['SERVER_PORT'] ?? '') == 443);
}

function base_path(): string
{
    $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    return rtrim($dir, '/') . '/';
}

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name('gucrm');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => base_path(),
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_maxlifetime', '86400');
    session_start();
}

function current_user(bool $reload = false): ?array
{
    static $u = false;
    if ($u === false || $reload) {
        $u = null;
        if (!empty($_SESSION['uid'])) {
            $u = row('SELECT * FROM users WHERE id = ? AND active = 1', [(int)$_SESSION['uid']]);
            if (!$u) {
                unset($_SESSION['uid']);
            }
        }
    }
    return $u;
}

function uid(): int
{
    return (int)(current_user()['id'] ?? 0);
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$user['id'];
    unset($_SESSION['csrf']);
    q('UPDATE users SET last_login_at = ? WHERE id = ?', [now(), $user['id']]);
    current_user(true);
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

function client_ip(): string
{
    return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 64);
}

function too_many_attempts(string $email): bool
{
    $since = date('Y-m-d H:i:s', time() - 900);
    $byIp = (int)val('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND created_at > ?', [client_ip(), $since]);
    $byEmail = (int)val('SELECT COUNT(*) FROM login_attempts WHERE email = ? AND created_at > ?', [$email, $since]);
    return $byIp >= 15 || $byEmail >= 6;
}

function record_failed_login(string $email): void
{
    insert('login_attempts', ['ip' => client_ip(), 'email' => $email, 'created_at' => now()]);
    q('DELETE FROM login_attempts WHERE created_at < ?', [date('Y-m-d H:i:s', time() - 86400)]);
}

function role_rank(?string $role): int
{
    return ['admin' => 3, 'manager' => 2, 'member' => 1][$role ?? ''] ?? 0;
}

function is_staff(?array $u = null): bool
{
    $u = $u ?? current_user();
    return $u && role_rank($u['role']) > 0;
}

function is_client_user(?array $u = null): bool
{
    $u = $u ?? current_user();
    return $u && $u['role'] === 'client';
}

/** True if the current user has at least the given staff role. */
function has_role(string $min): bool
{
    $u = current_user();
    return $u && role_rank($u['role']) >= role_rank($min);
}

function can(string $perm): bool
{
    return match ($perm) {
        'team', 'settings', 'audit' => has_role('admin'),
        'delete', 'finance', 'reports', 'import', 'vault.all' => has_role('manager'),
        'staff' => is_staff(),
        default => false,
    };
}

function require_login(): void
{
    if (!current_user()) {
        if (is_post() || !empty($_SERVER['HTTP_X_CSRF'])) {
            json_out(['error' => 'Not logged in'], 401);
        }
        $next = $_SERVER['REQUEST_URI'] ?? '';
        redirect('index.php?p=login' . ($next ? '&next=' . urlencode($next) : ''));
    }
}

function deny(string $msg = 'You do not have permission to do that.'): never
{
    http_response_code(403);
    if (!empty($_SERVER['HTTP_X_CSRF'])) {
        json_out(['error' => $msg], 403);
    }
    flash('error', $msg);
    back(url(is_client_user() ? 'portal' : 'dashboard'));
}

function require_perm(string $perm): void
{
    if (!can($perm)) {
        deny();
    }
}

function require_staff(): void
{
    if (!is_staff()) {
        deny();
    }
}
