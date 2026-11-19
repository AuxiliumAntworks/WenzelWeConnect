<?php
$serviceId = (int)$service['id'];
$scaleRows = \App\Services\OfferServiceOptionsService::scaleRowsNormalize($service['scale_rows'] ?? ($service['scale_json'] ?? []));
// Weitere Laufzeiten nutzen denselben Editor mit eigenem Feldnamen und Präsenzmarker statt Originalvergleich.
$scaleAdditional = !empty($scaleAdditional);
$scaleName = $scaleAdditional ? 'additional_transit_scale_rows' : 'transit_scale_rows';
$scaleIdPrefix = $scaleAdditional ? 'additional-transit-scale-' : 'transit-scale-';
$scaleHint = $scaleAdditional
    ? 'Gilt für diese weitere Laufzeit in diesem Angebot. Die zentrale Leistungsdefinition bleibt unverändert.'
    : 'Gilt für die ausgewählte Laufzeit in diesem Angebot. Die zentrale Leistungsdefinition bleibt unverändert.';
$renderRow = static function (array $row, string $index) use ($serviceId, $scaleName, $scaleIdPrefix): string {
    $html = '<div class="uk-margin-small-top" data-transit-scale-row><div class="wc-form-grid">';
    foreach (['label'=>'Bezeichnung', 'runtime'=>'Laufzeit', 'price'=>'Aufpreis/Hinweis', 'note'=>'Hinweis'] as $key=>$label) {
        $id = $scaleIdPrefix.$serviceId.'-'.$index.'-'.$key;
        $html .= '<div class="wc-field"><label class="wc-field__label" for="'.$id.'">'.$label.'</label><input class="wc-input" id="'.$id.'" name="'.$scaleName.'['.$serviceId.']['.$index.']['.$key.']" value="'.e((string)($row[$key] ?? '')).'"></div>';
    }
    return $html.'</div><button class="wc-button wc-button--ghost uk-margin-small-top" type="button" data-transit-scale-remove title="Diese Staffelzeile entfernen"><span uk-icon="trash" aria-hidden="true"></span> Staffelzeile entfernen</button></div>';
};
?>
<fieldset class="uk-fieldset uk-margin-top" data-transit-scale="<?= $serviceId ?>" data-next-index="<?= max(1, count($scaleRows)) ?>"<?= $scaleAdditional || $serviceId === $selectedId ? '' : ' disabled' ?>>
    <legend class="uk-legend">Staffel-Datenbasis</legend>
    <p class="w-small w-muted"><?= e($scaleHint) ?></p>
    <?php if ($scaleAdditional): ?><input type="hidden" name="additional_transit_scale_present[<?= $serviceId ?>]" value="1"><?php else: ?><input type="hidden" name="transit_scale_original[<?= $serviceId ?>]" value="<?= e(json_encode($scaleRows, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)) ?>"><?php endif; ?>

    <div data-transit-scale-rows>
        <?php foreach ($scaleRows ?: [[]] as $index=>$row): ?><?= $renderRow($row, (string)$index) ?><?php endforeach; ?>
    </div>
    <template data-transit-scale-template><?= $renderRow([], '__INDEX__') ?></template>
    <button class="wc-button wc-button--secondary uk-margin-small-top" type="button" data-transit-scale-add><span uk-icon="plus" aria-hidden="true"></span> Staffelzeile hinzufügen</button>
    <div class="w-small w-muted" role="status" data-transit-scale-status></div>
</fieldset>
