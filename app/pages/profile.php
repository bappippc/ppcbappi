<?php
title('My profile');
$me = current_user();

if (is_post()) {
    $name = input('name');
    $phone = input('phone');
    $cur = (string)($_POST['current_password'] ?? '');
    $new = (string)($_POST['new_password'] ?? '');
    $new2 = (string)($_POST['new_password2'] ?? '');
    $data = [];
    if ($name !== '') $data['name'] = mb_substr($name, 0, 120);
    $data['phone'] = mb_substr($phone, 0, 40);
    if ($new !== '' || $me['must_change_password']) {
        if (!password_verify($cur, $me['password_hash'])) {
            flash('error', 'Current password is wrong.');
            redirect(url('profile'));
        }
        if (strlen($new) < 10 || !preg_match('/[A-Za-z]/', $new) || !preg_match('/\d/', $new)) {
            flash('error', 'New password must be at least 10 characters and contain letters and numbers.');
            redirect(url('profile'));
        }
        if ($new !== $new2) {
            flash('error', 'The two new passwords do not match.');
            redirect(url('profile'));
        }
        if (password_verify($new, $me['password_hash'])) {
            flash('error', 'Choose a password different from the current one.');
            redirect(url('profile'));
        }
        $data['password_hash'] = password_hash($new, PASSWORD_DEFAULT);
        $data['must_change_password'] = 0;
        log_activity('user', (int)$me['id'], 'changed password');
    }
    update('users', $data, (int)$me['id']);
    flash('success', 'Profile saved.');
    redirect(url(isset($data['password_hash']) ? ($me['role'] === 'client' ? 'portal' : 'dashboard') : 'profile'));
}
?>
<div class="page-head"><h1>My profile</h1></div>
<div class="card narrow">
    <form method="post" class="stack">
        <?= csrf_field() ?>
        <label>Name<input name="name" value="<?= e($me['name']) ?>" required></label>
        <label>Email<input value="<?= e($me['email']) ?>" disabled></label>
        <label>Phone / WhatsApp<input name="phone" value="<?= e($me['phone']) ?>"></label>
        <hr>
        <h3><?= $me['must_change_password'] ? 'Set a new password (required)' : 'Change password' ?></h3>
        <label>Current password<input type="password" name="current_password" autocomplete="current-password" <?= $me['must_change_password'] ? 'required' : '' ?>></label>
        <div class="grid-2">
            <label>New password<input type="password" name="new_password" autocomplete="new-password" minlength="10" <?= $me['must_change_password'] ? 'required' : '' ?>></label>
            <label>Repeat new password<input type="password" name="new_password2" autocomplete="new-password" minlength="10" <?= $me['must_change_password'] ? 'required' : '' ?>></label>
        </div>
        <p class="muted small">At least 10 characters with letters and numbers.</p>
        <div><button class="btn btn-primary">Save</button></div>
    </form>
</div>
