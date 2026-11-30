<?php
require_perm('reports');
title('Reports');
$year = (int)(qs('year') ?: date('Y'));
$from = "$year-01-01";
$to = ($year + 1) . '-01-01';

$fees = [];
foreach (preg_split('/\r?\n/', (string)setting('platform_fees', "Fiverr=20\nUpwork=10")) as $line) {
    if (preg_match('/^\s*([^=]+?)\s*=\s*([\d.]+)/', $line, $m)) $fees[$m[1]] = (float)$m[2];
}

$orders = rows("SELECT id, platform, price, amount_paid, status, created_at, completed_at, client_id FROM orders WHERE deleted_at IS NULL AND created_at >= ? AND created_at < ?", [$from, $to]);
$payments = rows('SELECT amount, paid_at FROM payments WHERE paid_at >= ? AND paid_at < ?', [$from, $to]);

$months = [];
for ($i = 1; $i <= 12; $i++) $months[sprintf('%d-%02d', $year, $i)] = ['booked' => 0, 'net' => 0, 'received' => 0, 'count' => 0];
$byPlatform = [];
$valid = 0;
$sumValue = 0;
$daysToComplete = [];
foreach ($orders as $o) {
    $k = substr($o['created_at'], 0, 7);
    if ($o['status'] === 'cancelled') continue;
    $price = (float)$o['price'];
    $fee = $fees[$o['platform'] ?? ''] ?? 0;
    $months[$k]['booked'] += $price;
    $months[$k]['net'] += $price * (1 - $fee / 100);
    $months[$k]['count']++;
    $pl = $o['platform'] ?: 'Other';
    $byPlatform[$pl]['count'] = ($byPlatform[$pl]['count'] ?? 0) + 1;
    $byPlatform[$pl]['value'] = ($byPlatform[$pl]['value'] ?? 0) + $price;
    $valid++;
    $sumValue += $price;
    if ($o['completed_at']) $daysToComplete[] = max(0, (strtotime($o['completed_at']) - strtotime($o['created_at'])) / 86400);
}
foreach ($payments as $p) {
    $k = substr($p['paid_at'], 0, 7);
    if (isset($months[$k])) $months[$k]['received'] += (float)$p['amount'];
}
$maxMonth = max(1, ...array_map(fn($m) => max($m['booked'], $m['received']), array_values($months)));
$totBooked = array_sum(array_column($months, 'booked'));
$totNet = array_sum(array_column($months, 'net'));
$totReceived = array_sum(array_column($months, 'received'));

