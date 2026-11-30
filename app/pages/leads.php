<?php
require_staff();
$a = qs('a', 'board');
$id = qint('id');

if (is_post()) {
    $act = input('action');
    if ($act === 'save') {
        $data = [
            'name' => mb_substr(input('name'), 0, 190), 'company' => mb_substr(input('company'), 0, 190),
            'email' => mb_substr(input('email'), 0, 190), 'phone' => mb_substr(input('phone'), 0, 60),
            'platform' => in_array(input('platform'), PLATFORMS, true) ? input('platform') : null,
            'source' => mb_substr(input('source'), 0, 80), 'service_interest' => mb_substr(input('service_interest'), 0, 255),
            'est_value' => input_money('est_value'),
            'stage' => array_key_exists(input('stage'), LEAD_STAGES) ? input('stage') : 'new',
            'owner_id' => input_int('owner_id') ?: null, 'next_followup' => input_date('next_followup'),
            'notes' => input('notes'), 'lost_reason' => mb_substr(input('lost_reason'), 0, 255), 'updated_at' => now(),
        ];
        if ($data['name'] === '') {
            flash('error', 'Lead name is required.');
            back();
        }
        $lid = input_int('id');
        if ($lid) {
            update('leads', $data, $lid);
            log_activity('lead', $lid, 'updated');
        } else {
            $lid = insert('leads', $data + ['created_by' => uid(), 'created_at' => now()]);
            log_activity('lead', $lid, 'created', $data['name']);
            if ($data['owner_id']) notify((int)$data['owner_id'], 'New lead assigned: ' . $data['name'], url('leads', ['a' => 'view', 'id' => $lid]));
        }
        flash('success', 'Lead saved.');
        redirect(url('leads', ['a' => 'view', 'id' => $lid]));
    }
    if ($act === 'move') {
        $lid = input_int('id');
        $stage = input('status');
        if (!array_key_exists($stage, LEAD_STAGES)) json_out(['error' => 'Invalid stage'], 422);
        $l = row('SELECT * FROM leads WHERE id = ?', [$lid]);
        if (!$l) json_out(['error' => 'Not found'], 404);
        update('leads', ['stage' => $stage, 'updated_at' => now()], $lid);
        log_activity('lead', $lid, 'stage changed', enum_label(LEAD_STAGES, $l['stage']) . ' → ' . enum_label(LEAD_STAGES, $stage));
        if (!empty($_SERVER['HTTP_X_CSRF'])) json_out(['ok' => true]);
        back();
    }
    if ($act === 'note_add') {
        add_note('lead', input_int('id'), input('body'));
        redirect(url('leads', ['a' => 'view', 'id' => input_int('id')]));
    }
    if ($act === 'convert') {
        $l = row('SELECT * FROM leads WHERE id = ? AND deleted_at IS NULL', [input_int('id')]);
        if (!$l) back();
        $cid = $l['client_id'] ?: insert('clients', [
            'name' => $l['name'], 'company' => $l['company'], 'email' => $l['email'], 'phone' => $l['phone'], 'platform' => $l['platform'],
            'platform_username' => $l['name'], 'source' => $l['source'], 'notes' => $l['notes'], 'status' => 'active',
            'owner_id' => $l['owner_id'], 'created_by' => uid(), 'created_at' => now(),
        ]);
        update('leads', ['client_id' => $cid, 'stage' => 'won', 'updated_at' => now()], (int)$l['id']);
        $oid = insert('orders', [
            'client_id' => $cid, 'title' => $l['service_interest'] ?: 'New project', 'platform' => $l['platform'], 'price' => $l['est_value'],
            'currency' => setting('currency', 'USD'), 'status' => 'new', 'start_date' => today(), 'note' => $l['notes'], 'created_by' => uid(), 'created_at' => now(),
        ]);
        if ($l['owner_id']) set_order_assignees($oid, [(int)$l['owner_id']], $l['service_interest'] ?: 'New project');
        log_activity('lead', (int)$l['id'], 'converted to client + order', order_code($oid));
        log_activity('client', $cid, 'created from lead', $l['name']);
        log_activity('order', $oid, 'created from lead', $l['name']);
        flash('success', 'Lead won! Client and order created.');
        redirect(url('orders', ['a' => 'form', 'id' => $oid]));
    }
    if ($act === 'delete') {
        require_perm('delete');
        update('leads', ['deleted_at' => now()], input_int('id'));
        flash('success', 'Lead deleted.');
        redirect(url('leads'));
    }
}

