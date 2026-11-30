<?php
require_perm('finance');
$a = qs('a', 'list');

if (is_post()) {
    $act = input('action');
    if ($act === 'save') {
        $orderId = input_int('order_id') ?: null;
        $o = $orderId ? get_order($orderId) : null;
        $amount = input_money('amount');
        if ($amount == 0.0) {
            flash('error', 'Enter an amount.');
            back();
        }
        insert('payments', [
            'order_id' => $orderId, 'client_id' => $o['client_id'] ?? (input_int('client_id') ?: null), 'amount' => $amount,
            'currency' => in_array(input('currency'), CURRENCIES, true) ? input('currency') : ($o['currency'] ?? setting('currency', 'USD')),
            'method' => in_array(input('method'), PAYMENT_METHODS, true) ? input('method') : 'Other',
            'reference' => mb_substr(input('reference'), 0, 190), 'paid_at' => input_date('paid_at') ?? today(),
            'note' => mb_substr(input('note'), 0, 500), 'created_by' => uid(), 'created_at' => now(),
        ]);
        if ($orderId) {
            recalc_order_paid($orderId);
            log_activity('order', $orderId, 'payment recorded', money($amount, input('currency')));
        }
        flash('success', 'Payment recorded.');
        redirect($orderId ? url('orders', ['a' => 'view', 'id' => $orderId]) : url('payments'));
    }
    if ($act === 'delete') {
        require_perm('delete');
        $p = row('SELECT * FROM payments WHERE id = ?', [input_int('id')]);
        if ($p) {
            q('DELETE FROM payments WHERE id = ?', [$p['id']]);
            if ($p['order_id']) {
                recalc_order_paid((int)$p['order_id']);
                log_activity('order', (int)$p['order_id'], 'payment deleted', money($p['amount'], $p['currency']));
            }
        }
        flash('success', 'Payment deleted.');
        back(url('payments'));
    }
}

if ($a === 'form') {
    $oid = qint('order_id');
    $o = $oid ? get_order($oid) : null;
    $orderOpts = [];
    foreach (rows('SELECT o.id, o.price, o.amount_paid, o.currency, c.name FROM orders o JOIN clients c ON c.id = o.client_id WHERE o.deleted_at IS NULL AND (o.price > o.amount_paid OR o.id = ?) ORDER BY o.id DESC LIMIT 400', [$oid]) as $r) {
        $orderOpts[$r['id']] = order_code((int)$r['id']) . ' · ' . $r['name'] . ' — due ' . money((float)$r['price'] - (float)$r['amount_paid'], $r['currency']);
    }
    title('Record payment');
    ?>
    <div class="page-head"><h1>Record payment</h1><a class="btn" href="<?= e($o ? url('orders', ['a' => 'view', 'id' => $oid]) : url('payments')) ?>">Cancel</a></div>
    <form method="post" class="card stack narrow">
        <?= csrf_field() ?><input type="hidden" name="action" value="save">
        <label>Order<select name="order_id"><?= options($orderOpts, $oid, '— Not linked to an order —') ?></select></label>
        <div class="grid-3">
            <label>Amount<input name="amount" inputmode="decimal" value="<?= $o ? e(max(0, (float)$o['price'] - (float)$o['amount_paid'])) : '' ?>" required></label>
            <label>Currency<select name="currency"><?= options(CURRENCIES, $o['currency'] ?? setting('currency', 'USD')) ?></select></label>
            <label>Date<input type="date" name="paid_at" value="<?= today() ?>"></label>
        </div>
        <div class="grid-2">
            <label>Method<select name="method"><?= options(PAYMENT_METHODS, ($o['platform'] ?? '') === 'Upwork' ? 'Upwork' : 'Fiverr') ?></select></label>
            <label>Reference<input name="reference" placeholder="Transaction ID"></label>
        </div>
        <label>Note<input name="note"></label>
        <div><button class="btn btn-primary">Save payment</button></div>
    </form>
    <?php
    return;
}

