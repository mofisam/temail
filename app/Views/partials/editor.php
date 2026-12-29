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
    "title" => t('Visual builder'),
    "blocks" => t('Blocks'), "design" => t('Design'), "settings" => t('Settings'),
    "done" => t('Done'), "undo" => t('Undo'), "redo" => t('Redo'), "desktop" => t('Desktop'), "mobile" => t('Mobile'),
    "content" => t('Content'), "style" => t('Style'), "spacing" => t('Spacing'),
    "heading" => t('Heading'), "text" => t('Text'), "image" => t('Image'), "button" => t('Button'),
    "divider" => t('Divider'), "spacer" => t('Spacer'), "footer" => t('Footer'),
    "up" => t('Move up'), "down" => t('Move down'), "remove" => t('Remove'), "duplicate" => t('Duplicate'),
    "align" => t('Alignment'), "left" => t('Left'), "center" => t('Center'), "right" => t('Right'),
    "top_" => t('Top'), "bottom_" => t('Bottom'), "link_sides" => t('Link all sides'), "pad_hint" => t('Space around the block (px)'),
    "src" => t('Image address (https://…)'), "alt" => t('Image description'), "link" => t('Link (optional)'),
    "label" => t('Button text'), "url" => t('Link'), "color" => t('Colour'), "tcolor" => t('Text colour'),
    "height" => t('Height (px)'), "size" => t('Size'), "radius" => t('Corner radius'), "width" => t('Width (%)'), "full" => t('Full width'),
    "bg" => t('Background'), "reset" => t('Reset'),
    "note" => t('Note above the link'), "unsub" => t('Unsubscribe link text'),
    "accent" => t('Main colour'), "background" => t('Page background'),
    "pick" => t('Click a block in the email to edit it.'),
    "palette_hint" => t('Click a block to add it below the selected one, or drag it into the email.'),
    "replace" => t('Replace the HTML with a new design made from blocks? Your current HTML will be lost.'),
    "discard" => t('You changed the HTML by hand. Going back to blocks will discard those changes. Continue?'),
    "unsubscribe" => t('Unsubscribe'),
    "quote" => t('Quote'), "list" => t('List'), "columns" => t('Columns'), "social" => t('Social'), "coupon" => t('Coupon'), "video" => t('Video'), "menu" => t('Menu'),
    "layers" => t('Layers'), "author" => t('Author'), "numbered" => t('Numbered list'), "items" => t('One item per line'),
    "col1" => t('Column 1'), "col2" => t('Column 2'), "title" => t('Title'), "gap" => t('Space between columns (px)'),
    "code" => t('Coupon code'), "short_note" => t('Short note'), "video_src" => t('Video thumbnail address (https://…)'), "video_link" => t('Video link'), "caption" => t('Caption'),
    "menu_items" => t('One link per line, like: Text|https://…'), "mono" => t('Same colour for all buttons'),
    "font" => t('Font'), "email_width" => t('Email width (px)'), "content_bg" => t('Email background'),
    "divider_hint" => t('A thin line. Use Style to change its colour and Spacing to change the space around it.'),
]; ?>

<div data-editor data-builder-text="<?= e(json_encode($builderText, JSON_UNESCAPED_UNICODE)) ?>" data-builder-url="<?= e(url('builder')) ?>" data-merge-tags="<?= e(json_encode(array_map(null, array_keys($tagButtons), array_values($tagButtons)), JSON_UNESCAPED_UNICODE)) ?>" data-sample="<?= e(json_encode($sample)) ?>">
    <div class="d-flex flex-wrap align-items-center gap-1 mb-2">
        <span class="small text-body-secondary me-1"><?= e(t('Insert:')) ?></span>
        <?php foreach ($tagButtons as $tag => $label): ?>
            <button type="button" class="btn btn-sm btn-outline-secondary py-0" data-insert="{{<?= e($tag) ?>}}"><?= e($label) ?></button>
        <?php endforeach; ?>
        <button type="button" class="btn btn-sm btn-outline-secondary py-0" data-insert="{{first_name|there}}" title="<?= e(t('Shows "there" when the first name is empty')) ?>"><?= e(t('With fallback')) ?></button>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <button type="button" class="btn btn-primary btn-sm" data-builder-open><i class="bi bi-layout-text-window-reverse"></i> <?= e(t('Open visual builder')) ?></button>
        <span class="small text-body-secondary"><?= e(t('Build the email from blocks instead of writing HTML.')) ?></span>
    </div>
    <div class="row g-3">
        <div class="col-lg-6">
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
