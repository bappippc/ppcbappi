<?php
// Business helpers shared by pages.

function services_list(): array
{
    $raw = (string)setting('services', '');
    $list = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $raw))));
    return $list ?: DEFAULT_SERVICES;
}

function staff_users(bool $activeOnly = true): array
{
    static $cache = [];
    $k = (int)$activeOnly;
    if (!isset($cache[$k])) {
        $cache[$k] = rows("SELECT id, name, email, role, title FROM users WHERE role <> 'client'" . ($activeOnly ? ' AND active = 1' : '') . ' ORDER BY name');
    }
    return $cache[$k];
}

function staff_options(): array
{
    $o = [];
    foreach (staff_users() as $u) $o[$u['id']] = $u['name'];
    return $o;
}

function user_map(): array
{
    static $map = null;
    if ($map === null) {
        $map = [];
        foreach (rows('SELECT id, name FROM users') as $r) $map[(int)$r['id']] = $r['name'];
    }
    return $map;
}

function user_name($id): string
{
    return user_map()[(int)$id] ?? '';
}

function client_options(): array
{
    $o = [];
    foreach (rows('SELECT id, name, platform_username FROM clients WHERE deleted_at IS NULL ORDER BY name') as $c) {
        $o[$c['id']] = $c['name'] . ($c['platform_username'] && $c['platform_username'] !== $c['name'] ? ' (' . $c['platform_username'] . ')' : '');
    }
    return $o;
}

function log_activity(string $type, ?int $id, string $action, string $details = ''): void
{
    insert('activities', [
        'user_id' => uid() ?: null, 'entity_type' => $type, 'entity_id' => $id,
        'action' => $action, 'details' => mb_substr($details, 0, 500), 'created_at' => now(),
    ]);
}

function notify(?int $userId, string $title, string $link = ''): void
{
    if (!$userId || $userId === uid()) return;
    insert('notifications', ['user_id' => $userId, 'title' => mb_substr($title, 0, 255), 'link' => $link, 'is_read' => 0, 'created_at' => now()]);
}

function unread_notifications(): int
{
    return (int)val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [uid()]);
}

function add_note(string $type, int $id, string $body): void
{
    if (trim($body) === '') return;
    insert('notes', ['entity_type' => $type, 'entity_id' => $id, 'user_id' => uid(), 'body' => $body, 'created_at' => now()]);
}

/** Notes + activity log for an entity, newest first. */
function timeline(string $type, int $id, int $limit = 60): array
{
    $items = [];
    foreach (rows('SELECT * FROM notes WHERE entity_type = ? AND entity_id = ? ORDER BY id DESC LIMIT ' . $limit, [$type, $id]) as $n) {
        $items[] = ['kind' => 'note', 'user_id' => $n['user_id'], 'text' => $n['body'], 'at' => $n['created_at'], 'id' => $n['id']];
    }
    foreach (rows('SELECT * FROM activities WHERE entity_type = ? AND entity_id = ? ORDER BY id DESC LIMIT ' . $limit, [$type, $id]) as $a) {
        $items[] = ['kind' => 'activity', 'user_id' => $a['user_id'], 'text' => $a['action'] . ($a['details'] ? ': ' . $a['details'] : ''), 'at' => $a['created_at']];
    }
    usort($items, fn($a, $b) => strcmp($b['at'], $a['at']));
    return array_slice($items, 0, $limit);
}

// ---------- Orders ----------

function order_code(int $id): string
{
    return 'ORD-' . str_pad((string)$id, 4, '0', STR_PAD_LEFT);
}

function get_order(int $id): ?array
{
    return row('SELECT o.*, c.name AS client_name, c.platform_username FROM orders o JOIN clients c ON c.id = o.client_id WHERE o.id = ? AND o.deleted_at IS NULL', [$id]);
}

function order_assignee_ids(int $orderId): array
{
    return array_map('intval', array_column(rows('SELECT user_id FROM order_assignees WHERE order_id = ?', [$orderId]), 'user_id'));
}

function set_order_assignees(int $orderId, array $ids, string $orderTitle = ''): void
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    $old = order_assignee_ids($orderId);
    q('DELETE FROM order_assignees WHERE order_id = ?', [$orderId]);
    foreach ($ids as $id) {
        insert('order_assignees', ['order_id' => $orderId, 'user_id' => $id]);
        if (!in_array($id, $old, true)) {
            notify($id, 'You were assigned to ' . order_code($orderId) . ($orderTitle ? ' — ' . $orderTitle : ''), url('orders', ['a' => 'view', 'id' => $orderId]));
        }
    }
}

