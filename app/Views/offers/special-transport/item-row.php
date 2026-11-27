<?php declare(strict_types=1);
/*
 * Listenpunkt „inkludiert / nicht inkludiert“ (Nutzerentscheidungen 26.11.2026): Bezeichnung, Text (Editor.js mit
 * Variablen) und Aufpreis in € oder % (nur Anzeige). Darstellung wie die Zusatzleistungen: kompaktes wc-accordion mit
 * Sortiergriff (accordion-sort.js). Ausdrücklich gewählte Ausnahme: Der Haken „Im PDF“ (Angebot) bzw. „Standard“
 * (Katalog) steht im Akkordeonkopf und ist auch eingeklappt bedienbar.
 * Variablen: $name (Feldpräfix ohne Zeile), $row, $item, $catalog (bool), $units (Einheitenliste), $collapsed (Vorlage eingeklappt),
 * $errorField, $error.
 */
use App\Services\SpecialTransportOfferService as Service;

$prefix = $name.'['.$row.']';
$uid = $row === '__ROW__' ? '__UID__' : 'sti'.bin2hex(random_bytes(4));
$catalog = !empty($catalog);
$custom = !$catalog && !empty($item['custom']);
$errorField = (string)($errorField ?? '');
$invalid = static fn(string $field): bool => $errorField === $prefix.'['.$field.']';
$message = e((string)preg_replace('/^(Transport|Punkt) \d+: /', '', (string)($error ?? '')));
$units = is_array($units ?? null) && $units ? $units : Service::defaultUnits();
$unitCode = (string)($item['surcharge_unit'] ?? 'eur');
$unitOptions = array_column($units, null, 'code');
if (!isset($unitOptions[$unitCode])) {
    // Im Angebot gespeicherte Einheit, die in der Liste nicht mehr vorhanden ist: Kopie bleibt wählbar.
    $stored = Service::unitTemplate($item, []);
    $unitOptions[$unitCode] = ['code' => $unitCode, 'label' => trim(str_replace('{betrag}', '…', $stored)).' (gespeichert)', 'text' => $stored];
}
$item['surcharge_template'] = Service::unitTemplate($item, $units);
$surcharge = (string)($item['surcharge'] ?? '');
if ($surcharge !== '' && !$invalid('surcharge')) { $surcharge = Service::display($surcharge); }
$title = trim((string)($item['title'] ?? ''));
$enabled = !empty($item['enabled']);
$hasError = $invalid('surcharge') || $invalid('text') || $invalid('surcharge_unit');
$summary = array_values(array_filter([
    $invalid('surcharge') ? '' : Service::surchargeText($item),
    $enabled ? '' : ($catalog ? 'kein Standard' : 'nicht im PDF'),
], static fn(string $part): bool => $part !== ''));
$checkLabel = $catalog ? 'Standard: in neuen Angeboten angehakt' : 'Im PDF ausgeben';
?>
<details class="wc-accordion w-special-transport-entry" data-special-transport-item-row data-special-transport-catalog-row="<?= $catalog ? '1' : '0' ?>"<?= ($row === '__ROW__' && empty($collapsed)) || $hasError ? ' open' : '' ?>>
    <summary class="wc-accordion__summary">
        <button type="button" class="wc-accordion__handle" data-accordion-sort-handle disabled aria-label="Reihenfolge ändern" aria-pressed="false" title="Reihenfolge ändern: ziehen oder Pfeiltasten verwenden; Escape bricht ab"><span class="wc-accordion__icon" uk-icon="list" aria-hidden="true"></span></button>
        <input type="hidden" name="<?= e($prefix) ?>[enabled]" value="0">
        <label class="wc-check w-special-transport-entry__toggle" title="<?= e($checkLabel) ?>"><input class="wc-check__control" type="checkbox" name="<?= e($prefix) ?>[enabled]" value="1" aria-label="<?= e($checkLabel.': '.($title !== '' ? $title : 'Neuer Punkt')) ?>" data-special-transport-item-enabled<?= $enabled ? ' checked' : '' ?>></label>
        <span class="wc-accordion__heading"><span class="wc-accordion__title uk-text-break" data-special-transport-item-summary-title><?= e($title !== '' ? $title : 'Neuer Punkt') ?></span><span class="wc-accordion__subtitle" data-special-transport-item-summary><?= e(implode(' · ', $summary)) ?></span></span>
        <span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span>
    </summary>
    <div class="wc-accordion__body">
        <input type="hidden" name="<?= e($prefix) ?>[code]" value="<?= e((string)($item['code'] ?? '')) ?>">
        <?php if (!$catalog): ?><input type="hidden" name="<?= e($prefix) ?>[custom]" value="<?= $custom ? '1' : '0' ?>"><input type="hidden" name="<?= e($prefix) ?>[surcharge_template]" value="<?= e((string)$item['surcharge_template']) ?>"><?php endif; ?>
        <div class="wc-form-grid">
            <div class="wc-field wc-form-grid__wide">
                <label for="<?= e($uid) ?>-title">Bezeichnung</label>
                <input class="uk-input" id="<?= e($uid) ?>-title" maxlength="<?= Service::MAX_TITLE ?>" name="<?= e($prefix) ?>[title]" value="<?= e($title) ?>" data-special-transport-item-title>
            </div>
            <div class="wc-field w-special-transport-entry__surcharge">
                <label for="<?= e($uid) ?>-surcharge">Aufpreis</label>
                <input class="uk-input uk-text-right" id="<?= e($uid) ?>-surcharge" inputmode="decimal" maxlength="20" name="<?= e($prefix) ?>[surcharge]" value="<?= e($surcharge) ?>" data-special-transport-item-surcharge<?= $invalid('surcharge') ? ' aria-invalid="true" aria-describedby="'.e($uid).'-surcharge-error"' : '' ?>>
                <?php if ($invalid('surcharge')): ?><p class="wc-field__error" id="<?= e($uid) ?>-surcharge-error"><?= $message ?></p><?php endif; ?>
            </div>
            <div class="wc-field w-special-transport-entry__unit">
                <label for="<?= e($uid) ?>-unit">Einheit</label>
                <select class="uk-select" id="<?= e($uid) ?>-unit" name="<?= e($prefix) ?>[surcharge_unit]" data-special-transport-item-unit<?= $invalid('surcharge_unit') ? ' aria-invalid="true" aria-describedby="'.e($uid).'-unit-error"' : '' ?>>
                    <?php foreach ($unitOptions as $code => $unit): ?><option value="<?= e((string)$code) ?>" data-template="<?= e((string)$unit['text']) ?>"<?= selected($unitCode, (string)$code) ?>><?= e((string)$unit['label']) ?></option><?php endforeach; ?>
                </select>
                <?php if ($invalid('surcharge_unit')): ?><p class="wc-field__error" id="<?= e($uid) ?>-unit-error"><?= $message ?></p><?php endif; ?>
            </div>
            <div class="wc-field wc-form-grid__full">
                <label for="<?= e($uid) ?>-text">Text</label>
                <textarea class="uk-textarea" id="<?= e($uid) ?>-text" rows="2" name="<?= e($prefix) ?>[text]"<?= \App\Services\EditorVariableCatalogService::attributes('offer-text') ?><?= $invalid('text') ? ' aria-invalid="true"' : '' ?>><?= e((string)($item['text'] ?? '')) ?></textarea>
            </div>
            <?php if ($catalog || $custom): ?>
            <div class="wc-actions wc-form-grid__full">
                <button type="button" class="uk-button uk-button-danger uk-button-small" data-special-transport-remove-item><span uk-icon="trash" aria-hidden="true"></span> Punkt entfernen</button>
            </div>
            <?php endif; ?>
        </div>
    </div>
</details>
