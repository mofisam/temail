<?php /** @var string $email */ ?>
<div class="card shadow-sm"><div class="card-body p-4 text-center">
    <i class="bi bi-check-circle-fill text-success fs-1"></i>
    <h2 class="h5 mt-2"><?= e(t('You are unsubscribed')) ?></h2>
    <p class="text-body-secondary mb-0"><?= e(t(':email will not receive further emails from this sender.', ['email' => $email])) ?></p>
</div></div>
