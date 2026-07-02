<?php
/** @var array<int,array<string,mixed>> $initialRelations */
/** @var array<string,string> $countryOptions */
/** @var bool $canSaveRoutes */

\page_start('Entfernungsberechnung', 'Europaweite Straßenentfernung anhand vollständiger Absender- und Empfängeradressen. Haupt- und Subadressen der Kunden sind per Livesuche verfügbar.');
?>
<link rel="stylesheet" href="/assets/admin/route-distance.css?v=1">
<div class="w-route-shell">
    <section class="w-route-hero">
        <div class="w-route-kicker"><span uk-icon="world"></span> Europaweites Routing</div>
        <h2>Straßenentfernung präzise berechnen</h2>
        <p>Absender aus der Kundendatenbank übernehmen, Zieladresse erfassen und die tatsächlich fahrbare Straßenroute berechnen. Jede Relation kann anschließend direkt beim ausgewählten Kunden gespeichert werden.</p>
        <div class="w-route-process">
            <span><b>1</b> Absender wählen</span>
            <span><b>2</b> Empfänger erfassen</span>
            <span><b>3</b> Route berechnen</span>
        </div>
    </section>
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
                    <section class="w-route-address-card" data-route-side="<?= e($side) ?>">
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
<script src="/assets/admin/route-distance.js?v=1" defer></script>
<?php \page_end(); ?>
