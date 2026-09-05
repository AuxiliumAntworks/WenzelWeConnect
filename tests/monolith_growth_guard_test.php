<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$limits = [
    'public/index.php' => 23962,
    'app/Services/RouteHandlers/address0-bmd-import-process.php' => 44,
    'app/Services/RouteHandlers/build-check.php' => 105,
    'app/Services/RouteHandlers/customer-data-compare.php' => 121,
    'app/Services/RouteHandlers/debug-mode.php' => 37,
    'app/Services/RouteHandlers/device-pairing.php' => 135,
    'app/Services/RouteHandlers/help-article.php' => 47,
    'app/Services/RouteHandlers/help-asset.php' => 52,
    'app/Services/RouteHandlers/help-context.php' => 46,
    'app/Services/RouteHandlers/help.php' => 50,
    'app/Services/RouteHandlers/impersonate-stop.php' => 36,
    'app/Services/RouteHandlers/impersonate.php' => 67,
    'app/Services/RouteHandlers/improvement-suggestion-create.php' => 230,
    'app/Services/RouteHandlers/improvement-suggestion-screenshot.php' => 46,
    'app/Services/RouteHandlers/login-invite.php' => 81,
    'app/Services/RouteHandlers/logout.php' => 23,
    'app/Services/RouteHandlers/microsoft-login-callback.php' => 49,
    'app/Services/RouteHandlers/microsoft-login-start.php' => 39,
    'app/Services/RouteHandlers/monthly-vat-report.php' => 110,
    'app/Services/RouteHandlers/mssql-contacts-queue-worker.php' => 42,
    'app/Services/RouteHandlers/profile-microsoft-photo.php' => 27,
    'app/Services/RouteHandlers/profile.php' => 179,
    'app/Services/RouteHandlers/roles-edit.php' => 61,
    'app/Services/RouteHandlers/two-factor-redirect.php' => 25,
    'app/Services/RouteHandlers/users-edit.php' => 646,
    'app/Services/RouteHandlers/users-invite.php' => 52,
    'app/Services/RouteHandlers/users-reassign-records.php' => 134,
];

$fail = static function (string $message): never {
    fwrite(STDERR, $message."\n");
    exit(1);
};

foreach ($limits as $relative => $maximumLines) {
    $file = $root.'/'.$relative;
    if (!is_file($file)) { continue; } // Entfernen und Verkleinern ist ausdrücklich erlaubt.
    $lines = count(file($file, FILE_IGNORE_NEW_LINES));
    if ($lines > $maximumLines) {
        $fail($relative.' ist von '.$maximumLines.' auf '.$lines.' Zeilen gewachsen. Monolith-Erweiterungen sind untersagt.');
    }
}

$handlerDirectory = $root.'/app/Services/RouteHandlers';
$knownHandlers = array_keys(array_filter($limits, static fn(int $limit, string $path): bool => str_starts_with($path, 'app/Services/RouteHandlers/'), ARRAY_FILTER_USE_BOTH));
$actualHandlers = [];
foreach (glob($handlerDirectory.'/*.php') ?: [] as $file) {
    $actualHandlers[] = 'app/Services/RouteHandlers/'.basename($file);
}
$unknownHandlers = array_values(array_diff($actualHandlers, $knownHandlers));
if ($unknownHandlers) {
    $fail('Neue Übergangs-Handler sind untersagt: '.implode(', ', $unknownHandlers));
}

$frontController = (string)file_get_contents($root.'/public/index.php');
$tokens = token_get_all($frontController);
$braceDepth = 0;
foreach ($tokens as $index => $token) {
    if ($token === '{') { $braceDepth++; continue; }
    if ($token === '}') { $braceDepth--; continue; }
    if (!is_array($token) || $token[0] !== T_IF || $braceDepth !== 0) { continue; }

    $condition = '';
    for ($cursor = $index + 1, $count = count($tokens); $cursor < $count; $cursor++) {
        $part = $tokens[$cursor];
        $condition .= is_array($part) ? $part[1] : $part;
        if ($part === '{' || $part === ';') { break; }
    }
    if (preg_match('/\$path\b.*[\'\"]\/(?:admin|anfrage|request|cron|asset|newsletter|tender)\b/s', $condition)) {
        $fail('public/index.php enthält wieder einen fachlichen Top-Level-Route-Block.');
    }
}

