<?php
use App\Services\EditorVariableCatalogService;
use App\Views\OfferServiceOptionsRenderer;
$transitUid = 'additional-transit-options';
$escape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<div class="uk-width-1-1">
    <h3>Weitere Laufzeiten</h3>
    <div class="wc-form-grid uk-margin-bottom">
        <div class="wc-field">
            <label for="additional-transit-page-break">Seitenumbruch vor weiteren Laufzeiten im PDF</label>
            <select id="additional-transit-page-break" class="uk-select" name="additional_transit_page_break_before">
                <option value="0"<?= empty($additionalTransitPageBreak) ? ' selected' : '' ?>>Kein zusätzlicher Seitenumbruch</option>
                <option value="1"<?= !empty($additionalTransitPageBreak) ? ' selected' : '' ?>>Neue Seite vor weiteren Laufzeiten</option>
            </select>
        </div>
    </div>
    <input type="hidden" name="additional_transit_present" value="1">
    <?php if (!$additionalTransitItems): ?>
        <div class="w-empty">Keine weiteren passenden Laufzeiten vorhanden.</div>
    <?php else: ?>
        <div id="<?= $transitUid ?>" class="wc-accordion-list" data-service-options="1" data-service-allow-empty="1" data-transit-scale-editor>
            <div class="w-empty" data-service-empty hidden>Keine weiteren passenden Laufzeiten vorhanden.</div>
            <?php $currentTexts = \App\Services\OfferServiceParameterTexts::current();
            foreach ($additionalTransitItems as $item):
                $priceTexts = \App\Services\OfferServiceParameterTexts::snapshot($item['price_texts'] ?? null) + $currentTexts;
                $id = (int)$item['source_service_id'];
                $fieldId = 'additional-transit-'.$id;
            ?>
            <details class="wc-accordion" data-service-row="1" data-service-source-id="<?= $id ?>">
                <summary class="wc-accordion__summary">
                    <span class="wc-accordion__icon" uk-icon="clock" aria-hidden="true"></span>
                    <span class="wc-accordion__heading">
                        <span class="wc-accordion__title uk-text-break" data-service-summary-title><?= $escape($item['title']) ?></span>
                        <span class="wc-accordion__subtitle uk-text-break" data-service-summary-price><?= $escape(OfferServiceOptionsRenderer::priceLabel($item)) ?></span>
                    </span>
                    <span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span>
                </summary>
                <div class="wc-accordion__body">
                    <div class="uk-flex uk-flex-right uk-margin-small-bottom"><button type="button" class="uk-button uk-button-default" data-service-remove="1"><span uk-icon="trash" aria-hidden="true"></span> Entfernen</button></div>
                    <input type="hidden" name="transit_price_texts[<?= $id ?>]" value="<?= $escape(json_encode($priceTexts, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) ?>">
                    <span data-service-number="1" hidden></span>
                    <div class="wc-form-grid">
                        <div class="wc-field"><label for="<?= $fieldId ?>-title">Titel</label><input id="<?= $fieldId ?>-title" class="uk-input" name="transit_title[<?= $id ?>]" value="<?= $escape($item['title']) ?>" required></div>
                        <div class="wc-field"><label for="<?= $fieldId ?>-runtime">Laufzeit</label><input id="<?= $fieldId ?>-runtime" class="uk-input" name="transit_transit_time[<?= $id ?>]" value="<?= $escape($item['transit_time']) ?>"></div>
                        <div class="wc-field"><label for="<?= $fieldId ?>-mode">Parameter</label><select id="<?= $fieldId ?>-mode" class="uk-select" name="transit_price_mode[<?= $id ?>]"><?= OfferServiceOptionsRenderer::priceModeOptionsHtml($item['price_mode'], $currentTexts) ?></select></div>
                        <div class="wc-field"><label for="<?= $fieldId ?>-price">Aufpreis</label><input id="<?= $fieldId ?>-price" class="uk-input" name="transit_price_value[<?= $id ?>]" value="<?= $escape($item['price_value']) ?>" inputmode="decimal"></div>
                        <div class="wc-field"><label for="<?= $fieldId ?>-minimum">Mindestwert</label><input id="<?= $fieldId ?>-minimum" class="uk-input" name="transit_minimum_value[<?= $id ?>]" value="<?= $escape($item['minimum_value']) ?>" inputmode="decimal"><div class="w-small w-muted">Nur relevant bei „% der Frachtkosten“ und „% Aufschlag auf die Frachtkosten“.</div></div>
                        <div class="wc-field"><span>Gültig für Länder</span><div class="wc-field__value"><?= $escape(OfferServiceOptionsRenderer::countriesLabel($item, $countryOptions)) ?></div></div>
                        <div class="wc-field wc-form-grid__full"><label for="<?= $fieldId ?>-description">Beschreibender Text</label><textarea id="<?= $fieldId ?>-description" class="uk-textarea" data-editorjs="on" name="transit_description[<?= $id ?>]"<?= EditorVariableCatalogService::attributes('offer-text') ?>><?= $escape($item['description']) ?></textarea></div>
                    </div>
                    <?= (new \App\Views\ViewRenderer())->render('offers/service-options/transit-scale', ['service' => array_replace($item, ['id' => $id]), 'selectedId' => 0, 'scaleAdditional' => true]) ?>
                </div>
            </details>
            <?php endforeach; ?>
        </div>
        <?php $assetVersion = substr(hash_file('sha256', dirname(__DIR__, 4).'/public/assets/admin/offer-service-options.js'), 0, 16); ?>
        <script src="/assets/admin/offer-service-options.js?v=<?= $assetVersion ?>" data-service-root="<?= $transitUid ?>"></script>
        <script src="/assets/admin/transit-scale-editor.js?v=<?= substr(hash_file('sha256', dirname(__DIR__, 4).'/public/assets/admin/transit-scale-editor.js'), 0, 16) ?>"></script>
    <?php endif; ?>
</div>
