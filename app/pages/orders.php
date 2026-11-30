<?php
require_staff();
$a = qs('a', 'list');
$id = qint('id');

// ---------------- POST actions ----------------
if (is_post()) {
    $act = input('action');

    if ($act === 'save') {
        $clientId = input_int('client_id');
        $newClient = input('new_client');
        if (!$clientId && $newClient !== '') {
            $platform = input('platform') ?: 'Fiverr';
            $clientId = insert('clients', [
                'name' => mb_substr($newClient, 0, 190), 'platform' => $platform, 'platform_username' => mb_substr($newClient, 0, 190),
                'status' => 'active', 'created_by' => uid(), 'created_at' => now(),
            ]);
            log_activity('client', $clientId, 'created', $newClient);
        }
        if (!$clientId) {
            flash('error', 'Choose a client or type a new client name.');
            back(url('orders', ['a' => 'form']));
        }
        $status = array_key_exists(input('status'), ORDER_STATUSES) ? input('status') : 'new';
        $data = [
            'client_id' => $clientId,
            'title' => mb_substr(input('title') ?: 'Tracking setup', 0, 255),
            'platform' => in_array(input('platform'), PLATFORMS, true) ? input('platform') : null,
            'order_url' => normalize_url(input('order_url')),
            'price' => input_money('price'),
            'currency' => in_array(input('currency'), CURRENCIES, true) ? input('currency') : setting('currency', 'USD'),
            'status' => $status,
            'priority' => array_key_exists(input('priority'), PRIORITIES) ? input('priority') : 'normal',
            'billing_type' => input('billing_type') === 'monthly' ? 'monthly' : 'one_time',
            'start_date' => input_date('start_date'),
            'due_date' => input_date('due_date'),
            'website_url' => normalize_url(input('website_url')),
            'admin_url' => normalize_url(input('admin_url')),
            'description' => input('description'),
            'note' => input('note'),
            'updated_at' => now(),
        ];
        $orderId = input_int('id');
        if ($orderId) {
            $old = get_order($orderId) ?? deny('Order not found.');
            if ($status === 'completed' && $old['status'] !== 'completed') $data['completed_at'] = now();
            update('orders', $data, $orderId);
            if ($old['status'] !== $status) {
                log_activity('order', $orderId, 'status changed', enum_label(ORDER_STATUSES, $old['status']) . ' → ' . enum_label(ORDER_STATUSES, $status));
            }
            log_activity('order', $orderId, 'updated');
        } else {
            $data += ['created_by' => uid(), 'created_at' => now(), 'completed_at' => $status === 'completed' ? now() : null];
            $orderId = insert('orders', $data);
            log_activity('order', $orderId, 'created', $data['title']);
            foreach ((array)($_POST['services'] ?? []) as $svc) {
                if (in_array($svc, services_list(), true)) {
                    insert('order_services', ['order_id' => $orderId, 'service' => $svc, 'status' => 'todo', 'updated_at' => now()]);
                }
            }
        }
        set_order_assignees($orderId, (array)($_POST['assignees'] ?? []), $data['title']);
        flash('success', 'Order saved.');
        redirect(url('orders', ['a' => 'view', 'id' => $orderId]));
    }

    if ($act === 'status') {
        $orderId = input_int('id');
        $status = input('status');
        $o = get_order($orderId);
        if (!$o || !array_key_exists($status, ORDER_STATUSES)) json_out(['error' => 'Invalid'], 422);
        update('orders', ['status' => $status, 'updated_at' => now(), 'completed_at' => $status === 'completed' ? ($o['completed_at'] ?: now()) : null], $orderId);
        log_activity('order', $orderId, 'status changed', enum_label(ORDER_STATUSES, $o['status']) . ' → ' . enum_label(ORDER_STATUSES, $status));
        foreach (order_assignee_ids($orderId) as $uidA) {
            notify($uidA, order_code($orderId) . ' moved to ' . enum_label(ORDER_STATUSES, $status), url('orders', ['a' => 'view', 'id' => $orderId]));
        }
        if (!empty($_SERVER['HTTP_X_CSRF'])) json_out(['ok' => true]);
        back(url('orders', ['a' => 'view', 'id' => $orderId]));
    }

    if ($act === 'delete') {
        require_perm('delete');
        $orderId = input_int('id');
        update('orders', ['deleted_at' => now()], $orderId);
        log_activity('order', $orderId, 'deleted');
        flash('success', 'Order moved to trash.');
        redirect(url('orders'));
    }

    $orderId = input_int('order_id');
    $o = $orderId ? get_order($orderId) : null;
    if (!$o) {
        flash('error', 'Order not found.');
        redirect(url('orders'));
    }
    $back = url('orders', ['a' => 'view', 'id' => $orderId]);

    switch ($act) {
        case 'service_add':
            $svc = input('service') === '__custom' ? input('custom_service') : input('service');
            if ($svc !== '') {
                insert('order_services', ['order_id' => $orderId, 'service' => mb_substr($svc, 0, 80), 'status' => 'todo', 'updated_at' => now()]);
                log_activity('order', $orderId, 'service added', $svc);
            }
            break;
        case 'service_save':
            $sid = input_int('service_id');
            $s = row('SELECT * FROM order_services WHERE id = ? AND order_id = ?', [$sid, $orderId]);
            if ($s) {
                $st = array_key_exists(input('status'), SERVICE_STATUSES) ? input('status') : 'todo';
                update('order_services', [
                    'status' => $st, 'link' => normalize_url(input('link')),
                    'account_id' => mb_substr(input('account_id'), 0, 190), 'notes' => mb_substr(input('notes'), 0, 500), 'updated_at' => now(),
                ], $sid);
                if ($st !== $s['status']) log_activity('order', $orderId, $s['service'] . ' → ' . SERVICE_STATUSES[$st][0]);
            }
            break;
        case 'service_delete':
            q('DELETE FROM order_services WHERE id = ? AND order_id = ?', [input_int('service_id'), $orderId]);
            break;
        case 'link_add':
            $u = normalize_url(input('url'));
            if ($u) {
                insert('links', ['entity_type' => 'order', 'entity_id' => $orderId, 'label' => mb_substr(input('label') ?: 'Link', 0, 120), 'url' => $u, 'created_by' => uid(), 'created_at' => now()]);
            } else {
                flash('error', 'Enter a valid link (http/https).');
            }
            break;
        case 'link_delete':
            q("DELETE FROM links WHERE id = ? AND entity_type = 'order' AND entity_id = ?", [input_int('link_id'), $orderId]);
            break;
        case 'note_add':
            add_note('order', $orderId, input('body'));
            break;
        case 'mark_paid':
            require_perm('finance');
            $due = (float)$o['price'] - (float)$o['amount_paid'];
            if ($due > 0) {
                insert('payments', ['order_id' => $orderId, 'client_id' => $o['client_id'], 'amount' => $due, 'currency' => $o['currency'],
                    'method' => $o['platform'] === 'Upwork' ? 'Upwork' : ($o['platform'] === 'Fiverr' ? 'Fiverr' : 'Other'),
                    'paid_at' => today(), 'created_by' => uid(), 'created_at' => now()]);
                recalc_order_paid($orderId);
                log_activity('order', $orderId, 'marked as paid', money($due, $o['currency']));
            }
            break;
    }
    redirect($back);
}

