<?php declare(strict_types=1);
use App\Services\IntermodalRelationData as RelationData;
$name=$base.'[prices]['.$row.']';
$id=static fn(string $field): string => $uid.'-'.$row.'-'.$field;
// Mengen als ganze Zahl mit Tausenderpunkt anzeigen (Nutzerentscheidung 26.11.2026); gespeichert werden nur Ziffern.
$quantity=static fn(string $value): string => preg_match('/^\d+$/D',$value) ? number_format((int)$value,0,',','.') : $value;
/*
 * Preisposition als Formularkarte im Standardraster wc-form-grid/wc-field (Nutzerentscheidungen 26.11.2026):
 * Zeile 1 Gewicht | Fixplatz | Zustand | Lademitteltausch | Preis, Zeile 2 Empfänger | PLZ | Ort | Land,
 * Zeile 3 Lademittel (je Preiszeile, leer = Relation, bei allen Direktangeboten, Nutzerentscheidungen 27.11.2026) | Anzahl | Paletten | Packungen | Geplante Sendungen |
 * Laufzeit (je Preiszeile, Nutzerentscheidung 26.11.2026), darunter Duplizieren und Entfernen.
 * Zeilen 2 und 3 nur bei „Ausgabe im PDF: Tabelle“ (Direkt) sichtbar, Zeile 2 nicht bei fester Adresse „Beide“ (27.11.2026); ausgeblendet bleiben die Werte erhalten (Nutzerentscheidung 26.11.2026). Hover/Fokus markiert die ganze Position.
 */
?>
<?php /* Zeilennummer als schmale Spalte links, mobil als Zeile „Preis N“; durchgehend je Relation, nur Anzeige (Nutzerauftrag 27.11.2026).
   Startwert aus dem Zeilenindex; intermodal-relations.js zählt bei Änderungen neu. */
