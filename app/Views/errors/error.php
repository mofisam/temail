<div class="card shadow-sm">
    <div class="card-body text-center p-4">
        <div class="display-5 text-body-secondary"><?= (int) ($code ?? 500) ?></div>
        <h2 class="h5 mt-2"><?= e($title ?? 'Error') ?></h2>
        <p class="text-body-secondary"><?= e($message ?? '') ?></p>
        <a class="btn btn-primary" href="<?= e(url('/')) ?>">Go to home</a>
    </div>
</div>
