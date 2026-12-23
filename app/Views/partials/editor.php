<?php
/**
 * Shared email body editor: HTML box + merge-tag buttons + live preview (sandboxed iframe) + optional plain-text box.
 * @var string $htmlValue (already escaped)  @var string $textValue (already escaped)
 * Field names are always html_body and text_body.
 */
$sample = \App\Services\MergeTags::SAMPLE;
$tagButtons = \App\Services\MergeTags::BUILT_IN;
?>
<div data-editor data-sample="<?= e(json_encode($sample)) ?>">
    <div class="d-flex flex-wrap align-items-center gap-1 mb-2">
        <span class="small text-body-secondary me-1"><?= e(t('Insert:')) ?></span>
        <?php foreach ($tagButtons as $tag => $label): ?>
            <button type="button" class="btn btn-sm btn-outline-secondary py-0" data-insert="{{<?= e($tag) ?>}}"><?= e($label) ?></button>
        <?php endforeach; ?>
        <button type="button" class="btn btn-sm btn-outline-secondary py-0" data-insert="{{first_name|there}}" title="<?= e(t('Shows "there" when the first name is empty')) ?>"><?= e(t('With fallback')) ?></button>
    </div>
    <div class="row g-3">
        <div class="col-lg-6">
            <label class="form-label" for="html_body"><?= e(t('Email body (HTML)')) ?></label>
            <textarea class="form-control font-monospace" id="html_body" name="html_body" rows="22" data-editor-html spellcheck="false" required><?= $htmlValue ?></textarea>
            <div class="form-text"><?= th('Tip: use inline styles. A working unsubscribe link is added automatically if you do not include :tag.', ['tag' => '<code>{{unsubscribe_url}}</code>']) ?></div>
        </div>
        <div class="col-lg-6">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="form-label mb-0"><?= e(t('Preview')) ?> <span class="text-body-secondary small">(<?= e(t('sample data')) ?>)</span></span>
                <div class="btn-group btn-group-sm" role="group" aria-label="<?= e(t('Preview width')) ?>">
                    <button type="button" class="btn btn-outline-secondary active" data-preview-width="100%"><i class="bi bi-display"></i></button>
                    <button type="button" class="btn btn-outline-secondary" data-preview-width="375px"><i class="bi bi-phone"></i></button>
                </div>
            </div>
            <div class="preview-shell"><iframe sandbox title="<?= e(t('Email preview')) ?>" data-editor-preview class="preview-frame"></iframe></div>
        </div>
    </div>
    <details class="mt-3">
        <summary class="small"><?= e(t('Plain-text version (optional)')) ?></summary>
        <textarea class="form-control font-monospace mt-2" name="text_body" rows="6" spellcheck="false" placeholder="<?= e(t('Leave empty to generate it automatically from the HTML.')) ?>"><?= $textValue ?></textarea>
    </details>
</div>
