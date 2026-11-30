<?php
require_perm('audit');
title('Activity Log');
$fu = qint('user');
$params = [];
$where = '1=1';
if ($fu) {
    $where .= ' AND user_id = ?';
    $params[] = $fu;
}
if (qs('type')) {
    $where .= ' AND entity_type = ?';
    $params[] = qs('type');
}
$pg = max(1, qint('page'));
$total = (int)val("SELECT COUNT(*) FROM activities WHERE $where", $params);
$list = rows("SELECT * FROM activities WHERE $where ORDER BY id DESC LIMIT 100 OFFSET " . (($pg - 1) * 100), $params);
$types = array_column(rows('SELECT DISTINCT entity_type FROM activities ORDER BY entity_type'), 'entity_type');
?>
<div class="page-head"><h1>Activity log</h1></div>
<form class="filters card" method="get"><input type="hidden" name="p" value="activity">
    <select name="user"><?= options(staff_options(), $fu, 'Everyone') ?></select>
    <select name="type"><?= options($types, qs('type'), 'All types') ?></select>
    <button class="btn">Filter</button>
</form>
<div class="card p0 table-wrap">
    <table class="table small">
        <thead><tr><th>When</th><th>Who</th><th>What</th><th>Item</th><th>Details</th></tr></thead>
        <tbody>
        <?php foreach ($list as $a): ?>
            <tr><td class="muted"><?= fmt_dt($a['created_at']) ?></td><td><?= e(user_name($a['user_id']) ?: 'System') ?></td><td><?= e($a['action']) ?></td>
                <td><?= e($a['entity_type']) ?><?= $a['entity_id'] ? ' #' . (int)$a['entity_id'] : '' ?></td><td class="muted"><?= e($a['details']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?= pager($total, 100, $pg, array_filter(['p' => 'activity', 'user' => $fu ?: '', 'type' => qs('type')])) ?>