title('Payments');
$month = preg_match('/^\d{4}-\d{2}$/', qs('month')) ? qs('month') : date('Y-m');
$list = rows('SELECT p.*, c.name AS client_name FROM payments p LEFT JOIN clients c ON c.id = p.client_id WHERE SUBSTR(p.paid_at, 1, 7) = ? ORDER BY p.paid_at DESC, p.id DESC', [$month]);
$total = array_sum(array_column($list, 'amount'));
$byMethod = [];
foreach ($list as $p) $byMethod[$p['method'] ?: 'Other'] = ($byMethod[$p['method'] ?: 'Other'] ?? 0) + (float)$p['amount'];
arsort($byMethod);
$dueOrders = rows("SELECT o.*, c.name AS client_name FROM orders o JOIN clients c ON c.id = o.client_id WHERE o.deleted_at IS NULL AND o.status <> 'cancelled' AND o.price > o.amount_paid ORDER BY o.created_at LIMIT 100");
?>
<div class="page-head">
    <div><h1>Payments</h1><p class="muted"><?= money($total) ?> received in <?= date('F Y', strtotime($month . '-01')) ?></p></div>
    <div class="actions">
        <form method="get" class="inline-form"><input type="hidden" name="p" value="payments"><input type="month" name="month" value="<?= e($month) ?>" onchange="this.form.submit()"></form>
        <a class="btn btn-primary" href="<?= e(url('payments', ['a' => 'form'])) ?>"><?= icon('plus') ?> Record payment</a>
    </div>
</div>
<div class="cols">
    <div class="col-main">
        <div class="card p0 table-wrap">
            <table class="table">
                <thead><tr><th>Date</th><th>Client / order</th><th>Method</th><th class="num">Amount</th><th></th></tr></thead>
                <tbody>
                <?php if (!$list): ?><tr><td colspan="5" class="empty">No payments this month.</td></tr><?php endif; ?>
                <?php foreach ($list as $p): ?>
                    <tr><td class="small"><?= fmt_date($p['paid_at']) ?></td>
                        <td><?= e($p['client_name'] ?: '—') ?><?php if ($p['order_id']): ?> · <a href="<?= e(url('orders', ['a' => 'view', 'id' => $p['order_id']])) ?>"><?= e(order_code((int)$p['order_id'])) ?></a><?php endif; ?>
                            <?= $p['note'] ? '<div class="small muted">' . e($p['note']) . '</div>' : '' ?></td>
                        <td class="small"><?= e($p['method']) ?><?= $p['reference'] ? '<div class="muted">' . e($p['reference']) . '</div>' : '' ?></td>
                        <td class="num"><b><?= money($p['amount'], $p['currency']) ?></b></td>
                        <td><?php if (can('delete')): ?><form method="post" data-confirm="Delete this payment?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $p['id'] ?>"><button class="icon-btn"><?= icon('trash-2') ?></button></form><?php endif; ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <div class="col-side">
        <section class="card"><h3>By method</h3>
            <?php if (!$byMethod): ?><p class="muted small">—</p><?php endif; ?>
            <?php foreach ($byMethod as $m => $amt): ?><div class="mini-row"><span><?= e($m) ?></span><b><?= money($amt) ?></b></div><?php endforeach; ?>
        </section>
        <section class="card"><h3>Outstanding (<?= count($dueOrders) ?>)</h3>
            <?php foreach ($dueOrders as $o): ?>
                <div class="mini-row"><a href="<?= e(url('orders', ['a' => 'view', 'id' => $o['id']])) ?>"><?= e($o['client_name']) ?> <small class="muted"><?= e(order_code((int)$o['id'])) ?></small></a>
                    <b class="text-danger"><?= money((float)$o['price'] - (float)$o['amount_paid'], $o['currency']) ?></b></div>
            <?php endforeach; ?>
        </section>
    </div>
</div>