$closedList = in_list(CLOSED_STATUSES);
$team = rows("SELECT u.id, u.name,
    SUM(CASE WHEN o.status = 'completed' THEN 1 ELSE 0 END) AS completed,
    SUM(CASE WHEN o.status NOT IN ($closedList) THEN 1 ELSE 0 END) AS active,
    SUM(CASE WHEN o.status <> 'cancelled' THEN o.price / (SELECT COUNT(*) FROM order_assignees x WHERE x.order_id = o.id) ELSE 0 END) AS value
    FROM users u JOIN order_assignees a ON a.user_id = u.id JOIN orders o ON o.id = a.order_id AND o.deleted_at IS NULL AND o.created_at >= ? AND o.created_at < ?
    WHERE u.role <> 'client' GROUP BY u.id, u.name ORDER BY value DESC", [...CLOSED_STATUSES, $from, $to]);
$services = rows("SELECT s.service, COUNT(*) AS n, SUM(CASE WHEN s.status = 'done' THEN 1 ELSE 0 END) AS done
    FROM order_services s JOIN orders o ON o.id = s.order_id AND o.deleted_at IS NULL AND o.created_at >= ? AND o.created_at < ?
    GROUP BY s.service ORDER BY n DESC", [$from, $to]);
$maxSvc = max(1, ...array_map(fn($s) => (int)$s['n'], $services ?: [['n' => 1]]));
$topClients = rows("SELECT c.id, c.name, COUNT(o.id) AS n, SUM(o.price) AS value FROM orders o JOIN clients c ON c.id = o.client_id
    WHERE o.deleted_at IS NULL AND o.status <> 'cancelled' AND o.created_at >= ? AND o.created_at < ? GROUP BY c.id, c.name ORDER BY value DESC LIMIT 10", [$from, $to]);
$repeat = (int)val("SELECT COUNT(*) FROM (SELECT client_id FROM orders WHERE deleted_at IS NULL GROUP BY client_id HAVING COUNT(*) > 1) t");
$allClients = max(1, (int)val('SELECT COUNT(DISTINCT client_id) FROM orders WHERE deleted_at IS NULL'));
$years = array_unique(array_merge([(int)date('Y')], array_map('intval', array_column(rows('SELECT DISTINCT SUBSTR(created_at, 1, 4) AS y FROM orders WHERE deleted_at IS NULL'), 'y'))));
rsort($years);
?>
<div class="page-head">
    <div><h1>Reports &amp; analytics</h1><p class="muted">Net is after platform fees (<?= e(implode(', ', array_map(fn($k, $v) => "$k $v%", array_keys($fees), $fees))) ?>). Change fees in Settings.</p></div>
    <form method="get" class="inline-form"><input type="hidden" name="p" value="reports"><select name="year" onchange="this.form.submit()"><?= options(array_combine($years, $years), $year) ?></select></form>
</div>

<div class="stats">
    <div class="stat"><small>Booked (<?= $year ?>)</small><b><?= money($totBooked) ?></b><small class="muted"><?= $valid ?> orders</small></div>
    <div class="stat"><small>Net after fees</small><b><?= money($totNet) ?></b></div>
    <div class="stat"><small>Received (payments)</small><b><?= money($totReceived) ?></b></div>
    <div class="stat"><small>Avg. order value</small><b><?= money($valid ? $sumValue / $valid : 0) ?></b><small class="muted"><?= $daysToComplete ? round(array_sum($daysToComplete) / count($daysToComplete), 1) . ' days avg. to complete' : '' ?></small></div>
    <div class="stat"><small>Repeat clients</small><b><?= round($repeat / $allClients * 100) ?>%</b><small class="muted"><?= $repeat ?> of <?= $allClients ?></small></div>
</div>

<section class="card">
    <div class="card-head"><h3>Monthly revenue</h3><div class="legend"><span><i style="background:#4f46e5"></i>Booked</span><span><i style="background:#16a34a"></i>Received</span></div></div>
    <div class="month-chart">
        <?php foreach ($months as $k => $m): ?>
            <div class="mc-col" title="<?= e(date('M Y', strtotime($k . '-01'))) ?> — booked <?= e(money($m['booked'])) ?>, net <?= e(money($m['net'])) ?>, received <?= e(money($m['received'])) ?>, <?= $m['count'] ?> orders">
                <div class="mc-bars"><i style="height:<?= round($m['booked'] / $maxMonth * 100) ?>%;background:#4f46e5"></i><i style="height:<?= round($m['received'] / $maxMonth * 100) ?>%;background:#16a34a"></i></div>
                <small><?= date('M', strtotime($k . '-01')) ?></small>
                <b><?= $m['booked'] ? e(money($m['booked'])) : '' ?></b>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<div class="cols even">
    <section class="card p0">
        <div class="card-head pad"><h3>Team performance</h3></div>
        <table class="table"><thead><tr><th>Member</th><th class="num">Active</th><th class="num">Completed</th><th class="num">Value*</th></tr></thead><tbody>
            <?php if (!$team): ?><tr><td colspan="4" class="empty">No data.</td></tr><?php endif; ?>
            <?php foreach ($team as $t): ?><tr><td><?= avatar($t['name']) ?> <?= e($t['name']) ?></td><td class="num"><?= (int)$t['active'] ?></td><td class="num"><?= (int)$t['completed'] ?></td><td class="num"><?= money($t['value']) ?></td></tr><?php endforeach; ?>
        </tbody></table>
        <p class="muted small pad">*Order value split equally between people assigned.</p>
    </section>
    <section class="card">
        <h3>Services sold</h3>
        <div class="bars">
            <?php if (!$services): ?><p class="muted small">No data.</p><?php endif; ?>
            <?php foreach ($services as $s): ?>
                <div class="bar-row"><span class="bar-label"><?= e($s['service']) ?></span><span class="bar"><i style="width:<?= round($s['n'] / $maxSvc * 100) ?>%"></i></span><b><?= (int)$s['n'] ?></b></div>
            <?php endforeach; ?>
        </div>
    </section>
</div>
<div class="cols even">
    <section class="card p0">
        <div class="card-head pad"><h3>Top clients</h3></div>
        <table class="table"><tbody>
            <?php foreach ($topClients as $c): ?><tr><td><a href="<?= e(url('clients', ['a' => 'view', 'id' => $c['id']])) ?>"><?= e($c['name']) ?></a></td><td class="num small muted"><?= (int)$c['n'] ?> orders</td><td class="num"><b><?= money($c['value']) ?></b></td></tr><?php endforeach; ?>
            <?php if (!$topClients): ?><tr><td class="empty">No data.</td></tr><?php endif; ?>
        </tbody></table>
    </section>
    <section class="card p0">
        <div class="card-head pad"><h3>By platform</h3></div>
        <table class="table"><tbody>
            <?php arsort($byPlatform); foreach ($byPlatform as $pl => $d): ?><tr><td><?= e($pl) ?></td><td class="num small muted"><?= $d['count'] ?> orders</td><td class="num"><b><?= money($d['value']) ?></b></td></tr><?php endforeach; ?>
            <?php if (!$byPlatform): ?><tr><td class="empty">No data.</td></tr><?php endif; ?>
        </tbody></table>
    </section>
</div>
