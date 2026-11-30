<?php
require_staff();
$term = qs('q');
title('Search');
$like = '%' . $term . '%';
$clients = $orders = $leads = [];
if (mb_strlen($term) >= 2) {
    $clients = rows('SELECT * FROM clients WHERE deleted_at IS NULL AND (name LIKE ? OR platform_username LIKE ? OR company LIKE ? OR email LIKE ? OR website LIKE ? OR phone LIKE ?) ORDER BY name LIMIT 20', array_fill(0, 6, $like));
    $oParams = array_fill(0, 7, $like);
    $idClause = '';
    if (preg_match('/^ORD-?0*(\d+)$/i', $term, $m)) {
        $idClause = ' OR o.id = ?';
        $oParams[] = (int)$m[1];
    }
    $orders = rows("SELECT o.*, c.name AS client_name FROM orders o JOIN clients c ON c.id = o.client_id WHERE o.deleted_at IS NULL AND (o.title LIKE ? OR o.order_url LIKE ? OR o.website_url LIKE ? OR o.admin_url LIKE ? OR o.note LIKE ? OR o.description LIKE ? OR c.name LIKE ?$idClause) ORDER BY o.id DESC LIMIT 30", $oParams);
    $leads = rows('SELECT * FROM leads WHERE deleted_at IS NULL AND (name LIKE ? OR company LIKE ? OR email LIKE ? OR service_interest LIKE ?) ORDER BY id DESC LIMIT 20', array_fill(0, 4, $like));
}
?>
<div class="page-head"><h1>Search results for “<?= e($term) ?>”</h1></div>
<?php if (mb_strlen($term) < 2): ?><div class="card empty">Type at least 2 characters.</div><?php return; endif; ?>
<?php if (!$clients && !$orders && !$leads): ?><div class="card empty">Nothing found.</div><?php endif; ?>
<?php if ($clients): ?>
    <section class="card"><h3>Clients</h3>
        <?php foreach ($clients as $c): ?><div class="mini-row"><a href="<?= e(url('clients', ['a' => 'view', 'id' => $c['id']])) ?>"><?= avatar($c['name']) ?> <?= e($c['name']) ?></a><small class="muted"><?= e(trim($c['platform'] . ' ' . $c['company'] . ' ' . $c['email'])) ?></small></div><?php endforeach; ?>
    </section>
<?php endif; ?>
<?php if ($orders): ?>
    <section class="card"><h3>Orders</h3>
        <?php foreach ($orders as $o): ?><div class="mini-row"><a href="<?= e(url('orders', ['a' => 'view', 'id' => $o['id']])) ?>"><b><?= e(order_code((int)$o['id'])) ?></b> · <?= e($o['client_name']) ?> — <?= e(excerpt($o['title'], 60)) ?></a><?= enum_badge(ORDER_STATUSES, $o['status']) ?></div><?php endforeach; ?>
    </section>
<?php endif; ?>
<?php if ($leads): ?>
    <section class="card"><h3>Leads</h3>
        <?php foreach ($leads as $l): ?><div class="mini-row"><a href="<?= e(url('leads', ['a' => 'view', 'id' => $l['id']])) ?>"><?= e($l['name']) ?></a><?= enum_badge(LEAD_STAGES, $l['stage']) ?></div><?php endforeach; ?>
    </section>
<?php endif; ?>
