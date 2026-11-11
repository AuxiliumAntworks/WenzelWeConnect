<?php
// Nutzerauftrag 10.11.2026: „Vorlage einfügen“ wahlweise in eine vorhandene oder mit neuen Leistungsgruppen.
use App\Services\OfferServiceGroupPolicy;
$restored = [];
foreach (['template_group_choice','group_id'] as $field) {
    $restored[$field] = $serviceGroupForms?->value('template', $field);
}
?>
<div id="offer-template-group-choice" uk-modal="esc-close: true; bg-close: false" role="dialog" aria-modal="true" aria-labelledby="template-choice-title">
    <div class="uk-modal-dialog uk-modal-body">
        <button class="uk-modal-close-default" type="button" uk-close aria-label="Abbrechen"></button>
        <h2 class="uk-modal-title" id="template-choice-title">Vorlage einfügen</h2>
        <p>Das Angebot enthält bereits Leistungsgruppen. Soll die Vorlage in eine vorhandene Leistungsgruppe oder mit neuer Leistungsgruppe eingefügt werden? Vorhandene Bausteine werden nicht ersetzt.</p>
        <form id="template-group-choice-form">
            <fieldset class="uk-fieldset">
                <legend class="uk-form-label">Leistungsgruppe</legend>
                <label class="uk-display-block uk-padding-small"><input class="uk-radio" type="radio" name="template_group_choice" value="existing" required checked> In vorhandene Leistungsgruppe einfügen</label>
                <label class="uk-display-block uk-padding-small"><input class="uk-radio" type="radio" name="template_group_choice" value="new" required> Mit neuer Leistungsgruppe einfügen</label>
            </fieldset>
            <div class="wc-form-grid uk-margin-top" data-template-existing>
                <div class="wc-field wc-form-grid__full">
                    <label for="template-existing-group">Vorhandene Leistungsgruppe</label>
                    <select class="uk-select" id="template-existing-group" name="group_id" required>
                        <option value="">Bitte auswählen</option>
                        <?php foreach (($serviceGroupUi['targets'] ?? $serviceGroupUi['groups']) as $group): ?>
                        <option value="<?= (int)$group['id'] ?>"<?= OfferServiceGroupPolicy::isLegacyGroup($group) ? ' data-legacy-group="1"' : '' ?>><?= e(($serviceGroupMarkers[(int)$group['id']]['text'] ?? '').' · '.$group['title']) ?></option>
                        <?php endforeach ?>
                    </select>
                    <div><div id="template-existing-group-error" class="w-small uk-text-danger" hidden></div><div class="w-small w-muted">Alle Bausteine der Vorlage werden in diese Leistungsgruppe eingefügt. Passt ein Baustein nicht zur Leistung der Gruppe, wird nichts eingefügt.</div></div>
                </div>
            </div>
            <div class="uk-margin-top w-table-actions uk-flex-right">
                <button class="uk-button uk-button-default uk-modal-close" type="button">Abbrechen</button>
                <button class="uk-button w-primary" type="submit">Einfügen</button>
            </div>
        </form>
    </div>
</div>
<script type="application/json" id="template-group-choice-data"><?= json_encode(['restored'=>$restored], JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE) ?></script>
<script src="/assets/admin/offer-template-group-choice.js?v=<?= hash_file('sha256', dirname(__DIR__,4).'/public/assets/admin/offer-template-group-choice.js') ?>" defer></script>
