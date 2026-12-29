<?php /** @var array $steps */ ?>
<h1 class="h4 mb-1"><?= e(t('Quick guide')) ?></h1>
<p class="text-body-secondary mb-4"><?= e(t('The steps below take you from a new account to your first campaign.')) ?></p>
<div class="card"><ol class="list-group list-group-flush list-group-numbered">
<?php foreach ($steps as [$title, $text, $path, $label]): ?>
    <li class="list-group-item py-3">
        <div class="ms-2">
            <div class="fw-semibold"><?= e(t($title)) ?></div>
            <div class="text-body-secondary"><?= e(t($text)) ?></div>
            <a class="small" href="<?= e(url($path)) ?>"><?= e(t($label)) ?></a>
        </div>
    </li>
<?php endforeach; ?>
</ol></div>
<p class="small text-body-secondary mt-3"><?= e(t('Stuck? Ask the person who gave you access, or contact the company you bought TEmailBox from.')) ?></p>
