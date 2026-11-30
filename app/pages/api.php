<?php
// JSON endpoints used by assets/app.js. POST requests are CSRF-checked in index.php.
$me = current_user();
$a = qs('a');

function chat_channel_or_fail(int $id): array
{
    $ch = $id ? row('SELECT * FROM channels WHERE id = ?', [$id]) : null;
    if (!$ch || !channel_can_access($ch)) json_out(['error' => 'No access to this conversation'], 403);
    return $ch;
}

function message_json(array $m): array
{
    $file = null;
    if ($m['file_id']) {
        $f = row('SELECT id, original_name, size_bytes, mime FROM files WHERE id = ?', [$m['file_id']]);
        if ($f) $file = [
            'name' => $f['original_name'], 'size' => human_size((int)$f['size_bytes']),
            'url' => url('files', ['a' => 'download', 'id' => $f['id']]),
            'image' => (bool)preg_match('~^image/(png|jpe?g|gif|webp)$~', (string)$f['mime']),
            'inline' => url('files', ['a' => 'download', 'id' => $f['id'], 'inline' => 1]),
        ];
    }
    $name = user_name($m['user_id']);
    return [
        'id' => (int)$m['id'], 'user_id' => (int)$m['user_id'], 'name' => $name, 'initials' => initials($name ?: '?'),
        'avatar' => avatar($name), 'html' => rich($m['body']), 'file' => $file,
        'time' => date('h:i A', strtotime($m['created_at'])), 'date' => fmt_date($m['created_at'], 'l, d M Y'),
        'mine' => (int)$m['user_id'] === uid(),
    ];
}

switch ($a) {
    case 'messages':
        $ch = chat_channel_or_fail(qint('channel'));
        $after = qint('after');
        $list = $after
            ? rows('SELECT * FROM messages WHERE channel_id = ? AND id > ? AND deleted_at IS NULL ORDER BY id LIMIT 200', [$ch['id'], $after])
            : array_reverse(rows('SELECT * FROM messages WHERE channel_id = ? AND deleted_at IS NULL ORDER BY id DESC LIMIT 150', [$ch['id']]));
        if ($list) mark_channel_read((int)$ch['id'], uid());
        json_out(['messages' => array_map('message_json', $list)]);

    case 'send':
        if (!is_post()) json_out(['error' => 'POST only'], 405);
        $ch = chat_channel_or_fail(input_int('channel'));
        $body = trim((string)($_POST['body'] ?? ''));
        $fileId = null;
        if (!empty($_FILES['file']) && ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            try {
                $fileId = store_upload($_FILES['file'], 'message', (int)$ch['id']);
            } catch (RuntimeException $e) {
                json_out(['error' => $e->getMessage()], 422);
            }
        }
        if ($body === '' && !$fileId) json_out(['error' => 'Empty message'], 422);
        $mid = post_message((int)$ch['id'], uid(), mb_substr($body, 0, 10000), $fileId);
        if ($ch['type'] === 'client' && $me['role'] === 'client') {
            // Tell the account owner and anyone working on this client's open orders.
            $targets = array_map('intval', array_column(rows("SELECT DISTINCT a.user_id FROM order_assignees a JOIN orders o ON o.id = a.order_id WHERE o.client_id = ? AND o.deleted_at IS NULL AND o.status NOT IN ('completed','cancelled')", [$ch['client_id']]), 'user_id'));
            $owner = (int)val('SELECT owner_id FROM clients WHERE id = ?', [$ch['client_id']]);
            if ($owner) $targets[] = $owner;
            if (!$targets) $targets = array_map('intval', array_column(rows("SELECT id FROM users WHERE role IN ('admin','manager') AND active = 1"), 'id'));
            foreach (array_unique($targets) as $t) notify($t, 'New message from client ' . $me['name'], url('messages', ['channel' => $ch['id']]));
        } elseif ($ch['type'] === 'direct') {
            foreach (rows('SELECT user_id FROM channel_members WHERE channel_id = ? AND user_id <> ?', [$ch['id'], uid()]) as $r) {
                if (!val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0 AND link = ?", [$r['user_id'], url('messages', ['channel' => $ch['id']])])) {
                    notify((int)$r['user_id'], 'New message from ' . $me['name'], url('messages', ['channel' => $ch['id']]));
                }
            }
        }
        json_out(['message' => message_json(row('SELECT * FROM messages WHERE id = ?', [$mid]))]);

    case 'meet':
        if (!is_post()) json_out(['error' => 'POST only'], 405);
        $ch = chat_channel_or_fail(input_int('channel'));
        $link = jitsi_url();
        $mid = post_message((int)$ch['id'], uid(), "📹 " . $me['name'] . " started a video call — join here:\n" . $link);
        json_out(['url' => $link, 'message' => message_json(row('SELECT * FROM messages WHERE id = ?', [$mid]))]);

    case 'unread':
        json_out(['messages' => unread_messages_total($me), 'notifications' => unread_notifications()]);

    case 'reveal':
        if (!is_post()) json_out(['error' => 'POST only'], 405);
        $c = row('SELECT * FROM credentials WHERE id = ?', [input_int('id')]);
        if (!$c || !can_reveal_credential($c)) json_out(['error' => 'Only admins, managers and people assigned to this client can see this password.'], 403);
        log_activity('credential', (int)$c['id'], 'revealed password', $c['label']);
        json_out(['secret' => decrypt_str($c['secret_enc']), 'notes' => decrypt_str($c['notes_enc'])]);

    default:
        json_out(['error' => 'Unknown endpoint'], 404);
}
