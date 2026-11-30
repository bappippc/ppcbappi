<?php
require_perm('import');
title('Import / Export');

// CRM fields that a sheet column can map to, with header names we auto-detect.
$FIELDS = [
    'work_by'     => ['Work by (team member)', ['work by', 'assigned', 'assignee', 'team', 'worker']],
    'client'      => ['Client name / username', ['client name', 'client', 'customer', 'buyer', 'username']],
    'price'       => ['Price', ['price', 'amount', 'budget', 'value']],
    'order_url'   => ['Order URL', ['order url', 'order link', 'order', 'fiverr link']],
    'note'        => ['Note', ['note', 'notes', 'remark']],
    'description' => ['Description', ['des', 'desc', 'description', 'details', 'requirement']],
    'website'     => ['Website / admin URL', ['web', 'website', 'site', 'url', 'domain']],
    'email'       => ['Login email (→ vault)', ['email', 'login email', 'mail']],
    'username'    => ['Login username (→ vault)', ['user name', 'login', 'login user']],
    'password'    => ['Password (→ vault, encrypted)', ['password', 'pass', 'pwd']],
    'backup'      => ['Backup file / report link', ['backup file', 'backup', 'report', 'audit report']],
    'status'      => ['Status', ['status', 'stage']],
    'date'        => ['Order date', ['date', 'created', 'order date']],
];
// Columns that become service checklist items (header => service name).
$SERVICE_HEADERS = [
    'gtm' => 'GTM', 'ga4' => 'GA4', 'ga' => 'GA4', 'g ads' => 'Google Ads', 'google ads' => 'Google Ads', 'gads' => 'Google Ads',
    'bm' => 'Meta BM', 'meta' => 'Meta Pixel / CAPI', 'fb pixel' => 'Meta Pixel / CAPI', 'pixel' => 'Meta Pixel / CAPI',
    'clarity' => 'Clarity', 'gmc' => 'Merchant Center', 'merchant center' => 'Merchant Center', 'klaviyo' => 'Klaviyo',
    'bing' => 'Bing Ads', 'tiktok' => 'TikTok', 'looker' => 'Looker Studio', 'sgtm' => 'Server-side GTM',
];

function import_read_csv(string $path): array
{
    $fh = fopen($path, 'r');
    $rows = [];
    while (($r = fgetcsv($fh, 0, ',', '"', '\\')) !== false) {
        if (count($rows) === 0 && isset($r[0])) $r[0] = preg_replace('/^\xEF\xBB\xBF/', '', $r[0]);
        $rows[] = array_map(fn($v) => trim((string)$v), $r);
    }
    fclose($fh);
    // Drop leading empty rows (sheet exports sometimes start with them).
    while ($rows && !array_filter($rows[0])) array_shift($rows);
    return $rows;
}

function import_norm(string $h): string
{
    return trim(preg_replace('/\s+/', ' ', strtolower(preg_replace('/[^A-Za-z0-9 ]/', ' ', $h))));
}

function import_match_user(string $name, bool $create): ?int
{
    static $cache = [];
    $name = trim(preg_replace('/\s*-\s*.*$/', '', $name)); // "Rayhan - GT" -> "Rayhan"
    if ($name === '' || strcasecmp($name, 'all') === 0) return null;
    $k = strtolower($name);
    if (array_key_exists($k, $cache)) return $cache[$k];
    foreach (staff_users(false) as $u) {
        $first = strtolower(explode(' ', $u['name'])[0]);
        if ($first === $k || strtolower($u['name']) === $k) return $cache[$k] = (int)$u['id'];
    }
    if (!$create) return $cache[$k] = null;
    $email = preg_replace('/[^a-z0-9]/', '', $k) . '@team.local';
    $i = 1;
    while (val('SELECT COUNT(*) FROM users WHERE email = ?', [$email])) $email = preg_replace('/[^a-z0-9]/', '', $k) . (++$i) . '@team.local';
    $id = insert('users', ['name' => ucfirst($name), 'email' => $email, 'password_hash' => password_hash(random_password(16), PASSWORD_DEFAULT),
        'role' => 'member', 'active' => 0, 'must_change_password' => 1, 'created_at' => now()]);
    return $cache[$k] = $id;
}

function import_status(string $v, string $default): string
{
    $v = import_norm($v);
    if ($v === '') return $default;
    foreach (ORDER_STATUSES as $k => [$label]) {
        if ($v === $k || $v === import_norm($label)) return $k;
    }
    return match (true) {
        str_contains($v, 'done'), str_contains($v, 'complete') => 'completed',
        str_contains($v, 'cancel'), str_contains($v, 'refund') => 'cancelled',
        str_contains($v, 'access'), str_contains($v, 'wait') => 'waiting_access',
        str_contains($v, 'progress'), str_contains($v, 'working') => 'in_progress',
        str_contains($v, 'deliver') => 'delivered',
        str_contains($v, 'revision') => 'revision',
        default => $default,
    };
}