// ---------------- Export ----------------
if ($a === 'export') {
    $list = rows('SELECT o.*, c.name AS client_name FROM orders o JOIN clients c ON c.id = o.client_id WHERE o.deleted_at IS NULL ORDER BY o.id DESC');
    $as = assignees_for_orders(array_column($list, 'id'));
    $sv = services_for_orders(array_column($list, 'id'));
    csv_download('orders-' . date('Y-m-d') . '.csv',
        ['Code', 'Client', 'Title', 'Assigned', 'Status', 'Platform', 'Price', 'Currency', 'Paid', 'Billing', 'Order URL', 'Website', 'Admin URL', 'Services', 'Start', 'Due', 'Note', 'Description', 'Created'],
        array_map(fn($o) => [
            order_code((int)$o['id']), $o['client_name'], $o['title'],
            implode(', ', array_map('user_name', $as[$o['id']] ?? [])), enum_label(ORDER_STATUSES, $o['status']), $o['platform'],
            $o['price'], $o['currency'], $o['amount_paid'], $o['billing_type'], $o['order_url'], $o['website_url'], $o['admin_url'],
            implode(', ', array_map(fn($s) => $s['service'] . ' (' . $s['status'] . ')' . ($s['link'] ? ' ' . $s['link'] : ''), $sv[$o['id']] ?? [])),
            $o['start_date'], $o['due_date'], $o['note'], $o['description'], $o['created_at'],
        ], $list));
}

