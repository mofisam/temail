<?php /** @var array $groups @var ?int $room @var array $recent */ ?>
<div class="row justify-content-center">
    <div class="col-xl-8">
        <h1 class="h4 mb-3">Import contacts</h1>

        <form class="card mb-4" method="post" enctype="multipart/form-data" action="<?= e(url('contacts/import')) ?>">
            <?= csrf_field() ?>
            <div class="card-body">
                <?php if ($room !== null): ?>
                    <div class="alert alert-info py-2 small">Your plan has room for <strong><?= number_format($room) ?></strong> more contact(s). Rows beyond that are skipped.</div>
                <?php endif; ?>

                <div class="mb-3">
                    <label class="form-label" for="file">CSV file (max 5 MB)</label>
                    <input class="form-control" type="file" id="file" name="file" accept=".csv,.txt,text/csv" required>
                    <div class="form-text">
                        The first row must be headers. Needed: <code>email</code>. Optional: <code>first_name</code>, <code>last_name</code>, <code>phone</code>, <code>company</code>.
                        Any other column (for example <code>city</code>) becomes a custom field you can use in templates as <code>{{city}}</code>.
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label">Add them to group(s)</label>
                    <?php if ($groups): ?>
                        <div class="d-flex flex-wrap gap-3 mb-2">
                            <?php foreach ($groups as $g): ?>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="groups[]" id="g<?= (int) $g['id'] ?>" value="<?= (int) $g['id'] ?>">
                                    <label class="form-check-label" for="g<?= (int) $g['id'] ?>"><?= e($g['name']) ?></label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <input class="form-control" name="new_group" maxlength="120" placeholder="…or type a new group name to create">
                </div>

                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="update_existing" name="update_existing" value="1">
                    <label class="form-check-label" for="update_existing">Fill in blank name/phone/company on contacts that already exist</label>
                </div>
                <p class="small text-body-secondary mt-3 mb-0">
                    People who previously unsubscribed or bounced are imported as not-emailable. Importing never re-subscribes anyone.
                </p>
            </div>
            <div class="card-footer d-flex justify-content-between">
                <a class="btn btn-outline-secondary" href="<?= e(url('contacts')) ?>">Cancel</a>
                <button class="btn btn-primary" type="submit"><i class="bi bi-upload"></i> Import</button>
            </div>
        </form>

        <?php if ($recent): ?>
            <h2 class="h6">Recent imports</h2>
            <div class="card"><div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light"><tr><th>File</th><th>When</th><th class="text-end">Rows</th><th class="text-end">New</th><th class="text-end">Duplicates</th><th class="text-end">Invalid</th></tr></thead>
                    <tbody>
                    <?php foreach ($recent as $r): ?>
                        <tr>
                            <td><?= e($r['filename']) ?></td>
                            <td class="small"><?= e(human_date($r['created_at'], user_tz())) ?></td>
                            <td class="text-end"><?= (int) $r['total_rows'] ?></td>
                            <td class="text-end"><?= (int) $r['imported'] ?></td>
                            <td class="text-end"><?= (int) $r['duplicates'] ?></td>
                            <td class="text-end"><?= (int) $r['invalid'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div></div>
        <?php endif; ?>
    </div>
</div>
