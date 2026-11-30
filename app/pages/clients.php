<?php
require_staff();
$a = qs('a', 'list');
$id = qint('id');

if (is_post()) {
    $act = input('action');
    if ($act === 'save') {
        $data = [
            'name' => mb_substr(input('name'), 0, 190),
            'platform' => in_array(input('platform'), PLATFORMS, true) ? input('platform') : null,
            'platform_username' => mb_substr(input('platform_username'), 0, 190),
            'company' => mb_substr(input('company'), 0, 190),
            'email' => mb_substr(input('email'), 0, 190),
            'phone' => mb_substr(input('phone'), 0, 60),
            'whatsapp' => mb_substr(input('whatsapp'), 0, 60),
            'country' => mb_substr(input('country'), 0, 80),
            'timezone' => mb_substr(input('timezone'), 0, 60),
            'website' => normalize_url(input('website')),
            'tags' => mb_substr(input('tags'), 0, 255),
            'source' => mb_substr(input('source'), 0, 80),
            'status' => array_key_exists(input('status'), CLIENT_STATUSES) ? input('status') : 'active',
            'owner_id' => input_int('owner_id') ?: null,
            'notes' => input('notes'),
            'updated_at' => now(),
        ];
        if ($data['name'] === '') {
            flash('error', 'Client name is required.');
            back();
        }
        $cid = input_int('id');
        if ($cid) {
            update('clients', $data, $cid);
            log_activity('client', $cid, 'updated');
        } else {
            $cid = insert('clients', $data + ['created_by' => uid(), 'created_at' => now()]);
            log_activity('client', $cid, 'created', $data['name']);
        }
        flash('success', 'Client saved.');
        redirect(url('clients', ['a' => 'view', 'id' => $cid]));
    }
    if ($act === 'delete') {
        require_perm('delete');
        $cid = input_int('id');
        update('clients', ['deleted_at' => now()], $cid);
        q('UPDATE orders SET deleted_at = ? WHERE client_id = ? AND deleted_at IS NULL', [now(), $cid]);
        q("UPDATE users SET active = 0 WHERE role = 'client' AND client_id = ?", [$cid]);
        log_activity('client', $cid, 'deleted');
        flash('success', 'Client and their orders moved to trash.');
        redirect(url('clients'));
    }
    if ($act === 'note_add') {
        add_note('client', input_int('id'), input('body'));
        redirect(url('clients', ['a' => 'view', 'id' => input_int('id')]));
    }
    if ($act === 'portal_user') {
        require_perm('vault.all');
        $cid = input_int('id');
        $c = row('SELECT * FROM clients WHERE id = ?', [$cid]);
        $email = strtolower(input('email'));
        if (!$c || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Enter a valid email for the portal login.');
            back();
        }
        if (val('SELECT COUNT(*) FROM users WHERE email = ?', [$email])) {
            flash('error', 'A user with this email already exists.');
            back();
        }
        $pw = random_password();
        $newId = insert('users', [
            'name' => input('name') ?: $c['name'], 'email' => $email, 'password_hash' => password_hash($pw, PASSWORD_DEFAULT),
            'role' => 'client', 'client_id' => $cid, 'active' => 1, 'must_change_password' => 1, 'created_at' => now(),
        ]);
        log_activity('client', $cid, 'portal login created', $email);
        $_SESSION['reveal_once'] = ['email' => $email, 'password' => $pw];
        redirect(url('clients', ['a' => 'view', 'id' => $cid]));
    }
    if ($act === 'portal_toggle') {
        require_perm('vault.all');
        $u = row("SELECT * FROM users WHERE id = ? AND role = 'client'", [input_int('user_id')]);
        if ($u) {
            update('users', ['active' => $u['active'] ? 0 : 1], (int)$u['id']);
            flash('success', $u['active'] ? 'Portal access disabled.' : 'Portal access enabled.');
        }
        back();
    }
}

if ($a === 'export') {
    require_perm('import');
    $list = rows('SELECT * FROM clients WHERE deleted_at IS NULL ORDER BY name');
    csv_download('clients-' . date('Y-m-d') . '.csv',
        ['Name', 'Platform', 'Username', 'Company', 'Email', 'Phone', 'WhatsApp', 'Country', 'Website', 'Tags', 'Source', 'Status', 'Notes', 'Created'],
        array_map(fn($c) => [$c['name'], $c['platform'], $c['platform_username'], $c['company'], $c['email'], $c['phone'], $c['whatsapp'], $c['country'], $c['website'], $c['tags'], $c['source'], $c['status'], $c['notes'], $c['created_at']], $list));
}

