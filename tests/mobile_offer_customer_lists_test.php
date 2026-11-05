<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$offerView = (string)file_get_contents($root.'/app/Views/offers/index.php').(string)file_get_contents($root.'/app/Views/offers/list-table.php');
$customerView = (string)file_get_contents($root.'/app/Views/customers/index.php');
$css = (string)file_get_contents($root.'/public/assets/admin/mobile-entity-lists.css');

foreach ([$offerView, $customerView] as $view) {
    foreach (['mobile-entity-lists.css?v=', 'w-entity-mobile-list-card', 'w-entity-mobile-list', 'w-mobile-list-secondary-cell', 'w-mobile-list-action-cell'] as $needle) {
        if (!str_contains($view, $needle)) {
            throw new RuntimeException('Mobile Listenstruktur fehlt: '.$needle);
        }
    }
    if (str_contains($view, 'mobile-entity-lists.js')) {
        throw new RuntimeException('Mobile Filter dürfen nicht mehr von JavaScript abhängen');
    }
}

foreach (['<details class="wc-accordion"', 'offersSearchFilters', 'wc-accordion__summary', 'wc-accordion__body'] as $needle) {
    if (!str_contains($offerView, $needle)) {
        throw new RuntimeException('Native Angebotssuche fehlt: '.$needle);
    }
}
foreach (['<details class="wc-accordion"', 'customerSearchFilters', 'wc-accordion__summary', 'wc-accordion__body'] as $needle) {
    if (!str_contains($customerView, $needle)) {
        throw new RuntimeException('Native Kundensuche fehlt: '.$needle);
    }
}

foreach (['w-mobile-offer-summary', 'w-mobile-offer-card-link', 'w-mobile-offer-heading', 'w-mobile-offer-quick-actions', 'w-mobile-offer-quick-action', 'w-mobile-offer-context', 'w-mobile-offer-dates', 'w-mobile-offer-team', 'w-mobile-offer-team__roster', 'w-mobile-offer-approval-action', 'w-mobile-offer-number', 'w-mobile-offer-customer-number', '$offerDescriptionLine', 'Freigabe prüfen', 'aria-label="Angebot öffnen"', 'aria-label="PDF öffnen"', 'aria-label="Angebot bearbeiten"', "date('d.m.y'"] as $needle) {
    if (!str_contains($offerView, $needle)) {
        throw new RuntimeException('Mobile Angebotszusammenfassung fehlt: '.$needle);
    }
}

foreach (['w-mobile-customer-summary', 'w-mobile-list-summary__tags', 'Kundenbetreuer', 'Angelegt am', 'SN/TL'] as $needle) {
    if (!str_contains($customerView, $needle)) {
        throw new RuntimeException('Mobile Kundenzusammenfassung fehlt: '.$needle);
    }
}

foreach (['w-customer-search', 'w-customer-list-card', 'w-customer-list-table', 'w-customer-name-cell'] as $needle) {
    if (!str_contains($customerView, $needle)) {
        throw new RuntimeException('Desktop-Struktur der Kundenliste fehlt: '.$needle);
    }
}
if (str_contains($customerView, 'w-customer-list-toolbar__heading') || str_contains($customerView, 'Kundenbestand gezielt eingrenzen')) {
    throw new RuntimeException('Die Desktop-Kundenliste darf keine zusätzliche Filterüberschrift ausgeben.');
}
if (str_contains($customerView, '<td class="uk-table-link"')) {
    throw new RuntimeException('Die Kundenzelle darf ihr Desktop-Padding nicht über uk-table-link verlieren.');
}

foreach (['@media (max-width: 760px)', '@media (max-width: 350px)', '.w-mobile-list-filter-toggle', 'overflow-x: auto', 'min-height: 42px', 'table.w-entity-mobile-list thead', 'table.w-entity-mobile-list tbody', '.w-mobile-list-summary__facts', '.w-mobile-offer-card-link', '.w-mobile-offer-heading', '.w-mobile-offer-quick-action', '.w-mobile-offer-project', '.w-mobile-offer-context', '.w-mobile-offer-dates__line', '.w-mobile-offer-team__roster', '.w-mobile-offer-team__avatars .wc-owner-avatar', '.w-mobile-offer-approval-action', 'display: contents'] as $needle) {
    if (!str_contains($css, $needle)) {
        throw new RuntimeException('Mobile Listenformatierung fehlt: '.$needle);
    }
}

foreach (['.w-actionbar.w-offers-actionbar.w-mobile-list-toolbar', '.w-mobile-list-filter-control:checked + .w-mobile-list-filter-toggle', '.w-actionbar.w-offers-actionbar.w-mobile-list-toolbar .w-mobile-list-filter-control:checked ~ .w-mobile-list-filters', '.w-mobile-list-filter-control:focus-visible'] as $needle) {
    if (!str_contains($css, $needle)) {
        throw new RuntimeException('Native mobile Filtersteuerung fehlt: '.$needle);
    }
}

foreach (['@media (min-width: 761px)', '.w-actionbar.w-customer-list-toolbar', 'display: flex!important;', '.w-customer-list-table th.w-customer-name-cell'] as $needle) {
    if (!str_contains($css, $needle)) {
        throw new RuntimeException('Desktop-Layout der Kundenliste fehlt: '.$needle);
    }
}

echo "mobile offer/customer lists test passed\n";
