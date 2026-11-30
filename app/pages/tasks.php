<?php
require_staff();
$a = qs('a', 'list');
$id = qint('id');

if (is_post()) {
    $act = input('action');
    if ($act === 'save' || $act === 'quick') {
        $orderId = input_int('order_id') ?: null;
        $clientId = input_int('client_id') ?: ($orderId ? (int)val('SELECT client_id FROM orders WHERE id = ?', [$orderId]) : null);
        $status = array_key_exists(input('status'), TASK_STATUSES) ? input('status') : 'todo';
        $data = [
            'title' => mb_substr(input('title'), 0, 255),
            'assignee_id' => input_int('assignee_id') ?: uid(),
            'due_date' => input_date('due_date'),
            'priority' => array_key_exists(input('priority'), PRIORITIES) ? input('priority') : 'normal',
            'order_id' => $orderId, 'client_id' => $clientId ?: null,
            'updated_at' => now(),
        ];
        if ($act === 'save') {
            $data['description'] = input('description');
            $data['status'] = $status;
        }
        if ($data['title'] === '') {
            flash('error', 'Task title is required.');
            back();
        }
        $tid = input_int('id');
        if ($tid) {
            $old = row('SELECT * FROM tasks WHERE id = ?', [$tid]);
            if (isset($data['status'])) $data['completed_at'] = $status === 'done' ? ($old['completed_at'] ?: now()) : null;
            update('tasks', $data, $tid);
            if ((int)$old['assignee_id'] !== (int)$data['assignee_id']) notify((int)$data['assignee_id'], 'Task assigned to you: ' . $data['title'], url('tasks', ['a' => 'form', 'id' => $tid]));
        } else {
            $data += ['status' => $data['status'] ?? 'todo', 'created_by' => uid(), 'created_at' => now()];
            $tid = insert('tasks', $data);
            notify((int)$data['assignee_id'], 'New task for you: ' . $data['title'], url('tasks', ['a' => 'form', 'id' => $tid]));
            if ($orderId) log_activity('order', $orderId, 'task added', $data['title']);
        }
        flash('success', 'Task saved.');
        if ($orderId && input('back') === 'order') redirect(url('orders', ['a' => 'view', 'id' => $orderId]));
        redirect($act === 'quick' ? url('tasks', array_filter(['view' => input('view')])) : url('tasks'));
    }
    if ($act === 'toggle') {
        $t = row('SELECT * FROM tasks WHERE id = ?', [input_int('id')]);
        if ($t) {
            $done = $t['status'] !== 'done';
            update('tasks', ['status' => $done ? 'done' : 'todo', 'completed_at' => $done ? now() : null, 'updated_at' => now()], (int)$t['id']);
            if ($done && $t['order_id']) log_activity('order', (int)$t['order_id'], 'task completed', $t['title']);
            if ($done && (int)$t['created_by'] !== uid()) notify((int)$t['created_by'], current_user()['name'] . ' completed: ' . $t['title'], url('tasks', ['a' => 'form', 'id' => $t['id']]));
        }
        back();
    }
    if ($act === 'delete') {
        $t = row('SELECT * FROM tasks WHERE id = ?', [input_int('id')]);
        if ($t && (can('delete') || (int)$t['created_by'] === uid())) {
            update('tasks', ['deleted_at' => now()], (int)$t['id']);
            flash('success', 'Task deleted.');
        }
        redirect(url('tasks'));
    }
}

if ($a === 'form') {
    $t = $id ? row('SELECT * FROM tasks WHERE id = ? AND deleted_at IS NULL', [$id]) : null;
    $t = $t ?? ['id' => 0, 'title' => '', 'description' => '', 'order_id' => qint('order_id') ?: null, 'client_id' => null, 'assignee_id' => uid(),
        'status' => 'todo', 'priority' => 'normal', 'due_date' => '', 'created_by' => uid()];
    $orderOpts = [];
    foreach (rows("SELECT o.id, o.title, c.name FROM orders o JOIN clients c ON c.id = o.client_id WHERE o.deleted_at IS NULL AND (o.status NOT IN ('completed','cancelled') OR o.id = ?) ORDER BY o.id DESC LIMIT 300", [(int)$t['order_id']]) as $o) {
        $orderOpts[$o['id']] = order_code((int)$o['id']) . ' · ' . $o['name'] . ' — ' . excerpt($o['title'], 40);
    }
    title($t['id'] ? 'Edit task' : 'New task');
    ?>
    <div class="page-head"><h1><?= $t['id'] ? 'Edit task' : 'New task' ?></h1>
        <div class="actions">
            <?php if ($t['id'] && (can('delete') || (int)$t['created_by'] === uid())): ?><form method="post" data-confirm="Delete this task?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $t['id'] ?>"><button class="btn btn-ghost-danger"><?= icon('trash-2') ?></button></form><?php endif; ?>
            <a class="btn" href="<?= e($t['order_id'] ? url('orders', ['a' => 'view', 'id' => $t['order_id']]) : url('tasks')) ?>">Cancel</a></div></div>
    <form method="post" class="card stack">
        <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
        <?php if ($t['order_id']): ?><input type="hidden" name="back" value="order"><?php endif; ?>
        <label>Task<input name="title" value="<?= e($t['title']) ?>" required placeholder="e.g. Ask client for GTM admin access"></label>
        <div class="grid-4">
            <label>Assign to<select name="assignee_id"><?= options(staff_options(), $t['assignee_id']) ?></select></label>
            <label>Due date<input type="date" name="due_date" value="<?= e($t['due_date']) ?>"></label>
            <label>Priority<select name="priority"><?= options(PRIORITIES, $t['priority']) ?></select></label>
            <label>Status<select name="status"><?= options(TASK_STATUSES, $t['status']) ?></select></label>
        </div>
        <label>Related order<select name="order_id"><?= options($orderOpts, $t['order_id'], '— None —') ?></select></label>
        <label>Details<textarea name="description" rows="4"><?= e($t['description']) ?></textarea></label>
        <div><button class="btn btn-primary">Save task</button></div>
    </form>
    <?php
    return;
}

