<?php /** @var string $token */ ?>
<h1 class="h4 mb-1"><?= e(t('Renew your license')) ?></h1>
<p class="text-body-secondary"><?= e(t('Enter the token you use. Paying extends the same token, so there is nothing new to install or enter. Your TEmailBox picks up the new date within hours, or straight away with "Check license now".')) ?></p>
<form method="post" action="<?= e(url('renew/find')) ?>" class="vstack gap-3" autocomplete="off">
    <?= csrf_field() ?>
    <div><label class="form-label" for="token"><?= e(t('License token')) ?></label><input class="form-control font-monospace text-uppercase" id="token" name="token" value="<?= e($token) ?>" placeholder="TM-XXXXX-XXXXX-XXXXX-XXXXX" maxlength="60" required></div>
    <button class="btn btn-primary" type="submit"><?= e(t('Find my license')) ?></button>
</form>
<p class="mt-4 mb-0 small"><a href="<?= e(url('buy')) ?>"><?= e(t('Need a new license instead? Buy one')) ?></a></p>
