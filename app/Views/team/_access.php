<?php /** @var array $smtp @var array $boxes @var array{smtp:int[],mailbox:int[]} $picked */ ?>
<fieldset>
    <legend class="form-label">Sending accounts they may use</legend>
    <?php if (!$smtp): ?><p class="small text-body-secondary mb-2">You have no sending accounts yet. Add one under <a href="<?= e(url('settings/smtp')) ?>">Sending (SMTP)</a>, then come back to give access.</p><?php endif; ?>
    <?php foreach ($smtp as $a): ?>
        <div class="form-check">
            <input class="form-check-input" type="checkbox" name="smtp[]" value="<?= (int) $a['id'] ?>" id="s<?= (int) $a['id'] ?>" <?= in_array((int) $a['id'], $picked['smtp'], true) ? 'checked' : '' ?>>
            <label class="form-check-label" for="s<?= (int) $a['id'] ?>"><?= e($a['label']) ?> <span class="text-body-secondary small"><?= e($a['from_email']) ?></span></label>
        </div>
    <?php endforeach; ?>
</fieldset>
<fieldset>
    <legend class="form-label">Mailboxes (inbox) they may read</legend>
    <?php if (!$boxes): ?><p class="small text-body-secondary mb-2">No mailbox is connected yet. Under <a href="<?= e(url('settings/mailboxes')) ?>">Receiving (mailboxes)</a> you can add one.</p><?php endif; ?>
    <?php foreach ($boxes as $b): ?>
        <div class="form-check">
            <input class="form-check-input" type="checkbox" name="mailbox[]" value="<?= (int) $b['id'] ?>" id="m<?= (int) $b['id'] ?>" <?= in_array((int) $b['id'], $picked['mailbox'], true) ? 'checked' : '' ?>>
            <label class="form-check-label" for="m<?= (int) $b['id'] ?>"><?= e($b['label']) ?> <span class="text-body-secondary small"><?= e($b['email']) ?></span></label>
        </div>
    <?php endforeach; ?>
</fieldset>
<p class="small text-body-secondary mb-0">Nothing is shared by default. A sending account or mailbox you add later stays private until you tick it here.</p>
