<?php /** @var array $domains @var ?array $result */
require __DIR__ . '/_tabs.php';
$badge = ['ok' => ['success', t('Pass')], 'warn' => ['warning', t('Improve')], 'fail' => ['danger', t('Fix')]];
?>
<p class="text-body-secondary"><?= e(t('Mail providers decide whether to trust your emails by checking three DNS records on your sending domain. Without them, even good emails often land in spam.')) ?></p>

<?php if (!$domains): ?>
    <div class="alert alert-warning"><?= e(t('Add a sending account first (Settings → Sending). Its "from" address tells us which domain to check.')) ?></div>
<?php else: ?>
<div class="card mb-3"><div class="card-body">
    <form method="post" action="<?= e(url('settings/deliverability')) ?>" class="row g-2 align-items-end"><?= csrf_field() ?>
        <div class="col-md-4"><label class="form-label" for="domain"><?= e(t('Sending domain')) ?></label>
            <select class="form-select" id="domain" name="domain">
                <?php foreach ($domains as $d => $emails): ?><option value="<?= e($d) ?>" <?= $result && $result['domain'] === $d ? 'selected' : '' ?>><?= e($d) ?></option><?php endforeach; ?>
            </select></div>
        <div class="col-md-5"><label class="form-label" for="selector"><?= e(t('DKIM selector')) ?> <span class="text-body-secondary small">(<?= e(t('optional')) ?>)</span></label>
            <input class="form-control" id="selector" name="selector" maxlength="63" placeholder="<?= e(t('e.g. google, selector1, default')) ?>" value="<?= e($result['selector'] ?? '') ?>">
            <div class="form-text"><?= e(t('Your mail provider shows it next to the DKIM record.')) ?></div></div>
        <div class="col-md-3 d-grid"><button class="btn btn-primary"><i class="bi bi-search"></i> <?= e(t('Check now')) ?></button></div>
    </form>
</div></div>
<?php endif; ?>

<?php if ($result): ?>
    <?php if ($result['lookupFailed']): ?><div class="alert alert-warning"><?= e(t('The DNS lookup did not work from this server, so the results below may be wrong. Try again in a minute.')) ?></div><?php endif; ?>
    <?php foreach ([['SPF', t('Which servers may send for your domain.'), $result['spf']], ['DKIM', t('A signature proving the email was not altered.'), $result['dkim']], ['DMARC', t('What receivers should do when SPF and DKIM fail.'), $result['dmarc']]] as [$name, $what, $r]): ?>
        <div class="card mb-2"><div class="card-body">
            <?php if ($r === null): ?>
                <div class="d-flex gap-2 align-items-center"><span class="badge text-bg-secondary"><?= e(t('Not checked')) ?></span><strong><?= e($name) ?></strong><span class="small text-body-secondary"><?= e(t('Enter your DKIM selector above to check it.')) ?></span></div>
            <?php else: [$cls, $txt] = $badge[$r['status']]; ?>
                <div class="d-flex gap-2 align-items-center mb-1"><span class="badge text-bg-<?= $cls ?>"><?= $txt ?></span><strong><?= e($name) ?></strong><span class="small text-body-secondary"><?= e($what) ?></span></div>
                <?php foreach ($r['notes'] as $n): ?><div class="small"><?= e($n) ?></div><?php endforeach; ?>
                <?php if ($r['record']): ?><div class="small mt-1"><code class="user-select-all text-break"><?= e($r['record']) ?></code></div><?php endif; ?>
            <?php endif; ?>
        </div></div>
    <?php endforeach; ?>
<?php endif; ?>

<div class="card mt-3"><div class="card-body small">
    <h2 class="h6"><?= e(t('How to set it up')) ?></h2>
    <ol class="mb-2">
        <li><?= th('TEmailBox sends through the SMTP service you configured (your host, Gmail/Workspace, Zoho, Brevo, SES …). :bold, so get the SPF and DKIM records from its dashboard (search its help for "authenticate domain" or "DKIM").', ['bold' => '<strong>' . e(t('That service signs and authenticates the mail')) . '</strong>']) ?></li>
        <li><?= th('Add them as :bold where your domain\'s DNS is managed (registrar or Cloudflare). DNS changes can take from minutes to a few hours.', ['bold' => '<strong>' . e(t('TXT records')) . '</strong>']) ?></li>
        <li><?= e(t('Send from an address on the domain you authenticated. A free address (gmail.com, yahoo.com) cannot be authenticated by you; use your own domain for bulk mail.')) ?></li>
        <li><?= th('Add a DMARC record, starting gentle: :rec', ['rec' => '<code>_dmarc</code> TXT = <code>v=DMARC1; p=none; rua=mailto:you@yourdomain.com</code>']) ?></li>
    </ol>
    <h2 class="h6"><?= e(t('Habits that keep you out of spam')) ?></h2>
    <ul class="mb-0">
        <li><?= e(t('Only email people who agreed to hear from you; use the sign-up forms with confirmation.')) ?></li>
        <li><?= e(t('Start small and grow: a new sending account should begin with a few hundred emails a day, then double over a couple of weeks (set the hourly and daily limits on the SMTP account).')) ?></li>
        <li><?= e(t('Keep complaints under 0.1%. TEmailBox already adds one-click unsubscribe and removes bounces and unsubscribes automatically; do not re-import people who left.')) ?></li>
        <li><?= e(t('Avoid all-image emails, URL shorteners and shouting subject lines. Send a test to your own Gmail and Outlook before big sends.')) ?></li>
    </ul>
</div></div>
