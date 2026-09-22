<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$service = file_get_contents($root.'/app/Services/OfferLogisticsReuseService.php');
$controller = file_get_contents($root.'/app/Http/Controller/OfferController.php');
$routes = file_get_contents($root.'/app/Http/routes.php');
$show = file_get_contents($root.'/app/Views/offers/show.php');
$locked = file_get_contents($root.'/app/Views/offers/edit-locked.php');
$view = file_get_contents($root.'/app/Views/offers/reuse-logistics.php');

foreach (compact('service','controller','routes','show','locked','view') as $name => $content) {
    if ($content === false) {
        throw new RuntimeException('Datei für Logistikübernahme fehlt: '.$name);
    }
}

foreach (['function targets', 'function importInto', 'OfferEditLockService::isLocked', 'assertOfferBlocksAllowed', 'logistics_container', 'parentAreaForChild', 'copyFreightSnapshots', 'offer_freight_tariff_lines', 'offer_freight_matrices', 'offer_freight_matrix_rows', 'offer_freight_matrix_cells', 'offer_freight_price_adjustments', 'source_offer_line_id', 'beginTransaction()', 'rollBack()'] as $needle) {
    if (!str_contains($service, $needle)) {
        throw new RuntimeException('Logistikübernahme ist unvollständig: '.$needle);
    }
}
$schemaPreparation = strpos($service, 'OfferCompanyService::ensureSchema($pdo)');
$transactionStart = strpos($service, '$pdo->beginTransaction()');
if ($schemaPreparation === false || $transactionStart === false || $schemaPreparation > $transactionStart) {
    throw new RuntimeException('Schema- und Gesellschaftsprüfung müssen vor der Kopiertransaktion liegen.');
}
if (str_contains($service, 'reserve_offer_number')) {
    throw new RuntimeException('Der Import darf keine neue Angebotsnummer erzeugen.');
}
foreach (["get('/system/offers/reuse-logistics'", "post('/system/offers/reuse-logistics'", "get('/system/offers/reuse-logistics-targets'", "'offers.edit'"] as $needle) {
    if (!str_contains($routes, $needle)) {
        throw new RuntimeException('Deklarative Route/Berechtigung fehlt: '.$needle);
    }
}
if (!str_contains($controller, 'function reuseLogistics') || !str_contains($controller, 'function reuseLogisticsTargets') || !str_contains($controller, 'importInto')) {
    throw new RuntimeException('Controller-Aktion für Logistikübernahme fehlt.');
}
if (!str_contains($show, 'Logistik für anderen Kunden') || !str_contains($locked, 'Logistik für anderen Kunden')) {
    throw new RuntimeException('Aktion ist bei offenen/gesperrten Angeboten nicht erreichbar.');
}
foreach (['customer-search', 'reuse-logistics-targets', 'customer_id', 'target_offer_id', 'unabhängige Kopie', 'Ausgangsangebot bleibt unverändert', 'In Zielangebot importieren'] as $needle) {
    if (!str_contains($view, $needle)) {
        throw new RuntimeException('Übernahmedialog ist unvollständig: '.$needle);
    }
}
if (!str_contains($show, 'logistics_imported') || !str_contains($show, 'Logistikdaten übernommen')) {
    throw new RuntimeException('Importbestätigung im Zielangebot fehlt.');
}

require_once $root.'/app/Services/OfferLogisticsReuseService.php';
$rewritten = \App\Services\OfferLogisticsReuseService::rewriteBlockData(
    '{"logistics_child_ids":[11,12,99],"nested":{"logistics_child_ids":[12]}}',
    [11 => 101, 12 => 102]
);
$decoded = json_decode($rewritten, true);
if (($decoded['logistics_child_ids'] ?? []) !== [101, 102] || ($decoded['nested']['logistics_child_ids'] ?? []) !== [102]) {
    throw new RuntimeException('Bausteinreferenzen werden beim Kopieren nicht korrekt neu zugeordnet.');
}

echo "offer logistics reuse test ok\n";
