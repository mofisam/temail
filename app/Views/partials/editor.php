<?php
/**
 * Shared email body editor: HTML box + merge-tag buttons + live preview (sandboxed iframe) + optional plain-text box.
 * @var string $htmlValue (already escaped)  @var string $textValue (already escaped)
 * Field names are always html_body and text_body.
 */
$sample = \App\Services\MergeTags::SAMPLE;
$tagButtons = \App\Services\MergeTags::BUILT_IN;
?>
<?php $builderText = [
    "html" => t('HTML'),
    "visual" => t('Visual builder'),
    "add" => t('Add block'),
    "heading" => t('Heading'),
    "text" => t('Text'),
    "image" => t('Image'),
    "button" => t('Button'),
    "divider" => t('Divider'),
    "spacer" => t('Spacer'),
    "footer" => t('Footer'),
    "up" => t('Move up'),
    "down" => t('Move down'),
    "remove" => t('Remove'),
    "align" => t('Alignment'),
    "left" => t('Left'),
    "center" => t('Center'),
    "right" => t('Right'),
    "src" => t('Image address (https://…)'),
    "alt" => t('Image description'),
    "link" => t('Link (optional)'),
    "label" => t('Button text'),
    "url" => t('Link'),
    "color" => t('Colour'),
    "height" => t('Height (px)'),
    "note" => t('Note above the link'),
    "unsub" => t('Unsubscribe link text'),
    "accent" => t('Main colour'),
    "background" => t('Page background'),
    "replace" => t('Replace the HTML with a new design made from blocks? Your current HTML will be lost.'),
    "discard" => t('You changed the HTML by hand. Going back to blocks will discard those changes. Continue?'),
    "unsubscribe" => t('Unsubscribe'),
]; ?>

<div data-editor data-builder-text="<?= e(json_encode($builderText, JSON_UNESCAPED_UNICODE)) ?>" data-builder-url="<?= e(url('builder')) ?>" data-sample="<?= e(json_encode($sample)) ?>">
    <div class="d-flex flex-wrap align-items-center gap-1 mb-2">
        <span class="small text-body-secondary me-1"><?= e(t('Insert:')) ?></span>
        <?php foreach ($tagButtons as $tag => $label): ?>
            <button type="button" class="btn btn-sm btn-outline-secondary py-0" data-insert="{{<?= e($tag) ?>}}"><?= e($label) ?></button>
        <?php endforeach; ?>
        <button type="button" class="btn btn-sm btn-outline-secondary py-0" data-insert="{{first_name|there}}" title="<?= e(t('Shows "there" when the first name is empty')) ?>"><?= e(t('With fallback')) ?></button>
    </div>
    <div class="btn-group btn-group-sm mb-2" role="group" aria-label="<?= e(t('Visual builder')) ?>">
        <button type="button" class="btn btn-outline-secondary active" data-mode="html"><i class="bi bi-code-slash"></i> <?= e(t('HTML')) ?></button>
        <button type="button" class="btn btn-outline-secondary" data-mode="builder"><i class="bi bi-layout-text-window-reverse"></i> <?= e(t('Visual builder')) ?></button>
    </div>
    <div class="row g-3">
        <div class="col-lg-6">
            <div data-builder hidden>
                <div class="row g-2 mb-2">
                    <div class="col-6"><label class="form-label small mb-0" for="bld-accent"><?= e(t('Main colour')) ?></label><input type="color" class="form-control form-control-color w-100" id="bld-accent" data-theme="accent" value="#2f5bea"></div>
                    <div class="col-6"><label class="form-label small mb-0" for="bld-bg"><?= e(t('Page background')) ?></label><input type="color" class="form-control form-control-color w-100" id="bld-bg" data-theme="background" value="#f3f4f6"></div>
                </div>
                <div data-builder-list class="d-grid gap-2 mb-2"></div>
                <div class="d-flex flex-wrap gap-1 align-items-center">
                    <span class="small text-body-secondary me-1"><?= e(t('Add block')) ?>:</span>
                    <?php foreach (['heading' => 'Heading', 'text' => 'Text', 'image' => 'Image', 'button' => 'Button', 'divider' => 'Divider', 'spacer' => 'Spacer', 'footer' => 'Footer'] as $type => $lbl): ?>
                        <button type="button" class="btn btn-sm btn-outline-primary" data-add="<?= e($type) ?>"><?= e(t($lbl)) ?></button>
                    <?php endforeach; ?>
                </div>
                <div class="small text-danger mt-2" data-builder-error aria-live="polite"></div>
            </div>
        <div data-html-pane>
            <label class="form-label" for="html_body"><?= e(t('Email body (HTML)')) ?></label>
            <textarea class="form-control font-monospace" id="html_body" name="html_body" rows="22" data-editor-html spellcheck="false" required><?= $htmlValue ?></textarea>
            </div>
            <div class="form-text" data-html-tip><?= th('Tip: use inline styles. A working unsubscribe link is added automatically if you do not include :tag.', ['tag' => '<code>{{unsubscribe_url}}</code>']) ?></div>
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
    <div class="mt-3" data-check-box data-check-url="<?= e(url('content-check')) ?>">
        <button type="button" class="btn btn-sm btn-outline-primary" data-check-run><i class="bi bi-shield-check"></i> <?= e(t('Check before sending')) ?></button>
        <div class="mt-2" data-check-result aria-live="polite"></div>
        <div class="form-text"><?= e(t('Simple rules of thumb about wording, links and images. Gmail and Outlook use far more signals, so a good score is not a promise.')) ?></div>
    </div>
    <details class="mt-3">
        <summary class="small"><?= e(t('Plain-text version (optional)')) ?></summary>
        <textarea class="form-control font-monospace mt-2" name="text_body" rows="6" spellcheck="false" placeholder="<?= e(t('Leave empty to generate it automatically from the HTML.')) ?>"><?= $textValue ?></textarea>
    </details>
</div>
