<?php /** @var array $hooks @var ?string $newSecret @var int $max */
require __DIR__ . '/_tabs.php'; ?>
<div class="row g-4">
    <div class="col-lg-7">
        <?php if ($newSecret): ?>
            <div class="alert alert-success">
                <div class="fw-semibold mb-1"><i class="bi bi-shield-lock"></i> <?= e(t('Signing secret')) ?></div>
                <code class="user-select-all d-block p-2 bg-body border rounded"><?= e($newSecret) ?></code>
                <div class="small mt-2"><?= e(t('Save it on your website now. It checks that a request really came from TEmailBox. You will not see it again.')) ?></div>
            </div>
        <?php endif; ?>

        <div class="card mb-3"><div class="card-body">
            <h2 class="h6"><?= e(t('Add a webhook')) ?></h2>
            <form method="post" action="<?= e(url('settings/webhooks')) ?>" class="row g-2"><?= csrf_field() ?>
                <div class="col-sm-4"><input class="form-control" name="label" maxlength="80" value="<?= e(old('label')) ?>" placeholder="<?= e(t('Name, e.g. CRM')) ?>" required aria-label="<?= e(t('Name')) ?>"></div>
                <div class="col-sm-8"><input class="form-control" type="url" name="url" maxlength="500" value="<?= e(old('url')) ?>" placeholder="https://example.com/hooks/temailbox" required aria-label="<?= e(t('Address')) ?>"></div>
                <div class="col-12">
                    <div class="small fw-semibold mb-1"><?= e(t('Send me')) ?></div>
                    <?php foreach (\App\Services\WebhookRules::EVENTS as $key => $label): ?>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="checkbox" name="events[]" value="<?= e($key) ?>" id="ev_<?= e($key) ?>" <?= in_array($key, ['delivered', 'bounce_hard', 'unsubscribe'], true) ? 'checked' : '' ?>>
                            <label class="form-check-label" for="ev_<?= e($key) ?>"><?= e(t($label)) ?></label>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="col-12"><button class="btn btn-primary"><i class="bi bi-plus-lg"></i> <?= e(t('Add webhook')) ?></button>
                    <span class="form-text ms-2"><?= e(t(':n of :max used.', ['n' => count($hooks), 'max' => (int) $max])) ?></span></div>
            </form>
        </div></div>

        <?php if (!$hooks): ?>
            <div class="card"><div class="card-body text-center text-body-secondary py-4"><?= e(t('No webhooks yet.')) ?></div></div>
        <?php endif; ?>
        <?php foreach ($hooks as $h): ?>
            <div class="card mb-2"><div class="card-body">
                <div class="d-flex flex-wrap justify-content-between gap-2">
                    <div class="min-w-0">
                        <div class="fw-semibold"><?= e($h['label']) ?>
                            <?php if ((int) $h['is_active'] === 0): ?><span class="badge text-bg-warning"><?= e(t('Off')) ?></span><?php endif; ?></div>
                        <div class="small font-monospace text-break"><?= e($h['url']) ?></div>
                        <div class="small text-body-secondary">
                            <?= e(implode(', ', array_map(static fn($t) => t(\App\Services\WebhookRules::EVENTS[$t]), \App\Services\WebhookRules::parseEvents((string) $h['events'])))) ?>
                        </div>
                        <div class="small text-body-secondary">
                            <?= e(t('Last success:')) ?> <?= $h['last_success_at'] ? e(human_date($h['last_success_at'], user_tz())) : e(t('never')) ?>
                        </div>
                        <?php if ($h['last_error']): ?>
                            <div class="small text-danger"><?= e(t('Trouble: :err (:n failed in a row)', ['err' => (string) $h['last_error'], 'n' => (int) $h['failures']])) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="d-flex gap-2 align-items-start">
                        <form method="post" action="<?= e(url('settings/webhooks/' . (int) $h['id'] . '/test')) ?>"><?= csrf_field() ?>
                            <button class="btn btn-sm btn-outline-primary"><?= e(t('Send test')) ?></button></form>
                        <form method="post" action="<?= e(url('settings/webhooks/' . (int) $h['id'] . '/toggle')) ?>"><?= csrf_field() ?>
                            <button class="btn btn-sm btn-outline-secondary"><?= e((int) $h['is_active'] === 1 ? t('Turn off') : t('Turn on')) ?></button></form>
                        <form method="post" action="<?= e(url('settings/webhooks/' . (int) $h['id'] . '/delete')) ?>"
                              data-confirm="<?= e(t('Delete :name? Your website stops receiving these events.', ['name' => $h['label']])) ?>"><?= csrf_field() ?>
                            <button class="btn btn-sm btn-outline-danger"><?= e(t('Delete')) ?></button></form>
                    </div>
                </div>
            </div></div>
        <?php endforeach; ?>
    </div>

    <div class="col-lg-5">
        <div class="card"><div class="card-body small">
            <h2 class="h6"><?= e(t('What your website receives')) ?></h2>
            <p><?= e(t('A POST with JSON for each event. Answer with status 200 to 299 to confirm. Anything else is tried again after 1, 5, 15 and 60 minutes, then every 3 hours; after 12 failures in a row the webhook turns itself off.')) ?></p>
<pre class="bg-body-tertiary p-2 rounded small"><code>{
  "id": "evt_1042",
  "type": "bounce_hard",
  "created_at": "2026-12-08T11:02:10+00:00",
  "data": {
    "campaign": {"id": 7, "name": "December offer"},
    "recipient": {"email": "ada@example.com", "contact_id": 31},
    "detail": "550 mailbox unavailable"
  }
}</code></pre>
            <p class="mb-1 fw-semibold"><?= e(t('Check the signature')) ?></p>
            <p><?= th('The :header header looks like :example. Compute :hmac of :data with your signing secret, compare it with :v1, and ignore requests older than 5 minutes.', ['header' => '<code>X-TEmailBox-Signature</code>', 'example' => '<code>t=1765191730,v1=…</code>', 'hmac' => '<code>HMAC-SHA256</code>', 'data' => '<code>t + "." + raw body</code>', 'v1' => '<code>v1</code>']) ?></p>
            <p class="mb-0 text-body-secondary"><?= th('The same event can arrive twice, so use :id to skip repeats. Only https addresses on the public internet are allowed. Needs :cron scheduled every minute.', ['id' => '<code>id</code>', 'cron' => '<code>cron/webhooks.php</code>']) ?></p>
        </div></div>
    </div>
</div>
