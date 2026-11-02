<?php
/** @var array<int,array<string,mixed>> $initialRelations */
/** @var array<string,string> $countryOptions */
/** @var bool $canSaveRoutes */

\page_back_action('/system', 'Zurück zur Übersicht');
\page_start('Entfernungsberechnung');
?>
<link rel="stylesheet" href="/assets/admin/route-distance.css?v=1">
<div class="w-route-shell">
    <div class="w-route-summary" id="routeDistanceSummary">
        <div><span>Gesamtsumme aller berechneten Relationen</span><strong id="routeDistanceTotal">0,0 km</strong></div>
        <span id="routeDistanceCount">0 Relationen</span>
    </div>
    <div id="routeRelations"></div>
    <div class="w-route-add">
        <button type="button" class="uk-button uk-button-default" id="routeAddRelation"><span uk-icon="plus-circle"></span> Weitere Relation hinzufügen</button>
    </div>
</div>
<template id="routeRelationTemplate">
    <article class="w-route-relation" data-route-relation>
        <header class="w-route-relation-head">
            <div class="w-route-relation-title">
                <div class="w-route-relation-number" data-route-number>1</div>
                <div><strong>Relation</strong><span>Absender → Empfänger</span></div>
            </div>
            <button type="button" class="uk-button uk-button-text" data-route-remove><span uk-icon="trash"></span> Entfernen</button>
        </header>
        <div class="w-route-relation-body">
            <div class="w-route-address-grid">
                <?php foreach (['sender' => 'Absender', 'recipient' => 'Empfänger'] as $side => $label): ?>
                    <?php if ($side === 'recipient'): ?>
                        <div class="w-route-arrow"><span uk-icon="arrow-right"></span></div>
                    <?php endif; ?>
                    <section class="w-route-address-section" data-route-side="<?= e($side) ?>">
                        <h3><span uk-icon="<?= $side === 'sender' ? 'location' : 'home' ?>"></span> <?= e($label) ?></h3>
                        <div class="w-route-live">
                            <input class="uk-input" type="search" data-route-search placeholder="Kunde, Kundennummer, Adresse, PLZ oder Ort suchen ..." autocomplete="off">
                            <span class="w-route-live-icon" uk-icon="search"></span>
                            <div class="w-route-live-results" data-route-results></div>
                        </div>
                        <div class="w-route-selected" data-route-selected><span uk-icon="check"></span><span data-route-selected-text></span></div>
                        <input type="hidden" data-field="customer_id" value="0">
                        <input type="hidden" data-field="customer_address_id" value="0">
                        <input type="hidden" data-field="address_label" value="">
                        <div class="w-route-field-grid">
                            <div class="is-wide"><label>Unternehmen / Bezeichnung</label><input class="uk-input" data-field="company"></div>
                            <div class="is-wide"><label>Straße und Hausnummer</label><input class="uk-input" data-field="street" required></div>
                            <div><label>PLZ</label><input class="uk-input" data-field="zip" required></div>
                            <div><label>Ort</label><input class="uk-input" data-field="city" required></div>
                            <div class="is-wide">
                                <label>Land</label>
                                <select class="uk-select" data-field="country_code" required>
                                    <?php foreach ($countryOptions as $code => $countryLabel): ?>
                                        <?php
                                        $displayLabel = trim((string)$countryLabel);
                                        if (!preg_match('/\('.preg_quote((string)$code, '/').'\)$/i', $displayLabel)) {
                                            $displayLabel .= ' ('.(string)$code.')';
                                        }
                                        ?>
                                        <option value="<?= e((string)$code) ?>"><?= e($displayLabel) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </section>
                <?php endforeach; ?>
            </div>
            <?php require __DIR__.'/toll-vehicle.php'; ?>
            <div class="w-route-actions">
                <div class="w-route-actions-main">
                    <button type="button" class="uk-button w-primary" data-route-calculate><span uk-icon="world"></span> Straßenentfernung berechnen</button>
                    <button type="button" class="uk-button uk-button-default" data-route-swap><span uk-icon="refresh"></span> Absender und Empfänger tauschen</button>
                </div>
                <div class="w-route-status" data-route-status></div>
            </div>
            <div class="w-route-result" data-route-result>
                <div class="w-route-result-grid">
                    <div><h4 data-result-title>Route berechnet</h4><div class="w-route-result-route" data-result-route></div></div>
                    <div class="w-route-kpi"><strong data-result-distance>—</strong><span>Straßenentfernung</span></div>
                    <div class="w-route-kpi"><strong data-result-duration>—</strong><span>Richtwert Fahrzeit</span></div>
                </div>
                <div data-route-breakdown hidden class="uk-margin-top">
                    <h4>Entfernung nach Land und belgischem Mautgebiet</h4>
                    <p class="w-small" data-route-breakdown-message></p>
                    <div class="uk-overflow-auto"><table class="uk-table uk-table-small uk-table-divider uk-light"><thead><tr><th>Land / Mautgebiet</th><th class="uk-text-right">Entfernung</th></tr></thead><tbody data-route-breakdown-rows></tbody></table></div>
                    <p class="w-small" data-route-geodata-note></p>
                    <p class="w-small">Geodaten: © <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener" class="uk-link-text">OpenStreetMap-Mitwirkende</a>, Extrakte von <a href="https://openstreetdata.org/" target="_blank" rel="noopener" class="uk-link-text">OpenStreetData</a> und <a href="https://download.bbbike.org/osm/bbbike/Bruessel/" target="_blank" rel="noopener" class="uk-link-text">BBBike</a>; belgische Grenzen: <a href="https://financien.belgium.be/nl/experten-partners/open-patrimoniumdata/datasets/administratieve-eenheden" target="_blank" rel="noopener" class="uk-link-text">FOD Financiën / CadGIS (CC BY 4.0)</a>.</p>
                </div>
                <div data-toll-network hidden class="uk-margin-top">
                    <h4>Straßenabschnitte nach Mautstatus · Teilprüfung</h4>
                    <p class="w-small" data-toll-network-message></p>
                    <p data-toll-network-summary></p>
                    <div class="uk-overflow-auto"><table class="uk-table uk-table-small uk-table-divider uk-light"><thead><tr><th>Straßenabschnitt</th><th class="uk-text-right">Entfernung</th></tr></thead><tbody data-toll-network-rows></tbody></table></div>
                    <p class="w-small" data-toll-network-sources></p>
                    <p class="w-small">Straßengeometrie: © <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener" class="uk-link-text">OpenStreetMap-Mitwirkende</a>, Extrakte von <a href="https://download.geofabrik.de/" target="_blank" rel="noopener" class="uk-link-text">Geofabrik</a> (ODbL). Registerabgleich: Digitaal Vlaanderen (Wegenregister), Agentschap Wegen en Verkeer und Rijkswaterstaat/PDOK (NWB). Ergänzender Mautnetznachweis: NDW/RDW (2026). Nulltarif bezeichnet die streckenbezogene Kilometermaut; andere Pflichten bleiben bestehen. Die Zuordnung zum Mautnetz berücksichtigt noch keine Fahrzeugbefreiung oder Tarifberechnung.</p>
                </div>
                <div data-result-warnings></div>
                <div class="w-route-save-row">
                    <input class="uk-input" data-route-name placeholder="Routenbezeichnung, z. B. Standardroute Hamburg">
                    <button type="button" class="uk-button w-primary" data-route-save<?= $canSaveRoutes ? '' : ' disabled' ?>><span uk-icon="database"></span> Beim Kunden speichern</button>
                </div>
                <div class="w-small" data-save-hint></div>
            </div>
        </div>
    </article>
</template>
<script>
window.wenzelRouteDistance = {
    csrf: <?= json_encode(csrf_token(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
    initialRelations: <?= json_encode($initialRelations, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
    canSave: <?= $canSaveRoutes ? 'true' : 'false' ?>
};
</script>
<script src="/assets/admin/route-distance.js?v=<?= e(substr(hash_file('sha256', dirname(__DIR__,3).'/public/assets/admin/route-distance.js'),0,16)) ?>" defer></script>
<?php \page_end(); ?>
