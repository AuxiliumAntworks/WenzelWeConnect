<?php
declare(strict_types=1);
if (!is_array($bulkiness??null)) return;
$bulkinessRows=is_array($bulkiness['rows'])?array_values(array_filter(array_slice($bulkiness['rows'],0,100),'is_array')):[];
?>
<section class="wc-section uk-margin-bottom" id="freight-bulkiness" aria-labelledby="freight-bulkiness-title" data-freight-bulkiness>
    <div class="wc-section__header">
        <div class="wc-section__heading"><h3 class="wc-section__title" id="freight-bulkiness-title">Sperrigkeit</h3></div>
    </div>
    <div class="wc-section__body">
    <input type="hidden" name="bulkiness_present" value="1" form="customerMatrixForm">
    <input type="hidden" name="bulkiness_revision" value="<?= e($bulkiness['revision']) ?>" form="customerMatrixForm">
    <?php if ($bulkiness['error']!==''): ?>
        <div class="uk-alert-danger" role="alert"><?= e($bulkiness['error']) ?></div>
        <p class="w-small">Aktuell gespeichert: <?= e(implode('; ', $bulkiness['saved_lines']??[]) ?: 'Keine Sperrigkeit') ?>. Deine Eingaben stehen unten.</p>
    <?php endif; ?>
    <div data-bulkiness-rows>
    <?php foreach ($bulkinessRows as $index=>$bulkinessRow): if(!is_array($bulkinessRow))continue; ?>
        <?php require __DIR__.'/bulkiness-row.php'; ?>
    <?php endforeach; ?>
    </div>
    <p class="wc-field__help" id="bulkiness-help">Im PDF trennt „|“ Spalten, „||“ füllt den Zwischenraum mit Punkten, z. B. „Europalette || 500 kg“.</p>
    <button type="button" class="uk-button uk-button-default" data-bulkiness-add><span uk-icon="plus" aria-hidden="true"></span> Zeile hinzufügen</button>
    <template data-bulkiness-template><?php $index='__index__';$bulkinessRow=['text'=>''];require __DIR__.'/bulkiness-row.php'; ?></template>
    <script type="application/json" data-bulkiness-draft><?= json_encode($bulkiness['draft'],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR) ?></script>
    </div>
</section>
