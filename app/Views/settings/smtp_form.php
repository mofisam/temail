<?php /** @var ?array $a */
require __DIR__ . '/_tabs.php';
$editing = $a !== null;
$v = fn(string $k, mixed $d = '') => old($k, (string) ($a[$k] ?? $d));
$enc = old('encryption', (string) ($a['encryption'] ?? 'tls'));
$default = old('is_default', (string) ($a['is_default'] ?? '0'));
$trust = old('trust_cert', isset($a['verify_cert']) && (int) $a['verify_cert'] === 0 ? '1' : '0');
?>
<div class="row justify-content-center">
    <div class="col-xl-8">
        <form class="card" method="post" autocomplete="off"
              action="<?= e(url($editing ? 'settings/smtp/' . (int) $a['id'] : 'settings/smtp')) ?>">
            <?= csrf_field() ?>
            <div class="card-header"><?= e($editing ? t('Edit SMTP account') : t('Add SMTP account')) ?></div>
            <div class="card-body">
                <?php if (!$editing): ?>
                <div class="mb-3">
                    <label class="form-label" for="preset"><?= e(t('Quick fill')) ?></label>
                    <select class="form-select" id="preset" data-preset>
                        <option value=""><?= e(t('Choose a provider (optional)')) ?></option>
                        <option value="smtp.gmail.com|587|tls">Gmail / Google Workspace (use an App Password)</option>
                        <option value="smtp.office365.com|587|tls">Microsoft 365 / Outlook</option>
                        <option value="smtp.zoho.com|587|tls">Zoho Mail</option>
                        <option value="smtp.mailgun.org|587|tls">Mailgun</option>
                        <option value="smtp.sendgrid.net|587|tls">SendGrid (username: apikey)</option>
                        <option value="email-smtp.eu-west-1.amazonaws.com|587|tls">Amazon SES (eu-west-1)</option>
                    </select>
                </div>
                <?php endif; ?>
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label" for="label"><?= e(t('Label')) ?></label>
                        <input class="form-control" id="label" name="label" value="<?= $v('label') ?>" required maxlength="80" placeholder="<?= e(t('Main sender')) ?>"></div>
                    <div class="col-md-6"><label class="form-label" for="from_name"><?= e(t('"From" name')) ?></label>
                        <input class="form-control" id="from_name" name="from_name" value="<?= $v('from_name') ?>" required maxlength="120"></div>
                    <div class="col-md-6"><label class="form-label" for="from_email"><?= e(t('"From" email')) ?></label>
                        <input class="form-control" id="from_email" type="email" name="from_email" value="<?= $v('from_email') ?>" required></div>
                    <div class="col-md-6"><label class="form-label" for="reply_to"><?= e(t('Reply-to (optional)')) ?></label>
                        <input class="form-control" id="reply_to" type="email" name="reply_to" value="<?= $v('reply_to') ?>"></div>

                    <div class="col-md-6"><label class="form-label" for="host"><?= e(t('SMTP host')) ?></label>
                        <input class="form-control" id="host" name="host" value="<?= $v('host') ?>" required placeholder="smtp.example.com"></div>
                    <div class="col-6 col-md-3"><label class="form-label" for="port"><?= e(t('Port')) ?></label>
                        <input class="form-control" id="port" type="number" name="port" value="<?= $v('port', '587') ?>" required min="1" max="65535"></div>
                    <div class="col-6 col-md-3"><label class="form-label" for="encryption"><?= e(t('Encryption')) ?></label>
                        <select class="form-select" id="encryption" name="encryption">
                            <option value="tls" <?= $enc === 'tls' ? 'selected' : '' ?>>STARTTLS (587)</option>
                            <option value="ssl" <?= $enc === 'ssl' ? 'selected' : '' ?>>SSL/TLS (465)</option>
                            <option value="none" <?= $enc === 'none' ? 'selected' : '' ?>><?= e(t('None (not safe)')) ?></option>
                        </select></div>


                    <div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="trust_cert" name="trust_cert" value="1" <?= $trust === '1' ? 'checked' : '' ?>>
                            <label class="form-check-label" for="trust_cert"><?= e(t('Trust this server\'s certificate')) ?></label>
                            <div class="form-text"><?= e(t('Tick this if the test says the certificate name does not match or is not trusted (common on shared hosting). The connection stays encrypted, but this site stops checking who the server is.')) ?></div>
                        </div>
                    </div>

                    <div class="col-md-6"><label class="form-label" for="username"><?= e(t('Username')) ?></label>
                        <input class="form-control" id="username" name="username" value="<?= $v('username') ?>" required autocomplete="off"></div>
                    <div class="col-md-6"><label class="form-label" for="password"><?= e(t('Password')) ?></label>
                        <input class="form-control" id="password" type="password" name="password" <?= $editing ? '' : 'required' ?> autocomplete="new-password"
                               placeholder="<?= e($editing ? t('Leave blank to keep the saved password') : '') ?>">
                        <div class="form-text"><?= e(t('Stored encrypted. It is never shown again.')) ?></div></div>

                    <div class="col-6 col-md-3"><label class="form-label" for="daily_limit"><?= e(t('Daily limit')) ?></label>
                        <input class="form-control" id="daily_limit" type="number" name="daily_limit" value="<?= $v('daily_limit', '500') ?>" min="1" required></div>
                    <div class="col-6 col-md-3"><label class="form-label" for="hourly_limit"><?= e(t('Hourly limit')) ?></label>
                        <input class="form-control" id="hourly_limit" type="number" name="hourly_limit" value="<?= $v('hourly_limit', '100') ?>" min="1" required></div>
                    <div class="col-md-6 d-flex align-items-end">
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" id="is_default" name="is_default" value="1" <?= $default === '1' ? 'checked' : '' ?>>
                            <label class="form-check-label" for="is_default"><?= e(t('Use as the default sender')) ?></label>
                        </div>
                    </div>
                </div>
                <div class="form-check mt-3">
                    <input class="form-check-input" type="checkbox" id="warmup" name="warmup" value="1" <?= ($v('warmup', '') !== '' || !empty($a['warmup_started_at'])) ? 'checked' : '' ?>>
                    <label class="form-check-label" for="warmup"><?= e(t('Warm up this account')) ?></label>
                    <div class="form-text"><?= e(t('For a new sender or domain: start with 50 emails a day and double every day until your limits are reached. This protects your reputation.')) ?></div>
                </div>
                <div class="form-text mt-2"><?= e(t('Set the limits at or below what your provider allows, or messages will be rejected.')) ?></div>
            </div>
            <div class="card-footer d-flex justify-content-between">
                <a class="btn btn-outline-secondary" href="<?= e(url('settings/smtp')) ?>"><?= e(t('Cancel')) ?></a>
                <button class="btn btn-primary" type="submit"><?= e(t('Save')) ?></button>
            </div>
        </form>
    </div>
</div>