// ---------------- Form ----------------
if ($a === 'form') {
    $o = $id ? get_order($id) : null;
    if ($id && !$o) redirect(url('orders'));
    $o = $o ?? ['id' => 0, 'client_id' => qint('client_id'), 'title' => '', 'platform' => 'Fiverr', 'order_url' => '', 'price' => '', 'currency' => setting('currency', 'USD'),
        'status' => 'new', 'priority' => 'normal', 'billing_type' => 'one_time', 'start_date' => today(), 'due_date' => '', 'website_url' => '', 'admin_url' => '',
        'description' => '', 'note' => ''];
    $assigned = $o['id'] ? order_assignee_ids((int)$o['id']) : [uid()];
    title($o['id'] ? 'Edit ' . order_code((int)$o['id']) : 'New order');
    ?>
    <div class="page-head">
        <h1><?= $o['id'] ? 'Edit ' . e(order_code((int)$o['id'])) : 'New order / project' ?></h1>
        <a class="btn" href="<?= e($o['id'] ? url('orders', ['a' => 'view', 'id' => $o['id']]) : url('orders')) ?>">Cancel</a>
    </div>
    <form method="post" class="card stack">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
        <div class="grid-3">
            <label>Client
                <select name="client_id" data-client-select><?= options(client_options(), $o['client_id'], '— Select client —') ?></select>
            </label>
            <label>…or new client (username)<input name="new_client" placeholder="e.g. evertonjz"></label>
            <label>Platform<select name="platform"><?= options(PLATFORMS, $o['platform']) ?></select></label>
        </div>
        <div class="grid-3">
            <label class="span-2">Title / what to deliver<input name="title" value="<?= e($o['title']) ?>" placeholder="e.g. GA4 ecommerce + Google Ads conversion via GTM" required></label>
            <label>Order URL<input name="order_url" value="<?= e($o['order_url']) ?>" placeholder="https://www.fiverr.com/orders/FO…"></label>
        </div>
        <div class="grid-4">
            <label>Price<input name="price" inputmode="decimal" value="<?= e($o['price']) ?>"></label>
            <label>Currency<select name="currency"><?= options(CURRENCIES, $o['currency']) ?></select></label>
            <label>Billing<select name="billing_type"><?= options(['one_time' => 'One-time', 'monthly' => 'Monthly retainer'], $o['billing_type']) ?></select></label>
            <label>Priority<select name="priority"><?= options(PRIORITIES, $o['priority']) ?></select></label>
        </div>
        <div class="grid-3">
            <label>Status<select name="status"><?= options(ORDER_STATUSES, $o['status']) ?></select></label>
            <label>Start date<input type="date" name="start_date" value="<?= e($o['start_date']) ?>"></label>
            <label>Deadline<input type="date" name="due_date" value="<?= e($o['due_date']) ?>"></label>
        </div>
        <fieldset>
            <legend>Work by (team)</legend>
            <div class="checks">
                <?php foreach (staff_users() as $su): ?>
                    <label class="check"><input type="checkbox" name="assignees[]" value="<?= $su['id'] ?>" <?= in_array((int)$su['id'], $assigned, true) ? 'checked' : '' ?>> <?= e($su['name']) ?></label>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <?php if (!$o['id']): ?>
            <fieldset>
                <legend>Services in this order</legend>
                <div class="checks">
                    <?php foreach (services_list() as $svc): ?>
                        <label class="check"><input type="checkbox" name="services[]" value="<?= e($svc) ?>"> <?= e($svc) ?></label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
        <?php endif; ?>
        <div class="grid-2">
            <label>Website<input name="website_url" value="<?= e($o['website_url']) ?>" placeholder="https://example.com"></label>
            <label>Admin / dashboard URL<input name="admin_url" value="<?= e($o['admin_url']) ?>" placeholder="https://example.com/wp-admin or Shopify admin"></label>
        </div>
        <div class="grid-2">
            <label>Description (what client wants)<textarea name="description" rows="4"><?= e($o['description']) ?></textarea></label>
            <label>Internal note<textarea name="note" rows="4"><?= e($o['note']) ?></textarea></label>
        </div>
        <p class="muted small">Logins &amp; passwords go into the <b>Credential Vault</b> (encrypted) from the order page, not into notes.</p>
        <div><button class="btn btn-primary">Save order</button></div>
    </form>
    <?php
    return;
}

