<?php
require_perm('settings');
title('Settings');

if (qs('a') === 'backup') {
    if (db_driver() !== 'sqlite') redirect(url('settings'));
    $path = config('db')['path'];
    db()->exec('PRAGMA wal_checkpoint(FULL)');
    log_activity('system', null, 'downloaded database backup');
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="crm-backup-' . date('Y-m-d-His') . '.sqlite"');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}

if (is_post()) {
    $tz = input('timezone');
    set_setting('company_name', mb_substr(input('company_name') ?: 'GrowthUper', 0, 80));
    set_setting('currency', in_array(input('currency'), CURRENCIES, true) ? input('currency') : 'USD');
    set_setting('timezone', in_array($tz, timezone_identifiers_list(), true) ? $tz : 'Asia/Dhaka');
    set_setting('services', implode("\n", array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string)input('services')))))));
    set_setting('platform_fees', trim((string)input('platform_fees')));
    log_activity('system', null, 'settings updated');
    flash('success', 'Settings saved.');
    redirect(url('settings'));
}
?>
<div class="page-head"><h1>Settings</h1></div>
<form method="post" class="card stack narrow">
    <?= csrf_field() ?>
    <div class="grid-3">
        <label>Company name<input name="company_name" value="<?= e(setting('company_name', 'GrowthUper')) ?>"></label>
        <label>Default currency<select name="currency"><?= options(CURRENCIES, setting('currency', 'USD')) ?></select></label>
        <label>Timezone<select name="timezone"><?= options(timezone_identifiers_list(), setting('timezone', 'Asia/Dhaka')) ?></select></label>
    </div>
    <label>Services you offer (one per line — used in order checklists &amp; reports)
        <textarea name="services" rows="10"><?= e(implode("\n", services_list())) ?></textarea></label>
    <label>Platform fees for net revenue (Platform=percent, one per line)
        <textarea name="platform_fees" rows="3"><?= e(setting('platform_fees', "Fiverr=20\nUpwork=10")) ?></textarea></label>
    <div><button class="btn btn-primary">Save settings</button></div>
</form>
<section class="card narrow">
    <h3>Backup</h3>
    <?php if (db_driver() === 'sqlite'): ?>
        <p class="muted small">Download the full database (all clients, orders, chats; vault passwords stay encrypted). Keep it somewhere safe. The vault key is in <code>storage/config.php</code> on the server — back it up too, without it encrypted passwords cannot be read.</p>
        <a class="btn" href="<?= e(url('settings', ['a' => 'backup'])) ?>"><?= icon('download') ?> Download backup</a>
    <?php else: ?>
        <p class="muted small">Your database is MySQL — use Hostinger's database backups (hPanel → Databases → Backups).</p>
    <?php endif; ?>
    <p class="muted small">Version <?= APP_VERSION ?> · PHP <?= PHP_VERSION ?> · <?= e(db_driver()) ?></p>
</section>
