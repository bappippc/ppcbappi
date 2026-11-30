<?php
$me = current_user();
$a = qs('a', 'list');
$id = qint('id');

if (is_post()) {
    require_staff();
    $act = input('action');
    if ($act === 'save') {
        $date = input_date('date') ?? today();
        $time = preg_match('/^\d{2}:\d{2}$/', input('time')) ? input('time') : '10:00';
        $type = array_key_exists(input('type'), MEETING_TYPES) ? input('type') : 'jitsi';
        $url = normalize_url(input('meeting_url'));
        $mid = input_int('id');
        $old = $mid ? row('SELECT * FROM meetings WHERE id = ?', [$mid]) : null;
        if ($type === 'jitsi' && !$url) {
            $url = ($old && $old['type'] === 'jitsi' && $old['meeting_url']) ? $old['meeting_url'] : jitsi_url();
        }
        $orderId = input_int('order_id') ?: null;
        $clientId = input_int('client_id') ?: ($orderId ? (int)val('SELECT client_id FROM orders WHERE id = ?', [$orderId]) : null);
        $data = [
            'title' => mb_substr(input('title') ?: 'Meeting', 0, 255), 'agenda' => input('agenda'),
            'client_id' => $clientId ?: null, 'order_id' => $orderId, 'lead_id' => input_int('lead_id') ?: null,
            'start_at' => $date . ' ' . $time . ':00', 'duration_min' => max(5, min(600, input_int('duration_min') ?: 30)),
            'type' => $type, 'meeting_url' => $url,
            'status' => array_key_exists(input('status'), MEETING_STATUSES) ? input('status') : 'scheduled',
            'invite_client' => !empty($_POST['invite_client']) && $clientId ? 1 : 0,
            'updated_at' => now(),
        ];
        if ($mid) {
            update('meetings', $data, $mid);
            log_activity('meeting', $mid, 'updated', $data['title']);
        } else {
            $mid = insert('meetings', $data + ['created_by' => uid(), 'created_at' => now()]);
            log_activity('meeting', $mid, 'scheduled', $data['title'] . ' · ' . fmt_dt($data['start_at']));
            if ($orderId) log_activity('order', $orderId, 'meeting scheduled', $data['title'] . ' · ' . fmt_dt($data['start_at']));
        }
        $attendees = array_unique(array_merge([uid()], array_map('intval', (array)($_POST['attendees'] ?? []))));
        $before = meeting_attendee_ids($mid);
        q('DELETE FROM meeting_attendees WHERE meeting_id = ?', [$mid]);
        foreach ($attendees as $aid) {
            insert('meeting_attendees', ['meeting_id' => $mid, 'user_id' => $aid]);
            if (!in_array($aid, $before, true)) notify($aid, 'Meeting: ' . $data['title'] . ' · ' . fmt_dt($data['start_at']), url('meetings', ['a' => 'view', 'id' => $mid]));
        }
        if ($data['invite_client'] && (!$old || !$old['invite_client'] || $old['start_at'] !== $data['start_at'])) {
            foreach (rows("SELECT id FROM users WHERE role = 'client' AND active = 1 AND client_id = ?", [$clientId]) as $cu) {
                notify((int)$cu['id'], 'Meeting invitation: ' . $data['title'] . ' · ' . fmt_dt($data['start_at']), url('meetings', ['a' => 'view', 'id' => $mid]));
            }
            if (!empty($_POST['post_to_chat'])) {
                post_message(client_channel_id($clientId), uid(), "📅 Meeting scheduled: " . $data['title'] . "\n🕒 " . fmt_dt($data['start_at']) . ' (' . setting('timezone', 'Asia/Dhaka') . ")\n" . ($url ? '🔗 ' . $url : MEETING_TYPES[$type]));
            }
        }
        flash('success', 'Meeting saved.');
        redirect(url('meetings', ['a' => 'view', 'id' => $mid]));
    }
    if ($act === 'minutes') {
        $mid = input_int('id');
        update('meetings', ['minutes' => input('minutes'), 'status' => input('status') === 'done' ? 'done' : (array_key_exists(input('status'), MEETING_STATUSES) ? input('status') : 'scheduled'), 'updated_at' => now()], $mid);
        log_activity('meeting', $mid, 'notes updated');
        flash('success', 'Saved.');
        redirect(url('meetings', ['a' => 'view', 'id' => $mid]));
    }
    if ($act === 'delete') {
        require_perm('delete');
        q('DELETE FROM meetings WHERE id = ?', [input_int('id')]);
        q('DELETE FROM meeting_attendees WHERE meeting_id = ?', [input_int('id')]);
        flash('success', 'Meeting deleted.');
        redirect(url('meetings'));
    }
}

