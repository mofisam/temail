<?php /** @var string $heading @var string $text @var bool $ok */ ?>
<div class="card shadow-sm"><div class="card-body p-4 text-center">
    <i class="bi <?= $ok ? 'bi-check-circle-fill text-success' : 'bi-exclamation-circle-fill text-warning' ?> fs-1"></i>
    <h2 class="h5 mt-2"><?= e($heading) ?></h2>
    <p class="text-body-secondary mb-0"><?= e($text) ?></p>
</div></div>
