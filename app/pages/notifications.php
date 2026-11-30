<?php
title('Notifications');
if (is_post()) {
    if (input('a') === 'read_all') {
        q('UPDATE notifications SET is_read = 1 WHERE user_id = ?', [uid()]);
    }
    redirect(url('notifications'));
}
if ($open = qint('open')) {
    $n = row('SELECT * FROM notifications WHERE id = ? AND user_id = ?', [$open, uid()]);
    if ($n) {
        q('UPDATE notifications SET is_read = 1 WHERE id = ?', [$open]);
        redirect(str_starts_with((string)$n['link'], 'index.php') ? $n['link'] : url('notifications'));
    }
}
$list = rows('SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 100', [uid()]);
?>
<div class="page-head">
    <h1>Notifications</h1>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="a" value="read_all"><button class="btn btn-sm">Mark all as read</button></form>
</div>
<div class="card p0">
    <?php if (!$list): ?><div class="empty">No notifications yet.</div><?php endif; ?>
    <ul class="list">
        <?php foreach ($list as $n): ?>
            <li class="<?= $n['is_read'] ? '' : 'unread' ?>">
                <a href="<?= e(url('notifications', ['open' => $n['id']])) ?>"><?= icon('bell') ?> <span><?= e($n['title']) ?></span></a>
                <small class="muted"><?= e(time_ago($n['created_at'])) ?></small>
            </li>
        <?php endforeach; ?>
    </ul>
</div>
