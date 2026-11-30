<?php
require_staff();
title('Dashboard');
$me = current_user();
$closed = in_list(CLOSED_STATUSES);
$monthStart = date('Y-m-01');

$active = (int)val("SELECT COUNT(*) FROM orders WHERE deleted_at IS NULL AND status NOT IN ($closed)", CLOSED_STATUSES);
$waiting = (int)val("SELECT COUNT(*) FROM orders WHERE deleted_at IS NULL AND status = 'waiting_access'");
$myActive = (int)val("SELECT COUNT(*) FROM orders o JOIN order_assignees a ON a.order_id = o.id WHERE a.user_id = ? AND o.deleted_at IS NULL AND o.status NOT IN ($closed)", [uid(), ...CLOSED_STATUSES]);
$overdueOrders = (int)val("SELECT COUNT(*) FROM orders WHERE deleted_at IS NULL AND status NOT IN ($closed) AND due_date < ?", [...CLOSED_STATUSES, today()]);
$completedMonth = (int)val("SELECT COUNT(*) FROM orders WHERE deleted_at IS NULL AND status = 'completed' AND completed_at >= ?", [$monthStart]);
$newMonth = (int)val('SELECT COUNT(*) FROM orders WHERE deleted_at IS NULL AND created_at >= ?', [$monthStart]);
if (can('finance')) {
    $revenueMonth = (float)val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE paid_at >= ?', [$monthStart]);
    $bookedMonth = (float)val("SELECT COALESCE(SUM(price),0) FROM orders WHERE deleted_at IS NULL AND status <> 'cancelled' AND created_at >= ?", [$monthStart]);
    $dueTotal = (float)val("SELECT COALESCE(SUM(price - amount_paid),0) FROM orders WHERE deleted_at IS NULL AND status <> 'cancelled' AND price > amount_paid");
}

$myTasks = rows("SELECT * FROM tasks WHERE deleted_at IS NULL AND assignee_id = ? AND status <> 'done' ORDER BY due_date IS NULL, due_date, id LIMIT 8", [uid()]);
$meetings = rows("SELECT m.*, c.name AS client_name FROM meetings m LEFT JOIN clients c ON c.id = m.client_id WHERE m.status = 'scheduled' AND m.start_at >= ? AND m.start_at <= ? ORDER BY m.start_at LIMIT 6",
    [date('Y-m-d H:i:s', time() - 3600), date('Y-m-d 23:59:59', strtotime('+7 days'))]);
