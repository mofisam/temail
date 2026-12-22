<?php /** @var string $email @var string $tid @var bool $preview */ ?>
<div class="card shadow-sm"><div class="card-body p-4 text-center">
    <h2 class="h5"><?= e(t('Unsubscribe')) ?></h2>
    <p class="text-body-secondary"><?= str_replace(e(':email'), '<strong>' . e($email) . '</strong>', e(t('Stop receiving emails at :email?'))) ?></p>
    <?php if ($preview): ?>
        <div class="alert alert-info mb-0"><?= e(t('This is a preview link from a test email, so there is nothing to unsubscribe.')) ?></div>
    <?php else: ?>
        <form method="post" action="<?= e(url('u/' . $tid)) ?>">
            <button class="btn btn-danger"><?= e(t('Yes, unsubscribe me')) ?></button>
        </form>
        <p class="small text-body-secondary mt-3 mb-0"><?= e(t('You can close this page if you changed your mind.')) ?></p>
    <?php endif; ?>
</div></div>
