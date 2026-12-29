<!doctype html>
<html lang="<?= e(lang_code()) ?>" dir="<?= e(lang_dir()) ?>" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title><?= e($title ?? t('Welcome')) ?> · <?= e(app_name()) ?></title>
    <script>try{if(window.matchMedia('(prefers-color-scheme: dark)').matches){document.documentElement.setAttribute('data-bs-theme','dark');}}catch(e){}</script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,500;12..96,600;12..96,700&family=Figtree:wght@400;500;600&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap<?= lang_dir() === 'rtl' ? '.rtl' : '' ?>.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="icon" href="<?= e(asset('brand/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="icon" href="<?= e(asset('brand/favicon.ico')) ?>" sizes="48x48">
    <link rel="apple-touch-icon" href="<?= e(asset('brand/apple-touch-icon.png')) ?>">
    <link href="<?= e(asset('css/app.css')) ?>" rel="stylesheet">
</head>
<?php
$showSide = false;
try { foreach (['login', 'register', 'install', 'forgot-password', 'reset-password'] as $p) { if (is_route($p)) { $showSide = true; } } } catch (\Throwable $e) { $showSide = false; }
?>
<body class="auth-body<?= $showSide ? '' : ' auth-plain' ?>">
<?php if ($showSide): ?>
<aside class="auth-side">
    <span class="sidebar-brand"><span class="logo"><img src="<?= e(asset('brand/mark.svg')) ?>" alt="" width="30" height="30"></span><?= e(app_name()) ?></span>
    <div>
        <h2><?= e(t('Send email people open.')) ?></h2>
        <p><?= e(t('Build your list, schedule campaigns, and see who received, opened and clicked.')) ?></p>
    </div>
    <svg class="auth-route" viewBox="0 0 360 200" fill="none" aria-hidden="true">
        <path d="M10 170 C90 170 90 60 170 60 S260 150 350 40" stroke="#2E9C94" stroke-width="3" stroke-dasharray="2 9" stroke-linecap="round"/>
        <circle cx="10" cy="170" r="7" fill="#6CC7BE"/><circle cx="170" cy="60" r="7" fill="#6CC7BE"/><circle cx="350" cy="40" r="9" fill="#E9A23B"/>
    </svg>
</aside>
<?php endif; ?>
<div class="lang-switch-fixed"><?php require ROOT_PATH . '/app/Views/partials/lang_switch.php'; ?></div>
<main class="auth-main"><div class="auth-wrap<?= !empty($wide) ? ' auth-wide' : '' ?>">
    <span class="sidebar-brand auth-mobile-brand<?= $showSide ? '' : ' auth-always' ?>"><span class="logo"><img src="<?= e(asset('brand/mark.svg')) ?>" alt="" width="30" height="30"></span><?= e(app_name()) ?></span>
    <?php require ROOT_PATH . '/app/Views/partials/flash.php'; ?>
    <?= $content ?>
    <?php if (!\App\Core\Edition::selfHosted() && !is_route('contact')): ?><p class="text-center small mt-3 mb-0"><a href="<?= e(url('contact')) ?>"><?= e(t('Need help? Contact us')) ?></a></p><?php endif; ?>
    <?php require ROOT_PATH . '/app/Views/partials/made_by.php'; ?>
</div></main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