foreach ([
    'app/Http/Controller/PublicRequestController.php',
    'app/Services/PublicRequestService.php',
    'app/Services/PublicRequestRepository.php',
    'app/Services/PublicRequestValidationService.php',
    'app/Services/PublicRequestVatService.php',
    'app/Services/PublicRequestMailService.php',
    'app/Views/public-request.php',
] as $relative) {
    if (!is_file($root.'/'.$relative)) { $fail('Extrahierter Public-Request-Baustein fehlt: '.$relative); }
}
foreach (['public-request.php', 'public-request-uid-check.php'] as $legacyHandler) {
    if (is_file($handlerDirectory.'/'.$legacyHandler)) { $fail('Entfernter Public-Request-Übergangs-Handler wurde wieder angelegt: '.$legacyHandler); }
}
if (is_file($handlerDirectory.'/address0-import-test.php')) {
    $fail('Der deaktivierte Address0-Testhandler darf nicht wieder angelegt werden.');
}
$routes = (string)file_get_contents($root.'/app/Http/routes.php');
if (str_contains($routes, '/admin/system/address0-import-test')) {
    $fail('Die dauerhaft deaktivierte Address0-Testroute darf nicht wieder registriert werden.');
}
if (str_contains($frontController, 'function wenzel_public_request_')) {
    $fail('Public-Request-Funktionen dürfen nicht in public/index.php zurückkehren.');
}
if (str_contains($frontController, 'function wenzel_tender_')) {
    $fail('Tender-Funktionen dürfen nicht in public/index.php zurückkehren.');
}
if (str_contains($frontController, 'function wenzel_spot_')) {
    $fail('Tagespreis-/Spot-Preisanfragefunktionen dürfen nicht in public/index.php zurückkehren.');
}
$freightSpotCallers = $frontController;
foreach ([
    'app/Services/OfferFreightSpotService.php',
    'app/Views/OfferFreightSpotRenderer.php',
    'app/Services/OfferBlockEditSaveService.php',
    'app/Services/OfferValidationService.php',
    'app/Services/SpotPriceRequestService.php',
    'app/Views/offers/block-edit.php',
] as $relative) {
    if (!is_file($root.'/'.$relative)) { $fail('Tagespreis-Baustein fehlt: '.$relative); }
    $freightSpotCallers .= (string)file_get_contents($root.'/'.$relative);
}
if (str_contains($freightSpotCallers, 'offer_freight_spot_')) {
    $fail('Tagespreis-Bausteine dürfen keine globalen offer_freight_spot_-Funktionen definieren oder aufrufen.');
}
if (str_contains((string)file_get_contents($root.'/app/Services/OfferFreightSpotService.php'), '$_POST')) {
    $fail('Der Tagespreis-Service muss Formulardaten explizit erhalten.');
}
foreach (['function wenzel_matrix_', 'function wenzel_import_', 'function wenzel_zone_model', 'function wenzel_ensure_zone_model', 'function wenzel_xlsx_', 'function wenzel_validate_freight_matrix_import_schema', 'function freight_tariff_', 'function freight_sync_country_zones_to_'] as $removedFunction) {
    if (str_contains($frontController, $removedFunction)) {
        $fail('Frachtmatrix-/Zonenmodell-Altlogik darf nicht in public/index.php zurückkehren: '.$removedFunction);
    }
}
$warehouseCallers = $frontController;
foreach ([
    'app/Services/OfferWarehouseCatalogService.php',
    'app/Services/OfferWarehouseService.php',
    'app/Views/OfferWarehouseRenderer.php',
    'app/Views/offers/warehouse/form.php',
    'app/Views/offers/warehouse/module-card.php',
    'app/Views/offers/warehouse/pdf.php',
    'public/assets/admin/offer-warehouse.js',
    'app/Http/Controller/OfferSettingsController.php',
    'app/Services/OfferBlockEditSaveService.php',
    'app/Views/offers/block-edit.php',
] as $relative) {
    if (!is_file($root.'/'.$relative)) { $fail('Extrahierter Lagerlogistik-Baustein fehlt: '.$relative); }
    $warehouseCallers .= (string)file_get_contents($root.'/'.$relative);
}
if (preg_match('/\boffer_warehouse_[a-z0-9_]+\s*\(/i', $warehouseCallers)) {
    $fail('Lagerlogistik darf keine globalen offer_warehouse_-Funktionen definieren oder aufrufen.');
}
if (str_contains((string)file_get_contents($root.'/app/Services/OfferWarehouseService.php'), '$_POST')) {
    $fail('Der Lagerlogistik-Service muss Formulardaten explizit erhalten.');
}
$serviceOptionsCallers = $frontController;
foreach ([
    'app/Services/OfferServiceCatalogService.php',
    'app/Services/OfferServiceOptionsService.php',
    'app/Views/OfferServiceOptionsRenderer.php',
    'app/Views/offers/service-options/edit-form.php',
    'app/Views/offers/service-options/row.php',
    'app/Views/offers/service-options/transit-form.php',
    'app/Views/offers/service-options/central-additional-form.php',
    'app/Views/offers/service-options/central-notice.php',
    'app/Views/offers/service-options/pdf.php',
    'app/Views/offers/service-options/scale-pdf.php',
    'public/assets/admin/offer-service-options.js',
    'app/Services/OfferBlockEditSaveService.php',
    'app/Services/OfferBlockCatalogActionService.php',
    'app/Services/OfferServicesSettingsService.php',
    'app/Http/Controller/OfferSettingsController.php',
    'app/Views/offers/block-edit.php',
    'app/Views/settings/blocks.php',
    'app/Views/settings/services.php',
] as $relative) {
    if (!is_file($root.'/'.$relative)) { $fail('Extrahierter Leistungsbaustein fehlt: '.$relative); }
    $serviceOptionsCallers .= (string)file_get_contents($root.'/'.$relative);
}
$removedServiceFunctions = [
    'offer_service_sector_codes_from_db',
    'offer_service_sector_label',
    'offer_service_category_code_from_name',
    'offer_service_categories_schema_ensure',
    'offer_service_category_options',
    'offer_service_category_allowed',
    'offer_service_category_label',
    'offer_service_category_codes_from_db',
    'offer_service_category_labels',
    'offer_service_matches_recipient_country',
    'offer_filter_services_by_recipient_country',
    'offer_service_price_modes',
    'offer_service_price_mode_allowed',
    'offer_service_price_mode_options_html',
    'offer_service_empty_item',
    'offer_normalize_service_item',
    'offer_services_table_ready',
    'offer_services_schema_ensure',
    'offer_service_type_options',
    'offer_service_type_normalize',
    'offer_service_type_from_row',
    'offer_filter_services_by_type',
    'offer_additional_services_has_freight_matrix_context',
    'offer_filter_services_for_additional_context',
    'offer_is_transit_time_block',
    'offer_is_additional_services_block',
    'offer_service_countries_from_db',
    'offer_service_scale_rows_normalize',
    'offer_service_scale_rows_from_text',
    'offer_service_scale_rows_to_text',
    'offer_service_runtime_label',
    'offer_service_scale_preview',
    'offer_service_scale_rows_pdf_html',
    'offer_service_description_html',
    'offer_service_description_plain',
    'offer_central_services',
    'offer_service_by_id',
    'offer_selected_service_id_from_data',
    'offer_selected_transit_service_id_for_offer',
    'offer_service_options_non_empty',
    'offer_additional_services_use_offer_snapshot',
    'offer_additional_services_snapshot_for_block',
    'offer_service_output_items',
    'offer_normalize_service_options',
    'offer_service_options_from_post',
    'offer_service_reference_label',
    'offer_service_price_to_two_decimals',
    'offer_service_price_display',
    'offer_service_price_label',
    'offer_service_countries_label',
    'offer_service_options_form_html',
];
foreach ($removedServiceFunctions as $name) {
    if (preg_match('/\b'.preg_quote($name, '/').'\s*\(/', $serviceOptionsCallers)) {
        $fail('Laufzeiten/Zusatzleistungen greifen wieder auf eine globale Funktion zu: '.$name);
    }
}
if (str_contains((string)file_get_contents($root.'/app/Services/OfferServiceOptionsService.php'), '$_POST')) {
    $fail('Der Leistungs-Service muss Formulardaten explizit erhalten.');
}
if (str_contains($frontController, 'function offer_intermodal_')) {
    $fail('Intermodal-Funktionen dürfen nicht in public/index.php zurückkehren.');
}
foreach ([
    'app/Services/IntermodalOfferService.php',
    'app/Services/IntermodalRoutingService.php',
    'app/Services/IntermodalMapService.php',
    'app/Services/IntermodalRenderer.php',
    'app/Services/IntermodalDiagnosticsService.php',
    'app/Views/intermodal/pdf-map-diagnostics.php',
] as $relative) {
    if (!is_file($root.'/'.$relative)) { $fail('Extrahierter Intermodal-Baustein fehlt: '.$relative); }
}
foreach (['app/Services/FreightMatrixParser.php', 'app/Services/ZoneModelService.php', 'app/Services/FreightMatrixCatalogService.php', 'app/Services/FreightMatrixExportService.php', 'app/Views/FreightMatrixReadinessView.php'] as $relative) {
    if (!is_file($root.'/'.$relative)) { $fail('Extrahierter Frachtmatrix-Baustein fehlt: '.$relative); }
}
foreach (['function offer_structure_', 'function offer_validation_', 'function offer_checklist', 'function offer_block_structure_mapping_schema_ensure', 'function wenzel_admin_dashboard_dispatch'] as $removedFunction) {
    if (str_contains($frontController, $removedFunction)) {
        $fail('Ausgelagerte Angebotsstruktur-, Prüfungs- oder Dashboard-Altlogik darf nicht in public/index.php zurückkehren: '.$removedFunction);
    }
}
foreach (['app/Services/OfferStructureService.php', 'app/Services/OfferValidationService.php'] as $relative) {
    if (!is_file($root.'/'.$relative)) { $fail('Extrahierter Angebotsstruktur-Baustein fehlt: '.$relative); }
}
foreach ([
    'app/Services/OfferPriceRequestService.php',
    'app/Services/SpotPriceRequestService.php',
    'app/Services/SpotPriceRequestRenderer.php',
    'app/Services/SpotPriceRequestSchemaService.php',
] as $relative) {
    if (!is_file($root.'/'.$relative)) { $fail('Extrahierter Tagespreis-/Spot-Baustein fehlt: '.$relative); }
}
$spotCallers = (string)file_get_contents($root.'/app/Http/Controller/OfferController.php')
    .(string)file_get_contents($root.'/app/Services/OfferPriceRequestService.php')
    .(string)file_get_contents($root.'/app/Services/OfferValidationService.php');