if ($a === 'form') {
    $c = $id ? row('SELECT * FROM clients WHERE id = ? AND deleted_at IS NULL', [$id]) : null;
    $c = $c ?? ['id' => 0, 'name' => '', 'platform' => 'Fiverr', 'platform_username' => '', 'company' => '', 'email' => '', 'phone' => '', 'whatsapp' => '',
        'country' => '', 'timezone' => '', 'website' => '', 'tags' => '', 'source' => '', 'status' => 'active', 'owner_id' => uid(), 'notes' => ''];
    title($c['id'] ? 'Edit client' : 'New client');
    ?>
    <div class="page-head"><h1><?= $c['id'] ? 'Edit ' . e($c['name']) : 'New client' ?></h1>
        <a class="btn" href="<?= e($c['id'] ? url('clients', ['a' => 'view', 'id' => $c['id']]) : url('clients')) ?>">Cancel</a></div>
    <form method="post" class="card stack">
        <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
        <div class="grid-3">
            <label>Client name<input name="name" value="<?= e($c['name']) ?>" required></label>
            <label>Platform<select name="platform"><?= options(PLATFORMS, $c['platform'], '—') ?></select></label>
            <label>Platform username<input name="platform_username" value="<?= e($c['platform_username']) ?>" placeholder="Fiverr / Upwork username"></label>
        </div>
        <div class="grid-3">
            <label>Company / brand<input name="company" value="<?= e($c['company']) ?>"></label>
            <label>Email<input type="email" name="email" value="<?= e($c['email']) ?>"></label>
            <label>Website<input name="website" value="<?= e($c['website']) ?>"></label>
        </div>
        <div class="grid-4">
            <label>Phone<input name="phone" value="<?= e($c['phone']) ?>"></label>
            <label>WhatsApp<input name="whatsapp" value="<?= e($c['whatsapp']) ?>"></label>
            <label>Country<input name="country" value="<?= e($c['country']) ?>"></label>
            <label>Client timezone<input name="timezone" value="<?= e($c['timezone']) ?>" placeholder="e.g. America/New_York"></label>
        </div>
        <div class="grid-4">
            <label>Status<select name="status"><?= options(CLIENT_STATUSES, $c['status']) ?></select></label>
            <label>Account owner<select name="owner_id"><?= options(staff_options(), $c['owner_id'], '—') ?></select></label>
            <label>Source<input name="source" value="<?= e($c['source']) ?>" placeholder="Fiverr search, referral…"></label>
            <label>Tags<input name="tags" value="<?= e($c['tags']) ?>" placeholder="shopify, ecommerce, repeat"></label>
        </div>
        <label>Notes<textarea name="notes" rows="4"><?= e($c['notes']) ?></textarea></label>
        <div><button class="btn btn-primary">Save client</button></div>
    </form>
    <?php
    return;
}

