<?php
// Client portal — only for users with role "client".
$me = current_user();
$cid = (int)$me['client_id'];
$client = row('SELECT * FROM clients WHERE id = ? AND deleted_at IS NULL', [$cid]);
title('My Projects');
if (!$client) {
    echo '<div class="card empty">Your account is not linked to a client yet. Please contact us.</div>';
    return;
}

if (is_post() && input('action') === 'share_access') {
    $orderId = input_int('order_id') ?: null;
    if ($orderId && (int)val('SELECT client_id FROM orders WHERE id = ?', [$orderId]) !== $cid) deny();
    $type = array_key_exists(input('type'), CREDENTIAL_TYPES) ? input('type') : 'other';
    $credId = insert('credentials', [
        'client_id' => $cid, 'order_id' => $orderId, 'type' => $type, 'label' => mb_substr(input('label') ?: CREDENTIAL_TYPES[$type], 0, 190),
        'url' => normalize_url(input('url')), 'username' => mb_substr(input('username'), 0, 255),
        'secret_enc' => encrypt_str((string)($_POST['secret'] ?? '')), 'notes_enc' => encrypt_str((string)($_POST['notes'] ?? '')),
        'submitted_by_client' => 1, 'created_by' => uid(), 'created_at' => now(),
    ]);
    log_activity($orderId ? 'order' : 'client', $orderId ?: $cid, 'client shared access', CREDENTIAL_TYPES[$type]);
    $targets = $orderId ? order_assignee_ids($orderId) : [];
    if ($client['owner_id']) $targets[] = (int)$client['owner_id'];
    if (!$targets) $targets = array_map('intval', array_column(rows("SELECT id FROM users WHERE role IN ('admin','manager') AND active = 1"), 'id'));
    foreach (array_unique($targets) as $t) notify($t, $client['name'] . ' shared access: ' . CREDENTIAL_TYPES[$type], url('vault', ['client_id' => $cid]));
    if ($orderId) {
        $o = row('SELECT status FROM orders WHERE id = ?', [$orderId]);
        if ($o && $o['status'] === 'waiting_access') {
            update('orders', ['status' => 'in_progress', 'updated_at' => now()], $orderId);
            log_activity('order', $orderId, 'status changed', 'Waiting for Access → In Progress (client shared access)');
        }
    }
    flash('success', 'Thank you! Your access details were sent securely (encrypted) to our team.');
    redirect(url('portal'));
}

$orders = rows('SELECT * FROM orders WHERE client_id = ? AND deleted_at IS NULL ORDER BY id DESC', [$cid]);
$svcMap = services_for_orders(array_map('intval', array_column($orders, 'id')));
$meetings = rows("SELECT * FROM meetings WHERE client_id = ? AND invite_client = 1 AND status = 'scheduled' AND start_at >= ? ORDER BY start_at LIMIT 5", [$cid, date('Y-m-d H:i:s', time() - 3600)]);
$waiting = array_filter($orders, fn($o) => $o['status'] === 'waiting_access');
$openOrderOpts = [];
foreach ($orders as $o) if (!in_array($o['status'], CLOSED_STATUSES)) $openOrderOpts[$o['id']] = order_code((int)$o['id']) . ' — ' . excerpt($o['title'], 50);
?>
<div class="page-head">
    <div><h1>Welcome, <?= e(explode(' ', $me['name'])[0]) ?> 👋</h1><p class="muted">Track your projects with <?= e(setting('company_name', 'GrowthUper')) ?>, message the team and join meetings.</p></div>
    <a class="btn btn-primary" href="<?= e(url('messages')) ?>"><?= icon('message-square') ?> Message us</a>
</div>

<?php if ($waiting): ?>
    <div class="flash flash-info"><b>We are waiting for access from you</b> to continue <?= count($waiting) ?> project<?= count($waiting) > 1 ? 's' : '' ?>. Please use the <a href="#share">Share access securely</a> form below.</div>
<?php endif; ?>

