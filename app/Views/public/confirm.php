<?php /** @var string $token */ ?>
<div class="card shadow-sm"><div class="card-body p-4 text-center">
    <h2 class="h5"><?= e(t('Confirm your subscription')) ?></h2>
    <p class="text-body-secondary"><?= e(t('Click the button to start receiving emails.')) ?></p>
    <form method="post" action="<?= e(url('f/confirm/' . $token)) ?>"><button class="btn btn-primary"><?= e(t('Yes, subscribe me')) ?></button></form>
</div></div>
