<?php
title('Messages');
$me = current_user();

if (is_post() && input('action') === 'group') {
    require_staff();
    $name = mb_substr(input('name'), 0, 120);
    if ($name === '') back();
    $cid = insert('channels', ['type' => 'group', 'name' => $name, 'created_by' => uid(), 'created_at' => now()]);
    $members = array_unique(array_merge([uid()], array_map('intval', (array)($_POST['members'] ?? []))));
    foreach ($members as $mid) {
        insert('channel_members', ['channel_id' => $cid, 'user_id' => $mid]);
        notify($mid, $me['name'] . ' added you to #' . $name, url('messages', ['channel' => $cid]));
    }
    redirect(url('messages', ['channel' => $cid]));
}

// Resolve which channel to open.
$channelId = qint('channel');
if (is_staff()) {
    if ($o = qint('order')) $channelId = order_channel_id($o);
    if ($c = qint('client')) $channelId = client_channel_id($c);
    if ($d = qint('dm')) $channelId = direct_channel_id(uid(), $d);
}
$channels = user_channels($me);
if (!$channelId && $channels) $channelId = (int)$channels[0]['id'];
$channel = $channelId ? row('SELECT * FROM channels WHERE id = ?', [$channelId]) : null;
if ($channel && !channel_can_access($channel, $me)) {
    $channel = null;
}
if ($channel && !in_array((int)$channel['id'], array_map('intval', array_column($channels, 'id')), true)) {
    $channel['title'] = channel_title($channel, $me);
    $channel['unread'] = 0;
    array_unshift($channels, $channel);
}
$teamOnline = is_staff() ? rows("SELECT id, name, last_seen_at FROM users WHERE role <> 'client' AND active = 1 AND id <> ? ORDER BY name", [uid()]) : [];
$context = '';
if ($channel && $channel['type'] === 'order') {
    $context = '<a href="' . e(url('orders', ['a' => 'view', 'id' => $channel['order_id']])) . '">Open order →</a>';
} elseif ($channel && $channel['type'] === 'client' && is_staff()) {
    $context = '<a href="' . e(url('clients', ['a' => 'view', 'id' => $channel['client_id']])) . '">Open client →</a> <span class="muted small">· The client can see this chat in their portal</span>';
}
?>
<div class="chat-app" data-chat>
    <aside class="chat-side">
        <div class="chat-side-head"><b>Conversations</b></div>
        <div class="chat-list">
            <?php foreach ($channels as $ch): ?>
                <a class="chat-item <?= $channel && (int)$ch['id'] === (int)$channel['id'] ? 'on' : '' ?>" href="<?= e(url('messages', ['channel' => $ch['id']])) ?>" data-channel-link="<?= $ch['id'] ?>">
                    <span class="ci-icon"><?= icon(['team' => 'hash', 'group' => 'hash', 'order' => 'shopping-bag', 'client' => 'user-round', 'direct' => 'at-sign'][$ch['type']] ?? 'message-square') ?></span>
                    <span class="ci-title"><?= e($ch['title']) ?></span>
                    <?php if ($ch['unread']): ?><em class="count"><?= (int)$ch['unread'] ?></em><?php endif; ?>
                </a>
            <?php endforeach; ?>
        </div>
        <?php if (is_staff()): ?>
            <div class="chat-side-head"><b>Direct message</b></div>
            <div class="chat-list">
                <?php foreach ($teamOnline as $t): $online = $t['last_seen_at'] && strtotime($t['last_seen_at']) > time() - 300; ?>
                    <a class="chat-item" href="<?= e(url('messages', ['dm' => $t['id']])) ?>"><span class="presence <?= $online ? 'on' : '' ?>"></span><span class="ci-title"><?= e($t['name']) ?></span></a>
                <?php endforeach; ?>
            </div>
            <details class="new-group">
                <summary><?= icon('plus') ?> New group</summary>
                <form method="post" class="stack-sm">
                    <?= csrf_field() ?><input type="hidden" name="action" value="group">
                    <input name="name" placeholder="Group name" required>
                    <div class="checks col"><?php foreach ($teamOnline as $t): ?><label class="check"><input type="checkbox" name="members[]" value="<?= $t['id'] ?>"> <?= e($t['name']) ?></label><?php endforeach; ?></div>
                    <button class="btn btn-sm">Create</button>
                </form>
            </details>
        <?php endif; ?>
    </aside>

    <section class="chat-main">
        <?php if (!$channel): ?>
            <div class="empty big">No conversation selected.</div>
        <?php else: ?>
            <header class="chat-head">
                <div><b><?= e($channel['title'] ?? channel_title($channel, $me)) ?></b><div class="small"><?= $context ?></div></div>
                <div class="actions">
                    <button class="btn btn-sm" data-instant-meet title="Start a video call and post the link here"><?= icon('video') ?> Start call</button>
                    <?php if (is_staff()): ?><a class="btn btn-sm" href="<?= e(url('meetings', ['a' => 'form'] + array_filter(['client_id' => $channel['client_id'], 'order_id' => $channel['order_id']]))) ?>"><?= icon('calendar-plus') ?> Schedule</a><?php endif; ?>
                </div>
            </header>
            <div class="chat-messages" id="chatMessages" data-channel="<?= (int)$channel['id'] ?>" data-me="<?= uid() ?>">
                <div class="empty small" data-loading>Loading…</div>
            </div>
            <form class="chat-compose" id="chatCompose" enctype="multipart/form-data">
                <label class="icon-btn" title="Attach file"><?= icon('paperclip') ?><input type="file" name="file" hidden data-chat-file></label>
                <textarea name="body" rows="1" placeholder="Write a message… (Enter to send, Shift+Enter for new line)"></textarea>
                <button class="btn btn-primary" type="submit"><?= icon('send') ?></button>
                <div class="chat-file-name small muted" data-chat-file-name></div>
            </form>
        <?php endif; ?>
    </section>
</div>