if ($a === 'form') {
    $l = $id ? row('SELECT * FROM leads WHERE id = ? AND deleted_at IS NULL', [$id]) : null;
    $l = $l ?? ['id' => 0, 'name' => '', 'company' => '', 'email' => '', 'phone' => '', 'platform' => 'Fiverr', 'source' => '', 'service_interest' => '',
        'est_value' => '', 'stage' => qs('stage') ?: 'new', 'owner_id' => uid(), 'next_followup' => date('Y-m-d', strtotime('+2 days')), 'notes' => '', 'lost_reason' => ''];
    title($l['id'] ? 'Edit lead' : 'New lead');
    ?>
    <div class="page-head"><h1><?= $l['id'] ? 'Edit lead' : 'New lead' ?></h1><a class="btn" href="<?= e(url('leads')) ?>">Cancel</a></div>
    <form method="post" class="card stack">
        <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
        <div class="grid-3">
            <label>Name / username<input name="name" value="<?= e($l['name']) ?>" required></label>
            <label>Company<input name="company" value="<?= e($l['company']) ?>"></label>
            <label>Platform<select name="platform"><?= options(PLATFORMS, $l['platform'], '—') ?></select></label>
        </div>
        <div class="grid-3">
            <label>Email<input type="email" name="email" value="<?= e($l['email']) ?>"></label>
            <label>Phone / WhatsApp<input name="phone" value="<?= e($l['phone']) ?>"></label>
            <label>Source<input name="source" value="<?= e($l['source']) ?>" placeholder="Fiverr inbox, Upwork invite, referral…"></label>
        </div>
        <div class="grid-4">
            <label class="span-2">Interested in<input name="service_interest" value="<?= e($l['service_interest']) ?>" placeholder="GA4 + Google Ads conversion tracking"></label>
            <label>Estimated value<input name="est_value" inputmode="decimal" value="<?= e($l['est_value']) ?>"></label>
            <label>Stage<select name="stage"><?= options(LEAD_STAGES, $l['stage']) ?></select></label>
        </div>
        <div class="grid-3">
            <label>Owner<select name="owner_id"><?= options(staff_options(), $l['owner_id'], '—') ?></select></label>
            <label>Next follow-up<input type="date" name="next_followup" value="<?= e($l['next_followup']) ?>"></label>
            <label>Lost reason (if lost)<input name="lost_reason" value="<?= e($l['lost_reason']) ?>"></label>
        </div>
        <label>Notes<textarea name="notes" rows="4"><?= e($l['notes']) ?></textarea></label>
        <div><button class="btn btn-primary">Save lead</button></div>
    </form>
    <?php
    return;
}

if ($a === 'view') {
    $l = row('SELECT * FROM leads WHERE id = ? AND deleted_at IS NULL', [$id]);
    if (!$l) redirect(url('leads'));
    title($l['name']);
    ?>
    <div class="page-head">
        <div><div class="crumbs"><a href="<?= e(url('leads')) ?>">Leads</a> / <?= e($l['name']) ?></div>
            <h1><?= e($l['name']) ?> <?= enum_badge(LEAD_STAGES, $l['stage']) ?></h1>
            <div class="meta-row"><?= $l['company'] ? '<span>' . e($l['company']) . '</span>' : '' ?><?= $l['platform'] ? '<span>' . e($l['platform']) . '</span>' : '' ?><span>Est. <?= money($l['est_value']) ?></span></div></div>
        <div class="actions">
            <?php if ($l['stage'] !== 'won'): ?>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="convert"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn-primary"><?= icon('trophy') ?> Won → create order</button></form>
            <?php elseif ($l['client_id']): ?><a class="btn" href="<?= e(url('clients', ['a' => 'view', 'id' => $l['client_id']])) ?>">Open client</a><?php endif; ?>
            <a class="btn" href="<?= e(url('meetings', ['a' => 'form', 'lead_id' => $id])) ?>"><?= icon('video') ?> Meeting</a>
            <a class="btn" href="<?= e(url('leads', ['a' => 'form', 'id' => $id])) ?>"><?= icon('pencil') ?></a>
            <?php if (can('delete')): ?><form method="post" data-confirm="Delete this lead?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn-ghost-danger"><?= icon('trash-2') ?></button></form><?php endif; ?>
        </div>
    </div>
    <div class="cols">
        <div class="col-main">
            <section class="card">
                <h3>Notes &amp; activity</h3>
                <form method="post" class="note-form"><?= csrf_field() ?><input type="hidden" name="action" value="note_add"><input type="hidden" name="id" value="<?= $id ?>">
                    <textarea name="body" rows="2" placeholder="Log a call, message or follow-up…" required></textarea><button class="btn btn-sm btn-primary">Add note</button></form>
                <?php require_once __DIR__ . '/../views/timeline.php'; render_timeline(timeline('lead', $id)); ?>
            </section>
        </div>
        <div class="col-side">
            <section class="card"><h3>Details</h3>
                <div class="kv">
                    <div><span>Interested in</span><b><?= e($l['service_interest'] ?: '—') ?></b></div>
                    <div><span>Email</span><b><?= e($l['email'] ?: '—') ?></b></div>
                    <div><span>Phone</span><b><?= e($l['phone'] ?: '—') ?></b></div>
                    <div><span>Source</span><b><?= e($l['source'] ?: '—') ?></b></div>
                    <div><span>Owner</span><b><?= e(user_name($l['owner_id']) ?: '—') ?></b></div>
                    <div><span>Follow-up</span><b class="<?= is_overdue($l['next_followup']) ? 'text-danger' : '' ?>"><?= fmt_date($l['next_followup']) ?></b></div>
                    <?php if ($l['lost_reason']): ?><div><span>Lost reason</span><b><?= e($l['lost_reason']) ?></b></div><?php endif; ?>
                </div>
                <?php if ($l['notes']): ?><div class="prose small note-box"><?= rich($l['notes']) ?></div><?php endif; ?>
            </section>
        </div>
    </div>
    <?php
    return;
}