if (preg_match('/\\\\?wenzel_spot_[a-z0-9_]+\s*\(/i', $spotCallers)) {
    $fail('Tagespreis-/Spot-Aufrufer greifen wieder auf globale Spot-Funktionen zu.');
}
foreach ([
    'app/Http/Controller/TenderController.php',
    'app/Services/TenderSchemaService.php',
    'app/Services/TenderCredentialService.php',
    'app/Services/TenderDocumentService.php',
    'app/Services/TenderCatalogService.php',
    'app/Services/TenderReminderService.php',
    'app/Services/TenderNoteService.php',
    'app/Services/TenderRepository.php',
    'app/Services/TenderMailService.php',
    'app/Services/TenderPublicService.php',
    'app/Views/TenderRenderer.php',
] as $relative) {
    if (!is_file($root.'/'.$relative)) { $fail('Extrahierter Tender-Baustein fehlt: '.$relative); }
}
$tenderController = (string)file_get_contents($root.'/app/Http/Controller/TenderController.php');
if (preg_match('/\\\\wenzel_tender_[a-z0-9_]+\s*\(/i', $tenderController)) {
    $fail('TenderController greift wieder auf globale Tender-Funktionen zu.');
}
$tenderDocuments = (string)file_get_contents($root.'/app/Services/TenderDocumentService.php');
if (!str_contains($tenderDocuments, "dirname(__DIR__, 2) . '/storage/tender_documents'")
    || !str_contains($tenderDocuments, "dirname(__DIR__, 2) . '/storage/tender_message_attachments'")) {
    $fail('Tender-Dokumente müssen weiterhin in den zentralen storage-Verzeichnissen liegen.');
}
$publicController = (string)file_get_contents($root.'/app/Http/Controller/PublicRequestController.php');
$publicService = (string)file_get_contents($root.'/app/Services/PublicRequestService.php');
$publicRepository = (string)file_get_contents($root.'/app/Services/PublicRequestRepository.php');
$routeHandlerService = (string)file_get_contents($root.'/app/Services/RouteHandlerService.php');
if (str_contains($publicController, 'RouteHandlerService') || str_contains($routeHandlerService, "'public-request")) {
    $fail('Public Request darf nicht mehr über den Übergangs-RouteHandler laufen.');
}
if (!str_contains($publicService, 'PublicRequestRepository::create(')
    || !str_contains($publicRepository, 'public static function create(')
    || str_contains($publicService, 'INSERT INTO public_lead_requests')) {
    $fail('Public-Request-Speicherung muss vollständig im Repository gekapselt bleiben.');
}
if (!str_contains($publicRepository, "dirname(__DIR__, 2).'/storage/public_requests'")) {
    $fail('Public-Request-Uploads müssen weiterhin im zentralen storage-Verzeichnis liegen.');
}

echo "monolith growth guard test passed\n";
