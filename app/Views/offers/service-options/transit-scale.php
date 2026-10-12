<?php
$serviceId = (int)$service['id'];
$scaleRows = \App\Services\OfferServiceOptionsService::scaleRowsNormalize($service['scale_rows'] ?? ($service['scale_json'] ?? []));
$renderRow = static function (array $row, string $index) use ($serviceId): string {
    $html = '<div class="uk-margin-small-top" data-transit-scale-row><div class="wc-form-grid">';
    foreach (['label'=>'Bezeichnung', 'runtime'=>'Laufzeit', 'price'=>'Aufpreis/Hinweis', 'note'=>'Hinweis'] as $key=>$label) {
        $id = 'transit-scale-'.$serviceId.'-'.$index.'-'.$key;
        $html .= '<div class="wc-field"><label class="wc-field__label" for="'.$id.'">'.$label.'</label><input class="wc-input" id="'.$id.'" name="transit_scale_rows['.$serviceId.']['.$index.']['.$key.']" value="'.e((string)($row[$key] ?? '')).'"></div>';
    }
    return $html.'</div><button class="wc-button wc-button--ghost uk-margin-small-top" type="button" data-transit-scale-remove title="Diese Staffelzeile entfernen"><span uk-icon="trash" aria-hidden="true"></span> Staffelzeile entfernen</button></div>';
};
?>
<fieldset class="uk-fieldset uk-margin-top" data-transit-scale="<?= $serviceId ?>" data-next-index="<?= max(1, count($scaleRows)) ?>"<?= $serviceId === $selectedId ? '' : ' disabled' ?>>
    <legend class="uk-legend">Staffel-Datenbasis</legend>
    <p class="w-small w-muted">Gilt für die ausgewählte Laufzeit in diesem Angebot. Die zentrale Leistungsdefinition bleibt unverändert.</p>
    <input type="hidden" name="transit_scale_original[<?= $serviceId ?>]" value="<?= e(json_encode($scaleRows, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)) ?>">
    <div data-transit-scale-rows>
        <?php foreach ($scaleRows ?: [[]] as $index=>$row): ?><?= $renderRow($row, (string)$index) ?><?php endforeach; ?>
    </div>
    <template data-transit-scale-template><?= $renderRow([], '__INDEX__') ?></template>
    <button class="wc-button wc-button--secondary uk-margin-small-top" type="button" data-transit-scale-add><span uk-icon="plus" aria-hidden="true"></span> Staffelzeile hinzufügen</button>
    <div class="w-small w-muted" role="status" data-transit-scale-status></div>
</fieldset>