<?php if ($meetings): ?>
    <section class="card">
        <h3>Upcoming meetings</h3>
        <?php foreach ($meetings as $m): ?>
            <div class="meeting-mini">
                <div class="date-box"><b><?= date('d', strtotime($m['start_at'])) ?></b><small><?= date('M', strtotime($m['start_at'])) ?></small></div>
                <div class="grow"><a href="<?= e(url('meetings', ['a' => 'view', 'id' => $m['id']])) ?>"><?= e($m['title']) ?></a><div class="small muted"><?= date('h:i A', strtotime($m['start_at'])) ?> (<?= e(setting('timezone', 'Asia/Dhaka')) ?>)</div></div>
                <?php if ($m['meeting_url']): ?><a class="btn btn-sm btn-primary" target="_blank" rel="noopener" href="<?= e(safe_href($m['meeting_url'])) ?>">Join</a><?php endif; ?>
            </div>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<h2 class="section-title">Your projects</h2>
<?php if (!$orders): ?><div class="card empty">No projects yet.</div><?php endif; ?>
<div class="portal-grid">
    <?php foreach ($orders as $o): $svcs = $svcMap[$o['id']] ?? []; $done = count(array_filter($svcs, fn($s) => $s['status'] === 'done')); $pct = $o['status'] === 'completed' ? 100 : ($svcs ? round($done / count($svcs) * 100) : 0); ?>
        <section class="card">
            <div class="card-head"><b><?= e(order_code((int)$o['id'])) ?></b><?= enum_badge(ORDER_STATUSES, $o['status']) ?></div>
            <h3><?= e($o['title']) ?></h3>
            <div class="progress big"><span style="width:<?= $pct ?>%"></span></div>
            <small class="muted"><?= $pct ?>% complete<?= $o['due_date'] ? ' · Expected by ' . fmt_date($o['due_date']) : '' ?></small>
            <?php if ($svcs): ?>
                <ul class="check-list">
                    <?php foreach ($svcs as $s): ?><li class="<?= e($s['status']) ?>"><?= $s['status'] === 'done' ? icon('circle-check-big') : ($s['status'] === 'blocked' ? icon('circle-alert') : icon('circle')) ?> <?= e($s['service']) ?> <small class="muted"><?= e(SERVICE_STATUSES[$s['status']][0] ?? '') ?></small></li><?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <?php $links = rows("SELECT * FROM links WHERE entity_type = 'order' AND entity_id = ? AND label IN ('Report','Final Report','Audit Report','Documentation')", [$o['id']]); ?>
            <?php foreach ($links as $l): ?><div class="mini-row"><span><?= icon('file-text') ?> <?= ext_link($l['url'], $l['label']) ?></span></div><?php endforeach; ?>
            <details><summary class="small">Files</summary><?php require_once __DIR__ . '/../views/files.php'; render_files(files_for('order', (int)$o['id']), 'order', (int)$o['id']); ?></details>
        </section>
    <?php endforeach; ?>
</div>

<section class="card narrow" id="share">
    <h3><?= icon('lock') ?> Share access securely</h3>
    <p class="muted small">Send logins (website admin, Google Tag Manager, Analytics, Ads…) here instead of chat or email. Everything is encrypted and only our assigned team can see it. Where possible, prefer adding us as a user in the platform instead of sharing your password.</p>
    <form method="post" class="stack" autocomplete="off">
        <?= csrf_field() ?><input type="hidden" name="action" value="share_access">
        <div class="grid-2">
            <label>For project<select name="order_id"><?= options($openOrderOpts, array_key_first($waiting) !== null ? array_values($waiting)[0]['id'] : null, '— General —') ?></select></label>
            <label>What is it?<select name="type"><?= options(CREDENTIAL_TYPES, 'website') ?></select></label>
        </div>
        <div class="grid-2">
            <label>Label<input name="label" placeholder="e.g. WordPress admin"></label>
            <label>Login URL<input name="url" placeholder="https://yoursite.com/wp-admin"></label>
        </div>
        <div class="grid-2">
            <label>Username / email<input name="username" autocomplete="off"></label>
            <label>Password<input type="password" name="secret" autocomplete="new-password"></label>
        </div>
        <label>Notes (2FA instructions, etc.)<textarea name="notes" rows="2"></textarea></label>
        <div><button class="btn btn-primary"><?= icon('send') ?> Send securely</button></div>
    </form>
</section>