/** order_id => [user_id, ...] */
function assignees_for_orders(array $orderIds): array
{
    if (!$orderIds) return [];
    $map = [];
    foreach (rows('SELECT order_id, user_id FROM order_assignees WHERE order_id IN (' . in_list($orderIds) . ')', $orderIds) as $r) {
        $map[(int)$r['order_id']][] = (int)$r['user_id'];
    }
    return $map;
}

/** order_id => [service rows] */
function services_for_orders(array $orderIds): array
{
    if (!$orderIds) return [];
    $map = [];
    foreach (rows('SELECT * FROM order_services WHERE order_id IN (' . in_list($orderIds) . ') ORDER BY id', $orderIds) as $r) {
        $map[(int)$r['order_id']][] = $r;
    }
    return $map;
}

function recalc_order_paid(int $orderId): void
{
    $sum = (float)val('SELECT COALESCE(SUM(amount), 0) FROM payments WHERE order_id = ?', [$orderId]);
    q('UPDATE orders SET amount_paid = ? WHERE id = ?', [$sum, $orderId]);
}

function payment_state(array $o): string
{
    $price = (float)$o['price'];
    $paid = (float)$o['amount_paid'];
    if ($o['status'] === 'cancelled') return 'cancelled';
    if ($price <= 0) return $paid > 0 ? 'paid' : 'none';
    if ($paid + 0.009 >= $price) return 'paid';
    return $paid > 0 ? 'partial' : 'due';
}

function payment_badge(array $o): string
{
    return match (payment_state($o)) {
        'paid' => badge('Paid', '#16a34a'),
        'partial' => badge('Partial · ' . money((float)$o['price'] - (float)$o['amount_paid'], $o['currency']) . ' due', '#d97706'),
        'due' => badge('Due', '#dc2626'),
        default => '',
    };
}

function service_chips(array $services): string
{
    $html = '';
    foreach ($services as $s) {
        $st = SERVICE_STATUSES[$s['status']] ?? SERVICE_STATUSES['todo'];
        $mark = ['done' => '✓', 'blocked' => '!', 'in_progress' => '…'][$s['status']] ?? '';
        $html .= '<span class="chip" style="--c:' . $st[1] . '" title="' . e($s['service'] . ' — ' . $st[0]) . '">' . e($s['service']) . ($mark ? ' ' . $mark : '') . '</span>';
    }
    return $html;
}

function user_can_see_order(array $o): bool
{
    $u = current_user();
    if (is_staff($u)) return true;
    return $u && $u['role'] === 'client' && (int)$u['client_id'] === (int)$o['client_id'];
}

function can_reveal_credential(array $cred): bool
{
    if (can('vault.all')) return true;
    if (!is_staff()) return false;
    if ((int)$cred['created_by'] === uid()) return true;
    if ($cred['order_id'] && in_array(uid(), order_assignee_ids((int)$cred['order_id']), true)) return true;
    if ($cred['client_id']) {
        return (bool)val('SELECT COUNT(*) FROM order_assignees oa JOIN orders o ON o.id = oa.order_id WHERE oa.user_id = ? AND o.client_id = ? AND o.deleted_at IS NULL', [uid(), $cred['client_id']]);
    }
    return false;
}

function links_for(string $type, int $id): array
{
    return rows('SELECT * FROM links WHERE entity_type = ? AND entity_id = ? ORDER BY id', [$type, $id]);
}

// ---------- Files ----------

function files_for(string $type, int $id): array
{
    return rows('SELECT * FROM files WHERE entity_type = ? AND entity_id = ? ORDER BY id DESC', [$type, $id]);
}

function human_size(int $b): string
{
    if ($b < 1024) return $b . ' B';
    if ($b < 1048576) return round($b / 1024) . ' KB';
    return round($b / 1048576, 1) . ' MB';
}

/** Save an uploaded file. Returns file id or throws. */
function store_upload(array $f, string $entityType, int $entityId): int
{
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Upload failed (code ' . ($f['error'] ?? '?') . ').');
    }
    if ($f['size'] > 25 * 1024 * 1024) {
        throw new RuntimeException('File is larger than 25 MB.');
    }
    $name = basename(str_replace('\\', '/', (string)$f['name']));
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (in_array($ext, ['php', 'php3', 'php4', 'php5', 'php7', 'phtml', 'phar', 'pht', 'cgi', 'pl', 'py', 'sh', 'htaccess', 'htpasswd', 'exe', 'bat', 'cmd', 'com', 'msi', 'jsp', 'asp', 'aspx'], true)) {
        throw new RuntimeException('This file type is not allowed.');
    }
    $dir = STORAGE_DIR . '/uploads/' . date('Y/m');
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        throw new RuntimeException('Cannot create upload folder.');
    }
    $stored = date('Y/m') . '/' . bin2hex(random_bytes(16)) . '.bin';
    if (!move_uploaded_file($f['tmp_name'], STORAGE_DIR . '/uploads/' . $stored)) {
        throw new RuntimeException('Could not save the file.');
    }
    $mime = function_exists('mime_content_type') ? (mime_content_type(STORAGE_DIR . '/uploads/' . $stored) ?: null) : null;
    return insert('files', [
        'entity_type' => $entityType, 'entity_id' => $entityId, 'original_name' => mb_substr($name, 0, 255),
        'stored_name' => $stored, 'size_bytes' => (int)$f['size'], 'mime' => $mime, 'uploaded_by' => uid(), 'created_at' => now(),
    ]);
}