// ---------------- View ----------------
if ($a === 'view') {
    $o = get_order($id);
    if (!$o) {
        flash('error', 'Order not found.');
        redirect(url('orders'));
    }
    title(order_code($id) . ' · ' . $o['client_name']);
    $services = rows('SELECT * FROM order_services WHERE order_id = ? ORDER BY id', [$id]);
    $assigned = order_assignee_ids($id);
    $links = links_for('order', $id);
    $tasks = rows('SELECT * FROM tasks WHERE order_id = ? AND deleted_at IS NULL ORDER BY status = \'done\', due_date IS NULL, due_date, id', [$id]);
    $payments = rows('SELECT * FROM payments WHERE order_id = ? ORDER BY paid_at DESC, id DESC', [$id]);
    $creds = rows('SELECT * FROM credentials WHERE order_id = ? OR (client_id = ? AND order_id IS NULL) ORDER BY id DESC', [$id, $o['client_id']]);
    $files = files_for('order', $id);
    $meetings = rows('SELECT * FROM meetings WHERE order_id = ? ORDER BY start_at DESC', [$id]);
    $doneCount = count(array_filter($services, fn($s) => $s['status'] === 'done'));
    $chMsgs = (int)val("SELECT COUNT(*) FROM messages m JOIN channels c ON c.id = m.channel_id WHERE c.type = 'order' AND c.order_id = ?", [$id]);
    ?>
    <div class="page-head">
        <div>
            <div class="crumbs"><a href="<?= e(url('orders')) ?>">Orders</a> / <?= e(order_code($id)) ?></div>
            <h1><?= e($o['title']) ?></h1>
            <div class="meta-row">
                <a href="<?= e(url('clients', ['a' => 'view', 'id' => $o['client_id']])) ?>"><?= icon('user') ?> <?= e($o['client_name']) ?></a>
                <?php if ($o['platform']): ?><span><?= e($o['platform']) ?></span><?php endif; ?>
                <?php if ($o['order_url']): ?><?= ext_link($o['order_url'], 'Open order ↗') ?><?php endif; ?>
                <?= enum_badge(PRIORITIES, $o['priority'] === 'normal' ? null : $o['priority']) ?>
                <?php if ($o['billing_type'] === 'monthly'): ?><?= badge('Monthly', '#0d9488') ?><?php endif; ?>
            </div>
        </div>
        <div class="actions">
            <form method="post" class="inline-form">
                <?= csrf_field() ?><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= $id ?>">
                <select name="status" onchange="this.form.submit()" class="status-select" style="--c:<?= ORDER_STATUSES[$o['status']][1] ?>"><?= options(ORDER_STATUSES, $o['status']) ?></select>
            </form>
            <a class="btn" href="<?= e(url('messages', ['order' => $id])) ?>"><?= icon('message-square') ?> Chat<?= $chMsgs ? " ($chMsgs)" : '' ?></a>
            <a class="btn" href="<?= e(url('orders', ['a' => 'form', 'id' => $id])) ?>"><?= icon('pencil') ?> Edit</a>
            <?php if (can('delete')): ?>
                <form method="post" data-confirm="Move this order to trash?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn-ghost-danger" title="Delete"><?= icon('trash-2') ?></button></form>
            <?php endif; ?>
        </div>
    </div>

    <div class="stats">
        <div class="stat"><small>Price</small><b><?= money($o['price'], $o['currency']) ?></b><?= payment_badge($o) ?></div>
        <div class="stat"><small>Services done</small><b><?= $doneCount ?> / <?= count($services) ?></b>
            <div class="progress"><span style="width:<?= count($services) ? round($doneCount / count($services) * 100) : 0 ?>%"></span></div></div>
        <div class="stat"><small>Deadline</small><b class="<?= is_overdue($o['due_date']) && !in_array($o['status'], CLOSED_STATUSES) ? 'text-danger' : '' ?>"><?= fmt_date($o['due_date']) ?></b><small class="muted">Started <?= fmt_date($o['start_date']) ?></small></div>
        <div class="stat"><small>Work by</small><div class="avatars"><?php foreach ($assigned as $aid) echo avatar(user_name($aid)); ?><?= $assigned ? '' : '<span class="muted">Unassigned</span>' ?></div>
            <small class="muted"><?= e(implode(', ', array_map('user_name', $assigned))) ?></small></div>
    </div>

    <div class="cols">
        <div class="col-main">
            <section class="card">
                <h3>Brief</h3>
                <div class="kv">
                    <div><span>Website</span><b><?= $o['website_url'] ? ext_link($o['website_url']) : '—' ?></b></div>
                    <div><span>Admin</span><b><?= $o['admin_url'] ? ext_link($o['admin_url']) : '—' ?></b></div>
                </div>
                <?php if ($o['description']): ?><h4>Description</h4><div class="prose"><?= rich($o['description']) ?></div><?php endif; ?>
                <?php if ($o['note']): ?><h4>Internal note</h4><div class="prose note-box"><?= rich($o['note']) ?></div><?php endif; ?>
                <?php if (!$o['description'] && !$o['note']): ?><p class="muted">No description yet. <a href="<?= e(url('orders', ['a' => 'form', 'id' => $id])) ?>">Add one</a>.</p><?php endif; ?>
            </section>

            <section class="card">
                <div class="card-head"><h3>Services &amp; tracking checklist</h3></div>
                <?php if (!$services): ?><p class="muted">No services added yet.</p><?php endif; ?>
                <div class="service-list">
                    <?php foreach ($services as $s): ?>
                        <form method="post" class="service-row" style="--c:<?= SERVICE_STATUSES[$s['status']][1] ?? '#64748b' ?>">
                            <?= csrf_field() ?><input type="hidden" name="action" value="service_save"><input type="hidden" name="order_id" value="<?= $id ?>"><input type="hidden" name="service_id" value="<?= $s['id'] ?>">
                            <b class="svc-name"><?= e($s['service']) ?></b>
                            <select name="status" data-autosubmit><?= options(SERVICE_STATUSES, $s['status']) ?></select>
                            <input name="link" value="<?= e($s['link']) ?>" placeholder="Link (container / property / account URL)">
                            <input name="account_id" value="<?= e($s['account_id']) ?>" placeholder="ID (GTM-XXXX, G-XXXX…)">
                            <input name="notes" value="<?= e($s['notes']) ?>" placeholder="Note">
                            <span class="row-actions">
                                <?php if ($s['link']): ?><a class="icon-btn" href="<?= e(safe_href($s['link'])) ?>" target="_blank" rel="noopener noreferrer" title="Open"><?= icon('external-link') ?></a><?php endif; ?>
                                <button class="icon-btn" title="Save"><?= icon('check') ?></button>
                                <button class="icon-btn" name="action" value="service_delete" title="Remove" data-confirm-click="Remove this service?"><?= icon('x') ?></button>
                            </span>
                        </form>
                    <?php endforeach; ?>
                </div>
                <form method="post" class="inline-add">
                    <?= csrf_field() ?><input type="hidden" name="action" value="service_add"><input type="hidden" name="order_id" value="<?= $id ?>">
                    <select name="service" data-custom-toggle><?= options(array_merge(services_list(), ['__custom' => 'Other…']), null) ?></select>
                    <input name="custom_service" placeholder="Custom service name" hidden>
                    <button class="btn btn-sm"><?= icon('plus') ?> Add service</button>
                </form>
            </section>

            <section class="card">
                <div class="card-head"><h3>Tasks</h3><a class="btn btn-sm" href="<?= e(url('tasks', ['a' => 'form', 'order_id' => $id])) ?>"><?= icon('plus') ?> Task</a></div>
                <?php if (!$tasks): ?><p class="muted">No tasks.</p><?php endif; ?>
                <ul class="task-list">
                    <?php foreach ($tasks as $t): ?>
                        <li class="<?= $t['status'] === 'done' ? 'done' : '' ?>">
                            <form method="post" action="<?= e(url('tasks')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $t['id'] ?>">
                                <button class="tick" title="Toggle done"><?= $t['status'] === 'done' ? icon('circle-check-big') : icon('circle') ?></button></form>
                            <a href="<?= e(url('tasks', ['a' => 'form', 'id' => $t['id']])) ?>"><?= e($t['title']) ?></a>
                            <span class="muted small"><?= e(user_name($t['assignee_id'])) ?></span>
                            <?php if ($t['due_date']): ?><span class="small <?= is_overdue($t['due_date']) && $t['status'] !== 'done' ? 'text-danger' : 'muted' ?>"><?= fmt_date($t['due_date'], 'd M') ?></span><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>

            <section class="card">
                <h3>Notes &amp; activity</h3>
                <form method="post" class="note-form">
                    <?= csrf_field() ?><input type="hidden" name="action" value="note_add"><input type="hidden" name="order_id" value="<?= $id ?>">
                    <textarea name="body" rows="2" placeholder="Write an update, call summary, client feedback…" required></textarea>
                    <button class="btn btn-sm btn-primary">Add note</button>
                </form>
                <?php require_once __DIR__ . '/../views/timeline.php'; render_timeline(timeline('order', $id)); ?>
            </section>
        </div>

        <div class="col-side">
            <?php if (can('finance')): ?>
                <section class="card">
                    <div class="card-head"><h3>Payments</h3><a class="btn btn-sm" href="<?= e(url('payments', ['a' => 'form', 'order_id' => $id])) ?>"><?= icon('plus') ?></a></div>
                    <div class="kv">
                        <div><span>Price</span><b><?= money($o['price'], $o['currency']) ?></b></div>
                        <div><span>Received</span><b><?= money($o['amount_paid'], $o['currency']) ?></b></div>
                        <div><span>Balance</span><b><?= money(max(0, (float)$o['price'] - (float)$o['amount_paid']), $o['currency']) ?></b></div>
                    </div>
                    <?php foreach ($payments as $p): ?>
                        <div class="mini-row"><span><?= fmt_date($p['paid_at']) ?> · <?= e($p['method']) ?></span><b><?= money($p['amount'], $p['currency']) ?></b></div>
                    <?php endforeach; ?>
                    <?php if (payment_state($o) === 'due' || payment_state($o) === 'partial'): ?>
                        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="mark_paid"><input type="hidden" name="order_id" value="<?= $id ?>"><button class="btn btn-sm btn-block">Mark balance as received</button></form>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <section class="card">
                <div class="card-head"><h3>Reports, backups &amp; links</h3></div>
                <?php foreach ($links as $l): ?>
                    <div class="mini-row">
                        <span><small class="muted"><?= e($l['label']) ?></small><br><?= ext_link($l['url'], null, 32) ?></span>
                        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="link_delete"><input type="hidden" name="order_id" value="<?= $id ?>"><input type="hidden" name="link_id" value="<?= $l['id'] ?>"><button class="icon-btn" title="Remove"><?= icon('x') ?></button></form>
                    </div>
                <?php endforeach; ?>
                <form method="post" class="stack-sm">
                    <?= csrf_field() ?><input type="hidden" name="action" value="link_add"><input type="hidden" name="order_id" value="<?= $id ?>">
                    <input name="label" list="link-labels" placeholder="Label (Backup File, Report…)">
                    <datalist id="link-labels"><?= options(LINK_LABELS) ?></datalist>
                    <input name="url" placeholder="https://docs.google.com/…" required>
                    <button class="btn btn-sm"><?= icon('link') ?> Add link</button>
                </form>
            </section>

            <section class="card">
                <div class="card-head"><h3>Access &amp; credentials</h3><a class="btn btn-sm" href="<?= e(url('vault', ['a' => 'form', 'order_id' => $id, 'client_id' => $o['client_id']])) ?>"><?= icon('plus') ?></a></div>
                <?php if (!$creds): ?><p class="muted small">No saved logins for this client.</p><?php endif; ?>
                <?php foreach ($creds as $c): ?>
                    <div class="mini-row">
                        <span><b><?= e($c['label']) ?></b><br><small class="muted"><?= e(CREDENTIAL_TYPES[$c['type']] ?? $c['type']) ?><?= $c['username'] ? ' · ' . e($c['username']) : '' ?></small></span>
                        <a class="btn btn-sm" href="<?= e(url('vault', ['q' => '', 'client_id' => $o['client_id']])) ?>#cred-<?= $c['id'] ?>"><?= icon('key-round') ?></a>
                    </div>
                <?php endforeach; ?>
            </section>

            <section class="card">
                <div class="card-head"><h3>Meetings</h3><a class="btn btn-sm" href="<?= e(url('meetings', ['a' => 'form', 'order_id' => $id, 'client_id' => $o['client_id']])) ?>"><?= icon('plus') ?></a></div>
                <?php if (!$meetings): ?><p class="muted small">No meetings.</p><?php endif; ?>
                <?php foreach ($meetings as $m): ?>
                    <div class="mini-row"><a href="<?= e(url('meetings', ['a' => 'view', 'id' => $m['id']])) ?>"><?= e($m['title']) ?></a><small class="muted"><?= fmt_dt($m['start_at']) ?></small></div>
                <?php endforeach; ?>
            </section>

            <section class="card">
                <h3>Files</h3>
                <?php require_once __DIR__ . '/../views/files.php'; render_files($files, 'order', $id); ?>
            </section>
        </div>
    </div>
    <?php
    return;
}

