<?php
require_perm('team');
title('Team & Access');
$a = qs('a', 'list');
$id = qint('id');

if (is_post()) {
    $act = input('action');
    if ($act === 'save') {
        $uidE = input_int('id');
        $email = strtolower(input('email'));
        $role = array_key_exists(input('role'), ROLES) && input('role') !== 'client' ? input('role') : 'member';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Enter a valid email.');
            back();
        }
        if (val('SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?', [$email, $uidE])) {
            flash('error', 'Another user already uses this email.');
            back();
        }
        if ($uidE === uid() && $role !== 'admin') {
            flash('error', 'You cannot remove your own admin role.');
            back();
        }
        $data = ['name' => mb_substr(input('name'), 0, 120), 'email' => $email, 'role' => $role, 'phone' => mb_substr(input('phone'), 0, 40),
            'title' => mb_substr(input('title'), 0, 120), 'active' => $uidE === uid() ? 1 : (int)!empty($_POST['active'])];
        $pw = null;
        if (!empty($_POST['reset_password']) || !$uidE) {
            $pw = random_password();
            $data['password_hash'] = password_hash($pw, PASSWORD_DEFAULT);
            $data['must_change_password'] = 1;
        }
        if ($uidE) {
            update('users', $data, $uidE);
            log_activity('user', $uidE, 'updated', $email);
        } else {
            $uidE = insert('users', $data + ['created_at' => now()]);
            log_activity('user', $uidE, 'created', $email);
        }
        if ($pw) $_SESSION['reveal_once'] = ['email' => $email, 'password' => $pw];
        flash('success', 'User saved.');
        redirect(url('team'));
    }
}

if ($a === 'form') {
    $u = $id ? row("SELECT * FROM users WHERE id = ? AND role <> 'client'", [$id]) : null;
    $u = $u ?? ['id' => 0, 'name' => '', 'email' => '', 'role' => 'member', 'phone' => '', 'title' => '', 'active' => 1];
    ?>
    <div class="page-head"><h1><?= $u['id'] ? 'Edit ' . e($u['name']) : 'Add team member' ?></h1><a class="btn" href="<?= e(url('team')) ?>">Cancel</a></div>
    <form method="post" class="card stack narrow">
        <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
        <div class="grid-2">
            <label>Name<input name="name" value="<?= e($u['name']) ?>" required></label>
            <label>Email (login)<input type="email" name="email" value="<?= e(str_ends_with($u['email'], '@team.local') ? '' : $u['email']) ?>" required></label>
        </div>
        <div class="grid-3">
            <label>Role<select name="role"><?= options(array_diff_key(ROLES, ['client' => 1]), $u['role']) ?></select></label>
            <label>Job title<input name="title" value="<?= e($u['title']) ?>" placeholder="Tracking specialist"></label>
            <label>Phone<input name="phone" value="<?= e($u['phone']) ?>"></label>
        </div>
        <div class="checks col">
            <label class="check"><input type="checkbox" name="active" value="1" <?= $u['active'] ? 'checked' : '' ?>> Active (can log in)</label>
            <?php if ($u['id']): ?><label class="check"><input type="checkbox" name="reset_password" value="1"> Reset password (a new temporary password will be shown once)</label><?php endif; ?>
        </div>
        <div class="note-box small">
            <b>Admin</b>: everything incl. team &amp; settings. <b>Manager</b>: all clients, orders, finance, reports, vault, delete. <b>Team member</b>: clients, orders, tasks, chat, meetings; can see passwords only for clients they work on; no finance.
        </div>
        <div><button class="btn btn-primary">Save</button></div>
    </form>
    <?php
    return;
}

$reveal = $_SESSION['reveal_once'] ?? null;
unset($_SESSION['reveal_once']);
$users = rows("SELECT u.*, (SELECT COUNT(*) FROM order_assignees a JOIN orders o ON o.id = a.order_id WHERE a.user_id = u.id AND o.deleted_at IS NULL AND o.status NOT IN ('completed','cancelled')) AS active_orders FROM users u WHERE role <> 'client' ORDER BY active DESC, name");
$clients = rows("SELECT u.*, c.name AS client_name FROM users u LEFT JOIN clients c ON c.id = u.client_id WHERE u.role = 'client' ORDER BY u.created_at DESC");
?>
<div class="page-head"><h1>Team &amp; Access</h1><a class="btn btn-primary" href="<?= e(url('team', ['a' => 'form'])) ?>"><?= icon('user-plus') ?> Add team member</a></div>
<?php if ($reveal): ?>
    <div class="flash flash-success"><b>Temporary login — copy now, it won't be shown again.</b><br>
        URL: <code><?= e((is_https() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? '') . base_path()) ?></code> · Email: <code><?= e($reveal['email']) ?></code> · Password: <code><?= e($reveal['password']) ?></code>
        <br><small>They will be asked to set their own password at first login.</small></div>
<?php endif; ?>
<div class="card p0 table-wrap">
    <table class="table">
        <thead><tr><th>Name</th><th>Email</th><th>Role</th><th class="num">Active orders</th><th>Last seen</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($users as $u): ?>
            <tr class="<?= $u['active'] ? '' : 'dim' ?>">
                <td><?= avatar($u['name']) ?> <b><?= e($u['name']) ?></b><?= $u['title'] ? '<div class="small muted">' . e($u['title']) . '</div>' : '' ?></td>
                <td class="small"><?= str_ends_with($u['email'], '@team.local') ? '<span class="text-warn">No email yet</span>' : e($u['email']) ?></td>
                <td><?= e(ROLES[$u['role']] ?? $u['role']) ?></td>
                <td class="num"><?= (int)$u['active_orders'] ?></td>
                <td class="small muted"><?= $u['last_seen_at'] ? e(time_ago($u['last_seen_at'])) : 'Never' ?></td>
                <td><?= $u['active'] ? badge('Active', '#16a34a') : badge('Disabled', '#94a3b8') ?></td>
                <td><a class="btn btn-sm" href="<?= e(url('team', ['a' => 'form', 'id' => $u['id']])) ?>">Edit</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<h2 class="section-title">Client portal logins</h2>
<div class="card p0 table-wrap">
    <table class="table">
        <thead><tr><th>Client</th><th>Email</th><th>Last login</th><th>Status</th></tr></thead>
        <tbody>
        <?php if (!$clients): ?><tr><td colspan="4" class="empty">No client logins yet. Create one from a client's page.</td></tr><?php endif; ?>
        <?php foreach ($clients as $u): ?>
            <tr><td><a href="<?= e(url('clients', ['a' => 'view', 'id' => $u['client_id']])) ?>"><?= e($u['client_name'] ?: $u['name']) ?></a></td><td class="small"><?= e($u['email']) ?></td>
                <td class="small muted"><?= $u['last_login_at'] ? e(time_ago($u['last_login_at'])) : 'Never' ?></td><td><?= $u['active'] ? badge('Active', '#16a34a') : badge('Disabled', '#94a3b8') ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