// ---------- List ----------
title('Tasks');
$view = qs('view', 'mine');
$where = 't.deleted_at IS NULL';
$params = [];
if ($view === 'mine') {
    $where .= ' AND t.assignee_id = ?';
    $params[] = uid();
} elseif ($view === 'created') {
    $where .= ' AND t.created_by = ?';
    $params[] = uid();
} elseif ((int)$view) {
    $where .= ' AND t.assignee_id = ?';
    $params[] = (int)$view;
}
$open = rows("SELECT t.*, c.name AS client_name FROM tasks t LEFT JOIN clients c ON c.id = t.client_id WHERE $where AND t.status <> 'done' ORDER BY t.due_date IS NULL, t.due_date, t.id", $params);
$done = rows("SELECT t.*, c.name AS client_name FROM tasks t LEFT JOIN clients c ON c.id = t.client_id WHERE $where AND t.status = 'done' ORDER BY t.completed_at DESC LIMIT 20", $params);
$groups = ['Overdue' => [], 'Today' => [], 'Upcoming' => [], 'No due date' => []];
foreach ($open as $t) {
    if (!$t['due_date']) $groups['No due date'][] = $t;
    elseif ($t['due_date'] < today()) $groups['Overdue'][] = $t;
    elseif ($t['due_date'] === today()) $groups['Today'][] = $t;
    else $groups['Upcoming'][] = $t;
}
$renderTask = function (array $t) {
    ?>
    <li class="<?= $t['status'] === 'done' ? 'done' : '' ?>">
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $t['id'] ?>">
            <button class="tick" title="Toggle done"><?= $t['status'] === 'done' ? icon('circle-check-big') : icon('circle') ?></button></form>
        <div class="grow">
            <a href="<?= e(url('tasks', ['a' => 'form', 'id' => $t['id']])) ?>"><?= e($t['title']) ?></a>
            <div class="small muted">
                <?php if ($t['order_id']): ?><a href="<?= e(url('orders', ['a' => 'view', 'id' => $t['order_id']])) ?>"><?= e(order_code((int)$t['order_id'])) ?></a> · <?php endif; ?>
                <?= e($t['client_name'] ?? '') ?> <?= $t['status'] === 'in_progress' ? badge('In progress', '#2563eb') : '' ?>
            </div>
        </div>
        <?= $t['priority'] !== 'normal' ? enum_badge(PRIORITIES, $t['priority']) : '' ?>
        <?= avatar(user_name($t['assignee_id'])) ?>
        <span class="small <?= is_overdue($t['due_date']) && $t['status'] !== 'done' ? 'text-danger' : 'muted' ?>"><?= $t['due_date'] ? fmt_date($t['due_date'], 'd M') : '' ?></span>
    </li>
    <?php
};
?>
<div class="page-head">
    <h1>Tasks</h1>
    <div class="seg">
        <?php foreach (['mine' => 'My tasks', 'created' => 'Created by me', 'all' => 'Everyone'] as $k => $lbl): ?>
            <a class="<?= $view === $k ? 'on' : '' ?>" href="<?= e(url('tasks', ['view' => $k])) ?>"><?= e($lbl) ?></a>
        <?php endforeach; ?>
    </div>
</div>
<form method="post" class="card quick-task">
    <?= csrf_field() ?><input type="hidden" name="action" value="quick"><input type="hidden" name="view" value="<?= e($view) ?>">
    <input name="title" placeholder="Add a task and press Enter…" required>
    <select name="assignee_id"><?= options(staff_options(), uid()) ?></select>
    <input type="date" name="due_date" value="<?= today() ?>">
    <select name="priority"><?= options(PRIORITIES, 'normal') ?></select>
    <button class="btn btn-primary"><?= icon('plus') ?> Add</button>
</form>
<?php foreach ($groups as $g => $items): if (!$items) continue; ?>
    <section class="card">
        <h3 class="<?= $g === 'Overdue' ? 'text-danger' : '' ?>"><?= e($g) ?> <span class="muted">(<?= count($items) ?>)</span></h3>
        <ul class="task-list big"><?php foreach ($items as $t) $renderTask($t); ?></ul>
    </section>
<?php endforeach; ?>
<?php if (!$open): ?><div class="card empty">🎉 No open tasks here.</div><?php endif; ?>
<?php if ($done): ?>
    <section class="card"><h3 class="muted">Recently completed</h3><ul class="task-list big"><?php foreach ($done as $t) $renderTask($t); ?></ul></section>
<?php endif; ?>
