<?php
$a = qs('a');

if ($a === 'download') {
    $f = row('SELECT * FROM files WHERE id = ?', [qint('id')]);
    $path = $f ? STORAGE_DIR . '/uploads/' . $f['stored_name'] : '';
    if (!$f || !file_can_access($f) || !is_file($path) || str_contains($f['stored_name'], '..')) {
        http_response_code(404);
        exit('File not found.');
    }
    $inline = preg_match('~^(image/(png|jpe?g|gif|webp)|application/pdf)$~', (string)$f['mime']) && qs('inline') === '1';
    header('Content-Type: ' . ($inline ? $f['mime'] : 'application/octet-stream'));
    header('Content-Length: ' . filesize($path));
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode($f['original_name']));
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
    readfile($path);
    exit;
}

if (is_post()) {
    $act = input('action');
    if ($act === 'upload') {
        $type = input('entity_type');
        $eid = input_int('entity_id');
        $me = current_user();
        $allowed = match ($type) {
            'order' => ($o = get_order($eid)) && user_can_see_order($o),
            'client' => is_staff() || ($me['role'] === 'client' && (int)$me['client_id'] === $eid),
            default => false,
        };
        if (!$allowed) deny();
        try {
            $fid = store_upload($_FILES['file'] ?? [], $type, $eid);
            log_activity($type, $eid, 'uploaded file', (string)($_FILES['file']['name'] ?? ''));
            if ($me['role'] === 'client' && $type === 'order') {
                foreach (order_assignee_ids($eid) as $aid) notify($aid, $me['name'] . ' uploaded a file to ' . order_code($eid), url('orders', ['a' => 'view', 'id' => $eid]));
            }
            flash('success', 'File uploaded.');
        } catch (RuntimeException $e) {
            flash('error', $e->getMessage());
        }
        back();
    }
    if ($act === 'delete') {
        require_staff();
        $f = row('SELECT * FROM files WHERE id = ?', [input_int('id')]);
        if ($f && (can('delete') || (int)$f['uploaded_by'] === uid())) {
            @unlink(STORAGE_DIR . '/uploads/' . $f['stored_name']);
            q('DELETE FROM files WHERE id = ?', [$f['id']]);
            log_activity($f['entity_type'], (int)$f['entity_id'], 'deleted file', $f['original_name']);
            flash('success', 'File deleted.');
        }
        back();
    }
}
redirect('index.php');
