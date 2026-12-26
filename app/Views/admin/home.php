<?php /** @var array $cards @var array $me */ ?>
<h1 class="h4 mb-1"><?= e(t('Hello, :name', ['name' => explode(' ', trim((string) $me['name']))[0]])) ?></h1>
<p class="text-body-secondary"><?= th('You are signed in as :role. The menu shows what your role allows.', ['role' => '<strong>' . e($me['role_name']) . '</strong>']) ?></p>
<div class="row g-3">
<?php foreach ($cards as [$label, $n, $path]): ?>
    <div class="col-6 col-lg-3"><a class="card h-100 text-decoration-none" href="<?= e(url($path)) ?>"><div class="card-body"><div class="display-6"><?= (int) $n ?></div><div class="text-body-secondary small"><?= e(t($label)) ?></div></div></a></div>
<?php endforeach; ?>
<?php if (!$cards): ?><div class="col-12"><div class="alert alert-secondary"><?= e(t('Your role has no dashboard numbers. Use the menu on the left.')) ?></div></div><?php endif; ?>
</div>
