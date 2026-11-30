<?php
require_staff();
$a = qs('a', 'list');
$id = qint('id');

if (is_post()) {
    $act = input('action');
    if ($act === 'save') {
        $cid = input_int('id');
        $old = $cid ? row('SELECT * FROM credentials WHERE id = ?', [$cid]) : null;
        if ($old && !can_reveal_credential($old)) deny();
        $orderId = input_int('order_id') ?: null;
        $clientId = input_int('client_id') ?: ($orderId ? (int)val('SELECT client_id FROM orders WHERE id = ?', [$orderId]) : null);
        $data = [
            'client_id' => $clientId ?: null, 'order_id' => $orderId,
            'type' => array_key_exists(input('type'), CREDENTIAL_TYPES) ? input('type') : 'other',
            'label' => mb_substr(input('label') ?: 'Login', 0, 190),
            'url' => normalize_url(input('url')),
            'username' => mb_substr(input('username'), 0, 255),
            'updated_at' => now(),
        ];
        $secret = (string)($_POST['secret'] ?? '');
        $notes = (string)($_POST['notes'] ?? '');
        if (!$old || $secret !== '') $data['secret_enc'] = encrypt_str($secret);
        if (!$old || $notes !== '' || !empty($_POST['clear_notes'])) $data['notes_enc'] = encrypt_str($notes);
        if ($old) {
            update('credentials', $data, $cid);
            log_activity('credential', $cid, 'updated', $data['label']);
        } else {
            $cid = insert('credentials', $data + ['created_by' => uid(), 'created_at' => now()]);
            log_activity('credential', $cid, 'created', $data['label']);
            if ($orderId) log_activity('order', $orderId, 'credential saved', $data['label']);
        }
        flash('success', 'Saved securely (encrypted).');
        redirect($orderId && input('back') === 'order' ? url('orders', ['a' => 'view', 'id' => $orderId]) : url('vault', array_filter(['client_id' => $clientId])));
    }
    if ($act === 'delete') {
        $c = row('SELECT * FROM credentials WHERE id = ?', [input_int('id')]);
        if (!$c || !(can('delete') || (int)$c['created_by'] === uid())) deny();
        q('DELETE FROM credentials WHERE id = ?', [$c['id']]);
        log_activity('credential', (int)$c['id'], 'deleted', $c['label']);
        flash('success', 'Deleted.');
        redirect(url('vault'));
    }
}

if ($a === 'form') {
    $c = $id ? row('SELECT * FROM credentials WHERE id = ?', [$id]) : null;
    if ($c && !can_reveal_credential($c)) deny();
    $c = $c ?? ['id' => 0, 'client_id' => qint('client_id') ?: null, 'order_id' => qint('order_id') ?: null, 'type' => 'website', 'label' => '', 'url' => '', 'username' => ''];
    $orderOpts = [];
    foreach (rows('SELECT o.id, c.name FROM orders o JOIN clients c ON c.id = o.client_id WHERE o.deleted_at IS NULL ORDER BY o.id DESC LIMIT 400') as $o) {
        $orderOpts[$o['id']] = order_code((int)$o['id']) . ' · ' . $o['name'];
    }
    title($c['id'] ? 'Edit credential' : 'Add credential');
    ?>
    <div class="page-head"><h1><?= $c['id'] ? 'Edit credential' : 'Add credential' ?></h1><a class="btn" href="<?= e(url('vault')) ?>">Cancel</a></div>
    <form method="post" class="card stack narrow" autocomplete="off">
        <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
        <?php if (qint('order_id')): ?><input type="hidden" name="back" value="order"><?php endif; ?>
        <div class="grid-2">
            <label>Client<select name="client_id"><?= options(client_options(), $c['client_id'], '— None —') ?></select></label>
            <label>Order (optional)<select name="order_id"><?= options($orderOpts, $c['order_id'], '— Any order —') ?></select></label>
        </div>
        <div class="grid-2">
            <label>Type<select name="type"><?= options(CREDENTIAL_TYPES, $c['type']) ?></select></label>
            <label>Label<input name="label" value="<?= e($c['label']) ?>" placeholder="e.g. WordPress admin" required></label>
        </div>
        <label>Login URL<input name="url" value="<?= e($c['url']) ?>" placeholder="https://example.com/wp-admin"></label>
        <div class="grid-2">
            <label>Username / email<input name="username" value="<?= e($c['username']) ?>" autocomplete="off"></label>
            <label>Password <?= $c['id'] ? '<small class="muted">(leave empty to keep)</small>' : '' ?><input type="password" name="secret" autocomplete="new-password"></label>
        </div>
        <label>Secure notes (2FA backup codes, recovery email…) <?= $c['id'] ? '<small class="muted">(leave empty to keep)</small>' : '' ?><textarea name="notes" rows="3"></textarea></label>
        <p class="muted small"><?= icon('lock') ?> Passwords and notes are encrypted before saving. Every reveal is logged.</p>
        <div><button class="btn btn-primary">Save</button></div>
    </form>
    <?php
    return;
}