function import_urls(string $text): array
{
    preg_match_all('~https?://[^\s,]+~i', $text, $m);
    return $m[0];
}

// ---------- Step 3: run import ----------
if (is_post() && input('action') === 'run') {
    $tmp = $_SESSION['import_file'] ?? '';
    $path = STORAGE_DIR . '/tmp/' . basename($tmp);
    if (!$tmp || !is_file($path)) {
        flash('error', 'Upload the CSV again.');
        redirect(url('import'));
    }
    $rows = import_read_csv($path);
    $headerIndex = (int)($_SESSION['import_header'] ?? 0);
    $header = $rows[$headerIndex] ?? [];
    $data = array_slice($rows, $headerIndex + 1);
    $map = [];
    foreach ($FIELDS as $f => $_) {
        $col = $_POST['map'][$f] ?? '';
        if ($col !== '' && isset($header[(int)$col])) $map[$f] = (int)$col;
    }
    $svcCols = [];
    foreach ((array)($_POST['svc'] ?? []) as $col => $svc) {
        if ($svc !== '' && isset($header[(int)$col])) $svcCols[(int)$col] = mb_substr($svc, 0, 80);
    }
    $defaultStatus = array_key_exists(input('default_status'), ORDER_STATUSES) ? input('default_status') : 'completed';
    $platformDefault = in_array(input('platform'), PLATFORMS, true) ? input('platform') : 'Fiverr';
    $currency = in_array(input('currency'), CURRENCIES, true) ? input('currency') : 'USD';
    $createUsers = !empty($_POST['create_users']);
    $markPaid = !empty($_POST['mark_paid']);
    $skipDupes = !empty($_POST['skip_dupes']);
    $get = fn(array $r, string $f) => isset($map[$f]) ? trim((string)($r[$map[$f]] ?? '')) : '';

    $stats = ['orders' => 0, 'clients' => 0, 'creds' => 0, 'skipped' => 0, 'merged' => 0];
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $lastOrder = null;
        foreach ($data as $r) {
            if (!array_filter($r)) continue;
            $clientName = $get($r, 'client');
            $orderUrl = $get($r, 'order_url');
            $priceRaw = $get($r, 'price');

            // Continuation row (merged cells in the sheet): no client, no order URL, no price → attach to previous order.
            if ($clientName === '' && $orderUrl === '' && $priceRaw === '' && $lastOrder) {
                $extra = trim(implode("\n", array_filter([$get($r, 'note'), $get($r, 'description')])));
                if ($extra !== '') q('UPDATE orders SET note = ? WHERE id = ?', [trim((string)val('SELECT note FROM orders WHERE id = ?', [$lastOrder]) . "\n" . $extra), $lastOrder]);
                foreach (import_urls($get($r, 'website')) as $u) insert('links', ['entity_type' => 'order', 'entity_id' => $lastOrder, 'label' => 'Website', 'url' => $u, 'created_by' => uid(), 'created_at' => now()]);
                foreach ($svcCols as $col => $svc) {
                    $v = trim((string)($r[$col] ?? ''));
                    if ($v !== '') insert('order_services', ['order_id' => $lastOrder, 'service' => $svc, 'status' => 'done', 'link' => import_urls($v)[0] ?? null, 'notes' => import_urls($v) ? null : mb_substr($v, 0, 500), 'updated_at' => now()]);
                }
                if (($uid = import_match_user($get($r, 'work_by'), $createUsers)) && !in_array($uid, order_assignee_ids($lastOrder), true)) {
                    insert('order_assignees', ['order_id' => $lastOrder, 'user_id' => $uid]);
                }
                $stats['merged']++;
                continue;
            }
            if ($clientName === '') {
                $stats['skipped']++;
                continue;
            }
            $orderUrl = import_urls($orderUrl)[0] ?? '';
            if ($skipDupes && $orderUrl && val('SELECT COUNT(*) FROM orders WHERE order_url = ? AND deleted_at IS NULL', [$orderUrl])) {
                $stats['skipped']++;
                $lastOrder = null;
                continue;
            }
            $platform = str_contains($orderUrl, 'fiverr.com') ? 'Fiverr' : (str_contains($orderUrl, 'upwork.com') ? 'Upwork' : $platformDefault);

            $clientId = (int)val('SELECT id FROM clients WHERE deleted_at IS NULL AND (LOWER(platform_username) = LOWER(?) OR LOWER(name) = LOWER(?)) LIMIT 1', [$clientName, $clientName]);
            if (!$clientId) {
                $clientId = insert('clients', ['name' => mb_substr($clientName, 0, 190), 'platform' => $platform, 'platform_username' => mb_substr($clientName, 0, 190),
                    'status' => 'active', 'source' => 'Google Sheet import', 'created_by' => uid(), 'created_at' => now()]);
                $stats['clients']++;
            }

            preg_match('/[\d][\d,]*(\.\d+)?/', $priceRaw, $pm);
            $price = $pm ? (float)str_replace(',', '', $pm[0]) : 0;
            $hasDue = stripos($priceRaw, 'due') !== false;
            $note = $get($r, 'note');
            $desc = $get($r, 'description');
            if (stripos($priceRaw, 'monthly') !== false) $desc = trim($desc . "\n" . $priceRaw);
            $webUrls = import_urls($get($r, 'website'));
            $website = '';
            $admin = '';
            foreach ($webUrls as $u) {
                if (preg_match('~(wp-admin|/admin|myshopify|shopify\.com/store|dashboard|wix\.com)~i', $u)) $admin = $admin ?: $u;
                else $website = $website ?: $u;
            }
            if (!$website && $admin) $website = 'https://' . parse_url($admin, PHP_URL_HOST);
            $created = now();
            if (($d = $get($r, 'date')) && ($t = strtotime($d))) $created = date('Y-m-d H:i:s', $t);
            // Title: first plain-text (non-link) description/note, else the services in this row.
            $plain = fn(string $t) => trim(preg_replace('~https?://\S+~', '', $t), " \n\t:-");
            $svcNames = [];
            foreach ($svcCols as $col => $svc) {
                if (trim((string)($r[$col] ?? '')) !== '') $svcNames[] = $svc;
            }
            $title = excerpt($plain($desc) ?: ($plain($note) ?: ($svcNames ? implode(', ', array_unique($svcNames)) . ' setup' : 'Tracking setup')), 120);
            $status = import_status($get($r, 'status'), $defaultStatus);

            $orderId = insert('orders', [
                'client_id' => $clientId, 'title' => $title ?: 'Tracking setup', 'platform' => $platform, 'order_url' => $orderUrl,
                'price' => $price, 'currency' => $currency, 'status' => $status, 'billing_type' => stripos($priceRaw, 'monthly') !== false ? 'monthly' : 'one_time',
                'start_date' => substr($created, 0, 10), 'website_url' => $website, 'admin_url' => $admin, 'description' => $desc, 'note' => $note,
                'completed_at' => $status === 'completed' ? $created : null, 'created_by' => uid(), 'created_at' => $created, 'updated_at' => now(),
            ]);
            $lastOrder = $orderId;
            $stats['orders']++;
            foreach (import_urls($desc) as $u) {
                insert('links', ['entity_type' => 'order', 'entity_id' => $orderId, 'label' => 'Brief / Docs', 'url' => $u, 'created_by' => uid(), 'created_at' => now()]);
            }
            foreach (array_slice($webUrls, 2) as $u) insert('links', ['entity_type' => 'order', 'entity_id' => $orderId, 'label' => 'Website', 'url' => $u, 'created_by' => uid(), 'created_at' => now()]);

            if ($uid = import_match_user($get($r, 'work_by'), $createUsers)) insert('order_assignees', ['order_id' => $orderId, 'user_id' => $uid]);
            foreach ($svcCols as $col => $svc) {
                $v = trim((string)($r[$col] ?? ''));
                if ($v === '') continue;
                $urls = import_urls($v);
                insert('order_services', ['order_id' => $orderId, 'service' => $svc, 'status' => 'done', 'link' => $urls[0] ?? null,
                    'notes' => $urls ? (count($urls) > 1 ? mb_substr(implode(' ', array_slice($urls, 1)), 0, 500) : null) : mb_substr($v, 0, 500), 'updated_at' => now()]);
            }
            $backup = $get($r, 'backup');
            if ($backup !== '') {
                $urls = import_urls($backup);
                $label = trim(preg_replace('~https?://\S+~', '', $backup), " :\t\n") ?: 'Backup File';
                foreach ($urls as $u) insert('links', ['entity_type' => 'order', 'entity_id' => $orderId, 'label' => mb_substr($label, 0, 120), 'url' => $u, 'created_by' => uid(), 'created_at' => now()]);
                if (!$urls) q('UPDATE orders SET note = ? WHERE id = ?', [trim($note . "\nBackup: " . $backup), $orderId]);
            }
            $email = $get($r, 'email');
            $user = $get($r, 'username');
            $pass = $get($r, 'password');
            if ($email !== '' || $user !== '' || $pass !== '') {
                // Sheet columns often hold links instead of logins; keep links as links.
                $loginUrl = import_urls($email . ' ' . $user)[0] ?? ($admin ?: $website);
                $loginName = import_urls($user) ? (import_urls($email) ? '' : $email) : ($user ?: $email);
                insert('credentials', ['client_id' => $clientId, 'order_id' => $orderId, 'type' => 'website', 'label' => 'Imported login',
                    'url' => $loginUrl, 'username' => mb_substr($loginName, 0, 255), 'secret_enc' => encrypt_str(import_urls($pass) ? '' : $pass),
                    'notes_enc' => encrypt_str(trim(implode("\n", array_filter([$email, $user, $pass], fn($v) => (bool)import_urls($v))))),
                    'created_by' => uid(), 'created_at' => now()]);
                $stats['creds']++;
            }
            if ($markPaid && !$hasDue && $price > 0 && $status !== 'cancelled') {
                insert('payments', ['order_id' => $orderId, 'client_id' => $clientId, 'amount' => $price, 'currency' => $currency, 'method' => $platform,
                    'paid_at' => substr($created, 0, 10), 'note' => 'Imported', 'created_by' => uid(), 'created_at' => now()]);
                q('UPDATE orders SET amount_paid = ? WHERE id = ?', [$price, $orderId]);
            }
            log_activity('order', $orderId, 'imported from sheet');
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        flash('error', 'Import failed, nothing was saved: ' . $e->getMessage());
        redirect(url('import'));
    }
    @unlink($path);
    unset($_SESSION['import_file'], $_SESSION['import_header']);
    log_activity('import', null, 'Google Sheet import', "{$stats['orders']} orders, {$stats['clients']} new clients");
    flash('success', "Imported {$stats['orders']} orders, {$stats['clients']} new clients, {$stats['creds']} logins (encrypted). {$stats['merged']} continuation rows merged, {$stats['skipped']} rows skipped.");
    redirect(url('orders'));
}

