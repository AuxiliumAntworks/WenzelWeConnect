<?php
declare(strict_types=1);

use App\Services\SpotPriceRequestRenderer;

page_start('Schnell-Preisanfrage suchen', 'Geeignete Tagespreis-Preisanfrage auswählen und direkt in den Frachtkosten-SPOT-Baustein übernehmen.');
$closeFallbackUrl = '/system/offers/block-edit/?offer_id='.$offerId.'&id='.$blockInstanceId;
?>
<link rel="stylesheet" href="/assets/admin/spot-price-request-search.css?v=1">
<div class="w-actionbar">
    <div>
        <h2 class="w-card-title uk-margin-remove">Schnell-Preisanfrage suchen</h2>
        <p class="w-card-subtitle uk-margin-small-top">Livesuche nach Kunde, Relation, PLZ, Preis, Anfrageart, Status oder Angebotsnummer. Mit <strong>Übernehmen</strong> wird die Anfrage in das Ursprungsangebot übernommen und dieses Fenster geschlossen.</p>
    </div>
    <div class="w-actions"><button type="button" class="uk-button uk-button-default" id="spotRequestClose" data-fallback-url="<?= e($closeFallbackUrl) ?>"><span uk-icon="close"></span> Fenster schließen</button></div>
</div>
<section class="w-spot-search-hero">
    <form method="get" action="/system/offers/price-requests/search-for-spot">
        <input type="hidden" name="offer_id" value="<?= (int)$offerId ?>">
        <input type="hidden" name="block_instance_id" value="<?= (int)$blockInstanceId ?>">
        <input type="hidden" name="popup" value="<?= (int)$popup ?>">
        <div class="w-spot-search-scopes" role="group" aria-label="Suchbereich">
            <button type="submit" name="scope" value="company" class="uk-button <?= $scope === 'company' ? 'w-primary' : 'uk-button-default' ?>" aria-pressed="<?= $scope === 'company' ? 'true' : 'false' ?>" <?= $customerId <= 0 ? 'disabled' : '' ?>>Nur dieses Unternehmen</button>
            <button type="submit" name="scope" value="all" class="uk-button <?= $scope === 'all' ? 'w-primary' : 'uk-button-default' ?>" aria-pressed="<?= $scope === 'all' ? 'true' : 'false' ?>">In allen Preisanfragen suchen</button>
        </div>
        <p class="w-small">
            <?php if ($customerId <= 0): ?>
                Dem Angebot ist kein Unternehmen zugeordnet. Es werden alle Preisanfragen durchsucht.
            <?php elseif ($scope === 'company'): ?>
                Preisanfragen für <strong><?= e($customerName !== '' ? $customerName : 'Unternehmen #'.$customerId) ?></strong>. Weitere Treffer finden Sie über „In allen Preisanfragen suchen“.
            <?php else: ?>
                Suche in allen Preisanfragen, unabhängig vom Unternehmen des Angebots.
            <?php endif; ?>
        </p>
        <div class="w-spot-search-toolbar">
            <div style="flex:1;min-width:0"><input class="uk-input w-spot-search-input" type="search" name="q" id="spotRequestLiveSearch" value="<?= e($query) ?>" autocomplete="off" aria-label="Preisanfragen durchsuchen" placeholder="Suchen: Kunde, PLZ, Relation, Preis, Stückgut, Teilladung, Komplettladung …"></div>
            <div class="w-spot-search-count" id="spotRequestLiveCount" aria-live="polite"><?= count($options) ?> Preisanfragen</div>
        </div>
    </form>
</section>
<div class="w-spot-search-list" id="spotRequestSearchList">
    <?php foreach ($options as $request): ?>
        <?= SpotPriceRequestRenderer::searchCardHtml($request, $offerId, $blockInstanceId) ?>
    <?php endforeach; ?>
</div>
<div class="w-empty w-spot-search-empty <?= !$options ? 'is-visible' : '' ?>" id="spotRequestSearchEmpty">
    <?= $scope === 'company' ? 'Keine passende Preisanfrage für dieses Unternehmen gefunden. Nutzen Sie „In allen Preisanfragen suchen“, um die Suche zu erweitern.' : 'Keine passende Schnell-Preisanfrage gefunden.' ?>
</div>
<script src="/assets/admin/spot-price-request-search.js?v=1" defer></script>
