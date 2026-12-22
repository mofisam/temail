<?php /** @var array $topics @var string $token @var array $prefill */
$v = static fn(string $k): string => old($k) !== '' ? old($k) : e($prefill[$k] ?? ''); ?>
<div class="card shadow-sm">
    <div class="card-body p-4">
        <h2 class="h5 mb-1"><?= e(t('Contact us')) ?></h2>
        <p class="text-body-secondary small"><?= e(t('No account needed. Tell us what you need and we will answer by email.')) ?></p>
        <form method="post" action="<?= e(url('contact')) ?>" autocomplete="on">
            <?= csrf_field() ?>
            <input type="hidden" name="t" value="<?= e($token) ?>">
            <div style="position:absolute;left:-9999px" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
            <div class="mb-3"><label class="form-label" for="name"><?= e(t('Your name')) ?></label>
                <input class="form-control" id="name" name="name" value="<?= $v('name') ?>" required maxlength="120" autocomplete="name"></div>
            <div class="mb-3"><label class="form-label" for="email"><?= e(t('Email')) ?></label>
                <input class="form-control" id="email" type="email" name="email" value="<?= $v('email') ?>" required maxlength="190" autocomplete="email"></div>
            <div class="mb-3"><label class="form-label" for="topic"><?= e(t('What is it about?')) ?></label>
                <select class="form-select" id="topic" name="topic">
                    <?php foreach ($topics as $k => $label): ?><option value="<?= e($k) ?>" <?= ($prefill['topic'] ?? 'other') === $k || old('topic') === $k ? 'selected' : '' ?>><?= e(t($label)) ?></option><?php endforeach; ?>
                </select></div>
            <div class="mb-3"><label class="form-label" for="message"><?= e(t('Message')) ?></label>
                <textarea class="form-control" id="message" name="message" rows="6" required minlength="10" maxlength="4000"><?= $v('message') ?></textarea></div>
            <button class="btn btn-primary w-100" type="submit"><?= e(t('Send message')) ?></button>
        </form>
    </div>
    <div class="card-footer text-center small"><a href="<?= e(url('login')) ?>"><?= e(t('Back to sign in')) ?></a></div>
</div>