// ---------- Step 1: upload ----------
if (is_post() && input('action') === 'upload') {
    $f = $_FILES['csv'] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 10 * 1024 * 1024) {
        flash('error', 'Choose a CSV file (max 10 MB).');
        redirect(url('import'));
    }
    $name = bin2hex(random_bytes(12)) . '.csv';
    if (!is_dir(STORAGE_DIR . '/tmp')) mkdir(STORAGE_DIR . '/tmp', 0755, true);
    move_uploaded_file($f['tmp_name'], STORAGE_DIR . '/tmp/' . $name);
    $_SESSION['import_file'] = $name;
    $rows = import_read_csv(STORAGE_DIR . '/tmp/' . $name);
    // Header = first row that has at least 3 non-empty cells.
    $hi = 0;
    foreach ($rows as $i => $r) {
        if (count(array_filter($r)) >= 3) { $hi = $i; break; }
    }
    $_SESSION['import_header'] = $hi;
    redirect(url('import', ['step' => 'map']));
}

// ---------- Step 2: mapping ----------
if (qs('step') === 'map' && !empty($_SESSION['import_file']) && is_file(STORAGE_DIR . '/tmp/' . basename($_SESSION['import_file']))) {
    $rows = import_read_csv(STORAGE_DIR . '/tmp/' . basename($_SESSION['import_file']));
    $hi = (int)($_SESSION['import_header'] ?? 0);
    $header = $rows[$hi] ?? [];
    $sample = array_slice($rows, $hi + 1, 5);
    $dataCount = count(array_filter(array_slice($rows, $hi + 1), fn($r) => (bool)array_filter($r)));
    $guess = [];
    $svcGuess = [];
    foreach ($header as $i => $h) {
        $n = import_norm($h);
        if ($n === '') continue;
        if (isset($SERVICE_HEADERS[$n])) {
            $svcGuess[$i] = $SERVICE_HEADERS[$n];
            continue;
        }
        foreach ($FIELDS as $f => [, $aliases]) {
            if (!isset($guess[$f]) && in_array($n, $aliases, true)) {
                $guess[$f] = $i;
                continue 2;
            }
        }
    }
    $colOpts = [];
    foreach ($header as $i => $h) $colOpts[$i] = ($h !== '' ? $h : 'Column ' . ($i + 1));
    ?>
    <div class="page-head"><div><h1>Import: match columns</h1><p class="muted"><?= $dataCount ?> data rows found. Check the matches, then import.</p></div><a class="btn" href="<?= e(url('import')) ?>">Start over</a></div>
    <form method="post" class="stack">
        <?= csrf_field() ?><input type="hidden" name="action" value="run">
        <div class="cols even">
            <section class="card">
                <h3>Columns → CRM fields</h3>
                <div class="map-grid">
                    <?php foreach ($FIELDS as $f => [$label]): ?>
                        <label><?= e($label) ?><select name="map[<?= e($f) ?>]"><?= options($colOpts, $guess[$f] ?? '', '— not in sheet —', true) ?></select></label>
                    <?php endforeach; ?>
                </div>
            </section>
            <section class="card">
                <h3>Service columns → checklist</h3>
                <p class="muted small">Any cell with content in these columns becomes a <b>done</b> service on the order, with the link saved.</p>
                <div class="map-grid">
                    <?php foreach ($header as $i => $h): if ($h === '' || in_array($i, $guess, true)) continue; ?>
                        <label><?= e($h) ?><input name="svc[<?= $i ?>]" value="<?= e($svcGuess[$i] ?? '') ?>" list="svc-list" placeholder="(ignore)"></label>
                    <?php endforeach; ?>
                </div>
                <datalist id="svc-list"><?= options(services_list()) ?></datalist>
                <h3>Options</h3>
                <div class="grid-3">
                    <label>Status for imported orders<select name="default_status"><?= options(ORDER_STATUSES, 'completed') ?></select></label>
                    <label>Platform (if not Fiverr/Upwork link)<select name="platform"><?= options(PLATFORMS, 'Fiverr') ?></select></label>
                    <label>Currency<select name="currency"><?= options(CURRENCIES, setting('currency', 'USD')) ?></select></label>
                </div>
                <div class="checks col">
                    <label class="check"><input type="checkbox" name="mark_paid" value="1" checked> Mark orders as paid (except rows where price says "due")</label>
                    <label class="check"><input type="checkbox" name="create_users" value="1" checked> Create missing team members from "Work by" (inactive until you give them an email)</label>
                    <label class="check"><input type="checkbox" name="skip_dupes" value="1" checked> Skip orders whose Order URL is already in the CRM</label>
                </div>
            </section>
        </div>
        <section class="card p0 table-wrap">
            <div class="card-head pad"><h3>Preview (first rows)</h3></div>
            <table class="table small"><thead><tr><?php foreach ($colOpts as $h) echo '<th>' . e($h) . '</th>'; ?></tr></thead>
                <tbody><?php foreach ($sample as $r): ?><tr><?php foreach ($colOpts as $i => $_) echo '<td>' . e(excerpt($r[$i] ?? '', 40)) . '</td>'; ?></tr><?php endforeach; ?></tbody></table>
        </section>
        <div><button class="btn btn-primary"><?= icon('upload') ?> Import <?= $dataCount ?> rows</button></div>
    </form>
    <?php
    return;
}
?>
<div class="page-head"><h1>Import / Export</h1></div>
<div class="cols even">
    <section class="card">
        <h3><?= icon('sheet') ?> Import your Google Sheet</h3>
        <ol class="steps">
            <li>Open your sheet (e.g. <b>Work – 2026</b>) in Google Sheets.</li>
            <li><b>File → Download → Comma-separated values (.csv)</b> for the tab you want.</li>
            <li>Upload it here. Columns like <i>Work By, Client Name, Price, Order URL, Note, Des, Web, GTM, GA4, G Ads, BM, Email, User Name, Password, Backup file</i> are matched automatically.</li>
        </ol>
        <form method="post" enctype="multipart/form-data" class="stack-sm">
            <?= csrf_field() ?><input type="hidden" name="action" value="upload">
            <input type="file" name="csv" accept=".csv,text/csv" required>
            <button class="btn btn-primary"><?= icon('upload') ?> Upload &amp; preview</button>
        </form>
        <p class="muted small">Passwords from the sheet are encrypted into the Credential Vault. After importing, you can delete the password column from your Google Sheet.</p>
    </section>
    <section class="card">
        <h3><?= icon('download') ?> Export</h3>
        <div class="stack-sm">
            <a class="btn" href="<?= e(url('orders', ['a' => 'export'])) ?>">Orders (CSV)</a>
            <a class="btn" href="<?= e(url('clients', ['a' => 'export'])) ?>">Clients (CSV)</a>
            <?php if (can('settings') && db_driver() === 'sqlite'): ?><a class="btn" href="<?= e(url('settings', ['a' => 'backup'])) ?>">Full database backup</a><?php endif; ?>
        </div>
    </section>
</div>
