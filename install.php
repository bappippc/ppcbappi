<?php
// One-time setup. Protected by a setup code written to storage/setup_code.txt on the server.
require __DIR__ . '/app/bootstrap.php';
send_security_headers();
header('X-Robots-Tag: noindex');

if (is_installed()) {
    header('Location: index.php');
    exit;
}

$codeFile = STORAGE_DIR . '/setup_code.txt';
$errors = [];
$ready = version_compare(PHP_VERSION, '8.1.0', '>=') && extension_loaded('pdo_sqlite') && crypto_available() && is_writable(STORAGE_DIR);
if ($ready && !is_file($codeFile)) {
    file_put_contents($codeFile, strtoupper(bin2hex(random_bytes(4))) . "\n");
    @chmod($codeFile, 0600);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $ready) {
    $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($_POST['setup_code'] ?? '')));
    $expected = strtoupper(trim((string)@file_get_contents($codeFile)));
    $name = trim((string)($_POST['name'] ?? ''));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $pass = (string)($_POST['password'] ?? '');

    if (!$expected || !hash_equals($expected, $code)) $errors[] = 'The setup code is not correct.';
    if ($name === '') $errors[] = 'Please enter your name.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email.';
    if (strlen($pass) < 8) $errors[] = 'Password must be at least 8 characters.';

    if (!$errors) {
        $cfg = [
            'app_key' => base64_encode(random_bytes(32)),
            'db' => ['driver' => 'sqlite', 'path' => STORAGE_DIR . '/crm-' . bin2hex(random_bytes(6)) . '.sqlite'],
            'installed_at' => date('c'),
        ];
        $php = "<?php\n// KEEP THIS FILE PRIVATE and back it up: app_key decrypts the credential vault.\nreturn " . var_export($cfg, true) . ";\n";
        if (file_put_contents(CONFIG_FILE, $php, LOCK_EX) === false) {
            $errors[] = 'Could not save settings on the server.';
        } else {
            @chmod(CONFIG_FILE, 0600);
            migrate();
            set_setting('company_name', 'GrowthUper');
            set_setting('currency', 'USD');
            set_setting('timezone', 'Asia/Dhaka');
            set_setting('services', implode("\n", DEFAULT_SERVICES));
            set_setting('platform_fees', "Fiverr=20\nUpwork=10");
            $uid = insert('users', ['name' => $name, 'email' => $email, 'password_hash' => password_hash($pass, PASSWORD_DEFAULT),
                'role' => 'admin', 'active' => 1, 'must_change_password' => empty($_POST['temporary']) ? 0 : 1, 'created_at' => now()]);
            insert('channels', ['type' => 'team', 'name' => 'General', 'created_by' => $uid, 'created_at' => now()]);
            @unlink($codeFile);
            start_session();
            login_user(row('SELECT * FROM users WHERE id = ?', [$uid]));
            flash('success', 'Welcome! Your CRM is ready.');
            header('Location: index.php');
            exit;
        }
    }
}
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Set up CRM</title>
<link rel="stylesheet" href="assets/app.css?v=<?= APP_VERSION ?>">
</head>
<body class="auth-page">
<div class="auth-card">
    <div class="auth-brand"><h1>Create your account</h1><p>One-time setup</p></div>
    <?php if (!$ready): ?><div class="flash flash-error">The server is missing something needed to run the CRM. Please contact support.</div><?php endif; ?>
    <?php foreach ($errors as $err): ?><div class="flash flash-error"><?= e($err) ?></div><?php endforeach; ?>
    <?php if ($ready): ?>
    <form method="post" class="stack" autocomplete="off">
        <label>Your name<input name="name" value="<?= e($_POST['name'] ?? '') ?>" required></label>
        <label>Email<input type="email" name="email" value="<?= e($_POST['email'] ?? '') ?>" required></label>
        <label>Password<input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
        <label>Setup code<input name="setup_code" required autocomplete="off" value="<?= e($_POST['setup_code'] ?? '') ?>"></label>
        <button class="btn btn-primary btn-block">Create account</button>
    </form>
    <?php endif; ?>
</div>
</body>
</html>