$followups = rows("SELECT * FROM leads WHERE deleted_at IS NULL AND stage NOT IN ('won','lost') AND next_followup <= ? ORDER BY next_followup LIMIT 6", [today()]);
$byStatus = [];
foreach (rows('SELECT status, COUNT(*) AS n FROM orders WHERE deleted_at IS NULL GROUP BY status') as $r) $byStatus[$r['status']] = (int)$r['n'];
$workload = rows("SELECT u.id, u.name, COUNT(o.id) AS n FROM users u
    LEFT JOIN order_assignees a ON a.user_id = u.id
    LEFT JOIN orders o ON o.id = a.order_id AND o.deleted_at IS NULL AND o.status NOT IN ($closed)
    WHERE u.role <> 'client' AND u.active = 1 GROUP BY u.id, u.name ORDER BY n DESC, u.name", CLOSED_STATUSES);
$maxLoad = max(1, ...array_map(fn($w) => (int)$w['n'], $workload ?: [['n' => 1]]));
$recentOrders = rows("SELECT o.*, c.name AS client_name FROM orders o JOIN clients c ON c.id = o.client_id WHERE o.deleted_at IS NULL AND o.status NOT IN ($closed) ORDER BY COALESCE(o.updated_at, o.created_at) DESC LIMIT 8", CLOSED_STATUSES);
$recentAct = rows('SELECT * FROM activities ORDER BY id DESC LIMIT 12');
$hour = (int)date('G');
$greet = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
?>
<div class="page-head">
    <div><h1><?= $greet ?>, <?= e(explode(' ', $me['name'])[0]) ?> 👋</h1><p class="muted"><?= date('l, d F Y') ?> · You have <?= $myActive ?> active orders and <?= count($myTasks) ?> open tasks.</p></div>
</div>

<div class="stats">
    <a class="stat" href="<?= e(url('orders', ['status' => 'open'])) ?>"><small>Active orders</small><b><?= $active ?></b><small class="muted"><?= $newMonth ?> new this month</small></a>
    <a class="stat" href="<?= e(url('orders', ['status' => 'waiting_access'])) ?>"><small>Waiting for access</small><b class="<?= $waiting ? 'text-warn' : '' ?>"><?= $waiting ?></b><small class="muted"><?= $overdueOrders ?> past deadline</small></a>
    <a class="stat" href="<?= e(url('orders', ['status' => 'completed', 'month' => date('Y-m')])) ?>"><small>Completed this month</small><b><?= $completedMonth ?></b></a>
    <?php if (can('finance')): ?>
        <a class="stat" href="<?= e(url('payments')) ?>"><small>Received this month</small><b><?= money($revenueMonth) ?></b><small class="muted"><?= money($bookedMonth) ?> booked</small></a>
        <a class="stat" href="<?= e(url('orders', ['payment' => 'due'])) ?>"><small>Payment due</small><b class="<?= $dueTotal > 0 ? 'text-danger' : '' ?>"><?= money($dueTotal) ?></b></a>
    <?php endif; ?>
</div>

<div class="cols">
    <div class="col-main">
        <section class="card">
            <div class="card-head"><h3>Orders by status</h3><a href="<?= e(url('orders', ['view' => 'board'])) ?>" class="small">Open board →</a></div>
            <div class="status-bar">
                <?php $tot = max(1, array_sum($byStatus)); foreach (ORDER_STATUSES as $k => [$l, $c]): if (empty($byStatus[$k])) continue; ?>
                    <a href="<?= e(url('orders', ['status' => $k])) ?>" style="flex:<?= $byStatus[$k] ?>;background:<?= $c ?>" title="<?= e($l) ?>: <?= $byStatus[$k] ?>"></a>
                <?php endforeach; ?>
            </div>
            <div class="legend">
                <?php foreach (ORDER_STATUSES as $k => [$l, $c]): ?>
                    <a href="<?= e(url('orders', ['status' => $k])) ?>"><i style="background:<?= $c ?>"></i><?= e($l) ?> <b><?= $byStatus[$k] ?? 0 ?></b></a>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="card p0">
            <div class="card-head pad"><h3>Recently updated active orders</h3><a class="small" href="<?= e(url('orders', ['status' => 'open'])) ?>">All →</a></div>
            <table class="table">
                <tbody>
                <?php if (!$recentOrders): ?><tr><td class="empty">No active orders. <a href="<?= e(url('orders', ['a' => 'form'])) ?>">Create one</a> or <a href="<?= e(url('import')) ?>">import your Google Sheet</a>.</td></tr><?php endif; ?>
                <?php foreach ($recentOrders as $o): ?>
                    <tr><td><a class="strong" href="<?= e(url('orders', ['a' => 'view', 'id' => $o['id']])) ?>"><?= e($o['client_name']) ?></a><div class="small muted"><?= e(order_code((int)$o['id'])) ?> · <?= e(excerpt($o['title'], 50)) ?></div></td>
                        <td><?= enum_badge(ORDER_STATUSES, $o['status']) ?></td>
                        <td class="small <?= is_overdue($o['due_date']) ? 'text-danger' : 'muted' ?>"><?= $o['due_date'] ? 'Due ' . fmt_date($o['due_date'], 'd M') : '' ?></td>
                        <td class="small muted"><?= e(time_ago($o['updated_at'] ?: $o['created_at'])) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </section>

        <section class="card">
            <h3>Team workload <small class="muted">(active orders)</small></h3>
            <div class="bars">
                <?php foreach ($workload as $w): ?>
                    <a class="bar-row" href="<?= e(url('orders', ['assignee' => $w['id'], 'status' => 'open'])) ?>">
                        <span class="bar-label"><?= avatar($w['name']) ?> <?= e($w['name']) ?></span>
                        <span class="bar"><i style="width:<?= round((int)$w['n'] / $maxLoad * 100) ?>%"></i></span>
                        <b><?= (int)$w['n'] ?></b>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    </div>

    <div class="col-side">
        <section class="card">
            <div class="card-head"><h3>My tasks</h3><a class="small" href="<?= e(url('tasks')) ?>">All →</a></div>
            <?php if (!$myTasks): ?><p class="muted small">Nothing on your plate. 🎉</p><?php endif; ?>
            <ul class="task-list">
                <?php foreach ($myTasks as $t): ?>
                    <li>
                        <form method="post" action="<?= e(url('tasks')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $t['id'] ?>"><button class="tick"><?= icon('circle') ?></button></form>
                        <a href="<?= e(url('tasks', ['a' => 'form', 'id' => $t['id']])) ?>"><?= e($t['title']) ?></a>
                        <span class="small <?= is_overdue($t['due_date']) ? 'text-danger' : 'muted' ?>"><?= $t['due_date'] ? fmt_date($t['due_date'], 'd M') : '' ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>

        <section class="card">
            <div class="card-head"><h3>Upcoming meetings</h3><a class="btn btn-sm" href="<?= e(url('meetings', ['a' => 'form'])) ?>"><?= icon('plus') ?></a></div>
            <?php if (!$meetings): ?><p class="muted small">No meetings in the next 7 days.</p><?php endif; ?>
            <?php foreach ($meetings as $m): ?>
                <div class="meeting-mini">
                    <div class="date-box"><b><?= date('d', strtotime($m['start_at'])) ?></b><small><?= date('M', strtotime($m['start_at'])) ?></small></div>
                    <div class="grow"><a href="<?= e(url('meetings', ['a' => 'view', 'id' => $m['id']])) ?>"><?= e($m['title']) ?></a>
                        <div class="small muted"><?= date('h:i A', strtotime($m['start_at'])) ?><?= $m['client_name'] ? ' · ' . e($m['client_name']) : '' ?></div></div>
                    <?php if ($m['meeting_url']): ?><a class="btn btn-sm btn-primary" target="_blank" rel="noopener" href="<?= e(safe_href($m['meeting_url'])) ?>">Join</a><?php endif; ?>
                </div>
            <?php endforeach; ?>
        </section>

        <?php if ($followups): ?>
            <section class="card">
                <h3>Lead follow-ups due</h3>
                <?php foreach ($followups as $l): ?>
                    <div class="mini-row"><a href="<?= e(url('leads', ['a' => 'view', 'id' => $l['id']])) ?>"><?= e($l['name']) ?></a><small class="<?= is_overdue($l['next_followup']) ? 'text-danger' : 'muted' ?>"><?= fmt_date($l['next_followup'], 'd M') ?></small></div>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>

        <section class="card">
            <h3>Recent activity</h3>
            <ul class="timeline compact">
                <?php foreach ($recentAct as $act):
                    $link = match ($act['entity_type']) {
                        'order' => url('orders', ['a' => 'view', 'id' => $act['entity_id']]),
                        'client' => url('clients', ['a' => 'view', 'id' => $act['entity_id']]),
                        'lead' => url('leads', ['a' => 'view', 'id' => $act['entity_id']]),
                        'meeting' => url('meetings', ['a' => 'view', 'id' => $act['entity_id']]),
                        default => '',
                    }; ?>
                    <li class="tl-act"><span class="tl-dot"></span><div class="small"><b><?= e(user_name($act['user_id']) ?: 'System') ?></b> <?= e($act['action']) ?>
                        <?php if ($link): ?><a href="<?= e($link) ?>"><?= e($act['entity_type'] === 'order' ? order_code((int)$act['entity_id']) : $act['entity_type']) ?></a><?php endif; ?>
                        <?= $act['details'] ? '<span class="muted">' . e(excerpt($act['details'], 50)) . '</span>' : '' ?>
                        <span class="muted">· <?= e(time_ago($act['created_at'])) ?></span></div></li>
                <?php endforeach; ?>
            </ul>
        </section>
    </div>
</div>