title('Credential Vault');
$fq = qs('q');
$fc = qint('client_id');
$where = '1=1';
$params = [];
if ($fq !== '') {
    $where .= ' AND (cr.label LIKE ? OR cr.username LIKE ? OR cr.url LIKE ? OR c.name LIKE ?)';
    array_push($params, ...array_fill(0, 4, "%$fq%"));
}
if ($fc) {
    $where .= ' AND cr.client_id = ?';
    $params[] = $fc;
}
$list = rows("SELECT cr.*, c.name AS client_name FROM credentials cr LEFT JOIN clients c ON c.id = cr.client_id WHERE $where ORDER BY c.name, cr.label LIMIT 300", $params);
?>
<div class="page-head">
    <div><h1>Credential Vault</h1><p class="muted">Client logins stored encrypted. Only admins, managers and people working on the client can reveal passwords.</p></div>
    <a class="btn btn-primary" href="<?= e(url('vault', ['a' => 'form', 'client_id' => $fc ?: null])) ?>"><?= icon('plus') ?> Add credential</a>
</div>
<form class="filters card" method="get"><input type="hidden" name="p" value="vault">
    <input type="search" name="q" value="<?= e($fq) ?>" placeholder="Search label, username, URL, client…">
    <select name="client_id"><?= options(client_options(), $fc, 'All clients') ?></select>
    <button class="btn">Filter</button>
</form>
<div class="card p0 table-wrap">
    <table class="table">
        <thead><tr><th>Client</th><th>Login</th><th>Username</th><th>Password</th><th></th></tr></thead>
        <tbody>
        <?php if (!$list): ?><tr><td colspan="5" class="empty">No credentials saved.</td></tr><?php endif; ?>
        <?php foreach ($list as $c): $canSee = can_reveal_credential($c); ?>
            <tr id="cred-<?= $c['id'] ?>">
                <td><?= $c['client_id'] ? '<a href="' . e(url('clients', ['a' => 'view', 'id' => $c['client_id']])) . '">' . e($c['client_name']) . '</a>' : '—' ?>
                    <?php if ($c['order_id']): ?><div class="small"><a class="muted" href="<?= e(url('orders', ['a' => 'view', 'id' => $c['order_id']])) ?>"><?= e(order_code((int)$c['order_id'])) ?></a></div><?php endif; ?></td>
                <td><b><?= e($c['label']) ?></b> <?= $c['submitted_by_client'] ? badge('From client', '#0d9488') : '' ?><div class="small muted"><?= e(CREDENTIAL_TYPES[$c['type']] ?? '') ?><?= $c['url'] ? ' · ' . ext_link($c['url'], null, 30) : '' ?></div></td>
                <td class="small"><?= e($c['username']) ?><?php if ($c['username']): ?> <button class="icon-btn" data-copy="<?= e($c['username']) ?>" title="Copy"><?= icon('copy') ?></button><?php endif; ?></td>
                <td>
                    <?php if ($canSee): ?>
                        <span class="secret" data-secret-for="<?= $c['id'] ?>">••••••••</span>
                        <button class="btn btn-sm" data-reveal="<?= $c['id'] ?>"><?= icon('eye') ?> Show</button>
                        <div class="small muted secret-notes" data-notes-for="<?= $c['id'] ?>"></div>
                    <?php else: ?><span class="muted small"><?= icon('lock') ?> Restricted</span><?php endif; ?>
                </td>
                <td class="row-actions">
                    <?php if ($canSee): ?><a class="icon-btn" href="<?= e(url('vault', ['a' => 'form', 'id' => $c['id']])) ?>" title="Edit"><?= icon('pencil') ?></a><?php endif; ?>
                    <?php if (can('delete') || (int)$c['created_by'] === uid()): ?><form method="post" data-confirm="Delete this credential?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $c['id'] ?>"><button class="icon-btn" title="Delete"><?= icon('trash-2') ?></button></form><?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