if ($a === 'view') {
    $c = row('SELECT * FROM clients WHERE id = ? AND deleted_at IS NULL', [$id]);
    if (!$c) redirect(url('clients'));
    title($c['name']);
    $orders = rows('SELECT * FROM orders WHERE client_id = ? AND deleted_at IS NULL ORDER BY id DESC', [$id]);
    $svcMap = services_for_orders(array_map('intval', array_column($orders, 'id')));
    $ltv = array_sum(array_map(fn($o) => $o['status'] === 'cancelled' ? 0 : (float)$o['price'], $orders));
    $paid = array_sum(array_column($orders, 'amount_paid'));
    $creds = rows('SELECT * FROM credentials WHERE client_id = ? ORDER BY id DESC', [$id]);
    $meetings = rows('SELECT * FROM meetings WHERE client_id = ? ORDER BY start_at DESC LIMIT 10', [$id]);
    $portalUsers = rows("SELECT * FROM users WHERE role = 'client' AND client_id = ?", [$id]);
    $reveal = $_SESSION['reveal_once'] ?? null;
    unset($_SESSION['reveal_once']);
    ?>
    <div class="page-head">
        <div>
            <div class="crumbs"><a href="<?= e(url('clients')) ?>">Clients</a> / <?= e($c['name']) ?></div>
            <h1><?= avatar($c['name'], 'lg') ?> <?= e($c['name']) ?> <?= enum_badge(CLIENT_STATUSES, $c['status']) ?></h1>
            <div class="meta-row">
                <?php if ($c['platform']): ?><span><?= e($c['platform']) ?><?= $c['platform_username'] ? ' · @' . e($c['platform_username']) : '' ?></span><?php endif; ?>
                <?php if ($c['company']): ?><span><?= icon('building-2') ?> <?= e($c['company']) ?></span><?php endif; ?>
                <?php if ($c['country']): ?><span><?= icon('map-pin') ?> <?= e($c['country']) ?></span><?php endif; ?>
                <?php if ($c['timezone'] && in_array($c['timezone'], timezone_identifiers_list(), true)): $dt = new DateTime('now', new DateTimeZone($c['timezone'])); ?>
                    <span><?= icon('clock') ?> Their time: <?= $dt->format('h:i A, D') ?></span><?php endif; ?>
            </div>
        </div>
        <div class="actions">
            <a class="btn" href="<?= e(url('messages', ['client' => $id])) ?>"><?= icon('message-square') ?> Chat</a>
            <a class="btn" href="<?= e(url('meetings', ['a' => 'form', 'client_id' => $id])) ?>"><?= icon('video') ?> Meeting</a>
            <a class="btn btn-primary" href="<?= e(url('orders', ['a' => 'form', 'client_id' => $id])) ?>"><?= icon('plus') ?> Order</a>
            <a class="btn" href="<?= e(url('clients', ['a' => 'form', 'id' => $id])) ?>"><?= icon('pencil') ?></a>
            <?php if (can('delete')): ?><form method="post" data-confirm="Delete this client and all their orders?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn-ghost-danger"><?= icon('trash-2') ?></button></form><?php endif; ?>
        </div>
    </div>

    <?php if ($reveal): ?>
        <div class="flash flash-success">
            <b>Portal login created — copy it now, it will not be shown again.</b><br>
            URL: <code><?= e((is_https() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? '') . base_path()) ?></code><br>
            Email: <code><?= e($reveal['email']) ?></code> · Password: <code><?= e($reveal['password']) ?></code>
            <br><small>The client must set a new password on first login.</small>
        </div>
    <?php endif; ?>

    <div class="stats">
        <div class="stat"><small>Orders</small><b><?= count($orders) ?></b><small class="muted"><?= count(array_filter($orders, fn($o) => !in_array($o['status'], CLOSED_STATUSES))) ?> active</small></div>
        <?php if (can('finance')): ?>
            <div class="stat"><small>Lifetime value</small><b><?= money($ltv) ?></b></div>
            <div class="stat"><small>Received</small><b><?= money($paid) ?></b><small class="<?= $ltv - $paid > 0 ? 'text-danger' : 'muted' ?>"><?= money(max(0, $ltv - $paid)) ?> due</small></div>
        <?php endif; ?>
        <div class="stat"><small>Client since</small><b><?= fmt_date($c['created_at'], 'M Y') ?></b></div>
    </div>

    <div class="cols">
        <div class="col-main">
            <section class="card p0">
                <div class="card-head pad"><h3>Orders</h3></div>
                <table class="table">
                    <thead><tr><th>Order</th><th>Status</th><th>Services</th><th class="num">Price</th><th>Date</th></tr></thead>
                    <tbody>
                    <?php if (!$orders): ?><tr><td colspan="5" class="empty">No orders yet.</td></tr><?php endif; ?>
                    <?php foreach ($orders as $o): ?>
                        <tr><td><a class="strong" href="<?= e(url('orders', ['a' => 'view', 'id' => $o['id']])) ?>"><?= e(order_code((int)$o['id'])) ?></a><div class="small muted"><?= e(excerpt($o['title'], 50)) ?></div></td>
                            <td><?= enum_badge(ORDER_STATUSES, $o['status']) ?></td>
                            <td class="chips"><?= service_chips($svcMap[$o['id']] ?? []) ?></td>
                            <td class="num"><?= money($o['price'], $o['currency']) ?><div><?= payment_badge($o) ?></div></td>
                            <td class="small muted"><?= fmt_date($o['created_at']) ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </section>
            <section class="card">
                <h3>Notes &amp; activity</h3>
                <form method="post" class="note-form"><?= csrf_field() ?><input type="hidden" name="action" value="note_add"><input type="hidden" name="id" value="<?= $id ?>">
                    <textarea name="body" rows="2" placeholder="Add a note about this client…" required></textarea><button class="btn btn-sm btn-primary">Add note</button></form>
                <?php require_once __DIR__ . '/../views/timeline.php'; render_timeline(timeline('client', $id)); ?>
            </section>
        </div>
        <div class="col-side">
            <section class="card">
                <h3>Contact</h3>
                <div class="kv">
                    <div><span>Email</span><b><?= $c['email'] ? '<a href="mailto:' . e($c['email']) . '">' . e($c['email']) . '</a>' : '—' ?></b></div>
                    <div><span>Phone</span><b><?= e($c['phone'] ?: '—') ?></b></div>
                    <div><span>WhatsApp</span><b><?= $c['whatsapp'] ? '<a target="_blank" rel="noopener" href="https://wa.me/' . e(preg_replace('/\D/', '', $c['whatsapp'])) . '">' . e($c['whatsapp']) . '</a>' : '—' ?></b></div>
                    <div><span>Website</span><b><?= $c['website'] ? ext_link($c['website']) : '—' ?></b></div>
                    <div><span>Owner</span><b><?= e(user_name($c['owner_id']) ?: '—') ?></b></div>
                    <div><span>Source</span><b><?= e($c['source'] ?: '—') ?></b></div>
                </div>
                <?php if ($c['tags']): ?><div class="chips"><?php foreach (array_filter(array_map('trim', explode(',', $c['tags']))) as $tg) echo '<span class="tag">' . e($tg) . '</span>'; ?></div><?php endif; ?>
                <?php if ($c['notes']): ?><div class="prose small note-box"><?= rich($c['notes']) ?></div><?php endif; ?>
            </section>
            <section class="card">
                <div class="card-head"><h3>Credentials</h3><a class="btn btn-sm" href="<?= e(url('vault', ['a' => 'form', 'client_id' => $id])) ?>"><?= icon('plus') ?></a></div>
                <?php if (!$creds): ?><p class="muted small">No saved logins.</p><?php endif; ?>
                <?php foreach ($creds as $cr): ?>
                    <div class="mini-row"><span><b><?= e($cr['label']) ?></b><br><small class="muted"><?= e(CREDENTIAL_TYPES[$cr['type']] ?? '') ?></small></span>
                        <a class="btn btn-sm" href="<?= e(url('vault', ['client_id' => $id])) ?>#cred-<?= $cr['id'] ?>"><?= icon('key-round') ?></a></div>
                <?php endforeach; ?>
            </section>
            <section class="card">
                <div class="card-head"><h3>Meetings</h3><a class="btn btn-sm" href="<?= e(url('meetings', ['a' => 'form', 'client_id' => $id])) ?>"><?= icon('plus') ?></a></div>
                <?php if (!$meetings): ?><p class="muted small">No meetings.</p><?php endif; ?>
                <?php foreach ($meetings as $m): ?>
                    <div class="mini-row"><a href="<?= e(url('meetings', ['a' => 'view', 'id' => $m['id']])) ?>"><?= e($m['title']) ?></a><small class="muted"><?= fmt_dt($m['start_at']) ?></small></div>
                <?php endforeach; ?>
            </section>
            <section class="card">
                <h3>Client portal access</h3>
                <p class="muted small">Give the client a login so they can follow progress, chat with you, join meetings and share access securely.</p>
                <?php foreach ($portalUsers as $pu): ?>
                    <div class="mini-row"><span><?= e($pu['email']) ?><br><small class="muted"><?= $pu['last_login_at'] ? 'Last login ' . e(time_ago($pu['last_login_at'])) : 'Never logged in' ?></small></span>
                        <?php if (can('vault.all')): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="portal_toggle"><input type="hidden" name="user_id" value="<?= $pu['id'] ?>"><button class="btn btn-sm"><?= $pu['active'] ? 'Disable' : 'Enable' ?></button></form><?php endif; ?></div>
                <?php endforeach; ?>
                <?php if (can('vault.all')): ?>
                    <form method="post" class="stack-sm"><?= csrf_field() ?><input type="hidden" name="action" value="portal_user"><input type="hidden" name="id" value="<?= $id ?>">
                        <input type="email" name="email" value="<?= e($portalUsers ? '' : $c['email']) ?>" placeholder="Client email" required>
                        <button class="btn btn-sm"><?= icon('user-plus') ?> Create portal login</button></form>
                <?php endif; ?>
            </section>
            <section class="card"><h3>Files</h3><?php require_once __DIR__ . '/../views/files.php'; render_files(files_for('client', $id), 'client', $id); ?></section>
        </div>
    </div>
    <?php
    return;
}

