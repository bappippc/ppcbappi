<?php
if (current_user()) {
    redirect(url('dashboard'));
}
$error = '';
$email = '';
if (is_post()) {
    $email = strtolower(input('email'));
    $pass = (string)($_POST['password'] ?? '');
    if (too_many_attempts($email)) {
        $error = 'Too many failed attempts. Please wait 15 minutes and try again.';
    } else {
        $u = row('SELECT * FROM users WHERE email = ? AND active = 1', [$email]);
        if ($u && password_verify($pass, $u['password_hash'])) {
            if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
                q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $u['id']]);
            }
            login_user($u);
            log_activity('user', (int)$u['id'], 'signed in');
            $next = (string)($_GET['next'] ?? '');
            redirect(preg_match('~^/[^/\\\\]~', $next) && !str_contains($next, 'p=login') ? $next : url($u['role'] === 'client' ? 'portal' : 'dashboard'));
        }
        record_failed_login($email);
        $error = 'Wrong email or password.';
    }
}
$GLOBALS['bare'] = true;
$company = setting('company_name', 'GrowthUper');
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Sign in · <?= e($company) ?> CRM</title>
<link rel="stylesheet" href="assets/app.css?v=<?= APP_VERSION ?>">
</head>
<body class="auth-page">
<div class="auth-card">
    <div class="auth-brand">
        <span class="brand-mark big"><svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 7 13.5 15.5 8.5 10.5 2 17"/><polyline points="16 7 22 7 22 13"/></svg></span>
        <h1><?= e($company) ?> CRM</h1>
        <p>Sign in to your workspace</p>
    </div>
    <?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="stack">
        <?= csrf_field() ?>
        <label>Email<input type="email" name="email" required autocomplete="username" value="<?= e($email) ?>" autofocus></label>
        <label>Password<input type="password" name="password" required autocomplete="current-password"></label>
        <button class="btn btn-primary btn-block" type="submit">Sign in</button>
    </form>
    <p class="muted small center">Clients: use the login your account manager sent you.</p>
</div>
</body>
</html>
