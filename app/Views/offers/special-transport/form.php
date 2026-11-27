<?php declare(strict_types=1);
/*
 * Angebotsbaustein „Projekt- u. Sondertransporte“ (Nutzerauftrag 26.11.2026). Muster wie Intermodal: Section je
 * fachlichem Bereich, ein wc-accordion je Transport, wc-form-grid/wc-field, Editor.js mit Variablen.
 * Variablen: $specialTransportData, $specialTransportError, $specialTransportErrorField, $specialTransportCustomerId,
 * $countryOptions.
 */
use App\Services\SpecialTransportOfferService as Service;

$data = is_array($specialTransportData ?? null) ? $specialTransportData : Service::effectiveData([]);
$error = (string)($specialTransportError ?? '');
$errorField = (string)($specialTransportErrorField ?? '');
$countries = is_array($countryOptions ?? null) ? $countryOptions : [];
// Aktueller Katalog der Bausteinvorlage (Einstellungen) für „Bausteinstandard ohne Preise laden“.
$libraryCatalog = is_array($specialTransportLibraryCatalog ?? null) ? $specialTransportLibraryCatalog : ($data['catalog'] ?? Service::defaultCatalog());
$transports = $data['transports'];
$hasStored = $transports !== [];
if (!$hasStored) { $transports = [Service::emptyTransport()]; }
$view = new \App\Views\ViewRenderer();
$asset = static fn(string $file): string => '/assets/admin/'.$file.'?v='.substr(hash_file('sha256', dirname(__DIR__, 4).'/public/assets/admin/'.$file) ?: '', 0, 12);
$errorIndex = preg_match('/^special_transport_transports\[(\d+)\]/', $errorField, $match) ? (int)$match[1] : -1;
$transportArgs = static fn(string $index, array $transport, bool $open, string $field, string $message): array => ['index' => $index, 'transport' => $transport, 'open' => $open, 'errorField' => $field, 'error' => $message, 'countryOptions' => $countries];
?>
<link rel="stylesheet" href="<?= e($asset('special-transport.css')) ?>">
<div class="uk-width-1-1 wc-stack wc-stack--vertical" data-special-transport-form data-special-transport-customer="<?= (int)($specialTransportCustomerId ?? 0) ?>">
    <input type="hidden" name="special_transport_present" value="1">
    <?php if ($error !== ''): ?><div class="uk-alert-danger" role="alert" id="specialTransportError" data-special-transport-error><?= e($error) ?></div><?php endif; ?>
    <section class="wc-section" aria-labelledby="specialTransportsHeading">
        <header class="wc-section__header">
            <div class="wc-section__heading"><h3 class="wc-section__title" id="specialTransportsHeading">Transporte</h3><p class="wc-section__subtitle">Je Transport Lade- und Entladestelle, Transportgut und Preis</p></div>
            <button type="button" class="uk-button uk-button-default uk-button-small" data-special-transport-add><span uk-icon="plus" aria-hidden="true"></span> Transport hinzufügen</button>
        </header>
        <div class="wc-section__body">
            <div class="wc-accordion-list" data-special-transport-list>
                <?php foreach (array_values($transports) as $i => $transport): ?>
                <?= $view->render('offers/special-transport/transport', $transportArgs((string)$i, $transport, !$hasStored || $i === $errorIndex, $errorField, $error)) ?>
                <?php endforeach; ?>
            </div>
            <template data-special-transport-template><?= $view->render('offers/special-transport/transport', $transportArgs('__INDEX__', Service::emptyTransport(), true, '', '')) ?></template>
        </div>
    </section>
    <?php foreach (array_keys(Service::LISTS) as $list): ?>
    <?= $view->render('offers/special-transport/items', ['list' => $list, 'items' => $data[$list], 'name' => 'special_transport_'.$list, 'catalog' => false, 'units' => $libraryCatalog['units'] ?? $data['catalog']['units'] ?? Service::defaultUnits(), 'libraryItems' => $libraryCatalog[$list] ?? [], 'errorField' => $errorField, 'error' => $error]) ?>
    <?php endforeach; ?>
    <script src="<?= e($asset('special-transport.js')) ?>"></script>
</div>