// ---------------- List / Board ----------------
title('Orders / Projects');
$view = qs('view', $_SESSION['orders_view'] ?? 'table');
$view = in_array($view, ['table', 'board'], true) ? $view : 'table';
$_SESSION['orders_view'] = $view;

$f = [
    'q' => qs('q'), 'status' => qs('status'), 'assignee' => qs('assignee'), 'platform' => qs('platform'),
    'payment' => qs('payment'), 'billing' => qs('billing'), 'month' => qs('month'),
];
$where = ['o.deleted_at IS NULL'];
$params = [];
if ($f['q'] !== '') {
    $where[] = '(c.name LIKE ? OR c.platform_username LIKE ? OR o.title LIKE ? OR o.order_url LIKE ? OR o.website_url LIKE ? OR o.note LIKE ? OR o.description LIKE ?)';
    $like = '%' . $f['q'] . '%';
    array_push($params, $like, $like, $like, $like, $like, $like, $like);
    if (preg_match('/^ORD-?0*(\d+)$/i', $f['q'], $m)) {
        $where[count($where) - 1] = '(' . substr(end($where), 1, -1) . ' OR o.id = ?)';
        $params[] = (int)$m[1];
    }
}
if ($f['status'] === 'open') {
    $where[] = 'o.status NOT IN (' . in_list(CLOSED_STATUSES) . ')';
    array_push($params, ...CLOSED_STATUSES);
} elseif (array_key_exists($f['status'], ORDER_STATUSES)) {
    $where[] = 'o.status = ?';
    $params[] = $f['status'];
}
if ($f['assignee'] === 'me') {
    $where[] = 'o.id IN (SELECT order_id FROM order_assignees WHERE user_id = ?)';
    $params[] = uid();
} elseif ($f['assignee'] === 'none') {
    $where[] = 'o.id NOT IN (SELECT order_id FROM order_assignees)';
} elseif ((int)$f['assignee']) {
    $where[] = 'o.id IN (SELECT order_id FROM order_assignees WHERE user_id = ?)';
    $params[] = (int)$f['assignee'];
}
if (in_array($f['platform'], PLATFORMS, true)) {
    $where[] = 'o.platform = ?';
    $params[] = $f['platform'];
}
if ($f['payment'] === 'due') {
    $where[] = "o.price > o.amount_paid AND o.status <> 'cancelled'";
} elseif ($f['payment'] === 'paid') {
    $where[] = 'o.price <= o.amount_paid AND o.price > 0';
}
if (in_array($f['billing'], ['monthly', 'one_time'], true)) {
    $where[] = 'o.billing_type = ?';
    $params[] = $f['billing'];
}
if (preg_match('/^\d{4}-\d{2}$/', $f['month'])) {
    $where[] = 'SUBSTR(o.created_at, 1, 7) = ?';
    $params[] = $f['month'];
}
$whereSql = implode(' AND ', $where);
$total = (int)val("SELECT COUNT(*) FROM orders o JOIN clients c ON c.id = o.client_id WHERE $whereSql", $params);
$per = $view === 'board' ? 400 : 50;
$pg = max(1, qint('page'));
$list = rows("SELECT o.*, c.name AS client_name FROM orders o JOIN clients c ON c.id = o.client_id WHERE $whereSql ORDER BY o.id DESC LIMIT $per OFFSET " . (($pg - 1) * $per), $params);
$ids = array_map('intval', array_column($list, 'id'));
$assignMap = assignees_for_orders($ids);
$svcMap = services_for_orders($ids);
$sumPrice = (float)val("SELECT COALESCE(SUM(o.price),0) FROM orders o JOIN clients c ON c.id = o.client_id WHERE $whereSql", $params);
$sumDue = (float)val("SELECT COALESCE(SUM(CASE WHEN o.price > o.amount_paid AND o.status <> 'cancelled' THEN o.price - o.amount_paid ELSE 0 END),0) FROM orders o JOIN clients c ON c.id = o.client_id WHERE $whereSql", $params);
$qp = array_filter($f + ['p' => 'orders', 'view' => $view], fn($v) => $v !== '');
?>
<div class="page-head">
    <div>
        <h1>Orders / Projects</h1>
        <p class="muted"><?= $total ?> orders<?php if (can('finance')): ?> · <?= money($sumPrice) ?> total · <span class="<?= $sumDue > 0 ? 'text-danger' : '' ?>"><?= money($sumDue) ?> due</span><?php endif; ?></p>
    </div>
    <div class="actions">
        <div class="seg">
            <a class="<?= $view === 'table' ? 'on' : '' ?>" href="<?= e(url('orders', ['view' => 'table'] + array_filter($f))) ?>"><?= icon('table') ?> Table</a>
            <a class="<?= $view === 'board' ? 'on' : '' ?>" href="<?= e(url('orders', ['view' => 'board'] + array_filter($f))) ?>"><?= icon('kanban') ?> Board</a>
        </div>
        <?php if (can('import')): ?><a class="btn" href="<?= e(url('orders', ['a' => 'export'])) ?>"><?= icon('download') ?> CSV</a><?php endif; ?>
        <a class="btn btn-primary" href="<?= e(url('orders', ['a' => 'form'])) ?>"><?= icon('plus') ?> New order</a>
    </div>
