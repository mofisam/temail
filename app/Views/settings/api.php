<?php /** @var array $keys @var ?string $newKey @var string $base @var int $max */
require __DIR__ . '/_tabs.php';
$ex = $newKey ?: 'mf_YOUR_KEY';
?>
<div class="row g-4">
    <div class="col-lg-7">
        <?php if ($newKey): ?>
            <div class="alert alert-success">
                <div class="fw-semibold mb-1"><i class="bi bi-key"></i> Your new API key</div>
                <code class="user-select-all d-block p-2 bg-body border rounded"><?= e($newKey) ?></code>
                <div class="small mt-2">Copy it now. For safety only a fingerprint is stored, so it can never be shown again.</div>
            </div>
        <?php endif; ?>

        <div class="card mb-3">
            <div class="card-body">
                <h2 class="h6">Create a key</h2>
                <form method="post" action="<?= e(url('settings/api')) ?>" class="row g-2"><?= csrf_field() ?>
                    <div class="col-sm-8"><input class="form-control" name="label" maxlength="80" placeholder="Where will it be used? e.g. Website signup" required></div>
                    <div class="col-sm-4 d-grid"><button class="btn btn-primary"><i class="bi bi-plus-lg"></i> Create key</button></div>
                </form>
                <div class="form-text"><?= count($keys) ?> of <?= (int) $max ?> keys used.</div>
            </div>
        </div>

        <?php if (!$keys): ?>
            <div class="card"><div class="card-body text-center text-body-secondary py-4">No API keys yet.</div></div>
        <?php endif; ?>
        <?php foreach ($keys as $k): ?>
            <div class="card mb-2"><div class="card-body d-flex flex-wrap justify-content-between gap-2">
                <div>
                    <div class="fw-semibold"><?= e($k['label']) ?>
                        <?php if ((int) $k['is_active'] === 0): ?><span class="badge text-bg-warning">Off</span><?php endif; ?></div>
                    <div class="small text-body-secondary font-monospace">mf_…<?= e($k['key_hint']) ?></div>
                    <div class="small text-body-secondary">Last used: <?= $k['last_used_at'] ? e(human_date($k['last_used_at'], user_tz())) : 'never' ?></div>
                </div>
                <div class="d-flex gap-2 align-items-start">
                    <form method="post" action="<?= e(url('settings/api/' . (int) $k['id'] . '/toggle')) ?>"><?= csrf_field() ?>
                        <button class="btn btn-sm btn-outline-secondary"><?= (int) $k['is_active'] === 1 ? 'Turn off' : 'Turn on' ?></button></form>
                    <form method="post" action="<?= e(url('settings/api/' . (int) $k['id'] . '/delete')) ?>"
                          data-confirm="Delete <?= e($k['label']) ?>? Anything using this key stops working immediately."><?= csrf_field() ?>
                        <button class="btn btn-sm btn-outline-danger">Delete</button></form>
                </div>
            </div></div>
        <?php endforeach; ?>
    </div>

    <div class="col-lg-5">
        <div class="card"><div class="card-body small">
            <h2 class="h6">Using the API</h2>
            <p>Send the key as <code>Authorization: Bearer KEY</code>. Keep it on your server; never put it in a web page's JavaScript (use a sign-up form for that).</p>
            <p class="mb-1 fw-semibold">Add or update a contact</p>
<pre class="bg-body-tertiary p-2 rounded small"><code>curl -X POST <?= e($base) ?>/api/v1/contacts \
  -H "Authorization: Bearer <?= e($ex) ?>" \
  -H "Content-Type: application/json" \
  -d '{"email":"ada@example.com","first_name":"Ada",
       "groups":["Customers"],
       "custom_fields":{"city":"Lagos"}}'</code></pre>
            <ul class="ps-3">
                <li><code>GET /api/v1/ping</code> check your key</li>
                <li><code>GET /api/v1/groups</code></li>
                <li><code>POST /api/v1/contacts</code> groups must already exist (ids or names). People who unsubscribed stay unsubscribed.</li>
                <li><code>GET /api/v1/contacts/{email}</code></li>
                <li><code>POST /api/v1/contacts/{email}/unsubscribe</code></li>
                <li><code>GET /api/v1/campaigns</code> (<code>?status=&amp;page=&amp;per_page=</code>)</li>
                <li><code>GET /api/v1/campaigns/{id}</code> with sending, open, click and bounce counts</li>
            </ul>
            <p class="mb-0 text-body-secondary">Limit: 120 requests per minute per key. Errors come back as JSON with an <code>error.code</code>.</p>
        </div></div>
    </div>
</div>
