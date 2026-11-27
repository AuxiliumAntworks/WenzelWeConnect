<?php declare(strict_types=1);
/*
 * Abschnitt einer Liste „inkludiert / nicht inkludiert“ für Angebot und Katalog (Einstellungsseite).
 * Variablen: $list, $items, $name (Feldpräfix), $catalog (bool), $units (Einheitenliste), $libraryItems (aktueller Katalog, nur
 * Angebot: „Bausteinstandard ohne Preise laden“), $errorField, $error.
 */
use App\Services\SpecialTransportOfferService as Service;

$view = new \App\Views\ViewRenderer();
$catalog = !empty($catalog);
$headingId = 'specialTransport'.($catalog ? 'Catalog' : '').ucfirst($list).'Heading';
$units = is_array($units ?? null) ? $units : Service::defaultUnits();
$rowArgs = static fn(string $row, array $item): array => ['name' => $name, 'row' => $row, 'item' => $item, 'catalog' => $catalog, 'units' => $units, 'errorField' => $errorField ?? '', 'error' => $error ?? ''];
?>
<section class="wc-section" aria-labelledby="<?= e($headingId) ?>" data-special-transport-items="<?= e($list) ?>">
    <header class="wc-section__header">
        <div class="wc-section__heading"><h3 class="wc-section__title" id="<?= e($headingId) ?>"><?= e(Service::LISTS[$list]) ?></h3><p class="wc-section__subtitle"><?= $catalog ? 'Katalog für neue Bausteine, gilt für alle Mandanten' : 'Gilt für alle Transporte dieses Bausteins' ?></p></div>
        <div class="wc-actions">
            <?php if (!$catalog && isset($libraryItems)): ?><button type="button" class="uk-button uk-button-default uk-button-small" data-special-transport-reload-items title="Punkte aus dem aktuellen Katalog übernehmen; eingetragene Aufpreise und eigene Punkte bleiben erhalten" uk-tooltip><span uk-icon="refresh" aria-hidden="true"></span> Bausteinstandard ohne Preise laden</button><?php endif; ?>
            <button type="button" class="uk-button uk-button-default uk-button-small" data-special-transport-add-item><span uk-icon="plus" aria-hidden="true"></span> <?= $catalog ? 'Punkt hinzufügen' : 'Eigenen Punkt hinzufügen' ?></button>
        </div>
    </header>
    <div class="wc-section__body">
        <div class="wc-accordion-list w-special-transport-entries" data-special-transport-item-rows>
            <?php foreach (array_values($items) as $r => $item): ?><?= $view->render('offers/special-transport/item-row', $rowArgs((string)$r, $item)) ?><?php endforeach; ?>
        </div>
        <p class="w-small w-muted" data-special-transport-items-empty<?= $items ? ' hidden' : '' ?>>Keine Punkte.</p>
        <?php // Sortieren wie Zusatzleistungen (gemeinsame Komponente, einmal je Seite geladen). ?>
        <script src="/assets/admin/accordion-sort.js?v=<?= e(substr(hash_file('sha256', dirname(__DIR__, 4).'/public/assets/admin/accordion-sort.js') ?: '', 0, 16)) ?>"></script>
        <?php if (!$catalog && isset($libraryItems)): ?>
        <?php // Nutzerauftrag 26.11.2026: aktueller Katalogstand für „Bausteinstandard ohne Preise laden“ (wird erst beim Speichern übernommen). ?>
        <template data-special-transport-library-template><?php foreach (array_values($libraryItems) as $libraryItem): ?><?= $view->render('offers/special-transport/item-row', ['collapsed' => true] + $rowArgs('__ROW__', $libraryItem + ['custom' => false])) ?><?php endforeach; ?></template>
        <?php endif; ?>
        <template data-special-transport-item-template><?= $view->render('offers/special-transport/item-row', $rowArgs('__ROW__', Service::emptyItem(!$catalog))) ?></template>
    </div>
</section>
