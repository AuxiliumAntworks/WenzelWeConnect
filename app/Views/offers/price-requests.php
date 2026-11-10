<?php

\page_start('Preisanfragen', 'Tagespreise aus Frachtkosten Spot: Teilladung/Stückgut/Komplettladung-Anfragen an die Disposition.');
\alert_saved();
echo '<link rel="stylesheet" href="/assets/admin/price-request-conversation.css?v=3">';
if (!empty($conversationStatusLoadError)) {
    echo '<div class="uk-alert-warning" role="alert">Der Rückfragestatus konnte nicht geladen werden. Bitte die Übersicht erneut laden.</div>';
}
if (isset($_GET['deleted'])) {
    echo '<div class="uk-alert-success" uk-alert>Preisanfrage wurde gelöscht.</div>';
}
if (isset($_GET['delete_missing'])) {
    echo '<div class="uk-alert-warning" uk-alert>Preisanfrage wurde nicht gefunden oder war bereits gelöscht.</div>';
}
echo '<div class="w-actionbar"><div><h2 class="w-card-title uk-margin-remove">Preisanfragen</h2><p class="w-card-subtitle uk-margin-small-top">Dispositionstabelle für Tagespreise. Preisanfragen können ohne Angebot erstellt und später in den Baustein Frachtpreise SPOT übernommen werden.</p></div><div class="w-actions">'.(\App\Tenancy\TenantPriceRequestAccess::display('create') ? '<a class="uk-button w-primary" href="/system/offers/price-requests/create"><span uk-icon="plus-circle"></span> Neue Preisanfrage</a>' : '').'<a class="uk-button uk-button-default" href="/system/offers?scope=mine"><span uk-icon="file-text"></span> Angebote</a></div></div>';
echo '<form method="get" class="uk-card uk-card-default uk-card-body w-card uk-margin-bottom"><div class="uk-grid-small uk-flex-bottom" uk-grid><div class="uk-width-expand@m"><label>Suche</label><input class="uk-input" name="q" value="'.e($search).'" placeholder="Kunde, Angebot, PLZ, Titel"></div><div class="uk-width-1-5@m"><label>Status</label><select class="uk-select" name="status"><option value="">Alle</option>';
foreach ($statusOptions as $key => $label) {
    echo '<option value="'.e($key).'"'.selected($status, $key).'>'.e($label).'</option>';
}
echo '</select></div><div class="uk-width-1-6@m"><label>Art</label><select class="uk-select" name="type"><option value="">Alle</option><option value="ltl"'.selected($type, 'ltl').'>Teilladung</option><option value="piecegut"'.selected($type, 'piecegut').'>Stückgut</option><option value="ftl"'.selected($type, 'ftl').'>Komplettladung</option></select></div><div class="uk-width-auto"><button class="uk-button w-primary"><span uk-icon="search"></span> Filtern</button></div><div class="uk-width-auto"><a class="uk-button uk-button-default" href="/system/offers/price-requests?_filter_reset=1" data-filter-reset="true"><span uk-icon="refresh"></span> Zurücksetzen</a></div></div></form>';
echo '<div class="w-spot-request-list">';
foreach ($requests as $request) {
    $request['conversation_status'] = !empty($conversationStatusLoadError) ? null : ($conversationStatuses[(int)$request['id']] ?? null);
    echo \App\Services\SpotPriceRequestRenderer::listCardHtml($request);
}
if (!$requests) {
    echo '<div class="uk-card uk-card-default uk-card-body w-card"><div class="w-empty">Keine Preisanfragen gefunden.</div></div>';
}
echo '</div>';
\page_end();
