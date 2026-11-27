<?php declare(strict_types=1);
/*
 * Ein Transport im Baustein „Projekt- u. Sondertransporte“ (wc-accordion, Inhalt im gemeinsamen Formularraster).
 * Lade-/Entladestelle: Freitextfelder, belegbar per Livesuche (Adressen des Angebotskunden zuerst, dann alle
 * Unternehmen; gemeinsame Firmenauswahl). Transportgut und Hinweis: Editor.js mit Variablen.
 */
use App\Services\SpecialTransportOfferService as Service;

$base = 'special_transport_transports['.$index.']';
$uid = $index === '__INDEX__' ? '__UID__' : 'st'.bin2hex(random_bytes(4));
$editorAttributes = \App\Services\EditorVariableCatalogService::attributes('offer-text');
$errorField = (string)($errorField ?? '');
$countryOptions = is_array($countryOptions ?? null) ? $countryOptions : [];
$invalidAttrs = static function (string $full, string $id) use ($errorField): string {
    return $errorField === $full ? ' aria-invalid="true" aria-describedby="'.e($id).'-error"' : '';
};
$errorText = static function (string $full, string $id) use ($errorField, $error): string {
    return $errorField === $full ? '<p class="wc-field__error" id="'.e($id).'-error">'.e((string)preg_replace('/^(Transport|Punkt) \d+: /', '', (string)$error)).'</p>' : '';
};
$field = static function (string $name, string $label, string $class = '', array $attributes = []) use ($base, $uid, $transport, $errorField, $invalidAttrs, $errorText): string {
    $id = $uid.'-'.str_replace('_', '-', $name);
    $full = $base.'['.$name.']';
    $inputClass = trim('uk-input '.(string)($attributes['class'] ?? ''));
    unset($attributes['class']);
    $attr = '';
    foreach ($attributes as $key => $value) { $attr .= ' '.$key.'="'.e((string)$value).'"'; }
    $value = (string)($transport[$name] ?? '');
    if (in_array($name, ['quantity', 'weight', 'length', 'width', 'height', 'price'], true) && $value !== '' && $errorField !== $full) { $value = Service::display($value); }
    return '<div class="wc-field'.($class !== '' ? ' '.$class : '').'"><label for="'.e($id).'">'.e($label).'</label>'
        .'<input class="'.e($inputClass).'" id="'.e($id).'" name="'.e($full).'" value="'.e($value).'"'.$attr.$invalidAttrs($full, $id).'>'
        .$errorText($full, $id).'</div>';
};
$number = ['inputmode' => 'decimal', 'maxlength' => '20'];
$place = static fn(string $stop): string => trim((string)($transport[$stop.'_city'] ?? '')) ?: trim((string)($transport[$stop.'_name'] ?? ''));
$summary = array_values(array_filter([
    $place('loading') !== '' || $place('unloading') !== '' ? $place('loading').' → '.$place('unloading') : '',
    // Wie das Skript: Betrag im Eingabeformat („€ 5.450“).
    trim((string)$transport['price']) !== '' ? '€ '.Service::display((string)$transport['price']) : '',
], static fn(string $part): bool => $part !== ''));
?>
<details class="wc-accordion w-special-transport" data-special-transport-item<?= !empty($open) ? ' open' : '' ?>>
    <summary class="wc-accordion__summary">
        <span class="wc-accordion__icon" uk-icon="location" aria-hidden="true"></span>
        <span class="wc-accordion__heading"><span class="wc-accordion__title" data-special-transport-title>Transport</span><span class="wc-accordion__subtitle" data-special-transport-summary><?= e($summary ? implode(' · ', $summary) : 'Noch nicht erfasst') ?></span></span>
        <span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span>
    </summary>
    <div class="wc-accordion__body">
        <?php /* Nutzerauftrag 26.11.2026: Lade- und Entladestelle kompakt nebeneinander (Desktop), mobil untereinander; ohne Hinweistext. */ ?>
        <div class="w-special-transport__stops">
        <?php foreach (Service::STOPS as $stop => $stopLabel): ?>
        <div class="w-special-transport__stop" data-special-transport-address="<?= e($stop) ?>">
            <h5 class="wc-table-heading__title w-special-transport__stop-title"><?= e($stopLabel) ?></h5>
            <div class="wc-form-grid">
                <div class="wc-field wc-form-grid__full">
                    <label for="<?= e($uid.'-'.$stop) ?>-search">Adresse übernehmen</label>
                    <input type="search" id="<?= e($uid.'-'.$stop) ?>-search" data-special-transport-address-search>
                    <input type="hidden" data-special-transport-address-value data-company-picker-hint="">
                </div>
                <?= $field($stop.'_name', 'Standortname', 'wc-form-grid__full', ['maxlength' => '250', 'data-special-transport-route' => '1']) ?>
                <?= $field($stop.'_street', 'Straße', 'wc-form-grid__full', ['maxlength' => '250']) ?>
                <?= $field($stop.'_zip', 'PLZ', 'w-special-transport__zip', ['maxlength' => '20']) ?>
                <?= $field($stop.'_city', 'Ort', 'w-special-transport__city', ['maxlength' => '120', 'data-special-transport-route' => '1']) ?>
                <div class="wc-field w-special-transport__country">
                    <label for="<?= e($uid.'-'.$stop) ?>-country">Land</label>
                    <?= \App\Views\CountrySelectRenderer::select($countryOptions, $base.'['.$stop.'_country]', (string)($transport[$stop.'_country'] ?? ''), false, true, 'Land wählen', 'id="'.e($uid.'-'.$stop).'-country"') ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
        </div>
        <div class="wc-form-grid w-special-transport__block">
            <?= $field('loading_date', 'Ladedatum', 'wc-form-grid__third', ['maxlength' => '120', 'placeholder' => 'z. B. KW 05 / KW 06 2027']) ?>
            <?= $field('unloading_date', 'Entladedatum', 'wc-form-grid__third', ['maxlength' => '120']) ?>
            <?= $field('permit_duration', 'Genehmigungsdauer', 'wc-form-grid__third', ['maxlength' => '120', 'placeholder' => 'z. B. ca. 4–6 Wochen']) ?>
        </div>
        <div class="wc-form-grid w-special-transport__block">
            <div class="wc-field wc-form-grid__full">
                <label for="<?= e($uid) ?>-goods">Transportgut</label>
                <textarea class="uk-textarea" id="<?= e($uid) ?>-goods" rows="2" name="<?= e($base) ?>[goods]"<?= $editorAttributes ?><?= $invalidAttrs($base.'[goods]', $uid.'-goods') ?>><?= e((string)$transport['goods']) ?></textarea>
                <?= $errorText($base.'[goods]', $uid.'-goods') ?>
            </div>
            <?= $field('quantity', 'Anzahl', 'wc-form-grid__quarter', $number) ?>
            <?= $field('weight', 'Gewicht je Stück (t)', 'wc-form-grid__quarter', $number) ?>
            <?= $field('length', 'Länge (m)', 'wc-form-grid__quarter', $number) ?>
            <?= $field('width', 'Breite (m)', 'wc-form-grid__quarter', $number) ?>
            <?= $field('height', 'Höhe (m)', 'wc-form-grid__quarter', $number) ?>
        </div>
        <div class="wc-form-grid w-special-transport__block">
            <div class="wc-field wc-form-grid__third">
                <label for="<?= e($uid) ?>-price-label">Preisbezeichnung</label>
                <select class="uk-select" id="<?= e($uid) ?>-price-label" name="<?= e($base) ?>[price_label]">
                    <?php foreach (Service::PRICE_LABELS as $code => $label): ?><option value="<?= e($code) ?>"<?= selected((string)$transport['price_label'], $code) ?>><?= e($label) ?></option><?php endforeach; ?>
                </select>
            </div>
            <?= $field('price', 'Betrag (€)', 'wc-form-grid__third', $number + ['class' => 'uk-text-right', 'data-special-transport-price' => '1']) ?>
            <?= $field('price_note', 'Zusatz zum Preis', 'wc-form-grid__third', ['maxlength' => '250', 'placeholder' => 'z. B. auf direkter Strecke je Transport']) ?>
        </div>
        <div class="wc-form-grid w-special-transport__block">
            <div class="wc-field wc-form-grid__full">
                <label for="<?= e($uid) ?>-notes">Hinweis</label>
                <textarea class="uk-textarea" id="<?= e($uid) ?>-notes" rows="3" name="<?= e($base) ?>[notes]"<?= $editorAttributes ?><?= $invalidAttrs($base.'[notes]', $uid.'-notes') ?>><?= e((string)$transport['notes']) ?></textarea>
                <?= $errorText($base.'[notes]', $uid.'-notes') ?>
            </div>
        </div>
        <div class="wc-actions w-special-transport__block">
            <button type="button" class="uk-button uk-button-default uk-button-small" data-special-transport-duplicate><span uk-icon="copy" aria-hidden="true"></span> Transport duplizieren</button>
            <button type="button" class="uk-button uk-button-danger uk-button-small" data-special-transport-remove><span uk-icon="trash" aria-hidden="true"></span> Transport entfernen</button>
        </div>
    </div>
</details>
