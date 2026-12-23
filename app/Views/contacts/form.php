<?php /** @var ?array $c @var array $groups @var int[] $selected */
$editing = $c !== null;
$v = fn(string $k) => old($k, (string) ($c[$k] ?? ''));
$status = old('status', (string) ($c['status'] ?? 'subscribed'));
$locked = $editing && in_array($c['status'], ['bounced', 'complained'], true);
$customText = html_entity_decode(old('custom_fields', $editing ? \App\Models\Contact::customFieldsText($c['custom_fields'] ?? null) : ''), ENT_QUOTES);
$cfRows = \App\Models\Contact::rowsFromText($customText);
while (count($cfRows) < 2) { $cfRows[] = ['', '']; }
?>
<div class="row justify-content-center">
    <div class="col-xl-8">
        <h1 class="h4 mb-3"><?= e($editing ? t('Edit contact') : t('Add contact')) ?></h1>
        <form class="card" method="post" autocomplete="off" action="<?= e(url($editing ? 'contacts/' . (int) $c['id'] : 'contacts')) ?>">
            <?= csrf_field() ?>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-12"><label class="form-label" for="email"><?= e(t('Email')) ?></label>
                        <input class="form-control" id="email" type="email" name="email" value="<?= $v('email') ?>" required maxlength="190"></div>
                    <div class="col-md-6"><label class="form-label" for="first_name"><?= e(t('First name')) ?></label>
                        <input class="form-control" id="first_name" name="first_name" value="<?= $v('first_name') ?>" maxlength="100"></div>
                    <div class="col-md-6"><label class="form-label" for="last_name"><?= e(t('Last name')) ?></label>
                        <input class="form-control" id="last_name" name="last_name" value="<?= $v('last_name') ?>" maxlength="100"></div>
                    <div class="col-md-6"><label class="form-label" for="phone"><?= e(t('Phone')) ?></label>
                        <input class="form-control" id="phone" name="phone" value="<?= $v('phone') ?>" maxlength="40"></div>
                    <div class="col-md-6"><label class="form-label" for="company"><?= e(t('Company')) ?></label>
                        <input class="form-control" id="company" name="company" value="<?= $v('company') ?>" maxlength="150"></div>

                    <div class="col-md-6"><label class="form-label" for="status"><?= e(t('Status')) ?></label>
                        <?php if ($locked): ?>
                            <input class="form-control" value="<?= e(t(ucfirst($c['status']))) ?>" disabled>
                            <div class="form-text"><?= e(t('Bounced and complained addresses cannot be changed. This protects your sender reputation.')) ?></div>
                        <?php else: ?>
                            <select class="form-select" id="status" name="status">
                                <?php if ($editing && $c['status'] === 'pending'): ?><option value="pending" selected><?= e(t('Waiting for email confirmation')) ?></option><?php endif; ?>
                                <option value="subscribed" <?= $status === 'subscribed' ? 'selected' : '' ?>><?= e(t('Subscribed')) ?><?= $editing && $c['status'] === 'pending' ? ' ' . e(t('(confirm on their behalf)')) : '' ?></option>
                                <option value="unsubscribed" <?= $status === 'unsubscribed' ? 'selected' : '' ?>><?= e(t('Unsubscribed')) ?></option>
                                <option value="blocked" <?= $status === 'blocked' ? 'selected' : '' ?>><?= e(t('Blocked (never email)')) ?></option>
                            </select>
                        <?php endif; ?>
                    </div>

                    <div class="col-12">
                        <label class="form-label"><?= e(t('Groups')) ?></label>
                        <?php if (!$groups): ?>
                            <div class="form-text mt-0"><?= e(t('No groups yet.')) ?> <a href="<?= e(url('groups')) ?>"><?= e(t('Create one')) ?></a>.</div>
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
                        <div id="cf" data-repeat data-max="20" data-next="<?= count($cfRows) ?>">
                        <div class="form-label mb-1"><?= e(t('Custom fields')) ?></div>
                        <div data-repeat-rows>
                            <?php foreach ($cfRows as $i => [$ck, $cv]): ?>
                                <div class="row g-2 mb-1" data-repeat-row>
                                    <div class="col-5"><input class="form-control form-control-sm font-monospace" name="cf_key[]" value="<?= e($ck) ?>" maxlength="40" placeholder="<?= e(t('Name, e.g. city')) ?>" aria-label="<?= e(t('Field name')) ?>"></div>
                                    <div class="col-5"><input class="form-control form-control-sm" name="cf_value[]" value="<?= e($cv) ?>" maxlength="255" placeholder="<?= e(t('Value, e.g. Lagos')) ?>" aria-label="<?= e(t('Field value')) ?>"></div>
                                    <div class="col-2"><button class="btn btn-sm btn-outline-secondary" type="button" data-repeat-remove aria-label="<?= e(t('Remove this field')) ?>"><i class="bi bi-x-lg"></i></button></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <template>
                            <div class="row g-2 mb-1" data-repeat-row>
                                <div class="col-5"><input class="form-control form-control-sm font-monospace" name="cf_key[]" maxlength="40" placeholder="<?= e(t('Name, e.g. city')) ?>" aria-label="<?= e(t('Field name')) ?>"></div>
                                <div class="col-5"><input class="form-control form-control-sm" name="cf_value[]" maxlength="255" placeholder="<?= e(t('Value, e.g. Lagos')) ?>" aria-label="<?= e(t('Field value')) ?>"></div>
                                <div class="col-2"><button class="btn btn-sm btn-outline-secondary" type="button" data-repeat-remove aria-label="<?= e(t('Remove this field')) ?>"><i class="bi bi-x-lg"></i></button></div>
                            </div>
                        </template>
                        <button class="btn btn-sm btn-outline-primary mt-1" type="button" data-repeat-add="#cf"><i class="bi bi-plus-lg"></i> <?= e(t('Add another field')) ?></button>
                        <div class="form-text"><?= th('Names use letters, numbers and underscores. Use them in templates as :tag.', ['tag' => '<code>{{city}}</code>']) ?></div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="card-footer d-flex justify-content-between">
                <a class="btn btn-outline-secondary" href="<?= e(url('contacts')) ?>"><?= e(t('Cancel')) ?></a>
                <?php if ($editing): ?>
                    <button class="btn btn-outline-danger ms-auto me-2" type="submit" formaction="<?= e(url('contacts/' . (int) $c['id'] . '/delete')) ?>" formnovalidate
                            data-confirm-click="<?= e(t('Delete this contact?')) ?>"><?= e(t('Delete')) ?></button>
                <?php endif; ?>
                <button class="btn btn-primary" type="submit"><?= e(t('Save')) ?></button>
            </div>
        </form>
    </div>
</div>
