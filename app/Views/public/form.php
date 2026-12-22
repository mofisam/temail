<?php /** @var array $f @var ?string $error @var array $old @var array $defs */ ?>
<div class="card shadow-sm"><div class="card-body p-4">
    <h2 class="h5 mb-3"><?= e(t('Subscribe')) ?></h2>
    <?php if ($error): ?><div class="alert alert-danger py-2"><?= e($error) ?></div><?php endif; ?>
    <form method="post" action="<?= e(url('f/' . $f['public_key'])) ?>">
        <div class="mb-3"><label class="form-label" for="email"><?= e(t('Email address')) ?></label>
            <input class="form-control" type="email" id="email" name="email" value="<?= e($old['email'] ?? '') ?>" required maxlength="190" autocomplete="email"></div>
        <div class="row g-2 mb-3">
            <div class="col"><label class="form-label" for="first_name"><?= e(t('First name')) ?> <span class="text-body-secondary small"><?= e(t('(optional)')) ?></span></label>
                <input class="form-control" id="first_name" name="first_name" value="<?= e($old['first_name'] ?? '') ?>" maxlength="100" autocomplete="given-name"></div>
            <div class="col"><label class="form-label" for="last_name"><?= e(t('Last name')) ?> <span class="text-body-secondary small"><?= e(t('(optional)')) ?></span></label>
                <input class="form-control" id="last_name" name="last_name" value="<?= e($old['last_name'] ?? '') ?>" maxlength="100" autocomplete="family-name"></div>
        </div>
        <?php foreach ($defs ?? [] as $d): $n = 'x_' . $d['key']; $val = (string) ($old[$n] ?? ''); ?>
            <div class="mb-3"><label class="form-label" for="<?= e($n) ?>"><?= e($d['label']) ?><?= $d['required'] ? '' : ' <span class="text-body-secondary small">' . e(t('(optional)')) . '</span>' ?></label>
                <?php if ($d['type'] === 'select'): ?>
                    <select class="form-select" id="<?= e($n) ?>" name="<?= e($n) ?>" <?= $d['required'] ? 'required' : '' ?>>
                        <option value=""><?= e(t('Choose…')) ?></option>
                        <?php foreach ($d['options'] as $o): ?><option <?= $val === $o ? 'selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?>
                    </select>
                <?php else: ?>
                    <input class="form-control" id="<?= e($n) ?>" name="<?= e($n) ?>" value="<?= e($val) ?>" maxlength="255" <?= $d['required'] ? 'required' : '' ?>>
                <?php endif; ?></div>
        <?php endforeach; ?>
        <div style="position:absolute;left:-5000px" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
        <button class="btn btn-primary w-100"><?= e(t('Subscribe')) ?></button>
        <p class="small text-body-secondary mt-3 mb-0"><?= e(t('You can unsubscribe at any time with the link in every email.')) ?></p>
    </form>
</div></div>
