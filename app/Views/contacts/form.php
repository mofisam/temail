<?php /** @var ?array $c @var array $groups @var int[] $selected */
$editing = $c !== null;
$v = fn(string $k) => old($k, (string) ($c[$k] ?? ''));
$status = old('status', (string) ($c['status'] ?? 'subscribed'));
$locked = $editing && in_array($c['status'], ['bounced', 'complained'], true);
$custom = old('custom_fields', $editing ? \App\Models\Contact::customFieldsText($c['custom_fields'] ?? null) : '');
?>
<div class="row justify-content-center">
    <div class="col-xl-8">
        <h1 class="h4 mb-3"><?= $editing ? 'Edit contact' : 'Add contact' ?></h1>
        <form class="card" method="post" autocomplete="off" action="<?= e(url($editing ? 'contacts/' . (int) $c['id'] : 'contacts')) ?>">
            <?= csrf_field() ?>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-12"><label class="form-label" for="email">Email</label>
                        <input class="form-control" id="email" type="email" name="email" value="<?= $v('email') ?>" required maxlength="190"></div>
                    <div class="col-md-6"><label class="form-label" for="first_name">First name</label>
                        <input class="form-control" id="first_name" name="first_name" value="<?= $v('first_name') ?>" maxlength="100"></div>
                    <div class="col-md-6"><label class="form-label" for="last_name">Last name</label>
                        <input class="form-control" id="last_name" name="last_name" value="<?= $v('last_name') ?>" maxlength="100"></div>
                    <div class="col-md-6"><label class="form-label" for="phone">Phone</label>
                        <input class="form-control" id="phone" name="phone" value="<?= $v('phone') ?>" maxlength="40"></div>
                    <div class="col-md-6"><label class="form-label" for="company">Company</label>
                        <input class="form-control" id="company" name="company" value="<?= $v('company') ?>" maxlength="150"></div>

                    <div class="col-md-6"><label class="form-label" for="status">Status</label>
                        <?php if ($locked): ?>
                            <input class="form-control" value="<?= e(ucfirst($c['status'])) ?>" disabled>
                            <div class="form-text">Bounced and complained addresses cannot be changed. This protects your sender reputation.</div>
                        <?php else: ?>
                            <select class="form-select" id="status" name="status">
                                <?php if ($editing && $c['status'] === 'pending'): ?><option value="pending" selected>Waiting for email confirmation</option><?php endif; ?>
                                <option value="subscribed" <?= $status === 'subscribed' ? 'selected' : '' ?>>Subscribed<?= $editing && $c['status'] === 'pending' ? ' (confirm on their behalf)' : '' ?></option>
                                <option value="unsubscribed" <?= $status === 'unsubscribed' ? 'selected' : '' ?>>Unsubscribed</option>
                                <option value="blocked" <?= $status === 'blocked' ? 'selected' : '' ?>>Blocked (never email)</option>
                            </select>
                        <?php endif; ?>
                    </div>

                    <div class="col-12">
                        <label class="form-label">Groups</label>
                        <?php if (!$groups): ?>
                            <div class="form-text mt-0">No groups yet. <a href="<?= e(url('groups')) ?>">Create one</a>.</div>
                        <?php endif; ?>
                        <div class="d-flex flex-wrap gap-3">
                            <?php foreach ($groups as $g): ?>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="groups[]" id="g<?= (int) $g['id'] ?>" value="<?= (int) $g['id'] ?>"
                                           <?= in_array((int) $g['id'], $selected, true) ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="g<?= (int) $g['id'] ?>"><?= e($g['name']) ?></label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="col-12">
                        <label class="form-label" for="custom_fields">Custom fields</label>
                        <textarea class="form-control font-monospace" id="custom_fields" name="custom_fields" rows="3" placeholder="city=Lagos&#10;plan=Gold"><?= $custom ?></textarea>
                        <div class="form-text">One per line as key=value. Use them in templates as <code>{{city}}</code>.</div>
                    </div>
                </div>
            </div>
            <div class="card-footer d-flex justify-content-between">
                <a class="btn btn-outline-secondary" href="<?= e(url('contacts')) ?>">Cancel</a>
                <?php if ($editing): ?>
                    <button class="btn btn-outline-danger ms-auto me-2" type="submit" formaction="<?= e(url('contacts/' . (int) $c['id'] . '/delete')) ?>" formnovalidate
                            data-confirm-click="Delete this contact?">Delete</button>
                <?php endif; ?>
                <button class="btn btn-primary" type="submit">Save</button>
            </div>
        </form>
    </div>
</div>