function file_can_access(array $file): bool
{
    $u = current_user();
    if (is_staff($u)) return true;
    if (!$u || $u['role'] !== 'client') return false;
    $cid = (int)$u['client_id'];
    return match ($file['entity_type']) {
        'client' => (int)$file['entity_id'] === $cid,
        'order' => (int)val('SELECT client_id FROM orders WHERE id = ?', [$file['entity_id']]) === $cid,
        'message' => ($ch = row('SELECT c.* FROM channels c JOIN messages m ON m.channel_id = c.id WHERE m.file_id = ?', [$file['id']])) && channel_can_access($ch, $u),
        default => false,
    };
}

// ---------- Messaging ----------

function team_channel_id(): int
{
    $id = (int)val("SELECT id FROM channels WHERE type = 'team' ORDER BY id LIMIT 1");
    return $id ?: insert('channels', ['type' => 'team', 'name' => 'General', 'created_at' => now(), 'created_by' => uid() ?: null]);
}

function order_channel_id(int $orderId): int
{
    $id = (int)val("SELECT id FROM channels WHERE type = 'order' AND order_id = ?", [$orderId]);
    return $id ?: insert('channels', ['type' => 'order', 'order_id' => $orderId, 'created_at' => now(), 'created_by' => uid() ?: null]);
}

function client_channel_id(int $clientId): int
{
    $id = (int)val("SELECT id FROM channels WHERE type = 'client' AND client_id = ?", [$clientId]);
    return $id ?: insert('channels', ['type' => 'client', 'client_id' => $clientId, 'created_at' => now(), 'created_by' => uid() ?: null]);
}