</div>

<form class="filters card" method="get">
    <input type="hidden" name="p" value="orders"><input type="hidden" name="view" value="<?= e($view) ?>">
    <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Search client, title, URL, note, ORD-0012…">
    <select name="status"><?= options(['open' => 'All open'] + ORDER_STATUSES, $f['status'], 'Any status') ?></select>
    <select name="assignee"><?= options(['me' => 'Assigned to me', 'none' => 'Unassigned'] + staff_options(), $f['assignee'], 'Anyone') ?></select>
    <select name="platform"><?= options(PLATFORMS, $f['platform'], 'Any platform') ?></select>
    <?php if (can('finance')): ?><select name="payment"><?= options(['due' => 'Payment due', 'paid' => 'Fully paid'], $f['payment'], 'Any payment') ?></select><?php endif; ?>
    <select name="billing"><?= options(['one_time' => 'One-time', 'monthly' => 'Monthly'], $f['billing'], 'Any billing') ?></select>
    <input type="month" name="month" value="<?= e($f['month']) ?>" title="Created in month">
    <button class="btn">Filter</button>
    <?php if (array_filter($f)): ?><a class="btn btn-link" href="<?= e(url('orders', ['view' => $view])) ?>">Clear</a><?php endif; ?>
</form>

<?php if ($view === 'board'): ?>
    <div class="board" data-board="order" data-endpoint="<?= e(url('orders')) ?>">
        <?php foreach (ORDER_STATUSES as $sk => [$sl, $sc]): $col = array_filter($list, fn($o) => $o['status'] === $sk); ?>
            <div class="board-col" data-status="<?= e($sk) ?>">
                <div class="board-head" style="--c:<?= $sc ?>"><span><?= e($sl) ?></span><em><?= count($col) ?></em></div>
                <div class="board-items">
                    <?php foreach ($col as $o): $svcs = $svcMap[$o['id']] ?? []; ?>
                        <div class="board-card" draggable="true" data-id="<?= $o['id'] ?>">
                            <a href="<?= e(url('orders', ['a' => 'view', 'id' => $o['id']])) ?>" class="bc-title"><?= e($o['client_name']) ?></a>
                            <div class="bc-sub"><?= e(excerpt($o['title'], 70)) ?></div>
                            <div class="chips"><?= service_chips($svcs) ?></div>
                            <div class="bc-foot">
                                <span class="avatars sm"><?php foreach ($assignMap[$o['id']] ?? [] as $aid) echo avatar(user_name($aid)); ?></span>
                                <b><?= money($o['price'], $o['currency']) ?></b>
                                <?php if ($o['due_date']): ?><small class="<?= is_overdue($o['due_date']) && !in_array($o['status'], CLOSED_STATUSES) ? 'text-danger' : 'muted' ?>"><?= fmt_date($o['due_date'], 'd M') ?></small><?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php else: ?>
    <div class="card p0 table-wrap">
        <table class="table orders-table">
            <thead><tr>
                <th>Order</th><th>Work by</th><th>Client</th><th class="num">Price</th><th>Status</th><th>Services</th><th>Note</th><th>Website</th><th>Deadline</th>
            </tr></thead>
            <tbody>
            <?php if (!$list): ?><tr><td colspan="9" class="empty">No orders found. <a href="<?= e(url('orders', ['a' => 'form'])) ?>">Create one</a> or <a href="<?= e(url('import')) ?>">import from Google Sheet</a>.</td></tr><?php endif; ?>
            <?php foreach ($list as $o): $st = ORDER_STATUSES[$o['status']] ?? ORDER_STATUSES['new']; ?>
                <tr style="--row:<?= $st[1] ?>" class="status-row">
                    <td><a class="strong" href="<?= e(url('orders', ['a' => 'view', 'id' => $o['id']])) ?>"><?= e(order_code((int)$o['id'])) ?></a>
                        <?php if ($o['order_url']): ?><a class="muted ext" href="<?= e(safe_href($o['order_url'])) ?>" target="_blank" rel="noopener noreferrer" title="<?= e($o['order_url']) ?>"><?= icon('external-link') ?></a><?php endif; ?>
                        <?php if ($o['billing_type'] === 'monthly'): ?><span class="tag">Monthly</span><?php endif; ?></td>
                    <td><span class="avatars sm"><?php foreach ($assignMap[$o['id']] ?? [] as $aid) echo avatar(user_name($aid)); ?></span></td>
                    <td><a href="<?= e(url('clients', ['a' => 'view', 'id' => $o['client_id']])) ?>"><?= e($o['client_name']) ?></a><div class="muted small"><?= e(excerpt($o['title'], 46)) ?></div></td>
                    <td class="num"><b><?= money($o['price'], $o['currency']) ?></b><div><?= payment_badge($o) ?></div></td>
                    <td><?= badge($st[0], $st[1]) ?></td>
                    <td class="chips"><?= service_chips($svcMap[$o['id']] ?? []) ?></td>
                    <td class="small muted" title="<?= e($o['note']) ?>"><?= e(excerpt($o['note'], 50)) ?></td>
                    <td class="small"><?= $o['website_url'] ? ext_link($o['website_url'], null, 26) : '' ?></td>
                    <td class="small <?= is_overdue($o['due_date']) && !in_array($o['status'], CLOSED_STATUSES) ? 'text-danger' : '' ?>"><?= $o['due_date'] ? fmt_date($o['due_date'], 'd M') : '<span class="muted">' . fmt_date($o['created_at'], 'd M') . '</span>' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= pager($total, $per, $pg, $qp) ?>
<?php endif; ?>
