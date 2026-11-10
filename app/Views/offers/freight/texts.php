<?php
declare(strict_types=1);
if (!is_array($freightTexts ?? null)) return;
$textValues = $freightTexts['values'];
$textField = $freightTextPart === 'intro' ? 'content' : 'post_content';
$textId = $freightTextPart === 'intro' ? 'blockContent' : 'blockPostContent';
$textLabel = $freightTextPart === 'intro' ? 'Einleittext' : 'Ausleittext';
?>
<?php if ($freightTextPart === 'intro'): ?>
<input type="hidden" form="customerMatrixForm" name="freight_text_present" value="1">
<input type="hidden" form="customerMatrixForm" name="freight_text_revision" value="<?= e($freightTexts['revision']) ?>">
<?php if ($freightTexts['error'] !== ''): ?>
<div class="uk-alert-danger" role="alert" id="freight-text-error"><?= e($freightTexts['error']) ?></div>
<details class="wc-accordion uk-margin-bottom">
    <summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="info" aria-hidden="true"></span><span class="wc-accordion__title">Aktuell gespeicherter Stand</span><span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span></summary>
    <div class="wc-accordion__body">
    <?php foreach (['content'=>'Einleittext','post_content'=>'Ausleittext','title'=>'Bausteintitel','text_align'=>'PDF-Textausrichtung','page_break_mode'=>'Seitenumbruch im PDF'] as $key=>$label): ?>
        <p><strong><?= e($label) ?>:</strong> <?= e(($key === 'text_align' ? \App\Services\OfferTextAlignmentService::options()[$freightTexts['saved'][$key]] : ($key === 'page_break_mode' ? \App\Services\OfferBlockPageFlowService::options()[$freightTexts['saved'][$key]] : editorjs_plain_text($freightTexts['saved'][$key]))) ?: 'Leer') ?></p>
    <?php endforeach; ?>
    </div>
</details>
<?php endif; ?>
<?php endif; ?>
<section class="wc-section uk-margin-bottom">
    <header class="wc-section__header"><div class="wc-section__heading"><h3 class="wc-section__title"><label for="<?= $textId ?>"><?= $textLabel ?></label></h3></div></header>
    <div class="wc-section__body"><textarea form="customerMatrixForm" class="uk-textarea" id="<?= $textId ?>" name="<?= $textField ?>" rows="5"<?= \App\Services\EditorVariableCatalogService::attributes('offer-text') ?>><?= e($textValues[$textField]) ?></textarea></div>
</section>
<?php if ($freightTextPart === 'outro'): ?>
<details class="wc-accordion uk-margin-bottom" id="freight-text-settings">
    <summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="settings" aria-hidden="true"></span><span class="wc-accordion__title">Weitere Einstellungen</span><span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span></summary>
    <div class="wc-accordion__body">
        <div class="wc-form-grid">
            <div class="wc-field"><label for="blockTitle">Bausteintitel</label><input form="customerMatrixForm" class="uk-input" id="blockTitle" name="title" value="<?= e($textValues['title']) ?>"><div class="w-small w-muted">Erscheint unter der Bausteinbezeichnung in der Angebotsübersicht und wird für PDF/Inhaltsverzeichnis vorbereitet.</div></div>
            <div class="wc-field"><label for="blockTextAlign">PDF-Textausrichtung</label><select form="customerMatrixForm" class="uk-select" id="blockTextAlign" name="text_align"><?php foreach (\App\Services\OfferTextAlignmentService::options() as $key=>$label): ?><option value="<?= e($key) ?>"<?= selected($textValues['text_align'], $key) ?>><?= e($label) ?></option><?php endforeach; ?></select><div class="w-small w-muted">Gilt für den gesamten freien Text dieses Bausteins.</div></div>
            <div class="wc-field"><label for="blockPageBreak">Seitenumbruch im PDF</label><select form="customerMatrixForm" class="uk-select" id="blockPageBreak" name="page_break_mode"><?php foreach (\App\Services\OfferBlockPageFlowService::options() as $key=>$label): ?><option value="<?= e($key) ?>"<?= selected($textValues['page_break_mode'], $key) ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
        </div>
        <div class="w-actions uk-margin-top"><a class="uk-button uk-button-default" href="/system/offers/pdf?id=<?= (int)$offerId ?>" target="wc-offer-pdf-<?= (int)$offerId ?>" title="Angebots-PDF öffnen"><span uk-icon="file-pdf" aria-hidden="true"></span><span class="uk-hidden-visually">Angebots-PDF öffnen</span></a><button class="uk-button uk-button-default" type="submit" form="freightBlockDefaultsForm" name="load_current_block_template" value="1"><span uk-icon="refresh" aria-hidden="true"></span> Bausteinstandard laden</button></div>
        <?php require __DIR__.'/zone-model.php'; ?>
    </div>
</details>
<script type="application/json" data-freight-text-draft><?= json_encode($freightTexts['draft'], JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR) ?></script>
<?php endif; ?>
