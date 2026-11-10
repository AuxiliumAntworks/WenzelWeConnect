<?php
declare(strict_types=1);
// Nutzerauftrag 09.11.2026: zones of the opened zone model, one accordion per zone with its editable PLZ ranges.
use App\Services\ZoneModelZoneEditor;

$zoneForm = is_array($zoneForm ?? null) ? $zoneForm : null;
$draftZoneId = $zoneForm ? (int)$zoneForm['values']['zone_id'] : -1;
$openZoneId = $zoneForm ? $draftZoneId : (int)($_GET['zone'] ?? -1);
$rangesByZone = [];
foreach ($ranges as $range) $rangesByZone[(int)$range['zone_id']][] = $range;
$maxNumber = 0; $maxSort = 0;
foreach ($zones as $zone) { $maxNumber = max($maxNumber, (int)$zone['zone_number']); $maxSort = max($maxSort, (int)$zone['sort_order']); }
$modelAction = '/system/settings/zone-models?edit='.(int)$editId;

$fieldError = static function (string $key) use ($zoneForm): string {
    return (string)($zoneForm['errors'][$key] ?? '');
};
$renderZone = static function (?array $zone) use ($rangesByZone, $zoneForm, $draftZoneId, $openZoneId, $maxNumber, $maxSort, $modelAction, $editId, $fieldError): void {
    $zoneId = $zone ? (int)$zone['id'] : 0;
    $isDraft = $zoneForm !== null && $draftZoneId === $zoneId;
    $stored = $zone ? $rangesByZone[$zoneId] ?? [] : [];
    $revision = $zone ? ZoneModelZoneEditor::revision($zone, $stored) : '';
    $errorFor = static fn(string $key): string => $isDraft ? $fieldError($key) : '';
    if ($isDraft) {
        $values = $zoneForm['values'];
        $rows = $values['ranges'];
        $deleted = $values['deleted_range_ids'];
    } else {
        $values = $zone
            ? ['zone_number' => (string)$zone['zone_number'], 'zone_name' => (string)$zone['zone_name'], 'description' => (string)($zone['description'] ?? ''), 'sort_order' => (string)$zone['sort_order']]
            : ['zone_number' => (string)($maxNumber + 1), 'zone_name' => '', 'description' => '', 'sort_order' => (string)($maxSort + 10)];
        $rows = [];
        foreach ($stored as $range) $rows[] = ['key' => 'r'.(int)$range['id'], 'id' => (int)$range['id'], 'plz_from' => (string)$range['plz_from'], 'plz_to' => (string)$range['plz_to'], 'label' => (string)($range['label'] ?? '')];
        $deleted = [];
    }
    $nextKey = 0;
    foreach ($rows as $row) if (preg_match('/^n([0-9]+)$/D', (string)$row['key'], $match)) $nextKey = max($nextKey, (int)$match[1] + 1);
    $rows[] = ['key' => 'n'.$nextKey, 'id' => 0, 'plz_from' => '', 'plz_to' => '', 'label' => ''];
    $summary = [];
    foreach ($stored as $range) $summary[] = \App\Services\FreightZoneLabelService::normalizeRangeLabel($range['label'] ?? '', $range['plz_from'], $range['plz_to'])['label'];
    $dom = $zone ? 'zone-'.$zoneId : 'zone-new';
    $open = $isDraft || ($zone && $openZoneId === $zoneId);
    $title = $zone ? 'Zone '.(int)$zone['zone_number'].' · '.(string)$zone['zone_name'] : 'Neue Zone';
    $formError = $errorFor('_form');
    ?>
    <details class="wc-accordion" id="<?= $dom ?>"<?= $open ? ' open' : '' ?> data-zone-accordion>
        <summary class="wc-accordion__summary">
            <span class="wc-accordion__icon" uk-icon="<?= $zone ? 'location' : 'plus-circle' ?>" aria-hidden="true"></span>
            <span class="wc-accordion__heading">
                <span class="wc-accordion__title"><?= e($title) ?></span>
                <span class="wc-accordion__subtitle"><?= $zone ? e($summary ? implode(', ', $summary) : 'Keine PLZ-Bereiche') : 'Zone mit PLZ-Bereichen anlegen' ?></span>
            </span>
            <span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span>
        </summary>
        <div class="wc-accordion__body">
            <form method="post" action="<?= e($modelAction.'#'.$dom) ?>" data-zone-form novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_zone">
                <input type="hidden" name="zone_model_id" value="<?= (int)$editId ?>">
                <input type="hidden" name="zone_id" value="<?= $zoneId ?>">
                <input type="hidden" name="revision" value="<?= e($isDraft ? (string)$zoneForm['values']['revision'] : $revision) ?>">
                <?php foreach ($deleted as $deletedId): ?><input type="hidden" name="deleted_range_ids[]" value="<?= (int)$deletedId ?>"><?php endforeach; ?>
                <?php if ($formError !== ''): ?><div class="uk-alert-danger" role="alert" data-zone-form-error><?= e($formError) ?></div><?php endif; ?>
                <div class="wc-form-grid">
                    <?php foreach ([
                        ['zone_number', 'Zonennummer', 'number', ' min="1" max="9999" step="1" required inputmode="numeric"', ''],
                        ['zone_name', 'Zonenname', 'text', ' maxlength="180" required', ''],
                        ['sort_order', 'Sortierung', 'number', ' min="0" max="999999" step="1" inputmode="numeric"', 'Reihenfolge der Zonen; kleinere Werte zuerst.'],
                        ['description', 'Beschreibung', 'text', ' maxlength="1000"', 'Optional, interne Notiz.'],
                    ] as [$name, $label, $type, $attributes, $help]):
                        $id = $dom.'-'.$name; $error = $errorFor($name); ?>
                    <div class="wc-field">
                        <label for="<?= e($id) ?>"><?= e($label) ?></label>
                        <input class="uk-input" id="<?= e($id) ?>" type="<?= $type ?>" name="<?= $name ?>" value="<?= e((string)$values[$name]) ?>"<?= $attributes ?> aria-describedby="<?= e($id) ?>-message"<?= $error !== '' ? ' aria-invalid="true"' : '' ?>>
                        <span class="<?= $error !== '' ? 'wc-field__error' : 'wc-field__help' ?>" id="<?= e($id) ?>-message" data-field-message data-help="<?= e($help) ?>"><?= e($error !== '' ? $error : $help) ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div class="uk-margin-top">
                    <div class="wc-table-heading"><h3 class="wc-table-heading__title">PLZ-Bereiche</h3><span class="w-small">Leere Bezeichnung wird automatisch als „PLZ von-bis“ gespeichert.</span></div>
                    <div class="wc-table-wrap">
                        <table class="wc-table wc-table--responsive">
                            <thead><tr><th scope="col">PLZ von</th><th scope="col">PLZ bis</th><th scope="col">Bezeichnung</th><th scope="col"><span class="uk-hidden-visually">Aktion</span></th></tr></thead>
                            <tbody data-range-rows>
                            <?php foreach ($rows as $row): $key = (string)$row['key']; ?>
                                <tr data-range-row data-range-id="<?= (int)$row['id'] ?>">
                                    <?php foreach (['plz_from' => ['PLZ von', ' maxlength="20"'], 'plz_to' => ['PLZ bis', ' maxlength="20"'], 'label' => ['Bezeichnung', ' maxlength="180"']] as $field => [$label, $attributes]):
                                        $id = $dom.'-range-'.$key.'-'.$field; $error = $errorFor('ranges.'.$key.'.'.$field); ?>
                                    <td data-label="<?= e($label) ?>">
                                        <?php if ($field === 'plz_from'): ?><input type="hidden" name="ranges[<?= e($key) ?>][id]" value="<?= (int)$row['id'] ?>"><?php endif; ?>
                                        <label class="uk-hidden-visually" for="<?= e($id) ?>"><?= e($label) ?></label>
                                        <input class="uk-input" id="<?= e($id) ?>" name="ranges[<?= e($key) ?>][<?= $field ?>]" value="<?= e((string)$row[$field]) ?>"<?= $attributes ?> data-range-field="<?= $field ?>" aria-describedby="<?= e($id) ?>-message"<?= $error !== '' ? ' aria-invalid="true"' : '' ?>>
                                        <span class="wc-field__error" id="<?= e($id) ?>-message" data-field-message data-help=""<?= $error !== '' ? '' : ' hidden' ?>><?= e($error) ?></span>
                                    </td>
                                    <?php endforeach; ?>
                                    <td data-label="Aktion"><button class="uk-button uk-button-default" type="button" data-range-remove title="PLZ-Bereich entfernen" aria-label="PLZ-Bereich entfernen"><span uk-icon="trash" aria-hidden="true"></span></button></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <template data-range-template>
                        <tr data-range-row data-range-id="0">
                            <?php foreach (['plz_from' => ['PLZ von', ' maxlength="20"'], 'plz_to' => ['PLZ bis', ' maxlength="20"'], 'label' => ['Bezeichnung', ' maxlength="180"']] as $field => [$label, $attributes]): $id = $dom.'-range-__KEY__-'.$field; ?>
                            <td data-label="<?= e($label) ?>">
                                <?php if ($field === 'plz_from'): ?><input type="hidden" name="ranges[__KEY__][id]" value="0"><?php endif; ?>
                                <label class="uk-hidden-visually" for="<?= e($id) ?>"><?= e($label) ?></label>
                                <input class="uk-input" id="<?= e($id) ?>" name="ranges[__KEY__][<?= $field ?>]" value=""<?= $attributes ?> data-range-field="<?= $field ?>" aria-describedby="<?= e($id) ?>-message">
                                <span class="wc-field__error" id="<?= e($id) ?>-message" data-field-message data-help="" hidden></span>
                            </td>
                            <?php endforeach; ?>
                            <td data-label="Aktion"><button class="uk-button uk-button-default" type="button" data-range-remove title="PLZ-Bereich entfernen" aria-label="PLZ-Bereich entfernen"><span uk-icon="trash" aria-hidden="true"></span></button></td>
                        </tr>
                    </template>
                    <div class="wc-stack uk-margin-small-top"><button class="uk-button uk-button-default" type="button" data-range-add><span uk-icon="plus" aria-hidden="true"></span> PLZ-Bereich hinzufügen</button></div>
                </div>
                <div class="wc-stack uk-margin-top">
                    <button class="uk-button w-primary" type="submit"><?= $zone ? 'Zone speichern' : 'Zone anlegen' ?></button>
                    <?php if ($zone): ?><button class="uk-button uk-button-danger" type="submit" form="<?= $dom ?>-delete" formnovalidate>Zone löschen</button><?php endif; ?>
                </div>
            </form>
            <?php if ($zone): ?>
            <form id="<?= $dom ?>-delete" method="post" action="<?= e($modelAction) ?>" data-zone-delete-form data-confirm="<?= e($title.' mit allen PLZ-Bereichen aus dem Zonenmodell löschen? Tarifsätze und Angebote bleiben unverändert.') ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete_zone">
                <input type="hidden" name="zone_model_id" value="<?= (int)$editId ?>">
                <input type="hidden" name="zone_id" value="<?= $zoneId ?>">
            </form>
            <?php endif; ?>
        </div>
    </details>
    <?php
};
?>
<section class="wc-section uk-margin-top" id="zones" aria-labelledby="zone-list-title">
    <div class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title" id="zone-list-title">Zonen und PLZ-Bereiche</h2><p class="wc-section__subtitle">Änderungen gelten für dieses Zonenmodell. Tarifsätze und Angebote behalten ihre eigenen PLZ, bis sie dort übernommen werden.</p></div></div>
    <div class="wc-section__body">
        <?php if (isset($_GET['zone_deleted'])): ?><div class="uk-alert-success" role="status">Zone gelöscht.</div><?php endif; ?>
        <?php if (isset($_GET['zone_delete_failed'])): ?><div class="uk-alert-danger" role="alert">Die Zone konnte nicht gelöscht werden oder war bereits entfernt.</div><?php endif; ?>
        <div class="wc-stack uk-margin-bottom"><a class="uk-button uk-button-default" href="#zone-new" data-zone-add><span uk-icon="plus" aria-hidden="true"></span> Zone hinzufügen</a></div>
        <div class="wc-accordion-list">
            <?php foreach ($zones as $zone) $renderZone($zone); ?>
            <?php $renderZone(null); ?>
        </div>
    </div>
</section>
<script src="/assets/admin/zone-model-zones.js?v=<?= e(hash_file('sha256', dirname(__DIR__, 4).'/public/assets/admin/zone-model-zones.js')) ?>" defer></script>