// ---------- Board ----------
title('Leads Pipeline');
$owner = qs('owner');
$params = [];
$extra = '';
if ((int)$owner) {
    $extra = ' AND owner_id = ?';
    $params[] = (int)$owner;
}
$leads = rows("SELECT * FROM leads WHERE deleted_at IS NULL $extra AND (stage NOT IN ('won','lost') OR updated_at >= ?) ORDER BY next_followup IS NULL, next_followup, id DESC", [...$params, date('Y-m-d', strtotime('-60 days'))]);
$openValue = array_sum(array_map(fn($l) => in_array($l['stage'], ['won', 'lost']) ? 0 : (float)$l['est_value'], $leads));
$wonCount = (int)val("SELECT COUNT(*) FROM leads WHERE deleted_at IS NULL AND stage = 'won' AND updated_at >= ?", [date('Y-m-01')]);
$closed = (int)val("SELECT COUNT(*) FROM leads WHERE deleted_at IS NULL AND stage IN ('won','lost')");
$winRate = $closed ? round(100 * (int)val("SELECT COUNT(*) FROM leads WHERE deleted_at IS NULL AND stage = 'won'") / $closed) : 0;
?>
<div class="page-head">
    <div><h1>Leads Pipeline</h1><p class="muted"><?= money($openValue) ?> open pipeline · <?= $wonCount ?> won this month · <?= $winRate ?>% win rate</p></div>
    <div class="actions">
        <form method="get" class="inline-form"><input type="hidden" name="p" value="leads"><select name="owner" onchange="this.form.submit()"><?= options(staff_options(), $owner, 'All owners') ?></select></form>
        <a class="btn btn-primary" href="<?= e(url('leads', ['a' => 'form'])) ?>"><?= icon('plus') ?> New lead</a>
    </div>
</div>
<div class="board" data-board="lead" data-endpoint="<?= e(url('leads')) ?>" data-action="move">
    <?php foreach (LEAD_STAGES as $sk => [$sl, $sc]): $col = array_filter($leads, fn($l) => $l['stage'] === $sk); ?>
        <div class="board-col" data-status="<?= e($sk) ?>">
            <div class="board-head" style="--c:<?= $sc ?>"><span><?= e($sl) ?></span><em><?= count($col) ?> · <?= money(array_sum(array_column($col, 'est_value'))) ?></em></div>
            <div class="board-items">
                <?php foreach ($col as $l): ?>
                    <div class="board-card" draggable="true" data-id="<?= $l['id'] ?>">
                        <a class="bc-title" href="<?= e(url('leads', ['a' => 'view', 'id' => $l['id']])) ?>"><?= e($l['name']) ?></a>
                        <div class="bc-sub"><?= e(excerpt($l['service_interest'], 60)) ?></div>
                        <div class="bc-foot">
                            <?= $l['owner_id'] ? avatar(user_name($l['owner_id'])) : '' ?>
                            <b><?= money($l['est_value']) ?></b>
                            <?php if ($l['next_followup']): ?><small class="<?= is_overdue($l['next_followup']) && !in_array($sk, ['won', 'lost']) ? 'text-danger' : 'muted' ?>"><?= icon('bell') ?><?= fmt_date($l['next_followup'], 'd M') ?></small><?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
                <a class="board-add" href="<?= e(url('leads', ['a' => 'form', 'stage' => $sk])) ?>">+ Add</a>
            </div>
        </div>
    <?php endforeach; ?>
</div>
