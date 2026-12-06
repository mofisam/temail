<?php /** @var ?array $m @var array $smtp */
require __DIR__ . '/_tabs.php';
$editing = $m !== null;
$v = fn(string $k, mixed $d = '') => old($k, (string) ($m[$k] ?? $d));
$proto = old('protocol', (string) ($m['protocol'] ?? 'imap'));
$enc = old('encryption', (string) ($m['encryption'] ?? 'ssl'));
$purpose = old('purpose', (string) ($m['purpose'] ?? 'inbox'));
$trust = old('trust_cert', isset($m['verify_cert']) && (int) $m['verify_cert'] === 0 ? '1' : '0');
$smtpId = old('smtp_account_id', (string) ($m['smtp_account_id'] ?? ''));
?>
<div class="row justify-content-center">
    <div class="col-xl-8">
        <form class="card" method="post" autocomplete="off"
              action="<?= e(url($editing ? 'settings/mailboxes/' . (int) $m['id'] : 'settings/mailboxes')) ?>">
            <?= csrf_field() ?>
            <div class="card-header"><?= $editing ? 'Edit' : 'Add' ?> mailbox</div>
            <div class="card-body">
                <?php if (!$editing): ?>
                <div class="mb-3">
                    <label class="form-label" for="preset">Quick fill</label>
                    <select class="form-select" id="preset" data-preset>
                        <option value="">Choose a provider (optional)</option>
                        <option value="imap.gmail.com|993|ssl">Gmail / Google Workspace (use an App Password)</option>
                        <option value="outlook.office365.com|993|ssl">Microsoft 365 / Outlook</option>
                        <option value="imap.zoho.com|993|ssl">Zoho Mail</option>
                    </select>
                </div>
                <?php endif; ?>
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label" for="label">Label</label>
                        <input class="form-control" id="label" name="label" value="<?= $v('label') ?>" required maxlength="80" placeholder="Support inbox"></div>
                    <div class="col-md-6"><label class="form-label" for="email">Email address</label>
                        <input class="form-control" id="email" type="email" name="email" value="<?= $v('email') ?>" required></div>

                    <div class="col-6 col-md-3"><label class="form-label" for="protocol">Protocol</label>
                        <select class="form-select" id="protocol" name="protocol">
                            <option value="imap" <?= $proto === 'imap' ? 'selected' : '' ?>>IMAP</option>
                            <option value="pop3" <?= $proto === 'pop3' ? 'selected' : '' ?>>POP3</option>
                        </select></div>
                    <div class="col-6 col-md-5"><label class="form-label" for="host">Host</label>
                        <input class="form-control" id="host" name="host" value="<?= $v('host') ?>" required placeholder="imap.example.com"></div>
                    <div class="col-6 col-md-2"><label class="form-label" for="port">Port</label>
                        <input class="form-control" id="port" type="number" name="port" value="<?= $v('port', '993') ?>" required min="1" max="65535"></div>
                    <div class="col-6 col-md-2"><label class="form-label" for="encryption">Security</label>
                        <select class="form-select" id="encryption" name="encryption">
                            <option value="ssl" <?= $enc === 'ssl' ? 'selected' : '' ?>>SSL/TLS</option>
                            <option value="tls" <?= $enc === 'tls' ? 'selected' : '' ?>>STARTTLS</option>
                            <option value="none" <?= $enc === 'none' ? 'selected' : '' ?>>None</option>
                        </select></div>


                    <div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="trust_cert" name="trust_cert" value="1" <?= $trust === '1' ? 'checked' : '' ?>>
                            <label class="form-check-label" for="trust_cert">Trust this server's certificate</label>
                            <div class="form-text">Tick this if the test says the certificate name does not match or is not trusted (common on shared hosting). The connection stays encrypted, but this site stops checking who the server is.</div>
                        </div>
                    </div>

                    <div class="col-md-6"><label class="form-label" for="username">Username</label>
                        <input class="form-control" id="username" name="username" value="<?= $v('username') ?>" required autocomplete="off"></div>
                    <div class="col-md-6"><label class="form-label" for="password">Password</label>
                        <input class="form-control" id="password" type="password" name="password" <?= $editing ? '' : 'required' ?> autocomplete="new-password"
                               placeholder="<?= $editing ? 'Leave blank to keep the saved password' : '' ?>"></div>

                    <div class="col-md-6"><label class="form-label" for="purpose">Used for</label>
                        <select class="form-select" id="purpose" name="purpose">
                            <option value="inbox" <?= $purpose === 'inbox' ? 'selected' : '' ?>>Inbox (receive mail)</option>
                            <option value="bounces" <?= $purpose === 'bounces' ? 'selected' : '' ?>>Bounce notices only</option>
                            <option value="both" <?= $purpose === 'both' ? 'selected' : '' ?>>Inbox and bounce notices</option>
                        </select>
                        <div class="form-text">Bounce reports are sent back to the <strong>From address</strong> of the sending account, so to see real delivery failures use the mailbox of that address with "Inbox and bounce notices".</div></div>
                    <div class="col-md-6"><label class="form-label" for="smtp_account_id">Reply from</label>
                        <select class="form-select" id="smtp_account_id" name="smtp_account_id">
                            <option value="">None</option>
                            <?php foreach ($smtp as $s): ?>
                                <option value="<?= (int) $s['id'] ?>" <?= $smtpId === (string) $s['id'] ? 'selected' : '' ?>><?= e($s['label']) ?> (<?= e($s['from_email']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">Sending account used when you reply to a message from the inbox.</div></div>
                </div>
                <div class="alert alert-info small mt-3 mb-0">
                    Only IMAP can be synced. POP3 is accepted for storage but cannot be tested yet.
                </div>
            </div>
            <div class="card-footer d-flex justify-content-between">
                <a class="btn btn-outline-secondary" href="<?= e(url('settings/mailboxes')) ?>">Cancel</a>
                <button class="btn btn-primary" type="submit">Save</button>
            </div>
        </form>
    </div>
</div>
