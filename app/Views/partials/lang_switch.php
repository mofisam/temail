<?php $cur = lang_code(); ?>
<div class="dropdown lang-switch">
    <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="<?= e(t('Language')) ?>">
        <i class="bi bi-translate" aria-hidden="true"></i> <?= e(\App\Services\Lang::LANGS[$cur][0]) ?>
    </button>
    <ul class="dropdown-menu dropdown-menu-end">
        <?php foreach (\App\Services\Lang::LANGS as $code => [$name]): ?>
            <li><a class="dropdown-item <?= $code === $cur ? 'active' : '' ?>" href="<?= e(url('lang/' . $code)) ?>" hreflang="<?= e($code) ?>" lang="<?= e($code) ?>"><?= e($name) ?></a></li>
        <?php endforeach; ?>
    </ul>
</div>
