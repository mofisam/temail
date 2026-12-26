<div class="card shadow-sm">
    <div class="card-body text-center p-4">
        <div class="display-5 text-body-secondary"><?= (int) ($code ?? 500) ?></div>
        <h2 class="h5 mt-2"><?= e(t($title ?? 'Error')) ?></h2>
        <p class="text-body-secondary"><?= e(t($message ?? '')) ?></p>
        <a class="btn btn-primary" href="<?= e(url('/')) ?>"><?= e(t('Go to home')) ?></a>
    </div>
</div>
