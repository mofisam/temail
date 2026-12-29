<?php
$me = \App\Services\StaffAuth::user();
$perms = $me['perms'] ?? [];
// [label, icon, path, permission]
$adminNav = [
    '' => [['Overview', 'bi-speedometer2', 'admin', null]],
    'Customers' => [
        ['Customer accounts', 'bi-person-gear', 'admin/users', 'users'],
        ['Messages',          'bi-chat-dots', 'admin/messages', 'messages'],
        ['Payments',          'bi-credit-card', 'admin/payments', 'payments'],
        ['License tokens',    'bi-key', 'admin/tokens', 'tokens'],
        ['Installations',     'bi-hdd-network', 'admin/installations', 'installations'],
    ],
    'Catalogue' => [
        ['Plans',    'bi-tags', 'admin/plans', 'plans'],
        ['Coupons',  'bi-ticket-perforated', 'admin/coupons', 'coupons'],
        ['Releases', 'bi-box-arrow-down', 'admin/releases', 'releases'],
    ],
    'Team' => [
        ['Staff and roles', 'bi-people', 'admin/staff', 'founder'],
        ['Activity log',    'bi-journal-text', 'admin/audit', 'audit'],
        ['Platform status', 'bi-activity', 'admin/status', 'status'],
    ],
];
$initial = strtoupper(substr(trim((string) ($me['name'] ?? '?')) ?: '?', 0, 1));
?>
<!doctype html>
<html lang="<?= e(lang_code()) ?>" dir="<?= e(lang_dir()) ?>" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title><?= e($title ?? 'App') ?> · <?= e(app_name()) ?></title>
    <script>try{if(window.matchMedia('(prefers-color-scheme: dark)').matches){document.documentElement.setAttribute('data-bs-theme','dark');}if(localStorage.getItem('tm_sidebar')==='collapsed'){document.documentElement.setAttribute('data-sidebar','collapsed');}}catch(e){}</script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,500;12..96,600;12..96,700&family=Figtree:wght@400;500;600&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap<?= lang_dir() === 'rtl' ? '.rtl' : '' ?>.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="icon" href="<?= e(asset('brand/favicon.svg')) ?>" type="image/svg+xml">
    <link href="<?= e(asset('css/app.css')) ?>" rel="stylesheet">
</head>
<body>
<a class="skip-link" href="#main"><?= e(t('Skip to content')) ?></a>
<?php
$renderNav = function () use ($adminNav, $perms, $me, $initial): void { ?>
    <a class="sidebar-brand" href="<?= e(url('admin')) ?>"><span class="logo"><i class="bi bi-shield-lock-fill"></i></span><span class="lbl"><?= e(t(':app admin', ['app' => app_name()])) ?></span></a>
    <nav aria-label="<?= e(t('Main')) ?>">
        <?php foreach ($adminNav as $group => $items): ?>
            <?php $items = array_values(array_filter($items, static fn($i) => \App\Services\StaffRules::allows($perms, $i[3]))); ?>
            <?php if (!$items) { continue; } ?>
            <?php if ($group !== ''): ?><div class="snav-group"><span class="lbl"><?= e(t($group)) ?></span></div><?php endif; ?>
            <div class="snav">
                <?php foreach ($items as [$label, $icon, $path]): $on = $path === 'admin' ? \App\Core\Request::path() === '/admin' : is_route($path); ?>
                    <a href="<?= e(url($path)) ?>" title="<?= e(t($label)) ?>" class="<?= $on ? 'active' : '' ?>" <?= $on ? 'aria-current="page"' : '' ?>><i class="bi <?= e($icon) ?>" aria-hidden="true"></i><span class="lbl"><?= e(t($label)) ?></span></a>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    </nav>
    <div class="sidebar-foot">
        <div class="sidebar-user">
            <span class="avatar" aria-hidden="true"><?= e($initial) ?></span>
            <span class="who lbl"><b><?= e($me['name'] ?? '') ?></b><span><?= e($me['role_name'] ?? '') ?></span></span>
        </div>
        <div class="sidebar-user-links">
            <a href="<?= e(url('admin/security')) ?>" title="<?= e(t('My security')) ?>"><i class="bi bi-shield-check" aria-hidden="true"></i><span class="lbl"> <?= e(t('Security')) ?></span></a>
            <form method="post" action="<?= e(url('admin/logout')) ?>">
                <?= csrf_field() ?>
                <button type="submit" title="<?= e(t('Sign out')) ?>"><i class="bi bi-box-arrow-right" aria-hidden="true"></i><span class="lbl"> <?= e(t('Sign out')) ?></span></button>
            </form>
        </div>
    </div>
<?php }; ?>
<div class="app-shell">
    <aside class="sidebar"><?php $renderNav(); ?></aside>

    <div class="offcanvas offcanvas-start mf-offcanvas" tabindex="-1" id="sidebar" aria-label="<?= e(t('Menu')) ?>">
        <div class="offcanvas-header pb-0">
            <span></span>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="<?= e(t('Close')) ?>"></button>
        </div>
        <div class="offcanvas-body d-flex flex-column p-3 pt-0"><?php $renderNav(); ?></div>
    </div>

    <div class="main-col">
        <header class="topbar">
            <button class="btn btn-outline-secondary d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-label="<?= e(t('Open menu')) ?>"><i class="bi bi-list"></i></button>
            <button class="btn btn-outline-secondary d-none d-lg-inline-flex" type="button" id="sidebarToggle" aria-label="<?= e(t('Collapse or expand the menu')) ?>" aria-expanded="true" title="<?= e(t('Collapse or expand the menu')) ?>"><i class="bi bi-layout-sidebar-inset"></i></button>
            <p class="page-title"><?= e($title ?? '') ?></p>
            <?php require ROOT_PATH . '/app/Views/partials/lang_switch.php'; ?>
        </header>
        <main class="content" id="main">
            <?php require ROOT_PATH . '/app/Views/partials/flash.php'; ?>
            <?= $content ?>
            <?php require ROOT_PATH . '/app/Views/partials/made_by.php'; ?>
        </main>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