function direct_channel_id(int $a, int $b): int
{
    $id = (int)val("SELECT c.id FROM channels c
        JOIN channel_members m1 ON m1.channel_id = c.id AND m1.user_id = ?
        JOIN channel_members m2 ON m2.channel_id = c.id AND m2.user_id = ?
        WHERE c.type = 'direct' LIMIT 1", [$a, $b]);
    if ($id) return $id;
    $id = insert('channels', ['type' => 'direct', 'created_at' => now(), 'created_by' => $a]);
    insert('channel_members', ['channel_id' => $id, 'user_id' => $a]);
    if ($b !== $a) insert('channel_members', ['channel_id' => $id, 'user_id' => $b]);
    return $id;
}

function channel_can_access(array $ch, ?array $u = null): bool
{
    $u = $u ?? current_user();
    if (!$u) return false;
    return match ($ch['type']) {
        'team', 'order', 'group' => is_staff($u) && ($ch['type'] !== 'group' || (bool)val('SELECT COUNT(*) FROM channel_members WHERE channel_id = ? AND user_id = ?', [$ch['id'], $u['id']])),
        'client' => is_staff($u) || ($u['role'] === 'client' && (int)$u['client_id'] === (int)$ch['client_id']),
        'direct' => (bool)val('SELECT COUNT(*) FROM channel_members WHERE channel_id = ? AND user_id = ?', [$ch['id'], $u['id']]),
        default => false,
    };
}

function channel_title(array $ch, ?array $u = null): string
{
    $u = $u ?? current_user();
    switch ($ch['type']) {
        case 'team':
            return '# ' . ($ch['name'] ?: 'General');
        case 'group':
            return '# ' . ($ch['name'] ?: 'Group');
        case 'order':
            $o = row('SELECT o.title, c.name FROM orders o JOIN clients c ON c.id = o.client_id WHERE o.id = ?', [$ch['order_id']]);
            return order_code((int)$ch['order_id']) . ($o ? ' · ' . $o['name'] : '');
        case 'client':
            if ($u && $u['role'] === 'client') return 'Chat with ' . setting('company_name', 'our team');
            return 'Client: ' . (val('SELECT name FROM clients WHERE id = ?', [$ch['client_id']]) ?: '?');
        case 'direct':
            $other = val('SELECT u.name FROM channel_members m JOIN users u ON u.id = m.user_id WHERE m.channel_id = ? AND m.user_id <> ? LIMIT 1', [$ch['id'], $u['id'] ?? 0]);
            return $other ?: 'Notes to self';
    }
    return 'Chat';
}

/** Channels the user can see, with unread counts, most recent first. */
function user_channels(array $u): array
{
    if ($u['role'] === 'client') {
        if ($u['client_id']) client_channel_id((int)$u['client_id']);
        $list = rows("SELECT * FROM channels WHERE type = 'client' AND client_id = ?", [(int)$u['client_id']]);
    } else {
        team_channel_id();
        $list = rows("SELECT c.* FROM channels c WHERE c.type = 'team'
            OR (c.type IN ('order','client') AND c.last_message_at IS NOT NULL)
            OR (c.type IN ('direct','group') AND EXISTS (SELECT 1 FROM channel_members m WHERE m.channel_id = c.id AND m.user_id = ?))", [$u['id']]);
    }
    if (!$list) return [];
    $ids = array_column($list, 'id');
    $reads = [];
    foreach (rows('SELECT channel_id, last_read_id FROM channel_reads WHERE user_id = ? AND channel_id IN (' . in_list($ids) . ')', [$u['id'], ...$ids]) as $r) {
        $reads[(int)$r['channel_id']] = (int)$r['last_read_id'];
    }
    foreach ($list as &$c) {
        $c['title'] = channel_title($c, $u);
        $c['unread'] = (int)val('SELECT COUNT(*) FROM messages WHERE channel_id = ? AND id > ? AND user_id <> ? AND deleted_at IS NULL', [$c['id'], $reads[(int)$c['id']] ?? 0, $u['id']]);
    }
    unset($c);
    usort($list, function ($a, $b) {
        if ($a['type'] === 'team' && $b['type'] !== 'team') return -1;
        if ($b['type'] === 'team' && $a['type'] !== 'team') return 1;
        return strcmp((string)$b['last_message_at'], (string)$a['last_message_at']);
    });
    return $list;
}

function unread_messages_total(array $u): int
{
    return array_sum(array_column(user_channels($u), 'unread'));
}

function mark_channel_read(int $channelId, int $userId): void
{
    $max = (int)val('SELECT COALESCE(MAX(id), 0) FROM messages WHERE channel_id = ?', [$channelId]);
    if (val('SELECT COUNT(*) FROM channel_reads WHERE channel_id = ? AND user_id = ?', [$channelId, $userId])) {
        q('UPDATE channel_reads SET last_read_id = ? WHERE channel_id = ? AND user_id = ?', [$max, $channelId, $userId]);
    } else {
        insert('channel_reads', ['channel_id' => $channelId, 'user_id' => $userId, 'last_read_id' => $max]);
    }
}

function post_message(int $channelId, int $userId, string $body, ?int $fileId = null): int
{
    $id = insert('messages', ['channel_id' => $channelId, 'user_id' => $userId, 'body' => $body, 'file_id' => $fileId, 'created_at' => now()]);
    q('UPDATE channels SET last_message_at = ? WHERE id = ?', [now(), $channelId]);
    mark_channel_read($channelId, $userId);
    return $id;
}

// ---------- Meetings ----------

function jitsi_url(): string
{
    $slug = preg_replace('/[^A-Za-z0-9]/', '', (string)setting('company_name', 'GrowthUper')) ?: 'Meeting';
    return 'https://meet.jit.si/' . $slug . '-' . bin2hex(random_bytes(6));
}

function meeting_attendee_ids(int $meetingId): array
{
    return array_map('intval', array_column(rows('SELECT user_id FROM meeting_attendees WHERE meeting_id = ?', [$meetingId]), 'user_id'));
}

function meeting_end(array $m): string
{
    return date('Y-m-d H:i:s', strtotime($m['start_at']) + 60 * (int)$m['duration_min']);
}

function google_calendar_link(array $m): string
{
    $fmt = fn($d) => gmdate('Ymd\THis\Z', strtotime($d));
    return 'https://calendar.google.com/calendar/render?' . http_build_query([
        'action' => 'TEMPLATE',
        'text' => $m['title'],
        'dates' => $fmt($m['start_at']) . '/' . $fmt(meeting_end($m)),
        'details' => trim(($m['agenda'] ?? '') . "\n\n" . ($m['meeting_url'] ?? '')),
        'location' => $m['meeting_url'] ?? '',
    ]);
}

function user_can_see_meeting(array $m): bool
{
    $u = current_user();
    if (is_staff($u)) return true;
    return $u && $u['role'] === 'client' && $m['invite_client'] && (int)$m['client_id'] === (int)$u['client_id'];
}