if ($a === 'ics') {
    $m = row('SELECT * FROM meetings WHERE id = ?', [$id]);
    if (!$m || !user_can_see_meeting($m)) redirect(url('meetings'));
    $fmt = fn($d) => gmdate('Ymd\THis\Z', strtotime($d));
    $esc = fn($s) => str_replace(["\\", "\n", ',', ';'], ["\\\\", '\n', '\,', '\;'], (string)$s);
    header('Content-Type: text/calendar; charset=utf-8');
    header('Content-Disposition: attachment; filename="meeting-' . $m['id'] . '.ics"');
    echo "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//" . $esc(setting('company_name', 'GrowthUper')) . " CRM//EN\r\nBEGIN:VEVENT\r\n"
        . 'UID:meeting-' . $m['id'] . '@' . ($_SERVER['HTTP_HOST'] ?? 'crm') . "\r\n"
        . 'DTSTAMP:' . gmdate('Ymd\THis\Z') . "\r\nDTSTART:" . $fmt($m['start_at']) . "\r\nDTEND:" . $fmt(meeting_end($m)) . "\r\n"
        . 'SUMMARY:' . $esc($m['title']) . "\r\nDESCRIPTION:" . $esc(trim($m['agenda'] . "\n" . $m['meeting_url'])) . "\r\n"
        . 'LOCATION:' . $esc($m['meeting_url']) . "\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
    exit;
}

if ($a === 'form') {
    require_staff();
    $m = $id ? row('SELECT * FROM meetings WHERE id = ?', [$id]) : null;
    $lead = qint('lead_id') ? row('SELECT * FROM leads WHERE id = ?', [qint('lead_id')]) : null;
    $m = $m ?? ['id' => 0, 'title' => $lead ? 'Discovery call with ' . $lead['name'] : '', 'agenda' => '', 'client_id' => qint('client_id') ?: null, 'order_id' => qint('order_id') ?: null,
        'lead_id' => $lead['id'] ?? null, 'start_at' => date('Y-m-d H:00:00', strtotime('+1 hour')), 'duration_min' => 30, 'type' => 'jitsi', 'meeting_url' => '', 'status' => 'scheduled', 'invite_client' => 1];
    $attendees = $m['id'] ? meeting_attendee_ids((int)$m['id']) : [uid()];
    $orderOpts = [];
    foreach (rows("SELECT o.id, o.title, c.name FROM orders o JOIN clients c ON c.id = o.client_id WHERE o.deleted_at IS NULL AND (o.status NOT IN ('completed','cancelled') OR o.id = ?) ORDER BY o.id DESC LIMIT 300", [(int)$m['order_id']]) as $o) {
        $orderOpts[$o['id']] = order_code((int)$o['id']) . ' · ' . $o['name'];
    }
    title($m['id'] ? 'Edit meeting' : 'Schedule meeting');
    ?>
    <div class="page-head"><h1><?= $m['id'] ? 'Edit meeting' : 'Schedule a meeting' ?></h1><a class="btn" href="<?= e(url('meetings')) ?>">Cancel</a></div>
    <form method="post" class="card stack">
        <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><input type="hidden" name="lead_id" value="<?= (int)$m['lead_id'] ?>">
        <label>Title<input name="title" value="<?= e($m['title']) ?>" required placeholder="e.g. Kick-off call — GA4 & Google Ads tracking"></label>
        <div class="grid-4">
            <label>Date<input type="date" name="date" value="<?= e(substr($m['start_at'], 0, 10)) ?>" required></label>
            <label>Time (<?= e(setting('timezone', 'Asia/Dhaka')) ?>)<input type="time" name="time" value="<?= e(substr($m['start_at'], 11, 5)) ?>" required></label>
            <label>Duration<select name="duration_min"><?= options([15 => '15 min', 30 => '30 min', 45 => '45 min', 60 => '1 hour', 90 => '1.5 hours', 120 => '2 hours'], $m['duration_min']) ?></select></label>
            <label>Status<select name="status"><?= options(MEETING_STATUSES, $m['status']) ?></select></label>
        </div>
        <div class="grid-2">
            <label>Meeting type<select name="type" data-meeting-type><?= options(MEETING_TYPES, $m['type']) ?></select></label>
            <label>Meeting link <small class="muted">(auto-created for built-in video)</small><input name="meeting_url" value="<?= e($m['meeting_url']) ?>" placeholder="Paste Google Meet / Zoom link, or leave empty"></label>
        </div>
        <div class="grid-2">
            <label>Client<select name="client_id"><?= options(client_options(), $m['client_id'], '— None / internal —') ?></select></label>
            <label>Related order<select name="order_id"><?= options($orderOpts, $m['order_id'], '— None —') ?></select></label>
        </div>
        <fieldset><legend>Team attendees</legend>
            <div class="checks"><?php foreach (staff_users() as $su): ?><label class="check"><input type="checkbox" name="attendees[]" value="<?= $su['id'] ?>" <?= in_array((int)$su['id'], $attendees, true) ? 'checked' : '' ?>> <?= e($su['name']) ?></label><?php endforeach; ?></div>
        </fieldset>
        <div class="checks">
            <label class="check"><input type="checkbox" name="invite_client" value="1" <?= $m['invite_client'] ? 'checked' : '' ?>> Invite the client (shows in their portal + notification)</label>
            <label class="check"><input type="checkbox" name="post_to_chat" value="1" <?= $m['id'] ? '' : 'checked' ?>> Post the invitation in the client chat</label>
        </div>
        <label>Agenda<textarea name="agenda" rows="4" placeholder="What we will discuss…"><?= e($m['agenda']) ?></textarea></label>
        <div><button class="btn btn-primary">Save meeting</button></div>
    </form>
    <?php
    return;
}

