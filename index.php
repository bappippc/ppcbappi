<?php
require __DIR__ . '/app/bootstrap.php';

if (!is_installed()) {
    header('Location: install.php');
    exit;
}

start_session();
migrate();
apply_timezone();
send_security_headers();

$page = preg_replace('/[^a-z_]/', '', (string)($_GET['p'] ?? '')) ?: 'dashboard';

if (is_post()) {
    verify_csrf();
}

if ($page !== 'login') {
    require_login();
    $me = current_user();
    if ($me['role'] === 'client' && !in_array($page, CLIENT_PAGES, true)) {
        $page = 'portal';
    }
    if ($me['role'] !== 'client' && $page === 'portal') {
        $page = 'dashboard';
    }
    if ($me['must_change_password'] && !in_array($page, ['profile', 'logout', 'api'], true)) {
        flash('info', 'Please set a new password before continuing.');
        redirect(url('profile'));
    }
    if (empty($_SESSION['seen']) || $_SESSION['seen'] < time() - 60) {
        q('UPDATE users SET last_seen_at = ? WHERE id = ?', [now(), $me['id']]);
        $_SESSION['seen'] = time();
    }
}

$file = __DIR__ . '/app/pages/' . $page . '.php';
if (!is_file($file)) {
    http_response_code(404);
    $file = __DIR__ . '/app/pages/notfound.php';
}

ob_start();
require $file;
$content = ob_get_clean();

if (!empty($GLOBALS['bare'])) {
    echo $content;
    exit;
}
require __DIR__ . '/app/views/layout.php';
