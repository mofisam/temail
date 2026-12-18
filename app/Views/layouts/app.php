<?php
$me = auth_user();
$isAdmin = $me && $me['role'] === 'super_admin';

// group => [[label, icon, path, built yet?], ...]
$navGroups = [
    '' => [['Dashboard', 'bi-grid-1x2', 'dashboard', true]],
    'Send' => [
        ['Compose', 'bi-pencil-square', 'compose', true],
        ['Campaigns', 'bi-send', 'campaigns', true],
        ['Autoresponders', 'bi-arrow-repeat', 'autoresponders', true],
        ['Templates', 'bi-file-earmark-richtext', 'templates', true],
    ],
    'Plan' => [
        ['Schedule', 'bi-clock-history', 'schedule', true],
        ['Calendar', 'bi-calendar3', 'calendar', true],
    ],
    'Audience' => [
        ['Contacts', 'bi-people', 'contacts', true],
        ['Groups', 'bi-collection', 'groups', true],
        ['Signup forms', 'bi-ui-checks', 'forms', true],
    ],
    'Results' => [
        ['Inbox', 'bi-inbox', 'inbox', true],
        ['Reports', 'bi-graph-up', 'reports', true],
    ],
    'Account' => [['Settings', 'bi-gear', 'settings', true]],
];
$adminNav = [
    ['License tokens', 'bi-key',    'admin/tokens'],
    ['Installations',  'bi-hdd-network', 'admin/installations'],
    ['Payments',       'bi-credit-card', 'admin/payments'],
    ['Status',         'bi-activity', 'admin/status'],
    ['Users',          'bi-person-gear', 'admin/users'],
    ['Plans',          'bi-tags',   'admin/plans'],
    ['Coupons',        'bi-ticket-perforated', 'admin/coupons'],
    ['Releases',       'bi-box-arrow-down', 'admin/releases'],
];
$initial = strtoupper(substr(trim((string) ($me['name'] ?? '?')) ?: '?', 0, 1));
?>
<!doctype html>
<html lang="en" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title><?= e($title ?? 'App') ?> · <?= e(app_name()) ?></title>
    <script>try{if(window.matchMedia('(prefers-color-scheme: dark)').matches){document.documentElement.setAttribute('data-bs-theme','dark');}if(localStorage.getItem('tm_sidebar')==='collapsed'){document.documentElement.setAttribute('data-sidebar','collapsed');}}catch(e){}</script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,500;12..96,600;12..96,700&family=Figtree:wght@400;500;600&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(asset('css/app.css')) ?>" rel="stylesheet">
</head>
<body>
<a class="skip-link" href="#main">Skip to content</a>
<?php
$renderNav = function () use ($navGroups, $isAdmin, $adminNav, $me, $initial): void { ?>
    <a class="sidebar-brand" href="<?= e(url('dashboard')) ?>"><span class="logo"><i class="bi bi-envelope-paper-fill"></i></span><span class="lbl"><?= e(app_name()) ?></span></a>
    <nav aria-label="Main">
        <?php foreach ($navGroups as $group => $items): ?>
            <?php if ($group !== ''): ?><div class="snav-group"><span class="lbl"><?= e($group) ?></span></div><?php endif; ?>
            <div class="snav">
                <?php foreach ($items as [$label, $icon, $path, $ready]): ?>
                    <a href="<?= $ready ? e(url($path)) : '#' ?>" title="<?= e($label) ?>" class="<?= is_route($path) ? 'active' : '' ?> <?= $ready ? '' : 'disabled' ?>" <?= is_route($path) ? 'aria-current="page"' : '' ?>>
                        <i class="bi <?= e($icon) ?>" aria-hidden="true"></i><span class="lbl"><?= e($label) ?></span>
                        <?php if (!$ready): ?><span class="soon lbl">Soon</span><?php endif; ?>
                        <?php if ($path === 'inbox' && ($n = inbox_unread()) > 0): ?><span class="count" title="<?= (int) $n ?> unread"><?= (int) $n ?></span><?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
        <?php if ($isAdmin): ?>
            <div class="snav-group"><span class="lbl">Vendor admin</span></div>
            <div class="snav">
                <?php foreach ($adminNav as [$label, $icon, $path]): ?>
                    <a href="<?= e(url($path)) ?>" title="<?= e($label) ?>" class="<?= is_route($path) ? 'active' : '' ?>" <?= is_route($path) ? 'aria-current="page"' : '' ?>><i class="bi <?= e($icon) ?>" aria-hidden="true"></i><span class="lbl"><?= e($label) ?></span></a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </nav>
    <div class="sidebar-foot">
        <div class="sidebar-user">
            <span class="avatar" aria-hidden="true"><?= e($initial) ?></span>
            <span class="who lbl"><b><?= e($me['name'] ?? '') ?></b><span><?= e($me['email'] ?? '') ?></span></span>
        </div>
        <div class="sidebar-user-links">
            <a href="<?= e(url('license')) ?>" title="License"><i class="bi bi-shield-check" aria-hidden="true"></i><span class="lbl"> License</span></a>
            <form method="post" action="<?= e(url('logout')) ?>">
                <?= csrf_field() ?>
                <button type="submit" title="Sign out"><i class="bi bi-box-arrow-right" aria-hidden="true"></i><span class="lbl"> Sign out</span></button>
            </form>
        </div>
    </div>
<?php }; ?>
<div class="app-shell">
    <aside class="sidebar"><?php $renderNav(); ?></aside>

    <div class="offcanvas offcanvas-start mf-offcanvas" tabindex="-1" id="sidebar" aria-label="Menu">
        <div class="offcanvas-header pb-0">
            <span></span>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
        </div>
        <div class="offcanvas-body d-flex flex-column p-3 pt-0"><?php $renderNav(); ?></div>
    </div>

    <div class="main-col">
        <header class="topbar">
            <button class="btn btn-outline-secondary d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-label="Open menu"><i class="bi bi-list"></i></button>
            <button class="btn btn-outline-secondary d-none d-lg-inline-flex" type="button" id="sidebarToggle" aria-label="Collapse menu" aria-expanded="true" title="Collapse or expand the menu"><i class="bi bi-layout-sidebar-inset"></i></button>
            <p class="page-title"><?= e($title ?? '') ?></p>
            <?php if (!$isAdmin): ?>
                <a class="btn btn-primary btn-sm" href="<?= e(url('campaigns/create')) ?>"><i class="bi bi-plus-lg"></i> New campaign</a>
            <?php endif; ?>
        </header>
        <main class="content" id="main">
            <?php if ($me && ($me['owner_id'] ?? null) === null && \App\Services\Migrator::updateNeeded()): ?>
                <div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span><strong>A database update is waiting.</strong> The files were updated; the database must be updated too.</span>
                    <a class="btn btn-sm btn-warning" href="<?= e(url('settings/updates')) ?>">Update now</a>
                </div>
            <?php endif; ?>
            <?php require ROOT_PATH . '/app/Views/partials/flash.php'; ?>
            <?= $content ?>
        </main>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
