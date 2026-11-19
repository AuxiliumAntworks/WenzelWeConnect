<?php declare(strict_types=1);
// Nutzerauftrag 11.11.2026: Tauschgebühren je Zeile mit Lademittel (Stammdaten oder frei), Preis und Hinweis.
/** @var array{rows: array, text: string, suggested: bool} $swapFeeState */
/** @var array<int,array<string,mixed>> $swapFeeCatalog */
$swapFeeAsset = '/assets/admin/offer-swap-fees.js';
$swapFeeVersion = substr(hash_file('sha256', dirname(__DIR__, 4).'/public'.$swapFeeAsset), 0, 16);
$swapFeeRows = $swapFeeState['rows'] ?: [['loading_unit' => '', 'price' => '', 'note' => '']];
$swapFeeRow = static function (string $index, array $row): string {
    $price = (string)($row['price'] ?? '');
    // Gespeicherte Werte (2.06) deutsch anzeigen; nach einem Fehler bleibt die Eingabe unverändert.
    $priceValue = preg_match('/^\d+\.\d{2,3}$/', $price) ? \App\Services\OfferSwapFeeService::priceInputValue($price) : $price;
    $name = 'swap_fees['.$index.']';
    return '<tr data-swap-fee-row>'
        .'<td data-label="Lademittel"><div class="wc-field"><input class="uk-input" name="'.$name.'[loading_unit]" value="'.e((string)($row['loading_unit'] ?? '')).'" list="swapFeeLoadingUnits" maxlength="120" autocomplete="off" aria-label="Lademittel" placeholder="Lademittel auswählen oder eintragen" data-swap-fee-field="loading_unit"></div></td>'
        .'<td data-label="Preis (€)"><div class="wc-field"><input class="uk-input" name="'.$name.'[price]" value="'.e($priceValue).'" inputmode="decimal" maxlength="16" autocomplete="off" aria-label="Preis in Euro" placeholder="0,00" data-swap-fee-field="price"></div></td>'
        .'<td data-label="Hinweis"><div class="wc-field"><input class="uk-input" name="'.$name.'[note]" value="'.e((string)($row['note'] ?? '')).'" maxlength="250" autocomplete="off" aria-label="Hinweis" data-swap-fee-field="note"></div></td>'
        .'<td data-label="Aktion"><button type="button" class="uk-button uk-button-default wc-button--icon" data-swap-fee-remove title="Zeile entfernen" aria-label="Zeile entfernen" uk-tooltip><span uk-icon="trash" aria-hidden="true"></span></button></td>'
        .'</tr>';
};
?>
<div class="uk-width-1-1" data-swap-fees>
    <section class="wc-section">
        <header class="wc-section__header"><div class="wc-section__heading"><h3 class="wc-section__title">Tauschgebühren</h3></div></header>
        <div class="wc-section__body">
            <input type="hidden" name="<?= e(\App\Services\OfferSwapFeeService::PRESENT) ?>" value="1">
            <?php if (!empty($swapFeeError)): ?><div class="uk-alert-danger" role="alert" data-swap-fee-error><?= e($swapFeeError) ?></div><?php endif; ?>
            <?php if (!empty($swapFeeState['suggested'])): ?><div class="uk-alert-warning" role="status" data-swap-fee-suggested>Zeilen aus dem bisherigen Text erkannt. Noch nicht gespeichert.</div><?php endif; ?>
            <div class="wc-table-wrap">
                <table class="wc-table wc-table--responsive">
                    <thead><tr><th>Lademittel</th><th>Preis (€)</th><th>Hinweis</th><th><span class="uk-hidden-visually">Aktion</span></th></tr></thead>
                    <tbody data-swap-fee-rows>
                        <?php foreach (array_values($swapFeeRows) as $index => $row): ?>
                            <?= $swapFeeRow((string)$index, $row) ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <template data-swap-fee-template><?= $swapFeeRow('__INDEX__', []) ?></template>
            <datalist id="swapFeeLoadingUnits">
                <?php foreach ($swapFeeCatalog as $unit): ?>
                    <?php if (trim((string)($unit['name'] ?? '')) !== ''): ?><option value="<?= e(trim((string)$unit['name'])) ?>"></option><?php endif; ?>
                <?php endforeach; ?>
            </datalist>
            <div class="w-actions uk-margin-small-top"><button type="button" class="uk-button uk-button-default" data-swap-fee-add><span uk-icon="plus" aria-hidden="true"></span> Zeile hinzufügen</button></div>
        </div>
    </section>
</div>
<script src="<?= e($swapFeeAsset.'?v='.$swapFeeVersion) ?>"></script>
