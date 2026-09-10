<?php declare(strict_types=1);
$selectedId=(int)($post['intermodal_connection_id'] ?? ($intermodalData['rail_connection']['id'] ?? 0));
$stored=$intermodalData['rail_connection'] ?? [];
$legacy = empty($stored['id']) && !empty($intermodalData['stops']['road_to_rail']['terminal_id']) && !empty($intermodalData['stops']['rail_to_road']['terminal_id']);
$availableIds=array_column($connections,'id');
$choices=$connections;
if (!empty($stored['id'])) {
    // The saved option always describes the saved snapshot, even after catalog updates.
    $choices=array_values(array_filter($choices,static fn($c)=>(int)$c['id']!==(int)$stored['id']));
    array_unshift($choices,['id'=>$stored['id'],'name'=>$stored['name'].' (gespeichert)','terminals'=>$stored['terminals']]);
}
?>
<div class="uk-width-1-1" data-intermodal-form>
<input type="hidden" name="intermodal_form_present" value="1">
<input type="hidden" name="intermodal_map_setting_present" value="1">
<div class="uk-grid-small" uk-grid>
    <div class="uk-width-1-2@m"><label>Titel</label><input class="uk-input" name="intermodal_title" value="<?= e($intermodalData['title']) ?>"></div>
    <div class="uk-width-1-2@m"><label>Kurzbeschreibung</label><input class="uk-input" name="intermodal_description" value="<?= e($intermodalData['description']) ?>"></div>
    <div class="uk-width-1-1"><label>Bahnverbindung *</label><select class="uk-select" name="intermodal_connection_id" required data-intermodal-connection><option value="">Bitte auswählen</option>
        <?php if ($legacy): ?><option value="0"<?= $selectedId===0?' selected':'' ?> data-terminals="<?= e(json_encode([$intermodalData['stops']['road_to_rail'],$intermodalData['stops']['rail_to_road']],JSON_UNESCAPED_UNICODE)) ?>">Bestehende Terminals beibehalten · Schienenverlauf noch ungeprüft</option><?php endif; ?>
        <?php foreach ($choices as $choice): ?><option value="<?= (int)$choice['id'] ?>"<?= $selectedId===(int)$choice['id']?' selected':'' ?> data-terminals="<?= e(json_encode($choice['terminals'],JSON_UNESCAPED_UNICODE)) ?>"><?= e($choice['name'].' · '.implode(' → ',array_column($choice['terminals'],'name'))) ?></option><?php endforeach; ?>
    </select>
    <?php if (!$connections): ?><p class="uk-alert-warning">Es sind keine neuen geprüften Bahnverbindungen verfügbar. Die Verbindungen werden unter Einstellungen → Intermodal gepflegt.</p><?php endif; ?>
    <?php if (!empty($stored['id']) && in_array((int)$stored['id'],$availableIds,true)): ?><label class="uk-margin-small-top"><input type="checkbox" class="uk-checkbox" name="intermodal_refresh_connection" value="1"> Aktuelle Streckenfassung beim Speichern übernehmen</label><?php endif; ?>
    <p class="w-small w-muted">Abgangs-, Ziel- und Zwischenterminals ergeben sich aus der gewählten Verbindung. Änderungen werden mit „Baustein speichern“ übernommen.</p></div>
    <?php foreach (['pickup'=>'1. Ladestelle · Vorlauf Straße','road_to_rail'=>'2. Ladestelle Bahnterminal','rail_to_road'=>'3. Zielterminal Bahn','delivery'=>'4. Abladeort · Nachlauf Straße'] as $type=>$headline): $station=$intermodalData['stops'][$type]; ?>
    <?php if (in_array($type,['pickup','delivery'],true)): ?>
    <div class="uk-width-1-1"><section class="w-form-section" data-intermodal-address="<?= e($type) ?>">
        <h3 class="w-section-title"><?= e($headline) ?></h3>
        <label>Adresse suchen</label><div class="uk-grid-small" uk-grid><div class="uk-width-expand"><input class="uk-input" data-address-search placeholder="Straße, Ort oder Unternehmen"></div><div class="uk-width-auto"><button class="uk-button uk-button-default" type="button" data-address-search-button>Suchen</button></div></div>
        <div data-address-results aria-live="polite"></div>
        <div class="uk-grid-small uk-margin-small-top" uk-grid>
            <?php foreach (['name'=>'Firma / Bezeichnung','street'=>'Straße','zip'=>'PLZ','city'=>'Ort'] as $field=>$label): ?>
            <div class="<?= $field==='zip'?'uk-width-1-4@m':'uk-width-1-2@m' ?>"><label><?= e($label) ?></label><input class="uk-input" data-address-field="<?= e($field) ?>" name="intermodal_<?= e($type.'_'.$field) ?>" value="<?= e($station[$field]) ?>"></div>
            <?php endforeach; ?>
            <div class="uk-width-1-4@m"><label>Land</label><select class="uk-select" data-address-field="country" name="intermodal_<?= e($type) ?>_country">
                <?php foreach ($countries as $code=>$label): ?><option value="<?= e($code) ?>"<?= selected($station['country'],$code) ?>><?= e($label) ?></option><?php endforeach; ?>
            </select></div>
            <div class="uk-width-1-1"><label>Hinweis</label><input class="uk-input" name="intermodal_<?= e($type) ?>_notes" value="<?= e($station['notes']) ?>"></div>
        </div>
    </section></div>
    <?php else: ?>
    <div class="uk-width-1-2@m"><section class="w-form-section"><h3 class="w-section-title"><?= e($headline) ?></h3><div data-terminal-summary="<?= e($type) ?>"></div><label class="uk-margin-small-top">Hinweis</label><input class="uk-input" name="intermodal_<?= e($type) ?>_notes" value="<?= e($station['notes']) ?>"></section></div>
    <?php endif; endforeach; ?>
    <div class="uk-width-1-1"><div data-intermodal-itinerary class="uk-alert-primary"></div></div>
    <div class="uk-width-1-1"><label><input class="uk-checkbox" type="checkbox" name="intermodal_show_map_pdf" value="1"<?= !empty($intermodalData['show_map_pdf'])?' checked':'' ?>> Karte im PDF anzeigen</label><p class="w-small w-muted">Ohne Karte werden die Stationen und die Bahnverbindung weiterhin angedruckt. Die Kartenvorschau zeigt den zuletzt gespeicherten Stand.</p></div>
    <div class="uk-width-1-1"><h3 class="w-section-title">Kartenvorschau</h3><?= \App\Services\IntermodalRenderer::leafletPreviewHtml($intermodalData) ?></div>
</div></div>
<script src="/assets/admin/intermodal-form.js?v=1" defer></script>