$number=ctype_digit((string)$row) ? (string)((int)$row+1) : ''; ?>
<div class="w-intermodal-price" data-intermodal-price-row>
    <div class="w-intermodal-price__number"><span class="w-intermodal-price__number-label">Preis </span><span data-intermodal-price-number><?= e($number) ?></span></div>
    <div class="wc-form-grid">
        <div class="wc-field w-intermodal-price__weight"><label for="<?= e($id('weight')) ?>">Gewicht</label><input class="uk-input" id="<?= e($id('weight')) ?>" maxlength="<?= RelationData::MAX_WEIGHT ?>" placeholder="z. B. bis 24 t" name="<?= e($name) ?>[weight]" value="<?= e((string)($price['weight'] ?? '')) ?>"></div>
        <div class="wc-field w-intermodal-price__slot"><label for="<?= e($id('fixed-slot')) ?>">Fixplatz</label><select class="uk-select" id="<?= e($id('fixed-slot')) ?>" name="<?= e($name) ?>[fixed_slot]" data-intermodal-fixed-slot>
            <option value="0"<?= selected((string)$price['fixed_slot'],'0') ?>>ohne Fixplatz</option>
            <option value="1"<?= selected((string)$price['fixed_slot'],'1') ?>>mit Fixplatz</option>
        </select></div>
        <div class="wc-field w-intermodal-price__state"><label for="<?= e($id('load-state')) ?>">Zustand</label><select class="uk-select" id="<?= e($id('load-state')) ?>" name="<?= e($name) ?>[load_state]">
            <?php foreach (RelationData::LOAD_STATES as $code=>$label): ?><option value="<?= e($code) ?>"<?= selected((string)$price['load_state'],$code) ?>><?= e($label) ?></option><?php endforeach; ?>
        </select></div>
        <div class="wc-field w-intermodal-price__exchange"><label for="<?= e($id('pallet-exchange')) ?>">Lademitteltausch</label><select class="uk-select" id="<?= e($id('pallet-exchange')) ?>" name="<?= e($name) ?>[pallet_exchange]">
            <?php foreach (RelationData::PALLET_EXCHANGES as $code=>$label): ?><option value="<?= e($code) ?>"<?= selected((string)($price['pallet_exchange'] ?? 'na'),$code) ?>><?= e($label) ?></option><?php endforeach; ?>
        </select></div>
        <div class="wc-field w-intermodal-price__amount"><label for="<?= e($id('price')) ?>">Preis €</label><input class="uk-input uk-text-right" id="<?= e($id('price')) ?>" inputmode="decimal" maxlength="40" placeholder="z. B. 1.250,00" name="<?= e($name) ?>[price]" value="<?= e((string)$price['price']) ?>" data-intermodal-money></div>
        <div class="wc-field w-intermodal-price__recipient" data-intermodal-table-only data-intermodal-price-address><label for="<?= e($id('recipient-name')) ?>"><span data-intermodal-counterpart="recipient">Empfänger</span><span data-intermodal-counterpart="sender">Absender</span></label><input class="uk-input" id="<?= e($id('recipient-name')) ?>" maxlength="200" name="<?= e($name) ?>[recipient_name]" value="<?= e((string)($price['recipient_name'] ?? '')) ?>"></div>
        <div class="wc-field w-intermodal-price__zip" data-intermodal-table-only data-intermodal-price-address><label for="<?= e($id('recipient-zip')) ?>">PLZ</label><input class="uk-input" id="<?= e($id('recipient-zip')) ?>" maxlength="80" name="<?= e($name) ?>[recipient_zip]" value="<?= e((string)($price['recipient_zip'] ?? '')) ?>"></div>
        <div class="wc-field w-intermodal-price__city" data-intermodal-table-only data-intermodal-price-address><label for="<?= e($id('recipient-city')) ?>">Ort</label><input class="uk-input" id="<?= e($id('recipient-city')) ?>" maxlength="80" name="<?= e($name) ?>[recipient_city]" value="<?= e((string)($price['recipient_city'] ?? '')) ?>"></div>
        <div class="wc-field w-intermodal-price__country" data-intermodal-table-only data-intermodal-price-address><label for="<?= e($id('recipient-country')) ?>">Land</label><?= \App\Services\SpotPriceRequestRenderer::countrySelectHtml($name.'[recipient_country]',(string)($price['recipient_country'] ?? ''),'id="'.e($id('recipient-country')).'"',true) ?></div>
        <?php
        $priceEquipment=(array)($equipment ?? []);
        $priceCode=(string)($price['load_equipment_code'] ?? '');
        if ($priceCode!=='' && !isset($priceEquipment[$priceCode])) { $priceEquipment[$priceCode]=((string)($price['load_equipment_label'] ?? '') ?: $priceCode).' (gespeichert)'; }
        ?>
        <div class="wc-field w-intermodal-price__equipment" data-intermodal-direct-visible><label for="<?= e($id('equipment')) ?>">Lademittel</label><select class="uk-select" id="<?= e($id('equipment')) ?>" name="<?= e($name) ?>[load_equipment_code]">
            <option value="">wie Relation</option>
            <?php foreach ($priceEquipment as $code=>$equipmentName): ?><option value="<?= e((string)$code) ?>"<?= selected($priceCode,(string)$code) ?>><?= e((string)$equipmentName) ?></option><?php endforeach; ?>
        </select></div>
        <div class="wc-field w-intermodal-price__load-quantity" data-intermodal-direct-visible><label for="<?= e($id('load-quantity')) ?>">Anzahl</label><input class="uk-input uk-text-right" id="<?= e($id('load-quantity')) ?>" inputmode="decimal" maxlength="20" name="<?= e($name) ?>[load_quantity]" value="<?= e((string)($price['load_quantity'] ?? '')) ?>"></div>
        <?php foreach (RelationData::SHIPMENT_FIELDS as $key=>$label): ?>
        <div class="wc-field w-intermodal-price__quantity" data-intermodal-table-only><label for="<?= e($id($key)) ?>"><?= e($label) ?></label><input class="uk-input uk-text-right" id="<?= e($id($key)) ?>" inputmode="numeric" maxlength="9" name="<?= e($name) ?>[<?= e($key) ?>]" value="<?= e($quantity((string)($price[$key] ?? ''))) ?>" data-intermodal-quantity></div>
        <?php endforeach; ?>
        <div class="wc-field w-intermodal-price__transit" data-intermodal-table-only><label for="<?= e($id('transit-time')) ?>">Laufzeit</label><input class="uk-input" id="<?= e($id('transit-time')) ?>" maxlength="200" name="<?= e($name) ?>[transit_time]" value="<?= e((string)($price['transit_time'] ?? '')) ?>"></div>
        <?php /* „Duplizieren“ links neben „Entfernen“, Kopie direkt darunter (Nutzerauftrag 27.11.2026). */ ?>
        <div class="wc-field w-intermodal-price__action"><span class="wc-field__label" aria-hidden="true">&nbsp;</span><div class="wc-actions"><button type="button" class="uk-button uk-button-default" data-intermodal-duplicate-price aria-label="Preis duplizieren">Duplizieren</button><button type="button" class="uk-button uk-button-default" data-intermodal-remove-row aria-label="Preis entfernen">Entfernen</button></div></div>
    </div>
</div>
