<?php
$me = current_user();
$staff = is_staff($me);
$company = setting('company_name', 'GrowthUper');
$unreadMsgs = unread_messages_total($me);
$unreadNotif = unread_notifications();

$nav = $staff ? [
    '' => [
        ['dashboard', 'layout-dashboard', 'Dashboard'],
    ],
    'Sales' => [
        ['leads', 'target', 'Leads Pipeline'],
        ['clients', 'users', 'Clients'],
    ],
    'Delivery' => [
        ['orders', 'shopping-bag', 'Orders / Projects'],
        ['tasks', 'list-checks', 'Tasks'],
    ],
    'Communication' => [
        ['messages', 'message-square', 'Messages', $unreadMsgs],
        ['meetings', 'video', 'Meetings'],
    ],
    'Assets' => [
        ['vault', 'key-round', 'Credential Vault'],
    ],
] : [
    '' => [
        ['portal', 'layout-dashboard', 'My Projects'],
        ['messages', 'message-square', 'Messages', $unreadMsgs],
        ['meetings', 'video', 'Meetings'],
    ],
];
if (can('finance')) {
    $nav['Finance'] = [['payments', 'wallet', 'Payments'], ['reports', 'chart-column', 'Reports']];
}
if (can('import') || can('team')) {
    $nav['Admin'] = array_values(array_filter([
        can('import') ? ['import', 'upload', 'Import / Export'] : null,
        can('team') ? ['team', 'shield', 'Team & Access'] : null,
        can('settings') ? ['settings', 'settings', 'Settings'] : null,
        can('audit') ? ['activity', 'history', 'Activity Log'] : null,
    ]));
}
$current = $GLOBALS['page'] ?? '';
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf" content="<?= e(csrf_token()) ?>">
<meta name="robots" content="noindex, nofollow">
<title><?= e(page_title()) ?> · <?= e($company) ?> CRM</title>
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'><rect width='64' height='64' rx='14' fill='%234f46e5'/><path d='M18 40l10-10 7 7 11-15' stroke='white' stroke-width='6' fill='none' stroke-linecap='round' stroke-linejoin='round'/></svg>">
<link rel="stylesheet" href="assets/app.css?v=<?= APP_VERSION ?>">
</head>
<body class="<?= $staff ? 'is-staff' : 'is-client' ?>">
<aside class="sidebar" id="sidebar">
    <a class="brand" href="<?= e(url($staff ? 'dashboard' : 'portal')) ?>">
        <span class="brand-mark"><?= icon('trending-up') ?></span>
        <span><b><?= e($company) ?></b><small><?= $staff ? 'CRM' : 'Client Portal' ?></small></span>
    </a>
    <nav>
        <?php foreach ($nav as $group => $items): ?>
            <?php if ($group): ?><div class="nav-group"><?= e($group) ?></div><?php endif; ?>
            <?php foreach ($items as $it): ?>
                <a href="<?= e(url($it[0])) ?>" class="<?= $current === $it[0] ? 'on' : '' ?>">
                    <?= icon($it[1]) ?><span><?= e($it[2]) ?></span>
                    <?php if (!empty($it[3])): ?><em class="count" data-unread-msgs><?= (int)$it[3] ?></em><?php endif; ?>
                </a>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </nav>
    <div class="sidebar-foot">v<?= APP_VERSION ?></div>
</aside>
<div class="backdrop" data-close-sidebar></div>

<div class="main">
    <header class="topbar">
        <button class="icon-btn only-mobile" data-toggle-sidebar aria-label="Menu"><?= icon('menu') ?></button>
        <?php if ($staff): ?>
            <form class="search" action="index.php" method="get">
                <input type="hidden" name="p" value="search">
                <?= icon('search') ?>
                <input type="search" name="q" placeholder="Search clients, orders, leads, websites…" value="<?= e($current === 'search' ? qs('q') : '') ?>">
            </form>
            <div class="dropdown">
                <button class="btn btn-primary btn-sm" data-dropdown><?= icon('plus') ?><span class="hide-sm">Create</span></button>
                <div class="menu">
                    <a href="<?= e(url('orders', ['a' => 'form'])) ?>"><?= icon('shopping-bag') ?> New order</a>
                    <a href="<?= e(url('clients', ['a' => 'form'])) ?>"><?= icon('user-plus') ?> New client</a>
                    <a href="<?= e(url('leads', ['a' => 'form'])) ?>"><?= icon('target') ?> New lead</a>
                    <a href="<?= e(url('tasks', ['a' => 'form'])) ?>"><?= icon('list-checks') ?> New task</a>
                    <a href="<?= e(url('meetings', ['a' => 'form'])) ?>"><?= icon('video') ?> Schedule meeting</a>
                </div>
            </div>
        <?php else: ?>
            <div class="grow"></div>
        <?php endif; ?>
        <a class="icon-btn bell" href="<?= e(url('notifications')) ?>" aria-label="Notifications">
            <?= icon('bell') ?><em class="dot" data-notif-count <?= $unreadNotif ? '' : 'hidden' ?>><?= $unreadNotif ?></em>
        </a>
        <div class="dropdown">
            <button class="user-btn" data-dropdown><?= avatar($me['name']) ?><span class="hide-sm"><?= e($me['name']) ?></span></button>
            <div class="menu right">
                <div class="menu-head"><b><?= e($me['name']) ?></b><small><?= e(ROLES[$me['role']] ?? $me['role']) ?></small></div>
                <a href="<?= e(url('profile')) ?>"><?= icon('user') ?> My profile</a>
                <form method="post" action="<?= e(url('logout')) ?>"><?= csrf_field() ?><button type="submit"><?= icon('log-out') ?> Sign out</button></form>
            </div>
        </div>
    </header>

    <main class="content">
        <?php foreach (flashes() as [$type, $msg]): ?>
            <div class="flash flash-<?= e($type) ?>"><?= e($msg) ?></div>
        <?php endforeach; ?>
        <?= $content ?>
    </main>
</div>
<script src="assets/icons.js?v=<?= APP_VERSION ?>"></script>
<script src="assets/app.js?v=<?= APP_VERSION ?>"></script>
</body>
</html>