// ---------- List ----------
title('Clients');
$fq = qs('q');
$fplat = qs('platform');
$fstat = qs('status');
$where = ['c.deleted_at IS NULL'];
$params = [];
if ($fq !== '') {
    $where[] = '(c.name LIKE ? OR c.platform_username LIKE ? OR c.company LIKE ? OR c.email LIKE ? OR c.website LIKE ? OR c.tags LIKE ?)';
    array_push($params, ...array_fill(0, 6, "%$fq%"));
}
if (in_array($fplat, PLATFORMS, true)) {
    $where[] = 'c.platform = ?';
    $params[] = $fplat;
}
if (array_key_exists($fstat, CLIENT_STATUSES)) {
    $where[] = 'c.status = ?';
    $params[] = $fstat;
}
$ws = implode(' AND ', $where);
$total = (int)val("SELECT COUNT(*) FROM clients c WHERE $ws", $params);
$pg = max(1, qint('page'));
$list = rows("SELECT c.*,
    (SELECT COUNT(*) FROM orders o WHERE o.client_id = c.id AND o.deleted_at IS NULL) AS order_count,
    (SELECT COALESCE(SUM(o.price),0) FROM orders o WHERE o.client_id = c.id AND o.deleted_at IS NULL AND o.status <> 'cancelled') AS ltv,
    (SELECT MAX(o.created_at) FROM orders o WHERE o.client_id = c.id AND o.deleted_at IS NULL) AS last_order
    FROM clients c WHERE $ws ORDER BY COALESCE((SELECT MAX(o.created_at) FROM orders o WHERE o.client_id = c.id AND o.deleted_at IS NULL), c.created_at) DESC LIMIT 50 OFFSET " . (($pg - 1) * 50), $params);
?>
<div class="page-head">
    <div><h1>Clients</h1><p class="muted"><?= $total ?> clients</p></div>
    <div class="actions">
        <?php if (can('import')): ?><a class="btn" href="<?= e(url('clients', ['a' => 'export'])) ?>"><?= icon('download') ?> CSV</a><?php endif; ?>
        <a class="btn btn-primary" href="<?= e(url('clients', ['a' => 'form'])) ?>"><?= icon('plus') ?> New client</a>
    </div>
</div>
<form class="filters card" method="get"><input type="hidden" name="p" value="clients">
    <input type="search" name="q" value="<?= e($fq) ?>" placeholder="Search name, username, company, email, website, tag…">
    <select name="platform"><?= options(PLATFORMS, $fplat, 'Any platform') ?></select>
    <select name="status"><?= options(CLIENT_STATUSES, $fstat, 'Any status') ?></select>
    <button class="btn">Filter</button>
</form>
<div class="card p0 table-wrap">
    <table class="table">
        <thead><tr><th>Client</th><th>Platform</th><th>Contact</th><th class="num">Orders</th><?php if (can('finance')): ?><th class="num">Lifetime value</th><?php endif; ?><th>Last order</th><th>Status</th></tr></thead>
        <tbody>
        <?php if (!$list): ?><tr><td colspan="7" class="empty">No clients yet.</td></tr><?php endif; ?>
        <?php foreach ($list as $c): ?>
            <tr>
                <td><a class="client-cell" href="<?= e(url('clients', ['a' => 'view', 'id' => $c['id']])) ?>"><?= avatar($c['name']) ?><span><b><?= e($c['name']) ?></b><?php if ($c['company']): ?><small class="muted"><?= e($c['company']) ?></small><?php endif; ?></span></a></td>
                <td><?= e($c['platform']) ?><?php if ($c['platform_username'] && $c['platform_username'] !== $c['name']): ?><div class="small muted">@<?= e($c['platform_username']) ?></div><?php endif; ?></td>
                <td class="small"><?= e($c['email']) ?><?= $c['website'] ? '<div>' . ext_link($c['website'], null, 26) . '</div>' : '' ?></td>
                <td class="num"><?= (int)$c['order_count'] ?></td>
                <?php if (can('finance')): ?><td class="num"><?= money($c['ltv']) ?></td><?php endif; ?>
                <td class="small muted"><?= $c['last_order'] ? e(time_ago($c['last_order'])) : '—' ?></td>
                <td><?= enum_badge(CLIENT_STATUSES, $c['status']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?= pager($total, 50, $pg, array_filter(['p' => 'clients', 'q' => $fq, 'platform' => $fplat, 'status' => $fstat])) ?>