if ($a === 'view') {
    $m = row('SELECT m.*, c.name AS client_name FROM meetings m LEFT JOIN clients c ON c.id = m.client_id WHERE m.id = ?', [$id]);
    if (!$m || !user_can_see_meeting($m)) redirect(url('meetings'));
    title($m['title']);
    $att = meeting_attendee_ids($id);
    $isPast = strtotime(meeting_end($m)) < time();
    ?>
    <div class="page-head">
        <div><div class="crumbs"><a href="<?= e(url('meetings')) ?>">Meetings</a></div>
            <h1><?= e($m['title']) ?> <?= enum_badge(MEETING_STATUSES, $m['status']) ?></h1>
            <div class="meta-row"><span><?= icon('calendar') ?> <?= fmt_dt($m['start_at']) ?> (<?= (int)$m['duration_min'] ?> min)</span><span><?= e(MEETING_TYPES[$m['type']] ?? '') ?></span>
                <?php if (is_staff() && $m['client_name']): ?><a href="<?= e(url('clients', ['a' => 'view', 'id' => $m['client_id']])) ?>"><?= icon('user') ?> <?= e($m['client_name']) ?></a><?php endif; ?>
                <?php if (is_staff() && $m['order_id']): ?><a href="<?= e(url('orders', ['a' => 'view', 'id' => $m['order_id']])) ?>"><?= e(order_code((int)$m['order_id'])) ?></a><?php endif; ?></div></div>
        <div class="actions">
            <?php if ($m['meeting_url'] && $m['status'] === 'scheduled'): ?><a class="btn btn-primary" target="_blank" rel="noopener" href="<?= e(safe_href($m['meeting_url'])) ?>"><?= icon('video') ?> Join meeting</a><?php endif; ?>
            <a class="btn" target="_blank" rel="noopener" href="<?= e(google_calendar_link($m)) ?>"><?= icon('calendar-plus') ?> Google Calendar</a>
            <a class="btn" href="<?= e(url('meetings', ['a' => 'ics', 'id' => $id])) ?>"><?= icon('download') ?> .ics</a>
            <?php if (is_staff()): ?><a class="btn" href="<?= e(url('meetings', ['a' => 'form', 'id' => $id])) ?>"><?= icon('pencil') ?></a><?php endif; ?>
            <?php if (can('delete')): ?><form method="post" data-confirm="Delete this meeting?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn-ghost-danger"><?= icon('trash-2') ?></button></form><?php endif; ?>
        </div>
    </div>
    <div class="cols">
        <div class="col-main">
            <?php if ($m['agenda']): ?><section class="card"><h3>Agenda</h3><div class="prose"><?= rich($m['agenda']) ?></div></section><?php endif; ?>
            <?php if (is_staff()): ?>
                <section class="card"><h3>Meeting notes / minutes</h3>
                    <form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="action" value="minutes"><input type="hidden" name="id" value="<?= $id ?>">
                        <textarea name="minutes" rows="8" placeholder="Decisions, action items, what the client asked for…"><?= e($m['minutes']) ?></textarea>
                        <div class="inline-form"><select name="status"><?= options(MEETING_STATUSES, $isPast && $m['status'] === 'scheduled' ? 'done' : $m['status']) ?></select><button class="btn btn-primary">Save notes</button></div>
                    </form></section>
            <?php elseif ($m['minutes'] && $m['status'] === 'done'): ?>
                <section class="card"><h3>Summary</h3><div class="prose"><?= rich($m['minutes']) ?></div></section>
            <?php endif; ?>
        </div>
        <div class="col-side">
            <section class="card"><h3>Link</h3>
                <?php if ($m['meeting_url']): ?><p class="break"><?= ext_link($m['meeting_url'], $m['meeting_url'], 80) ?></p>
                    <button class="btn btn-sm" data-copy="<?= e($m['meeting_url']) ?>"><?= icon('copy') ?> Copy link</button>
                <?php else: ?><p class="muted small">No link (<?= e(MEETING_TYPES[$m['type']] ?? '') ?>).</p><?php endif; ?>
            </section>
            <section class="card"><h3>Attendees</h3>
                <?php foreach ($att as $aid): ?><div class="mini-row"><span><?= avatar(user_name($aid)) ?> <?= e(user_name($aid)) ?></span></div><?php endforeach; ?>
                <?php if ($m['invite_client'] && $m['client_name']): ?><div class="mini-row"><span><?= avatar($m['client_name']) ?> <?= e($m['client_name']) ?> <small class="muted">(client)</small></span></div><?php endif; ?>
            </section>
        </div>
    </div>
    <?php
    return;
}

