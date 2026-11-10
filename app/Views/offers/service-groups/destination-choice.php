<?php
use App\Services\OfferServiceGroupPolicy;
$destinationLibraries = [];
foreach ($blockPayload as $item) {
    if ($item['code'] === 'route.destinations') {
        $destinationLibraries[(string)$item['id']] = $serviceGroupUi['catalog'][$item['id']]['kinds'] ?? [];
    }
}
$restored = [];
$destinationGroups = [];
foreach ($blockInstances as $instance) {
    if ((int)$instance['is_enabled'] === 1 && OfferServiceGroupPolicy::code($instance) === 'route.destinations'
        && (int)($instance['service_group_id'] ?? 0) > 0) {
        $destinationGroups[(int)$instance['service_group_id']] = true;
    }
}
foreach (['destination_group_choice','group_id','kind','title'] as $field) {
    $restored[$field] = $serviceGroupForms?->value('load_block', $field);
}
?>
<div id="offer-destination-group-choice" uk-modal="esc-close: true; bg-close: false" role="dialog" aria-modal="true" aria-labelledby="destination-choice-title">
    <div class="uk-modal-dialog uk-modal-body">
        <button class="uk-modal-close-default" type="button" uk-close aria-label="Abbrechen"></button>
        <h2 class="uk-modal-title" id="destination-choice-title">Destinationen hinzufügen</h2>
        <p>Destinationen sind bereits vorhanden. Soll der neue Baustein in eine bestehende oder eine neue Leistungsgruppe eingefügt werden?</p>
        <form id="destination-group-choice-form">
            <fieldset class="uk-fieldset">
                <legend class="uk-form-label">Leistungsgruppe</legend>
                <label class="uk-display-block uk-padding-small"><input class="uk-radio" type="radio" name="destination_group_choice" value="existing" required checked> In bestehende Leistungsgruppe einfügen</label>
                <label class="uk-display-block uk-padding-small"><input class="uk-radio" type="radio" name="destination_group_choice" value="new" required> Neue Leistungsgruppe</label>
            </fieldset>
            <div class="wc-form-grid uk-margin-top" data-destination-existing>
                <div class="wc-field wc-form-grid__full">
                    <label for="destination-existing-group">Bestehende Leistungsgruppe</label>
                    <select class="uk-select" id="destination-existing-group" name="group_id" required>
                        <option value="">Bitte auswählen</option>
                        <?php foreach (($serviceGroupUi['targets'] ?? $serviceGroupUi['groups']) as $group): ?>
                        <option value="<?= (int)$group['id'] ?>" data-kind="<?= e((string)$group['service_group_kind']) ?>"<?= OfferServiceGroupPolicy::isLegacyGroup($group) ? ' data-legacy-group="1"' : '' ?>><?= e(($serviceGroupMarkers[(int)$group['id']]['text'] ?? '').' · '.$group['title']) ?></option>
                        <?php endforeach ?>
                    </select>
                </div>
            </div>
            <fieldset class="uk-fieldset wc-form-grid uk-margin-top" data-destination-new hidden disabled>
                <div class="wc-field">
                    <label for="destination-new-kind">Leistung</label>
                    <select class="uk-select" id="destination-new-kind" name="kind" required>
                        <?php foreach (OfferServiceGroupPolicy::KINDS as $kind=>$label): ?>
                        <option value="<?= e($kind) ?>"><?= e($label) ?></option>
                        <?php endforeach ?>
                    </select>
                </div>
                <div class="wc-field">
                    <label for="destination-new-title">Bezeichnung im Angebot</label>
                    <input class="uk-input" id="destination-new-title" name="title" maxlength="190" placeholder="Leer: Bezeichnung der Leistung">
                </div>
            </fieldset>
            <div class="uk-margin-top w-table-actions uk-flex-right">
                <button class="uk-button uk-button-default uk-modal-close" type="button">Abbrechen</button>
                <button class="uk-button w-primary" type="submit">Einfügen</button>
            </div>
        </form>
    </div>
</div>
<script type="application/json" id="destination-group-choice-data"><?= json_encode(['libraries'=>$destinationLibraries, 'destinationGroups'=>array_keys($destinationGroups), 'restored'=>$restored], JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE) ?></script>
<script src="/assets/admin/offer-destination-group-choice.js?v=<?= hash_file('sha256', dirname(__DIR__,4).'/public/assets/admin/offer-destination-group-choice.js') ?>" defer></script>