// ---------- List ----------
title('Meetings');
$tab = qs('tab', 'upcoming');
$where = $tab === 'past' ? 'm.start_at < ?' : 'm.start_at >= ?';
$params = [date('Y-m-d H:i:s', time() - 3600)];
if (is_client_user()) {
    $where .= ' AND m.invite_client = 1 AND m.client_id = ?';
    $params[] = (int)$me['client_id'];
} elseif (qs('mine') === '1') {
    $where .= ' AND m.id IN (SELECT meeting_id FROM meeting_attendees WHERE user_id = ?)';
    $params[] = uid();
}
$list = rows("SELECT m.*, c.name AS client_name FROM meetings m LEFT JOIN clients c ON c.id = m.client_id WHERE $where ORDER BY m.start_at " . ($tab === 'past' ? 'DESC' : 'ASC') . ' LIMIT 100', $params);
?>
<div class="page-head">
    <h1>Meetings</h1>
    <div class="actions">
        <div class="seg">
            <a class="<?= $tab !== 'past' ? 'on' : '' ?>" href="<?= e(url('meetings')) ?>">Upcoming</a>
            <a class="<?= $tab === 'past' ? 'on' : '' ?>" href="<?= e(url('meetings', ['tab' => 'past'])) ?>">Past</a>
        </div>
        <?php if (is_staff()): ?><a class="btn btn-primary" href="<?= e(url('meetings', ['a' => 'form'])) ?>"><?= icon('plus') ?> Schedule</a><?php endif; ?>
    </div>
</div>
<div class="card p0">
    <?php if (!$list): ?><div class="empty">No <?= $tab === 'past' ? 'past' : 'upcoming' ?> meetings.</div><?php endif; ?>
    <?php $lastDay = ''; foreach ($list as $m): $day = fmt_date($m['start_at'], 'l, d M Y'); ?>
        <?php if ($day !== $lastDay): $lastDay = $day; ?><div class="list-day"><?= e($day) ?></div><?php endif; ?>
        <div class="meeting-row">
            <div class="mr-time"><b><?= date('h:i A', strtotime($m['start_at'])) ?></b><small class="muted"><?= (int)$m['duration_min'] ?> min</small></div>
            <div class="grow"><a class="strong" href="<?= e(url('meetings', ['a' => 'view', 'id' => $m['id']])) ?>"><?= e($m['title']) ?></a>
                <div class="small muted"><?= e(MEETING_TYPES[$m['type']] ?? '') ?><?= $m['client_name'] && is_staff() ? ' · ' . e($m['client_name']) : '' ?></div></div>
            <?= enum_badge(MEETING_STATUSES, $m['status']) ?>
            <?php if ($m['meeting_url'] && $m['status'] === 'scheduled' && $tab !== 'past'): ?><a class="btn btn-sm btn-primary" target="_blank" rel="noopener" href="<?= e(safe_href($m['meeting_url'])) ?>">Join</a><?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>
