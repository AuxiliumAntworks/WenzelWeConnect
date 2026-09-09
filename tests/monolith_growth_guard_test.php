<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$limits = [
    'public/index.php' => 1750,
    'app/Services/RouteHandlers/address0-bmd-import-process.php' => 44,
    'app/Services/RouteHandlers/build-check.php' => 105,
    'app/Services/RouteHandlers/customer-data-compare.php' => 121,
    'app/Services/RouteHandlers/debug-mode.php' => 37,
    'app/Services/RouteHandlers/help-article.php' => 47,
    'app/Services/RouteHandlers/help-asset.php' => 52,
    'app/Services/RouteHandlers/help-context.php' => 46,
    'app/Services/RouteHandlers/help.php' => 50,
    'app/Services/RouteHandlers/improvement-suggestion-create.php' => 230,
    'app/Services/RouteHandlers/improvement-suggestion-screenshot.php' => 46,
    'app/Services/RouteHandlers/mssql-contacts-queue-worker.php' => 42,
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

// Abgang/Ziel und Logistikkontext dürfen nicht in globale Helfer zurückfallen.
foreach ([
    'app/Services/OfferDestinationService.php',
    'app/Services/OfferLogisticsContextService.php',
    'app/Views/OfferDestinationRenderer.php',
    'app/Views/offers/destination/address-form.php',
    'app/Views/offers/destination/editor.php',
    'app/Views/offers/destination/pdf.php',
    'app/Views/offers/destination/address-pdf.php',
    'public/assets/admin/offer-destination.js',
] as $relative) {
    if (!is_file($root.'/'.$relative)) { $fail('Extrahierter Destination-/Logistikbaustein fehlt: '.$relative); }
}
$appCallers = $frontController;
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/app', FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->getExtension() === 'php') { $appCallers .= (string)file_get_contents($file->getPathname()); }
}
foreach ([
    'offer_destination_empty_row',
    'offer_destination_from_post',
    'offer_normalize_destination_row',
    'offer_normalize_destinations',
    'offer_destination_recipient_country_from_data',
    'offer_destination_yesno',
    'offer_destination_country_label',
    'offer_destination_place_country_line',
    'offer_destination_address_line',
    'offer_destination_rows_for_output',
    'offer_destination_form_html',
    'offer_destination_icon_asset_key',
    'offer_destination_icon_fallback_glyph',
    'offer_destination_icon_path',
    'offer_destination_pdf_icon_html',
    'offer_destination_recipient_country_for_offer',
    'offer_logistics_parent_for_child',
    'offer_logistics_freight_type_options',
    'offer_logistics_freight_type_normalize',
    'offer_logistics_freight_type_label',
    'offer_logistics_freight_type_from_block',
    'offer_logistics_freight_type_from_parent',
    'offer_logistics_freight_type_for_child',
    'offer_destination_recipient_country_for_logistics_child',
    'offer_selected_transit_service_id_for_logistics_child',
    'offer_blocks_for_context',
    'offer_destination_recipient_country_for_freight_block',
    'offer_filter_freight_sets_by_destination_country',
    'offer_logistics_group_selected_child_ids',
    'offer_logistics_group_sections',
] as $name) {
    if (preg_match('/\b'.preg_quote($name, '/').'\s*\(/', $appCallers)) {
        $fail('Abgang/Ziel oder Logistikkontext verwendet wieder einen globalen Helfer: '.$name);
    }
}
if (str_contains((string)file_get_contents($root.'/app/Services/OfferDestinationService.php'), '$_POST')) {
    $fail('Der Destination-Service muss Formulardaten explizit erhalten.');
}
// Bausteindaten, Typ-Erkennung und Vorlagenübernahme verwenden benannte Klassen.
foreach (['OfferBlockEditorRegistry', 'OfferBlockDataService', 'OfferBlockTemplateService'] as $class) {
    $file = $root.'/app/Services/'.$class.'.php';
    if (!is_file($file)) { $fail('Extrahierter Baustein-Service fehlt: '.$class); }
    $source = (string)file_get_contents($file);
    if (str_contains($source, '$_POST') || str_contains($source, '$_SESSION') || str_contains($source, 'current_user_id(')) {
        $fail('Baustein-Services müssen Formulardaten und Benutzer explizit erhalten: '.$class);
    }
}
foreach ([
    'offer_block_editor_kind',
    'offer_block_editor_kind_label',
    'offer_block_editor_kind_options',
    'offer_is_fuel_surcharge_block',
    'offer_is_contact_placeholder_block',
    'offer_is_contact_group_block_raw',
    'offer_contact_placeholder_default_source',
    'offer_block_config',
    'offer_block_config_with_editor',
    'offer_block_default_data',
    'offer_block_default_data_with_editor',
    'offer_block_instance_data',
    'offer_block_library_default_data_from_join',
    'offer_block_effective_instance_data',
    'offer_block_current_library_snapshot',
    'offer_block_reload_instance_from_current_library',
] as $name) {
    if (preg_match('/\b'.preg_quote($name, '/').'\s*\(/', $appCallers)) {
        $fail('Bausteindaten oder Vorlagenübernahme verwenden wieder einen globalen Helfer: '.$name);
    }
}
// Nummerierung und Reihenfolge dürfen nicht wieder auf globale Helfer zurückfallen.
foreach (['OfferBlockNumberingService', 'OfferBlockOrderingService'] as $class) {
    $file = $root.'/app/Services/'.$class.'.php';
    if (!is_file($file)) { $fail('Extrahierter Nummerierungs-/Sortierservice fehlt: '.$class); }
    $source = (string)file_get_contents($file);
    if (preg_match('/\$_(?:POST|GET|REQUEST|SESSION)\b|current_user_id\s*\(/', $source)) {
        $fail('Nummerierungs-/Sortierservices benötigen explizite Request-/Benutzerwerte: '.$class);
    }
}
foreach ([
    'offer_block_number_sort_key',
    'offer_block_number_parts',
    'offer_block_renumber_preserving_main',
    'offer_block_group_prefix',
    'offer_block_is_numbering_exempt',
    'offer_block_group_sort_rank',
    'offer_block_renumber_by_group_prefix',
    'offer_block_template_number_map',
    'offer_contact_group_admin_number_map',
    'offer_logistics_group_admin_number_map',
    'offer_logistics_child_id_lookup_for_blocks',
    'offer_block_renumber_offer_instances_logistics_aware',
    'offer_block_renumber_offer_instances_contiguous_visible',
    'offer_block_renumber_templates_contiguous',
    'offer_block_renumber_offer_instances_from_template_order',
    'offer_renumber_offer_blocks_by_group_prefix',
    'offer_block_sort_with_numbers',
    'offer_block_instance_compare',
    'offer_block_template_structure_rules',
    'offer_block_template_structure_order_map',
    'offer_block_template_compare',
    'offer_sort_block_templates',
    'offer_block_template_normalize_items',
    'offer_block_template_normalize_all',
    'offer_sort_block_instances_logistics_aware',
    'offer_prepare_block_instances_canonical',
    'offer_pdf_child_number_belongs_to_parent',
    'offer_pdf_filter_children_by_visible_parent_number',
    'offer_pdf_filter_section_rows_by_visible_parent_number',
    'offer_block_sort_key_from_standard_number',
    'offer_sort_block_instances',
    'offer_block_is_library_numbering_exempt',
] as $name) {
    if (preg_match('/\b'.preg_quote($name, '/').'\b/', $appCallers)) {
        $fail('Nummerierung oder Reihenfolge verwenden wieder einen globalen Helfer: '.$name);
    }
}
// Contact catalog and group maintenance use the caller's connection.
foreach (['OfferContactCatalogService', 'OfferContactBlockService'] as $class) {
    $source = (string)file_get_contents($root.'/app/Services/'.$class.'.php');
    if (preg_match('/Database::|db_column_exists\s*\(/', $source)) {
        $fail('Kontaktbaustein-Einrichtung benötigt eine explizite PDO-Verbindung: '.$class);
    }
}
// Kontaktbausteine, Rollen und Zuordnungen verwenden Services und reine Views.
foreach (['app/Services/OfferContactCatalogService.php', 'app/Services/OfferContactBlockService.php', 'app/Services/OfferContactDataService.php', 'app/Services/OfferContactAssignmentService.php', 'app/Services/OfferContactRoleService.php', 'app/Services/OfferContactAreaService.php', 'app/Services/OfferContactDefaultService.php', 'app/Services/OfferContactSchemaService.php', 'app/Views/OfferContactRenderer.php'] as $relative) {
    if (!is_file($root.'/'.$relative)) { $fail('Extrahierter Kontaktbaustein fehlt: '.$relative); }
    $source = (string)file_get_contents($root.'/'.$relative);
    if (preg_match('/\$_(?:POST|GET|REQUEST|SESSION)\b|current_user_id\s*\(/', $source)) {
        $fail('Kontaktservices benötigen explizite Requestwerte: '.$relative);
    }
}
foreach (['company-pdf', 'persons-pdf', 'booking-pdf', 'group-pdf', 'assignment-editor', 'customer-default-cards'] as $view) {
    $file = $root.'/app/Views/offers/contact/'.$view.'.php';
    if (!is_file($file)) { $fail('Extrahierte Kontaktview fehlt: '.$view); }
    $source = (string)file_get_contents($file);
    if (preg_match('/Database::|->(?:query|prepare|execute)\s*\(|\$_(?:POST|GET|REQUEST|SESSION)\b/', $source)) {
        $fail('Kontaktviews dürfen keine Datenbank-/Requestverarbeitung enthalten: '.$view);
    }
}
foreach ([
    'ensure_contact_group_block_seed',
    'ensure_booking_contact_placeholder_block_seed',
    'ensure_contact_group_child_blocks_for_offer',
    'offer_contact_group_apply_template_child_selection',
    'offer_contact_output_roles',
    'offer_is_contact_group_block',
    'offer_contact_placeholder_source',
    'offer_is_company_contact_pdf_block',
    'offer_is_contact_persons_pdf_block',
    'offer_is_booking_contact_pdf_block',
    'offer_contact_group_child_ids',
    'offer_contact_group_selected_child_ids',
    'offer_contact_group_child_ids_assigned_elsewhere',
    'offer_contact_placeholder_block_code_for_key',
    'offer_contact_child_deleted_or_suppressed',
    'offer_contact_group_sections',
    'wenzel_company_contact_defaults',
    'wenzel_company_contact_data',
    'wenzel_company_contact_pdf_settings',
    'wenzel_company_contact_save_pdf_settings',
    'wenzel_company_contact_page_flow_mode',
    'wenzel_company_contact_save',
    'wenzel_booking_contacts_data',
    'wenzel_booking_contacts_save',
    'wenzel_offer_warehouse_booking_contacts',
    'wenzel_offer_dispatcher_booking_contacts',
    'wenzel_company_contact_pdf_html',
    'offer_contact_persons_placeholder_pdf_html',
    'wenzel_booking_contacts_pdf_html',
    'wenzel_booking_contact_qr_value',
    'wenzel_booking_contact_text_html',
    'wenzel_booking_contact_text_plain',
    'offer_normalize_contact_line_for_pdf',
    'offer_contact_display_lines',
    'offer_pdf_render_contact_child_html',
    'offer_pdf_contact_group_html',
    'wenzel_booking_contact_pdf_qr_value',
    'wenzel_contact_role_conditions',
    'wenzel_contact_role_id_for_code',
    'wenzel_contact_is_valid_for_offer_role',
    'wenzel_contact_options_for_offer_role',
    'wenzel_contact_options_for_offer_role_safe',
    'wenzel_contact_option_label',
    'wenzel_offer_contact_role_config',
    'wenzel_offer_daily_price_block_library_id',
    'wenzel_offer_block_is_primary_daily_price',
    'wenzel_offer_block_counts_against_pure_daily_price',
    'wenzel_offer_is_pure_daily_price_offer',
    'wenzel_customer_default_offer_contacts_schema_ensure',
    'wenzel_contact_area_roles_ready',
    'wenzel_contact_area_roles_schema_ensure',
    'wenzel_offer_contact_assignments_schema_ensure',
    'wenzel_offer_contact_assignment_supported_roles',
    'wenzel_contact_area_role_rows',
    'wenzel_dispatcher_area_ids',
    'wenzel_area_lead_contexts_for_dispatchers',
    'wenzel_order_mail_contexts_for_dispatchers',
    'wenzel_contact_has_area_role',
    'wenzel_contact_area_role_sync_primary',
    'wenzel_contact_area_role_save',
    'wenzel_contact_responsibilities_save',
    'wenzel_offer_apply_area_lead_assignments',
    'wenzel_customer_default_offer_contact_ids',
    'offer_default_contact_for_role',
    'offer_default_sales_contact',
    'offer_default_processor_contact',
    'wenzel_current_user_processor_contact_id',
    'wenzel_current_user_has_offer_role',
    'wenzel_current_user_sales_contact_id',
    'offer_default_wenzel_contact',
    'offer_author_wenzel_contact',
    'wenzel_offer_contact_assignment_visible_sql',
    'wenzel_offer_contact_assignment_state',
    'wenzel_offer_contact_assignments_from_post',
    'wenzel_offer_initialize_daily_price_processor',
    'wenzel_offer_contact_assignments_save',
    'offer_wenzel_contact_by_role',
    'offer_wenzel_contact_assignments_by_role',
    'offer_wenzel_contact_assignment_by_role',
    'offer_ensure_author_processor_assignment',
    'wenzel_offer_contact_assignment_editor_html',
    'wenzel_customer_default_offer_contact_cards',
] as $name) {
    if (preg_match('/\b'.preg_quote($name, '/').'\s*\(/', $appCallers)
        || str_contains($appCallers, "'".$name."'") || str_contains($appCallers, '"'.$name.'"')) {
        $fail('Kontaktbausteine verwenden wieder einen globalen Helfer: '.$name);
    }
}
// Angebotssignaturen erhalten ihre Daten explizit und rendern in eigenen Views.
foreach (['app/Services/OfferSignatureService.php', 'app/Views/OfferSignatureRenderer.php'] as $relative) {
    if (!is_file($root.'/'.$relative)) { $fail('Extrahierte Signaturklasse fehlt: '.$relative); }
    $source = (string)file_get_contents($root.'/'.$relative);
    if (preg_match('/\$_(?:POST|GET|REQUEST|SESSION)\b|current_user_id\s*\(/', $source)) {
        $fail('Signaturklassen benötigen explizite Request-/Benutzerwerte: '.$relative);
    }
}
foreach (['role','combined','graphic','text','contact'] as $view) {
    $file = $root.'/app/Views/offers/signature/'.$view.'.php';
    if (!is_file($file)) { $fail('Extrahierte Signaturview fehlt: '.$view); }
    $source = (string)file_get_contents($file);
    if (preg_match('/Database::|->(?:query|prepare|execute)\s*\(|\$_(?:POST|GET|REQUEST|SESSION)\b|OfferSignatureService::/', $source)) {
        $fail('Signaturviews dürfen keine Datenbank-/Requestverarbeitung enthalten: '.$view);
    }
}
foreach ([
    'offer_wenzel_contact_value',
    'offer_wenzel_contact_for_signature_variable',
    'wenzel_signature_text_preserve_lines',
    'wenzel_signature_normalize_text',
    'wenzel_user_signature_plain',
    'wenzel_user_effective_signature_plain',
    'wenzel_contact_linked_user_signature_plain',
    'wenzel_contact_effective_signature_plain',
    'offer_pdf_signature_text_font_size',
    'wenzel_contact_signature_height_mm',
    'wenzel_contact_signature_offset_y_mm',
    'wenzel_contact_signature_height_px',
    'offer_wenzel_signature',
    'offer_wenzel_signature_for_role',
    'offer_wenzel_signature_html_for_role',
    'offer_wenzel_signature_html',
    'offer_signature_display_lines',
    'offer_pdf_signature_graphic_html',
    'offer_pdf_signature_text_html',
    'offer_pdf_contact_html',
    'offer_pdf_detach_signature_html',
] as $name) {
    if (preg_match('/\b'.preg_quote($name, '/').'\s*\(/', $appCallers)
        || str_contains($appCallers, "'".$name."'") || str_contains($appCallers, '"'.$name.'"')) {
        $fail('Angebotssignaturen verwenden wieder einen globalen Helfer: '.$name);
    }
}
// Angebotsvariablen und Inhaltsaufbereitung dürfen nicht in globale Helfer zurückfallen.
foreach (['app/Services/OfferTextVariableService.php', 'app/Views/OfferContentRenderer.php'] as $relative) {
    if (!is_file($root.'/'.$relative)) { $fail('Extrahierte Text-/Inhaltsklasse fehlt: '.$relative); }
    $source = (string)file_get_contents($root.'/'.$relative);
    if (preg_match('/\$_(?:POST|GET|REQUEST|SESSION)\b|current_user_id\s*\(/', $source)) {
        $fail('Text-/Inhaltsklassen benötigen explizite Request-/Benutzerwerte: '.$relative);
    }
}
$contentRenderer = (string)file_get_contents($root.'/app/Views/OfferContentRenderer.php');
if (preg_match('/Database::|->(?:query|prepare|execute)\s*\(/', $contentRenderer)) {
    $fail('Der Angebotsinhalts-Renderer darf keine Datenbankabfragen enthalten.');
}
foreach ([
    'offer_customer_contact_lastname',
    'offer_customer_contact_title',
    'offer_customer_contact_salutation_value',
    'offer_customer_salutation_contacts',
    'offer_customer_personal_salutation_clause',
    'offer_customer_salutation_formal',
    'offer_customer_salutation_short',
    'offer_customer_salutation',
    'offer_customer_letter_salutation',
    'offer_placeholder_map_with_brace_aliases',
    'offer_text_placeholder_map',
    'global_text_variables_ready',
    'global_text_variable_plain_value',
    'offer_global_text_variable_map',
    'offer_system_text_variable_catalog',
    'offer_replace_text_placeholders',
    'offer_pdf_pagebreak_token',
    'offer_pdf_pagebreak_html',
    'offer_pdf_pagebreak_pattern',
    'offer_pdf_normalize_pagebreak_html',
    'offer_pdf_wrap_html_block',
    'offer_pdf_extract_html_body',
    'offer_pdf_extract_html_css',
    'offer_pdf_pagebreak_placeholders',
    'offer_mark_pdf_pagebreak_placeholders',
    'offer_apply_pdf_pagebreak_tokens_to_html',
    'offer_remove_pdf_pagebreak_tokens_from_plain',
    'offer_content_html_for_pdf',
    'offer_content_plain_for_pdf',
] as $name) {
    if (preg_match('/\b'.preg_quote($name, '/').'\s*\(/', $appCallers)
        || str_contains($appCallers, "'".$name."'") || str_contains($appCallers, '"'.$name.'"')) {
        $fail('Angebotsvariablen/-inhalte verwenden wieder einen globalen Helfer: '.$name);
    }
}
// Kundenkontakte und Zahlungsbedingungen werden über benannte Services aufgerufen.
foreach (['OfferCustomerContactService', 'CustomerPaymentTermsService', 'OfferPaymentTermsService'] as $class) {
    $relative = 'app/Services/'.$class.'.php';
    if (!is_file($root.'/'.$relative)) { $fail('Extrahierter Kontakt-/Zahlungsbedingungen-Service fehlt: '.$relative); }
    $source = (string)file_get_contents($root.'/'.$relative);
    if (preg_match('/\$_(?:POST|GET|REQUEST|SESSION)\b|current_user_id\s*\(/', $source)) {
        $fail('Kontakt-/Zahlungsbedingungen-Services benötigen explizite Request-/Benutzerwerte: '.$relative);
    }
}
foreach ([
    'wenzel_offer_customer_contacts_schema_ensure',
    'wenzel_offer_customer_contacts',
    'wenzel_offer_customer_contacts_save',
    'wenzel_offer_customer_contact_cc_emails',
    'wenzel_customer_payment_terms_schema_ensure',
    'wenzel_customer_payment_discount_tiers',
    'wenzel_customer_payment_discount_tiers_from_input',
    'wenzel_customer_payment_discount_tiers_save',
    'wenzel_customer_payment_percent_display',
    'wenzel_customer_payment_terms_display',
    'wenzel_customer_defaults_ensure',
    'wenzel_customer_default_days',
    'wenzel_offer_payment_terms_block_code',
    'wenzel_offer_is_payment_terms_block',
    'wenzel_offer_is_offer_terms_block',
    'wenzel_offer_uses_terms_pdf_typography',
    'wenzel_offer_payment_terms_content_template',
    'wenzel_offer_customer_payment_terms_variable',
    'wenzel_offer_terms_content_with_customer_payment_terms',
    'wenzel_offer_payment_terms_snapshot',
    'wenzel_offer_payment_terms_placeholder_map',
] as $name) {
    if (preg_match('/\b'.preg_quote($name, '/').'\s*\(/', $appCallers)
        || str_contains($appCallers, "'".$name."'") || str_contains($appCallers, '"'.$name.'"')) {
        $fail('Kundenkontakte/Zahlungsbedingungen verwenden wieder einen globalen Helfer: '.$name);
    }
}
// Mustertexte, Profilvorbelegung und Textausrichtung bleiben in Klassen.
foreach (['OfferTextTemplateService', 'OfferTextAlignmentService'] as $class) {
    $relative = 'app/Services/'.$class.'.php';
    if (!is_file($root.'/'.$relative)) { $fail('Extrahierter Textvorlagen-/Ausrichtungsservice fehlt: '.$relative); }
    $source = (string)file_get_contents($root.'/'.$relative);
    if (preg_match('/\$_(?:POST|GET|REQUEST|SESSION)\b|current_user_id\s*\(/', $source)) {
        $fail('Textvorlagen-/Ausrichtungsservices benötigen explizite Request-/Benutzerwerte: '.$relative);
    }
}
$settingsController = (string)file_get_contents($root.'/app/Http/Controller/OfferSettingsController.php');
if (!preg_match('/public function textTemplates\(\): void\s*\{.*?(?=\n    public function)/s', $settingsController, $templateAction)
    || preg_match('/->(?:query|prepare|execute)\s*\(/', $templateAction[0])) {
    $fail('Die Mustertext-Verwaltung muss Datenbankzugriffe an ihre Services delegieren.');
}
foreach ([
    'offer_text_templates_ready',
    'offer_text_template_freight_types',
    'offer_text_templates_for_block',
    'wenzel_offer_automatic_intro_template',
    'wenzel_offer_apply_automatic_intro_template',
    'offer_allowed_text_aligns',
    'offer_normalize_text_align',
    'offer_apply_text_align_to_default_blocks',
    'offer_apply_text_align_to_existing_offer_instances',
    'offer_text_align_style',
    'offer_text_align_css_value',
    'offer_apply_text_align_to_content_html',
] as $name) {
    if (preg_match('/\b'.preg_quote($name, '/').'\s*\(/', $appCallers)
        || str_contains($appCallers, "'".$name."'") || str_contains($appCallers, '"'.$name.'"')) {
        $fail('Mustertexte/Textausrichtung verwenden wieder einen globalen Helfer: '.$name);
    }
}
foreach ([
    'offer_is_freight_matrix_block', 'offer_block_code_value',
    'offer_is_logistics_group_block', 'offer_is_destination_pdf_block',
    'offer_is_transit_time_pdf_block', 'offer_is_additional_services_pdf_block',
    'offer_is_freight_spot_pdf_block', 'offer_logistics_child_type_label',
    'offer_logistics_group_child_ids', 'offer_logistics_group_child_ids_assigned_elsewhere',
] as $name) {
    if (preg_match('/\b'.preg_quote($name, '/').'\b/', $appCallers)) {
        $fail('Bausteinerkennung und Logistik-Zuordnung verwenden wieder einen globalen Helfer: '.$name);
    }
}
foreach ([
    'offer_structured_text_lines', 'offer_normalize_currency_token',
    'offer_scale_rows_from_text', 'offer_scale_rows_from_lines',
    'parse_pipe_rows', 'pipe_rows_to_text', 'parse_pipe_headers',
] as $name) {
    if (preg_match('/\b'.preg_quote($name, '/').'\b/', $appCallers)) {
        $fail('Staffel-/Tabellenverarbeitung verwendet wieder einen globalen Helfer: '.$name);
    }
}
foreach ([
    'offer_block_derive_fachtyp', 'offer_block_required_group_code',
    'offer_block_normalize_group_code', 'offer_block_sync_derived_fachtypen',
    'offer_block_fachtyp_label',
] as $name) {
    if (preg_match('/\b'.preg_quote($name, '/').'\b/', $appCallers)) {
        $fail('Fachtyp-/Kategoriezuordnung verwendet wieder einen globalen Helfer: '.$name);
    }
}
$categoryPath = $root.'/app/Services/OfferBlockCategoryService.php';
foreach ([
    'wenzel_offer_status_defaults',
    'wenzel_offer_status_key',
    'wenzel_offer_status_options',
    'wenzel_offer_status_is_edit_locked',
    'wenzel_ensure_offer_statuses_seeded',
    'offer_status_label',
    'wenzel_offer_rejection_schema_ensure',
    'wenzel_offer_rejection_reasons',
    'wenzel_sent_offer_edit_schema_ensure',
    'wenzel_offer_has_customer_delivery',
    'wenzel_offer_customer_delivery_ts',
    'wenzel_offer_sent_edit_is_unlocked',
    'wenzel_offer_sent_edit_is_locked',
    'wenzel_offer_edit_lock_reason',
    'wenzel_offer_edit_is_locked',
    'wenzel_offer_unlock_sent_edit',
    'wenzel_offer_block_edit_locked',
    'wenzel_sent_offer_edit_override',
    'wenzel_current_url_with_param',
    'wenzel_current_url_without_sent_edit_params',
    'wenzel_handle_sent_edit_unlock_param',
    'wenzel_offer_block_lock_warning_html',
    'wenzel_offer_block_lock_page'
] as $name) {
    if (preg_match('/\b'.preg_quote($name, '/').'\b/', $appCallers)) {
        $fail('Status-, Ablehnungs- und Sperrlogik verwendet wieder einen globalen Helfer: '.$name);
    }
}
foreach (['OfferStatusService', 'OfferStatusSchemaService', 'OfferRejectionService', 'OfferRejectionSchemaService', 'OfferEditLockService', 'OfferEditSchemaService', 'OfferEditGuard'] as $class) {
    $file = $root.'/app/Services/'.$class.'.php';
    if (!is_file($file)) { $fail('Ausgelagerter Status-/Sperrdienst fehlt: '.$class); }
    if (preg_match('/Database::|db_(?:table|column)_exists\s*\(|current_user_id\s*\(|OfferEditAccess::|\$_(?:POST|GET|REQUEST|SESSION|SERVER)\b/', (string)file_get_contents($file))) {
        $fail('Status-/Sperrdienste benötigen explizite Daten, Benutzer und PDO-Verbindung.');
    }
}
foreach (['OfferStatusRenderer.php', 'OfferEditLockRenderer.php', 'offers/edit-lock-warning.php', 'offers/block-locked.php'] as $view) {
    $file = $root.'/app/Views/'.$view;
    if (!is_file($file)) { $fail('Status-/Sperrdarstellung fehlt: '.$view); }
    if (preg_match('/Database::|->(?:query|prepare|execute|exec)\s*\(|\$_(?:POST|GET|REQUEST|SESSION|SERVER)\b/', (string)file_get_contents($file))) {
        $fail('Status-/Sperrdarstellung muss vorbereitete Daten erhalten: '.$view);
    }
}
foreach (['offers/show', 'offers/form', 'offers/index', 'offers/trash', 'offers/block-edit', 'offers/pdf-archives', 'offers/download-log', 'customers/show', 'dashboard/index'] as $view) {
    $source = (string)file_get_contents($root.'/app/Views/'.$view.'.php');
    if (preg_match('/Offer(?:Status|Rejection|RejectionSchema|StatusSchema|EditSchema)Service::|OfferEditLockService::|OfferEditAccess::/', $source)) {
        $fail('Statuswerte, Ablehnungsgründe und Sperren sind vor der Ansicht vorzubereiten: '.$view);
    }
}
$statusController = (string)file_get_contents($root.'/app/Http/Controller/OfferSettingsController.php');
if (!preg_match('/public function offerStatuses\(\): void\s*\{(.*?)\n    \}/s', $statusController, $statusMethod)
    || preg_match('/->(?:query|prepare|execute|exec)\s*\(/', $statusMethod[1])) {
    $fail('Die Statusverwaltung muss Katalogabfragen und Speicherung an Services delegieren.');
}
foreach ([
    'wenzel_offer_visibility_schema_ensure', 'wenzel_offer_visibility_ready',
    'wenzel_offer_move_to_trash', 'wenzel_offer_restore_from_trash', 'wenzel_offer_trash_badge_html',
] as $name) {
    if (preg_match('/\b'.preg_quote($name, '/').'\b/', $appCallers)) {
        $fail('Angebotspapierkorb verwendet wieder einen globalen Helfer: '.$name);
    }
}
foreach (['OfferTrashService', 'OfferVisibilitySchemaService'] as $class) {
    $file = $root.'/app/Services/'.$class.'.php';
    if (!is_file($file)) { $fail('Ausgelagerter Papierkorbservice fehlt: '.$class); }
    if (preg_match('/Database::|db_(?:table|column)_exists\s*\(|current_user_id\s*\(|\$_(?:POST|GET|REQUEST|SESSION|SERVER)\b/', (string)file_get_contents($file))) {
        $fail('Papierkorbservices benötigen explizite Daten, Benutzer und PDO-Verbindung.');
    }
}
foreach (['OfferTrashRenderer.php', 'offers/trash.php', 'offers/trash-badge.php', 'offers/trash-action-error.php'] as $view) {
    $file = $root.'/app/Views/'.$view;
    if (!is_file($file)) { $fail('Papierkorbdarstellung fehlt: '.$view); }
    if (preg_match('/Database::|->(?:query|prepare|execute|exec)\s*\(|Offer(?:Trash|VisibilitySchema)Service::|offer_status_label\s*\(|csrf_field\s*\(|wenzel_admin_pagination_controls\s*\(|\$_(?:POST|GET|REQUEST|SESSION|SERVER)\b/', (string)file_get_contents($file))) {
        $fail('Papierkorbdarstellung muss vorbereitete Daten erhalten: '.$view);
    }
}
$offerController = (string)file_get_contents($root.'/app/Http/Controller/OfferController.php');
if (!preg_match('/public function trash\(\): string\s*\{(.*?)\n    \}/s', $offerController, $trashMethod)
    || preg_match('/->(?:query|prepare|execute|exec)\s*\(/', $trashMethod[1])) {
    $fail('Der Papierkorb-Controller muss seine Abfragen an den Service delegieren.');
}
foreach ([
    'wenzel_offer_comment_create_lead', 'wenzel_offer_notes_schema_ensure',
    'wenzel_offer_note_create', 'wenzel_offer_notes',
    'wenzel_offer_comment_plain_text', 'wenzel_offer_comment_html',
] as $name) {
    if (preg_match('/\b'.preg_quote($name, '/').'\b/', $appCallers)) {
        $fail('Angebotskommentare und Notizen verwenden wieder einen globalen Helfer: '.$name);
    }
}
foreach (['OfferCommentService', 'OfferNoteService'] as $class) {
    $file = $root.'/app/Services/'.$class.'.php';
    if (!is_file($file)) { $fail('Ausgelagerter Kommentar-/Notizservice fehlt: '.$class); }
    $source = (string)file_get_contents($file);
    if (preg_match('/Database::|db_(?:table|column)_exists\s*\(|current_user_id\s*\(|\$_(?:POST|GET|REQUEST|SESSION|SERVER)\b/', $source)) {
        $fail('Kommentar-/Notizservices benötigen explizite Daten, Benutzer und PDO-Verbindung.');
    }
}
foreach (['OfferCommentRenderer.php', 'offers/comments.php'] as $view) {
    $file = $root.'/app/Views/'.$view;
    if (!is_file($file)) { $fail('Kommentar-/Notizdarstellung fehlt: '.$view); }
    if (preg_match('/Database::|->(?:query|prepare|execute|exec)\s*\(|wenzel_lead_status_label\s*\(|csrf_field\s*\(|\$_(?:POST|GET|REQUEST|SESSION|SERVER)\b/', (string)file_get_contents($file))) {
        $fail('Kommentar-/Notizdarstellung muss vorbereitete Daten erhalten: '.$view);
    }
}
$offerShow = (string)file_get_contents($root.'/app/Views/offers/show.php');
if (preg_match('/wenzel_leads_schema_ensure\s*\(|Offer(?:Comment|Note)Service::|FROM\s+offer_notes\b|l\.source="offer_comment"|wc-offer-comments__composer\b/', $offerShow)) {
    $fail('Die Angebotsansicht muss den vorbereiteten Kommentarbereich verwenden.');
}
foreach ([
    'offer_block_sectors_ready', 'offer_block_sector_options', 'offer_block_sectors_schema_ensure',
    'offer_sector_code_from_name', 'offer_block_sector_name', 'offer_block_sector_codes',
    'offer_block_sector_names_for_codes', 'offer_block_sector_names_for_block', 'offer_block_save_sector_codes',
] as $name) {
    if (preg_match('/\b'.preg_quote($name, '/').'\b/', $appCallers)) {
        $fail('Spartenlogik verwendet wieder einen globalen Helfer: '.$name);
    }
}
foreach (['OfferBlockSectorService', 'OfferBlockSectorSchemaService'] as $class) {
    $path = $root.'/app/Services/'.$class.'.php';
    if (!is_file($path)) { $fail('Ausgelagerter Spartenservice fehlt: '.$class); }
    if (preg_match('/Database::|db_(?:table|column)_exists\s*\(|\$_(?:POST|GET|REQUEST|SESSION)\b/', (string)file_get_contents($path))) {
        $fail('Spartenservices benötigen explizite Daten und eine explizite PDO-Verbindung.');
    }
}
foreach (['settings/blocks', 'settings/block-templates', 'settings/services', 'offers/show'] as $view) {
    $source = (string)file_get_contents($root.'/app/Views/'.$view.'.php');
    if (preg_match('/OfferBlockSector(?:Schema)?Service::|::sector(?:CodesFromDb|Label)\s*\(/', $source)) {
        $fail('Spartenwerte müssen vor dem Rendern vorbereitet werden: '.$view);
    }
}
if (!is_file($categoryPath)) { $fail('Ausgelagerter Fachtyp-/Kategorieservice fehlt.'); }
$categorySource = (string)file_get_contents($categoryPath);
if (preg_match('/Database::|db_(?:table|column)_exists\s*\(|\$_(?:POST|GET|REQUEST|SESSION)\b|current_user_id\s*\(/', $categorySource)) {
    $fail('Fachtyp-/Kategoriezuordnung benötigt explizite Daten und eine explizite PDO-Verbindung.');
}
$catalogView = (string)file_get_contents($root.'/app/Views/settings/blocks.php');
if (str_contains($catalogView, 'OfferBlockCategoryService::')) {
    $fail('Die Bibliotheksansicht benötigt vorbereitete Fachtypen und Kategorie-Vorgaben.');
}
$parserPath = $root.'/app/Services/OfferBlockTextParser.php';
if (!is_file($parserPath)) { $fail('Ausgelagerter Staffel-/Tabellenparser fehlt.'); }
$parser = (string)file_get_contents($parserPath);
if (preg_match('/Database::|->(?:query|prepare|execute)\s*\(|\$_(?:POST|GET|REQUEST|SESSION)\b|current_user_id\s*\(/', $parser)) {
    $fail('Der Staffel-/Tabellenparser benötigt ausschließlich übergebene Daten.');
}
$registry = (string)file_get_contents($root.'/app/Services/OfferBlockEditorRegistry.php');
if (preg_match('/Database::|->(?:query|prepare|execute)\s*\(|\$_(?:POST|GET|REQUEST|SESSION)\b/', $registry)) {
    $fail('Bausteinerkennung muss ausschließlich die übergebenen Bausteindaten verwenden.');
}
// Readiness presentation consumes prepared state and performs no schema checks.
foreach (['offers/show', 'offers/load-block-check', 'settings/offer-blocks-missing', 'settings/offer-block-editor-missing'] as $view) {
    $source = (string)file_get_contents($root.'/app/Views/'.$view.'.php');
    if (preg_match('/OfferBlockReadinessService::|SHOW\s+(?:TABLES|COLUMNS)/i', $source)) {
        $fail('Baustein-Views benötigen vorbereitete Bereitschaftswerte: '.$view);
    }
}
if (!is_file($root.'/app/Http/OfferBlockPrerequisites.php')) {
    $fail('HTTP-Voraussetzungsprüfung für Angebotsbausteine fehlt.');
}
// PDF data, generation and presentation must stay outside the front controller.
foreach ([
    'app/Services/OfferLogisticsContextService.php',
    'app/Services/OfferFreightPdfDataService.php',
    'app/Services/FreightZoneLabelService.php',
    'app/Services/FreightMatrixFormatService.php',
    'app/Services/FreightMatrixParser.php',
    'app/Services/OfferFreightMatrixService.php',
    'app/Services/OfferFreightMatrixSchemaService.php',
    'app/Services/OfferBlockReadinessService.php',
    'app/Services/OfferBlockInstanceService.php',
    'app/Services/OfferBlockEditStatusService.php',
    'app/Views/OfferFreightPdfRenderer.php',
    'app/Views/offers/freight/matrix-pdf.php',
    'app/Views/offers/freight/empty-pdf.php',
    'app/Services/OfferPdfSettingsService.php',
    'app/Services/OfferPdfDocumentService.php',
    'app/Services/OfferPdfDataService.php',
    'app/Services/OfferPdfGenerationService.php',
    'app/Services/OfferBlockPageFlowService.php',
    'app/Views/OfferBlockRenderer.php',
    'app/Views/OfferLogisticsPdfRenderer.php',
    'app/Views/OfferPdfDocumentRenderer.php',
    'app/Views/offers/blocks/table-pdf.php',
    'app/Views/offers/blocks/additional-info.php',
    'app/Views/offers/logistics/section-pdf.php',
    'app/Views/offers/logistics/empty-group-pdf.php',
    'app/Views/offers/logistics/empty-child-pdf.php',
    'app/Views/offers/pdf/footer.php',
    'app/Views/offers/pdf/toc.php',
    'app/Views/offers/pdf/styles.php',
    'app/Views/offers/pdf/cover.php',
    'app/Views/offers/pdf/document.php',
] as $relative) {
    if (!is_file($root.'/'.$relative)) { $fail('Extrahierter PDF-Baustein fehlt: '.$relative); }
    $source = (string)file_get_contents($root.'/'.$relative);
    if (preg_match('/\$_(?:POST|GET|REQUEST|SESSION)\b|current_user_id\s*\(/', $source)) {
        $fail('PDF-Klassen und Views dürfen nicht vom aktuellen HTTP-Request abhängen: '.$relative);
    }
    if ((str_starts_with($relative, 'app/Views/') || in_array($relative, ['app/Services/FreightMatrixFormatService.php','app/Services/FreightMatrixParser.php'], true))
        && preg_match('/Database::|->(?:query|prepare|execute)\s*\(|offer_setting_value\s*\(/', $source)) {
        $fail('PDF-Darstellung und Formatierung benötigen vorbereitete Daten: '.$relative);
    }
    if (str_starts_with($relative, 'app/Views/offers/') && str_contains($source, 'Service::')) {
        $fail('PDF-Templates dürfen keine Services selbst aufrufen: '.$relative);
    }
    if (in_array($relative, ['app/Services/OfferBlockReadinessService.php','app/Services/OfferFreightMatrixService.php','app/Services/OfferFreightMatrixSchemaService.php','app/Services/OfferBlockInstanceService.php','app/Services/OfferBlockEditStatusService.php'], true)
        && preg_match('/Database::|db_column_exists\s*\(/', $source)) {
        $fail('Angebotsmatrix-/Bausteinspeicherung und Schema benötigen eine explizite PDO-Verbindung: '.$relative);
    }
}
$tariffMatrixView = (string)file_get_contents($root.'/app/Views/settings/tariff-matrix.php');
if (preg_match('/FreightZoneLabelService::|syncCountryZonesToSet|FROM\s+freight_tariff_zones/i', $tariffMatrixView)) {
    $fail('Die Tarifmatrix-View muss vorbereitete Zonen und PLZ-Daten erhalten.');
}
$freightView = (string)file_get_contents($root.'/app/Views/offers/freight.php');
if (preg_match('/OfferBlockInstanceService::|wenzel_offer_block_data_/', $freightView) || !str_contains($freightView, '$freightBlockData')) {
    $fail('Der Frachteditor muss vorbereitete Bausteindaten erhalten.');
}
foreach ([
    'offer_blocks_ready',
    'offer_block_editor_ready',
    'offer_block_template_sets_ready',
    'require_offer_blocks_ready',
    'require_offer_block_editor_ready',
    'wenzel_offer_mandatory_template_block_codes',
    'wenzel_offer_template_with_mandatory_blocks',
    'ensure_default_offer_blocks',
    'wenzel_offer_block_data_set',
    'wenzel_offer_block_data_get_all',
    'insert_offer_block_instance_safe',
    'offer_block_edit_status_options',
    'offer_block_normalize_edit_status',
    'offer_block_edit_status_label',
    'offer_block_default_edit_status',
    'offer_block_edit_status_badge',
    'offer_apply_default_edit_status_to_existing_offer_instances',
    'wenzel_rebuild_offer_matrix_line_sort',
    'wenzel_offer_freight_line_count',
    'wenzel_freight_offer_matrix_tables_ensure',
    'wenzel_freight_decimal_or_null',
    'wenzel_freight_generated_zone_model_name',
    'wenzel_freight_generated_matrix_name',
    'wenzel_freight_offer_matrix_snapshot_sync',
    'wenzel_offer_freight_matrix_materialize',
    'offer_normalize_plz_range_label',
    'offer_zone_plz_labels',
    'wenzel_freight_pallet_height_label',
    'wenzel_freight_pallet_dimensions_label',
    'wenzel_freight_stackable_label',
    'wenzel_freight_basis_weight_label',
    'wenzel_freight_basis_meta_from_block_data',
    'offer_plz_label_pdf_lines',
    'offer_plz_label_pdf_text',
    'offer_plz_label_pdf_html',
    'wenzel_freight_pdf_clean_row_label',
    'wenzel_freight_pdf_row_mode',
    'wenzel_freight_pdf_mode_label',
    'offer_pdf_freight_rows_for_block',
    'offer_pdf_any_freight_rows_for_offer',
    'offer_pdf_has_any_freight_candidate',
    'wenzel_freight_pdf_merge_offer_block_basis_data',
    'wenzel_freight_pdf_offer_basis_data',
    'wenzel_freight_pdf_customer_matrix_id',
    'wenzel_freight_pdf_customer_matrix_rows',
    'wenzel_freight_pdf_apply_offer_matrix_row_labels',
    'wenzel_freight_pdf_apply_system_matrix_labels',
    'offer_freight_matrix_groups',
    'wenzel_freight_pdf_first_column_label',
    'wenzel_freight_pdf_group_has_wp',
    'wenzel_freight_pdf_wp_legend_item',
    'wenzel_freight_pdf_price',
    'wenzel_freight_pdf_meta_lines',
    'wenzel_freight_pdf_meta_html',
    'offer_pdf_freight_html',
    'wenzel_freight_pdf_fill_missing_tariff_set_weight',
    'offer_pdf_logistics_group_html', 'offer_pdf_render_logistics_child_html', 'offer_grouped_child_ids_for_pdf',
    'offer_scale_headers_for_output', 'offer_scale_content_looks_like_only_rows',
    'offer_normalize_scale_rows_for_output', 'offer_block_additional_info_items',
    'offer_block_structured_html', 'offer_block_structured_plain',
    'offer_block_content_should_render_in_pdf', 'offer_block_additional_info_html', 'offer_block_additional_info_plain',
    'offer_block_bool_value', 'offer_page_break_mode_options', 'offer_normalize_page_break_mode',
    'offer_default_keep_together_for_block', 'offer_block_page_flow_mode',
    'offer_block_page_break_before', 'offer_block_page_break_after', 'offer_block_keep_together',
    'offer_pdf_page_content_height_mm', 'offer_pdf_text_height_estimate_mm',
    'offer_pdf_estimated_block_height_mm', 'offer_pdf_should_auto_page_break', 'offer_pdf_remaining_after_block',
    'offer_pdf_rows', 'render_offer_pdf_mpdf',
    'offer_mpdf_write_html_segmented', 'offer_mpdf_write_html_safely',
    'offer_pdf_debug_logging_enabled', 'offer_pdf_debug_log',
    'offer_pdf_unordered_list_icon_src', 'offer_pdf_unordered_list_icon_size_mm',
    'offer_pdf_base_font_size', 'offer_pdf_description_font_size',
    'offer_pdf_terms_font_size', 'offer_pdf_terms_list_icon_size_mm',
    'offer_pdf_freight_matrix_row_padding_mm', 'offer_pdf_small_text_font_size',
    'offer_pdf_block_title', 'offer_pdf_show_block_title', 'offer_is_intro_pdf_block',
    'offer_cover_country_name', 'offer_cover_customer_lines', 'offer_cover_contact_lines',
    'offer_pdf_footer_enabled', 'offer_pdf_footer_left_text', 'offer_pdf_footer_font_size',
    'offer_pdf_footer_html', 'offer_pdf_footer_plain_left',
    'offer_pdf_toc_enabled', 'offer_pdf_toc_entries', 'offer_pdf_toc_html',
] as $name) {
    if (preg_match('/\b'.preg_quote($name, '/').'\s*\(/', $appCallers)
        || str_contains($appCallers, "'".$name."'") || str_contains($appCallers, '"'.$name.'"')) {
        $fail('PDF-Grundlagen verwenden wieder einen globalen Helfer: '.$name);
    }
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

// Angebotsgrundlagen 04–06: keine Rückkehr der entfernten Helfer, auch nicht als Wrapper.
$foundationRemoved = [
    'offer_number_preview',
    'build_offer_number',
    'offer_numbering_ensure_defaults',
    'offer_number_format_with_dynamic_number',
    'reserve_offer_number',
    'upsert_offer_setting_compat',
    'wenzel_offer_version_base_number',
    'wenzel_offer_clone_as_version',
    'wenzel_offer_pdf_binary_for_mail',
    'wenzel_offer_pdf_archive_event_label',
    'wenzel_offer_pdf_archive_root',
    'wenzel_offer_archive_pdf_snapshot',
    'wenzel_offer_pdf_archives',
    'wenzel_offer_pdf_archive_count',
    'wenzel_pdf_stream_clean',
    'wenzel_cooperation_schema_ensure',
    'wenzel_cooperation_number_format',
    'wenzel_reserve_cooperation_number',
    'wenzel_cooperation_intro_template_default',
    'wenzel_cooperation_intro_template_ensure_block',
    'wenzel_cooperation_intro_template_from_block',
    'wenzel_cooperation_default_intro',
    'wenzel_cooperation_offer',
    'wenzel_cooperation_offer_is_accepted',
    'wenzel_cooperation_customer_contacts',
    'wenzel_cooperation_wenzel_contacts',
    'wenzel_cooperation_selected_name',
    'wenzel_cooperation_signature_html',
    'wenzel_cooperation_pdf_settings',
    'wenzel_ensure_freight_pallet_height_column',
    'wenzel_ensure_freight_pallet_short_label_column',
    'offer_freight_rows_from_tariff_set',
    'wenzel_price_parse',
    'wenzel_price_format_like',
    'wenzel_adjust_price_value',
    'wenzel_adjust_price_json_value',
    'wenzel_apply_json_price_adjustment',
    'wenzel_offer_spot_dispatcher_schema_ensure',
    'wenzel_offer_spot_dispatcher_user_id',
    'wenzel_offer_spot_dispatcher_save',
    'wenzel_offer_spot_dispatcher_recipients',
    'wenzel_ftl_loading_type_normalize',
    'wenzel_ftl_loading_type_label',
    'offer_loading_unit_labels',
];
$foundationRuntime = $frontController;
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/app', FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->isFile() && $file->getExtension() === 'php') { $foundationRuntime .= file_get_contents($file->getPathname()); }
}
foreach ($foundationRemoved as $name) {
    if (preg_match('/\\b'.preg_quote($name, '/').'\\b/', $foundationRuntime)) { $fail('Entfernter Angebotshelfer wird wieder verwendet: '.$name); }
}
foreach ([
    'app/Core/DatabaseSchema.php', 'app/Services/OfferNumberService.php',
    'app/Services/OfferSettingStore.php', 'app/Services/OfferCloneService.php',
    'app/Services/OfferPdfArchiveService.php', 'app/Services/OfferPdfAttachmentService.php',
    'app/Services/CooperationSchemaService.php', 'app/Services/CooperationNumberService.php',
    'app/Services/CooperationTemplateService.php', 'app/Services/CooperationAgreementService.php',
    'app/Services/CooperationPdfService.php', 'app/Services/OfferCooperationPageService.php',
    'app/Services/OfferNumberingSettingsService.php', 'app/Services/FreightPalletSchemaService.php',
    'app/Services/OfferSpotDispatcherService.php', 'app/Services/OfferSpotDispatcherSchemaService.php',
    'app/Services/FreightLoadingTypeService.php', 'app/Services/PriceAdjustmentService.php',
] as $relative) {
    if (!is_file($root.'/'.$relative)) { $fail('Angebotsgrundlagen fehlen: '.$relative); }
    $code = (string)file_get_contents($root.'/'.$relative);
    if (preg_match('/\$_(?:GET|POST|REQUEST|SERVER|SESSION|FILES)\b|\bcurrent_user_id\s*\(|Database::pdo\s*\(|\b(?:header|redirect|page_start)\s*\(|\bexit\b/', $code)) {
        $fail('Angebotsgrundlagen müssen Verbindung, Akteur und Eingaben explizit erhalten: '.$relative);
    }
}
foreach (['offers/show','offers/block-edit','offers/form','offers/freight','offers/pdf-archives','settings/blocks','settings/offer-numbering','settings/tariff-matrix','customers/form'] as $view) {
    $code = (string)file_get_contents($root.'/app/Views/'.$view.'.php');
    if (preg_match('/(?:OfferNumberService::|CooperationSchemaService::|CooperationTemplateService::|OfferSpotDispatcherService::|OfferSpotDispatcherSchemaService::|FreightPalletSchemaService::|LoadEquipmentCatalogService::labels|OfferPdfArchiveService::)/', $code)) {
        $fail('Angebotsgrundlagen müssen vor der View vorbereitet werden: '.$view);
    }
}

// Kommunikation 07–09: Dienste/Adapter bleiben außerhalb des Frontcontrollers.
$communicationRemoved = [
    'wenzel_editorjs_to_plain_text',
    'wenzel_mail_template_value_for_editor_block',
    'wenzel_editorjs_apply_template_map',
    'wenzel_editorjs_to_html_mail',
    'wenzel_offer_mail_template_plain_from_html',
    'wenzel_offer_mail_template_signature_linebreaks',
    'wenzel_mail_template_textarea_value',
    'wenzel_mail_font_size_pt',
    'wenzel_mail_font_size_css',
    'wenzel_mail_base_style',
    'wenzel_mail_signature_style',
    'wenzel_mail_body_with_eyebrow',
    'wenzel_mail_body_without_eyebrow',
    'wenzel_mail_extract_eyebrow',
    'wenzel_mail_template_eyebrow',
    'wenzel_mail_template_eyebrow_settings',
    'wenzel_offer_mail_mode_eyebrow',
    'wenzel_system_mail_template_logo_url',
    'wenzel_system_mail_template_primary',
    'wenzel_prepare_system_mail_body',
    'wenzel_system_mail_plain_to_html',
    'wenzel_system_mail_template_html',
    'wenzel_offer_mail_template_map',
    'wenzel_offer_mail_template_html',
    'wenzel_offer_mail_template',
    'wenzel_mail_signature_html',
    'wenzel_mail_apply_global_signature',
    'wenzel_lead_mail_template_map',
    'wenzel_lead_mail_content_html',
    'wenzel_lead_mail_template_html',
    'wenzel_lead_m365_scope_standard',
    'wenzel_lead_m365_scope_personal_mail',
    'wenzel_lead_m365_scope_shared_mail',
    'wenzel_lead_m365_scope_for_mode',
    'wenzel_m365_scope_join',
    'wenzel_m365_scope_has',
    'wenzel_lead_m365_scope',
    'wenzel_lead_m365_redirect_uri',
    'wenzel_lead_m365_client_id',
    'wenzel_lead_m365_client_secret',
    'wenzel_lead_m365_tenant',
    'wenzel_m365_mail_schema_ensure',
    'wenzel_m365_token_key',
    'wenzel_m365_token_encrypt',
    'wenzel_m365_token_decrypt',
    'wenzel_m365_token_claims',
    'wenzel_m365_reconnect_profile',
    'wenzel_m365_mail_save_connection',
    'wenzel_m365_mail_migrate_legacy',
    'wenzel_m365_mail_connections',
    'wenzel_m365_mail_connection',
    'wenzel_m365_mail_access_token',
    'wenzel_lead_m365_connection',
    'wenzel_lead_m365_save_connection',
    'wenzel_lead_m365_access_token',
    'wenzel_m365_profile_connections',
    'wenzel_m365_profile_connection',
    'wenzel_m365_profile_read',
    'wenzel_m365_profile_save_connection',
    'wenzel_m365_profile_text',
    'wenzel_m365_profile_address',
    'wenzel_m365_mail_ensure_personal_mailboxes',
    'wenzel_m365_mailboxes',
    'wenzel_m365_mailbox',
    'wenzel_m365_mailbox_can_read',
    'wenzel_m365_mailbox_graph_base',
    'wenzel_m365_mail_message_url',
    'wenzel_m365_graph_filter_string',
    'wenzel_m365_shared_mailbox_resolve',
    'wenzel_m365_shared_mailbox_verify_read',
    'wenzel_m365_mail_preferences',
    'wenzel_m365_mail_selection',
    'wenzel_m365_mail_status',
    'wenzel_m365_mail_save_last_selection',
    'wenzel_m365_mail_folder_page_values',
    'wenzel_m365_mail_folder_children',
    'wenzel_m365_mail_folders_cache_key',
    'wenzel_m365_mail_folders_invalidate_cache',
    'wenzel_m365_mail_folders',
    'wenzel_m365_sender_options',
    'wenzel_m365_sender_selection',
    'wenzel_m365_sender_save_last',
    'wenzel_m365_sender_context',
    'wenzel_m365_mail_render_selection',
    'wenzel_m365_sender_select_html',
    'wenzel_graph_request',
    'wenzel_graph_request_multi_get',
    'wenzel_graph_request_raw',
    'wenzel_graph_binary_request',
    'wenzel_http_post_form',
    'wenzel_offer_mail_m365_client_secret',
    'wenzel_m365_tenant',
    'wenzel_m365_redirect_uri',
    'wenzel_m365_scope',
    'wenzel_m365_exchange_code',
    'wenzel_m365_refresh_token',
    'wenzel_m365_access_token',
    'wenzel_valid_email_or_empty',
    'wenzel_mail_address_list',
    'wenzel_graph_recipients',
    'wenzel_mail_csv_merge',
    'wenzel_offer_default_reply_to',
    'wenzel_user_send_as_email',
    'wenzel_mail_sender_context',
    'wenzel_offer_mail_transport_label',
    'wenzel_mail_transport_label',
    'wenzel_mail_build_text_message',
    'wenzel_mail_build_mime_message',
    'wenzel_mail_build_multi_mime',
    'wenzel_mail_extract_inline_data_images',
    'wenzel_graph_apply_sender',
    'wenzel_m365_graph_send_message',
    'wenzel_send_mail_graph_text',
    'wenzel_send_mail_graph_pdf',
    'wenzel_smtp_read',
    'wenzel_smtp_command',
    'wenzel_send_mail_smtp',
    'wenzel_send_mail_smtp_text',
    'wenzel_smtp_connection_test',
    'wenzel_send_mail_text',
    'wenzel_send_mail_with_pdf',
    'wenzel_send_mail_with_attachments',
    'wenzel_offer_setting_type',
    'wenzel_offer_setting_save',
];
foreach ($communicationRemoved as $name) {
    if (preg_match('/\b'.preg_quote($name, '/').'\b/', $foundationRuntime)) {
        $fail('Entfernter Kommunikationshelfer wird wieder verwendet: '.$name);
    }
}
foreach ([
    'M365ConnectionSchemaService', 'M365ConnectionService', 'M365ConnectionTokenService',
    'M365LegacyCalendarConnectionService', 'M365ProfileService', 'M365MailboxService',
    'M365SharedMailboxService', 'M365SelectionService', 'M365SenderService',
    'M365SystemConnectionService', 'M365UserOAuthConfig', 'LeadMailAccountService', 'MailTemplateSettingsService',
] as $service) {
    $file = $root.'/app/Services/'.$service.'.php';
    if (!is_file($file)) { $fail('Kommunikationsdienst fehlt: '.$service); }
    $code = (string)file_get_contents($file);
    if (preg_match('/\$_(?:GET|POST|REQUEST|SERVER|FILES)\b|\bcurrent_user_id\s*\(|Database::pdo\s*\(|\b(?:header|redirect|page_start)\s*\(|\bexit\b/', $code)) {
        $fail('Kommunikationsdienste müssen Verbindung, Akteur und Eingaben explizit erhalten: '.$service);
    }
}
foreach (['SystemMailRenderer','MailSignatureRenderer','M365MailboxRenderer'] as $renderer) {
    $code = (string)file_get_contents($root.'/app/Views/'.$renderer.'.php');
    if (preg_match('/Database::|offer_setting|->(?:prepare|query|exec)\s*\(/', $code)) {
        $fail('Mailrenderer dürfen keine Daten beschaffen: '.$renderer);
    }
}
foreach (['MailTemplateSettingsController','LeadMailAccountController','LeadMicrosoftOAuthController'] as $controller) {
    $code = (string)file_get_contents($root.'/app/Http/Controller/'.$controller.'.php');
    if (preg_match('/->(?:prepare|query|exec)\s*\(/', $code)) { $fail('Mailcontroller enthält wieder SQL: '.$controller); }
}
foreach (['MailTransport','MailMessage','MailDeliveryService','MailTransportFactory','MailMimeBuilder','PhpMailTransport','SmtpMailTransport','SmtpConnection','SmtpSocketConnection','GraphMailTransport','GraphClient','GraphHttpTransport','CurlGraphHttpTransport'] as $service) {
    if (!is_file($root.'/app/Services/'.$service.'.php')) { $fail('Mail-/Graph-Adapter fehlt: '.$service); }
}

// Pakete 10–12: Signaturen, Freigaben und Angebotsversand bleiben außerhalb des Frontcontrollers.
foreach ([
    'wenzel_user_mail_schema_ensure',
    'wenzel_signature_schema_ensure',
    'wenzel_signature_field_definitions',
    'wenzel_signature_field_rules',
    'wenzel_signature_save_field_rules',
    'wenzel_signature_logo_options',
    'wenzel_signature_ad_status_label',
    'wenzel_signature_default_template_html',
    'wenzel_signature_style_attribute',
    'wenzel_signature_prepare_outlook_html',
    'wenzel_signature_normalize_template_html',
    'wenzel_signature_render_plain',
    'wenzel_signature_template_html',
    'wenzel_signature_save_template_html',
    'wenzel_signature_render_html',
    'wenzel_signature_website_values',
    'wenzel_signature_user_defaults',
    'wenzel_signature_user_values',
    'wenzel_signature_effective_values',
    'wenzel_signature_save_user_values',
    'wenzel_signature_values_from_m365_profile',
    'wenzel_signature_import_m365_profile',
    'wenzel_signature_ad_writeback_attributes',
    'wenzel_signature_ad_writeback_payload',
    'wenzel_signature_graph_system_access_token',
    'wenzel_signature_graph_system_roles',
    'wenzel_signature_graph_system_has_role',
    'wenzel_signature_graph_user_identifier',
    'wenzel_signature_writeback_to_ad',
    'wenzel_offer_company_signature_values',
    'wenzel_offer_waiting_approval_status_schema_ensure',
    'wenzel_offer_approval_schema_ensure',
    'wenzel_offer_approval_rows',
    'wenzel_offer_current_user_approval_contact_ids',
    'wenzel_offer_approval_contacts',
    'wenzel_offer_approval_status_meta',
    'wenzel_offer_approval_status',
    'wenzel_offer_customer_send_allowed',
    'wenzel_approval_note_plain',
    'wenzel_approval_note_html',
    'wenzel_offer_approval_log',
    'wenzel_offer_approval_url',
    'wenzel_offer_approval_request_mail',
    'wenzel_offer_approval_granted_mail',
    'wenzel_mark_offer_delivered',
    'wenzel_offer_store_source_mail',
] as $name) {
    if (preg_match('/\b'.preg_quote($name, '/').'\s*\(/', $frontController.$appCallers)) {
        $fail('Extrahierter Signatur-/Freigabe-/Versandhelfer darf nicht zurückkehren: '.$name);
    }
}
foreach ([
    'UserSignatureSchemaService','UserSignatureService','SignatureFieldService','SignatureTemplateService',
    'SignatureSettingsService','SignatureM365ProfileService','SignatureAdWritebackService','OfferCompanySignatureService',
    'OfferApprovalSchemaService','OfferApprovalDataService','OfferApprovalLogService','OfferApprovalActionService','OfferApprovalPageService','OfferApprovalNotificationService',
    'OfferStatusTransitionService','OfferMailPageService','OfferMailRequestService','OfferMailSendService','OfferMailLogService','OfferMailCopyService','OfferMailConsequenceService','OfferSalesNotificationService','OfferDeliveryStatusService','OfferSourceMailStorageService',
] as $class) {
    $source = (string)file_get_contents($root.'/app/Services/'.$class.'.php');
    if ($source === '' || preg_match('/\$_(?:POST|GET|REQUEST|SESSION|SERVER)\b|(?:current_user_id|redirect|http_response_code)\s*\(|Database::pdo\s*\(|Auth::/', $source)) {
        $fail('Kommunikationsdienst benötigt explizite Eingaben, PDO und Akteur: '.$class);
    }
}
foreach (['UserSignatureRenderer.php','users/signature.php','settings/signatures.php','offers/approval.php','offers/send-mail.php','offers/mail-unavailable.php'] as $view) {
    $source = (string)file_get_contents($root.'/app/Views/'.$view);
    if ($source === '' || preg_match('/Database::|->(?:query|prepare|execute)\s*\(|offer_setting_value\s*\(/', $source)) {
        $fail('Signatur-/Freigabe-/Mailview benötigt vorbereitete Daten: '.$view);
    }
}

// Pakete 13–15: Portal, Reminder und Lead-Grundlagen bleiben in benannten Klassen.
foreach ([
    'wenzel_offer_portal_ready',
    'wenzel_offer_public_token',
    'wenzel_offer_portal_url',
    'wenzel_offer_by_public_token',
    'wenzel_track_offer_public_pdf_access',
    'wenzel_offer_public_pdf_access_count',
    'wenzel_offer_public_pdf_access_rows',
    'wenzel_mark_offer_pdf_downloaded',
    'wenzel_offer_portal_notify_recipients',
    'wenzel_offer_portal_action_label',
    'wenzel_offer_portal_notify',
    'wenzel_offer_customer_contact_name',
    'wenzel_portal_color',
    'wenzel_project_action_color',
    'wenzel_portal_action_colors',
    'wenzel_customer_portal_logo_height',
    'wenzel_customer_portal_footer_text_clean',
    'wenzel_customer_portal_footer_settings',
    'wenzel_offer_portal_status_label',
    'wenzel_offer_portal_status_class',
    'wenzel_offer_portal_public_head',
    'wenzel_offer_portal_public_foot',
    'wenzel_sales_reminder_enabled',
    'wenzel_customer_reminder_enabled',
    'wenzel_sales_reminder_days_default',
    'wenzel_customer_reminder_days_default',
    'wenzel_sales_reminder_repeat_days_default',
    'wenzel_customer_reminder_repeat_days_default',
    'wenzel_offer_delivery_expr_sql',
    'wenzel_offer_reminder_status_sql',
    'wenzel_offer_is_reminder_open_status_sql',
    'wenzel_sales_reminder_due_sql',
    'wenzel_schedule_offer_sales_reminder',
    'wenzel_schedule_offer_customer_reminder',
    'wenzel_schedule_offer_reminders',
    'wenzel_offer_sales_contact_for_reminder',
    'wenzel_offer_status_allowed_for_reminder_value',
    'wenzel_offer_sales_reminder_template',
    'wenzel_offer_customer_reminder_template',
    'wenzel_internal_reminder_is_weekend',
    'wenzel_internal_reminder_next_business_day',
    'wenzel_internal_reminder_weekend_deferred_result',
    'wenzel_reminder_due_from_delivery',
    'wenzel_reminder_is_due',
    'wenzel_offer_delivery_source_label',
    'wenzel_customer_email_for_reminder_diagnostic',
    'wenzel_reminder_check_type_for_offer',
    'wenzel_reminder_diagnostics',
    'wenzel_reminder_badge',
    'wenzel_render_reminder_diagnostics_table',
    'wenzel_process_due_sales_reminders',
    'wenzel_process_due_customer_reminders',
    'wenzel_process_due_offer_reminders',
    'wenzel_offer_final_status_keys',
    'wenzel_daily_price_no_response_reason_id',
    'wenzel_auto_reject_stale_daily_price_offers',
    'wenzel_leads_schema_ensure',
    'wenzel_lead_documents_schema_ensure',
    'wenzel_lead_type_options',
    'wenzel_lead_type_icon',
    'wenzel_lead_type_label',
    'wenzel_lead_status_defaults',
    'wenzel_lead_status_key',
    'wenzel_lead_status_options',
    'wenzel_lead_status_label',
    'wenzel_lead_status_is_closed',
    'wenzel_lead_entry_result_options',
    'wenzel_lead_entry_result_label',
    'wenzel_lead_full',
    'wenzel_lead_entries',
    'wenzel_lead_entry_comments',
    'wenzel_lead_entry_is_visible',
    'wenzel_lead_storage_root',
    'wenzel_lead_store_uploaded_documents',
    'wenzel_lead_documents',
    'wenzel_lead_store_document_bytes',
    'wenzel_lead_document_absolute_path',
    'wenzel_lead_pdf_binary',
    'wenzel_lead_pdf_with_documents_binary',
    'wenzel_pdf_append_file_pages',
    'wenzel_lead_create_mail_for_offer',
    'wenzel_lead_notify_responsible',
    'wenzel_lead_content_html',
    'wenzel_lead_content_sanitize_html',
    'wenzel_lead_content_text',
    'wenzel_lead_datetime_local',
    'wenzel_lead_datetime_format',
    'wenzel_lead_activity_datetime',
] as $name) {
    if (preg_match('/\b'.preg_quote($name, '/').'\s*\(/', $frontController.$appCallers)) {
        $fail('Extrahierter Portal-/Reminder-/Leadhelfer darf nicht zurückkehren: '.$name);
    }
}
foreach ([
    'LeadCatalogService',
    'LeadContentService',
    'LeadDataService',
    'LeadDateService',
    'LeadDocumentService',
    'LeadDocumentStorageService',
    'LeadHistoryService',
    'LeadOfferMailEventService',
    'LeadPdfService',
    'LeadResponsibleNotificationService',
    'LeadSchemaService',
    'OfferPortalActionService',
    'OfferPortalNotificationService',
    'OfferPortalPresentationService',
    'OfferPortalTokenService',
    'OfferPublicDownloadService',
    'OfferPublicPortalService',
    'OfferPdfDownloadService',
    'OfferReminderDecisionService',
    'OfferReminderDiagnosticService',
    'OfferReminderProcessor',
    'OfferReminderScheduleService',
    'OfferReminderSettingsService',
    'OfferReminderTemplateService',
    'OfferStaleDailyPriceService',
    'PdfPageAppendService',
    'PublicOfferAssetService',
    'ReminderDateService',
] as $class) {
    $source = (string)file_get_contents($root.'/app/Services/'.$class.'.php');
    if ($source === '' || preg_match('/\$_(?:POST|GET|REQUEST|SESSION|SERVER|FILES)\b|(?:current_user_id|redirect|http_response_code|header)\s*\(|Database::pdo\s*\(|Auth::|\bexit\b/', $source)) {
        $fail('Portal-/Reminder-/Leaddienst benötigt explizite Eingaben, PDO und Akteur: '.$class);
    }
}
foreach (['OfferPortalRenderer.php','OfferReminderRenderer.php','LeadPdfRenderer.php','offers/public-portal.php','offers/portal-unavailable.php','offers/download-log.php','offers/download-log-error.php'] as $view) {
    $source = (string)file_get_contents($root.'/app/Views/'.$view);
    if ($source === '' || preg_match('/Database::|->(?:query|prepare|execute)\s*\(|offer_setting_value\s*\(/', $source)) {
        $fail('Portal-/Reminder-/Leadansicht benötigt vorbereitete Daten: '.$view);
    }
}
foreach (['OfferPortalController','PublicOfferAssetController','LeadDocumentController'] as $controller) {
    $source = (string)file_get_contents($root.'/app/Http/Controller/'.$controller.'.php');
    if (preg_match('/->(?:prepare|query|exec)\s*\(/', $source)) { $fail('Portal-/Dokumentcontroller enthält SQL: '.$controller); }
}

// Pakete 16–18: Mailimport, Kalender und Kundenstamm.
foreach ([
    'wenzel_customer_request_access_normalize',
    'wenzel_customer_request_access_display',
    'wenzel_customer_request_access_generate_code',
    'wenzel_customer_request_access_crypto_key',
    'wenzel_customer_request_access_encrypt',
    'wenzel_customer_request_access_decrypt',
    'wenzel_customer_request_access_schema_ensure',
    'wenzel_customer_request_access_get',
    'wenzel_customer_request_access_store',
    'wenzel_customer_request_access_contacts',
    'wenzel_customer_request_access_addresses',
    'wenzel_customer_request_access_resolve',
    'wenzel_customer_request_access_session_store',
    'wenzel_customer_request_access_session_code',
    'wenzel_customer_request_access_session_clear',
    'wenzel_customer_request_access_public_url',
    'wenzel_order_access_allowed_values',
    'wenzel_order_access_selected_values',
    'wenzel_order_access_stackable_normalize',
    'wenzel_lead_email_import_schema_ensure',
    'wenzel_graph_mail_recipients_text',
    'wenzel_graph_mail_address_text',
    'wenzel_graph_mail_address_parts',
    'wenzel_graph_mail_date_to_db',
    'wenzel_lead_mail_source_reference',
    'wenzel_html_to_plain_text',
    'wenzel_lead_email_message_entry_text',
    'wenzel_lead_mail_import_mode',
    'wenzel_internal_contact_recipients',
    'wenzel_lead_mail_customer_match',
    'wenzel_lead_mail_form_master_data',
    'wenzel_lead_import_outlook_message',
    'wenzel_customer_addresses_schema_ensure',
    'wenzel_customer_address_type_labels',
    'wenzel_customer_branch_addresses',
    'wenzel_customer_branch_address_is_valid',
    'wenzel_offer_apply_recipient_address',
    'wenzel_customer_industry_options',
    'wenzel_customer_profile_plain_text',
    'wenzel_company_register_number_normalize',
    'wenzel_zvr_number_normalize',
    'wenzel_cas_notes_plain',
    'wenzel_shippingnet_address_numbers',
    'wenzel_save_shippingnet_address_numbers',
    'wenzel_translogica_address_numbers',
    'wenzel_save_translogica_address_numbers',
    'wenzel_customer_contacts_schema_ensure',
    'wenzel_customer_company_hierarchy_schema_ensure',
    'wenzel_customer_company_row',
    'wenzel_customer_company_parent_validation_error',
    'wenzel_customer_company_ancestors',
    'wenzel_customer_company_descendants',
    'wenzel_customer_company_hierarchy',
    'wenzel_customer_company_meta',
    'wenzel_customer_company_tree_html',
    'wenzel_person_name_parts',
    'wenzel_person_display_name',
    'wenzel_person_admin_name',
    'wenzel_phone_lookup_normalize',
    'wenzel_phone_lookup_variants',
    'wenzel_phone_lookup_score',
    'wenzel_customer_matches_by_phone',
    'customer_number_preview',
    'resolve_created_customer_id',
    'customer_numbering_ensure_defaults',
    'customer_number_format_with_dynamic_number',
    'customer_number_exists',
    'reserve_unique_customer_number',
    'reserve_customer_number',
    'wenzel_customer_contact_display_name',
    'wenzel_customer_contact_salutation_formal',
    'wenzel_customer_contact_introduction_template_map',
    'wenzel_customer_contact_introduction_subject',
    'wenzel_customer_contact_introduction_body_html',
    'wenzel_customer_contact_intro_defaults',
    'wenzel_customer_contact_send_introduction',
    'wenzel_lead_calendar_schema_ensure',
    'wenzel_lead_attendees_load',
    'wenzel_lead_attendee_parse_external',
    'wenzel_lead_attendees_save_from_post',
    'wenzel_lead_attendees_graph_payload',
    'wenzel_lead_attendees_sync_from_graph',
    'wenzel_lead_appointment_snapshot',
    'wenzel_lead_appointment_snapshot_hash',
    'wenzel_lead_calendar_name_for_bucket',
    'wenzel_lead_calendar_bucket_for_type',
    'wenzel_lead_calendar_bucket_for_lead',
    'wenzel_lead_graph_calendar_find_by_name',
    'wenzel_lead_graph_calendar_create',
    'wenzel_lead_m365_calendar_ids',
    'wenzel_lead_m365_calendar_id_for_bucket',
    'wenzel_lead_m365_calendar_id_for_type',
    'wenzel_lead_m365_calendar_id',
    'wenzel_lead_calendar_setting',
    'wenzel_lead_calendar_enabled',
    'wenzel_lead_calendar_type_enabled',
    'wenzel_lead_calendar_default_duration',
    'wenzel_lead_calendar_reminder_minutes',
    'wenzel_lead_calendar_reverse_enabled',
    'wenzel_lead_calendar_reverse_title_enabled',
    'wenzel_lead_calendar_auto_enabled',
    'wenzel_lead_calendar_delta_minutes',
    'wenzel_lead_calendar_conflict_minutes',
    'wenzel_lead_follow_up_calendar_enabled',
    'wenzel_lead_follow_up_calendar_duration',
    'wenzel_lead_follow_up_calendar_category_config',
    'wenzel_lead_calendar_category_config',
    'wenzel_lead_calendar_category_ensure',
    'wenzel_lead_app_timezone_name',
    'wenzel_lead_graph_timezone_name',
    'wenzel_lead_graph_datetime',
    'wenzel_lead_iso_to_db',
    'wenzel_lead_calendar_webhook_url',
    'wenzel_lead_calendar_subscription_ensure',
    'wenzel_lead_calendar_inbox_upsert',
    'wenzel_lead_calendar_apply_delta',
    'wenzel_lead_calendar_auto_run',
    'wenzel_graph_error_is_missing_object',
    'wenzel_lead_calendar_delete_event_if_exists',
    'wenzel_lead_calendar_cancel_event_if_exists',
    'wenzel_lead_follow_up_calendar_sources',
    'wenzel_lead_follow_up_calendar_delete_row',
    'wenzel_lead_follow_up_calendar_sync',
    'wenzel_lead_calendar_sync',
    'wenzel_lead_calendar_pull',
    'wenzel_lead_calendar_pull_all',
    'wenzel_lead_calendar_cancel_sync',
    'wenzel_lead_calendar_resync_existing_appointments',
] as $name) {
    if (preg_match('/\b'.preg_quote($name, '/').'\s*\(/', $frontController.$appCallers)) {
        $fail('Extrahierter Mail-/Kalender-/Kundenhelfer darf nicht zurückkehren: '.$name);
    }
}
foreach ([
    'CustomerAccessCipher',
    'CustomerAccessCodeService',
    'CustomerAccessConfigurationService',
    'CustomerAccessSchemaService',
    'CustomerAccessService',
    'CustomerAccessUrlService',
    'CustomerAddressSchemaService',
    'CustomerAddressService',
    'CustomerContactNameService',
    'CustomerContactSchemaService',
    'CustomerExternalNumberService',
    'CustomerFormService',
    'CustomerHierarchySchemaService',
    'CustomerHierarchyService',
    'CustomerIntroductionService',
    'CustomerIntroductionTemplateService',
    'CustomerNumberService',
    'CustomerOrderAccessPolicy',
    'CustomerPhoneSearchService',
    'CustomerProfileService',
    'CustomerShowService',
    'GraphMailMessageService',
    'LeadAppointmentSnapshotService',
    'LeadAttendeeService',
    'LeadCalendarActionService',
    'LeadCalendarAutoService',
    'LeadCalendarBucketService',
    'LeadCalendarCategoryService',
    'LeadCalendarDateService',
    'LeadCalendarDeltaService',
    'LeadCalendarGraphService',
    'LeadCalendarInboxService',
    'LeadCalendarIntegrationService',
    'LeadCalendarProvisionService',
    'LeadCalendarSchemaService',
    'LeadCalendarSettingsService',
    'LeadCalendarSubscriptionService',
    'LeadCalendarSyncService',
    'LeadEmailImportService',
    'LeadFollowUpCalendarService',
    'LeadMailCustomerService',
    'LeadMailImportSchemaService',
    'LeadMailImportService',
    'LeadMailMessageService',
    'M365CalendarSchemaService',
    'M365TokenCipher',
    'PersonNameService',
    'WeMailAccessPolicy',
    'WeMailAssignmentService',
    'WeMailAttachmentService',
    'WeMailComposeService',
    'WeMailCustomerService',
    'WeMailInboxService',
    'WeMailInlineImageService',
    'WeMailLeadCreationService',
    'WeMailListingService',
    'WeMailMessageActionService',
    'WeMailRecipientService',
] as $class) {
    $source = (string)file_get_contents($root.'/app/Services/'.$class.'.php');
    if ($source === '' || preg_match('/\$_(?:POST|GET|REQUEST|SESSION|SERVER|FILES)\b|(?:current_user_id|redirect|http_response_code|header)\s*\(|Database::pdo\s*\(|Auth::|\bexit\b/', $source)) {
        $fail('Mail-/Kalender-/Kundendienst benötigt explizite Eingaben und PDO: '.$class);
    }
}
foreach (['customers/form.php','customers/show.php','CustomerHierarchyRenderer.php','WeMailComposeRenderer.php','mail/inbox.php','mail/lead-inbox.php','mail/assign.php','mail/lead-create.php'] as $view) {
    $source = (string)file_get_contents($root.'/app/Views/'.$view);
    if ($source === '' || preg_match('/Database::|->(?:query|prepare|execute)\s*\(|offer_setting_value\s*\(|\$pdo\b/', $source)) {
        $fail('Mail-/Kundenansicht benötigt vorbereitete Daten: '.$view);
    }
}

// Pakete 19–21: UID, Dashboard/Werkzeuge und Benutzer-/Anmeldeabläufe.
foreach ([
    'customer_vat_normalize',
    'customer_vat_syntax_check',
    'customer_vat_country_aliases',
    'customer_vat_country_code_normalize',
    'customer_uid_duplicate_lookup',
    'wenzel_vies_display_normalize_address',
    'wenzel_vies_strip_wrapping_quotes',
    'wenzel_vies_is_placeholder_value',
    'wenzel_vies_clean_registry_value',
    'wenzel_vies_normalize_request_date',
    'wenzel_vies_request_date_display',
    'customer_vies_extract_tag',
    'customer_vies_check',
    'wenzel_hmrc_vat_crypto_key',
    'wenzel_hmrc_vat_encrypt',
    'wenzel_hmrc_vat_decrypt',
    'wenzel_hmrc_vat_config',
    'wenzel_hmrc_vat_http',
    'wenzel_hmrc_vat_clear_cached_token',
    'wenzel_hmrc_vat_access_token',
    'customer_hmrc_vat_check',
    'customer_vat_registry_check',
    'customer_vat_compare_normalize',
    'customer_vat_compare_normalize_address',
    'customer_vat_compare_score',
    'customer_vat_compare_status',
    'customer_vat_customer_address_string',
    'customer_vat_compare_customer_with_vies',
    'customer_vat_compare_status_label',
    'customer_vat_compare_status_badge',
    'customer_vat_report_country_label',
    'customer_vat_report_format_street',
    'customer_vat_report_format_address',
    'customer_vat_comparison_overall_badge',
    'customer_vat_check_badge',
    'customer_vat_checks_schema_ensure',
    'customer_vat_check_store',
    'customer_vies_json_response',
    'country_options',
    'country_name_for_code',
    'country_select_html',
    'wenzel_region_valid_id',
    'wenzel_region_name_by_id',
    'wenzel_region_select_html',
    'wenzel_region_select_script',
    'wenzel_dashboard_greeting_timezone',
    'wenzel_dashboard_greeting_time_defaults',
    'wenzel_dashboard_greeting_time_settings',
    'wenzel_dashboard_greeting_time_minutes',
    'wenzel_dashboard_greeting_validate_time_settings',
    'wenzel_dashboard_greeting_time_format_minutes',
    'wenzel_dashboard_greeting_time_scope',
    'wenzel_dashboard_greeting_label',
    'wenzel_dashboard_greeting_scope_label',
    'wenzel_dashboard_greeting_scopes',
    'wenzel_dashboard_greeting_weekday_scopes',
    'wenzel_dashboard_greeting_month_scopes',
    'wenzel_dashboard_greeting_season_scopes',
    'wenzel_dashboard_greeting_weekday_scope',
    'wenzel_dashboard_greeting_month_scope',
    'wenzel_dashboard_greeting_season_scope',
    'wenzel_dashboard_greeting_trigger_label',
    'wenzel_dashboard_greeting_schema_ready',
    'wenzel_dashboard_greeting_trigger_schema_ready',
    'wenzel_dashboard_greeting_pick',
    'wenzel_dashboard_greeting_save_quote',
    'wenzel_dashboard_greeting_ai_crypto_key',
    'wenzel_dashboard_greeting_ai_encrypt',
    'wenzel_dashboard_greeting_ai_decrypt',
    'wenzel_dashboard_greeting_extract_json_array',
    'wenzel_dashboard_greeting_ai_generate',
    'wenzel_dashboard_greeting_render',
    'wenzel_dashboard_european_holidays_render',
    'dashboard_offer_scope',
    'wenzel_ensure_dashboard_cache_table',
    'wenzel_parse_bmwet_fuel_price_number',
    'wenzel_fetch_bmwet_fuel_prices',
    'wenzel_dashboard_fuel_prices',
    'wenzel_parse_ecb_decimal',
    'wenzel_fetch_ecb_usd_eur_rate',
    'wenzel_dashboard_usd_eur_rate',
    'wenzel_fetch_ecb_exchange_rates',
    'wenzel_tools_exchange_rates',
    'wenzel_format_fuel_price',
    'wenzel_render_dashboard_fuel_price_table',
    'wenzel_format_exchange_rate',
    'wenzel_render_dashboard_usd_eur_card',
    'wenzel_render_exchange_rate_tools',
    'wenzel_route_distance_country_options',
    'wenzel_route_distance_type_labels',
    'wenzel_route_distance_address_search',
    'wenzel_route_distance_post_address',
    'wenzel_route_distance_osrm_base_url',
    'wenzel_route_distance_duration_label',
    'wenzel_route_distance_customer_section',
    'wenzel_user_reassignment_definitions',
    'wenzel_user_reassignment_targets',
    'wenzel_user_reassignment_key',
    'wenzel_user_reassignment_count',
    'wenzel_user_reassignment_update',
    'wenzel_auth_m365_redirect_uri',
    'wenzel_auth_m365_tenant',
    'wenzel_auth_m365_scope',
    'wenzel_auth_m365_is_enabled',
    'wenzel_auth_m365_allowed_domain',
    'wenzel_auth_m365_exchange_code',
    'wenzel_auth_m365_find_user_by_email',
    'wenzel_auth_m365_record_login',
    'wenzel_auth_m365_complete_login',
    'wenzel_device_pairing_required_redirect',
    'wenzel_after_login_redirect_path',
    'wenzel_user_invitation_subject',
    'wenzel_user_invitation_expires_days',
    'wenzel_user_invitation_template_sanitize',
    'wenzel_user_invitation_template_map',
    'wenzel_user_invitation_body_html',
    'wenzel_user_invitation_body',
    'wenzel_user_invitation_schema_ensure',
    'wenzel_send_user_invitation',
    'wenzel_user_agent_label',
    'wenzel_device_pairing_schema_ensure',
    'wenzel_create_device_pairing_invite',
    'wenzel_loading_schedule_days',
    'wenzel_loading_schedule_normalize',
    'wenzel_loading_schedule_from_post',
    'wenzel_loading_schedule_first_window',
    'wenzel_loading_schedule_editor_html',
] as $name) {
    if (preg_match('/\b'.preg_quote($name, '/').'\s*\(/', $frontController.$appCallers)) {
        $fail('Extrahierter UID-/Werkzeug-/Benutzerhelfer darf nicht zurückkehren: '.$name);
    }
}
foreach ([
    'AfterLoginRedirectService',
    'CountryCatalogService',
    'CountryRegionService',
    'CountryRegionSettingsService',
    'CustomerVatCheckService',
    'DashboardExchangeRateService',
    'DashboardFuelPriceService',
    'DashboardGreetingAiService',
    'DashboardGreetingCipher',
    'DashboardGreetingPageService',
    'DashboardGreetingSchemaService',
    'DashboardGreetingService',
    'DashboardGreetingSettingsService',
    'DashboardGreetingTimeService',
    'DashboardOfferScopeService',
    'DashboardReferenceCacheService',
    'DevicePairingInviteService',
    'DevicePairingSchemaService',
    'DevicePairingService',
    'HmrcVatCipher',
    'HmrcVatConfigService',
    'HmrcVatService',
    'HmrcVatTokenService',
    'LoadingScheduleService',
    'LoginSessionService',
    'MicrosoftLoginConfig',
    'MicrosoftLoginFlowService',
    'MicrosoftLoginService',
    'MonthlyVatReportPageService',
    'RouteAddressService',
    'UserAccountEditorService',
    'UserAccountPolicy',
    'UserAgentService',
    'UserImpersonationService',
    'UserInvitationAcceptanceService',
    'UserInvitationActionService',
    'UserInvitationSchemaService',
    'UserInvitationService',
    'UserInvitationTemplateService',
    'UserProfilePhotoService',
    'UserProfileService',
    'UserReassignmentActionService',
    'UserReassignmentService',
    'UserRoleEditorService',
    'VatCheckSchemaService',
    'VatCheckStore',
    'VatComparisonService',
    'VatHttpClient',
    'VatNumberService',
    'VatRegistryService',
    'VatRegistryValueService',
    'ViesVatService',
] as $class) {
    $source = (string)file_get_contents($root.'/app/Services/'.$class.'.php');
    if ($source === '' || preg_match('/\$_(?:POST|GET|REQUEST|SESSION|SERVER|FILES)\b|(?:current_user_id|redirect|http_response_code|header)\s*\(|Database::pdo\s*\(|Auth::|\bexit\b/', $source)) {
        $fail('UID-/Werkzeug-/Benutzerdienst benötigt explizite Eingaben und PDO: '.$class);
    }
}
foreach ([
    'CountryRegionRenderer.php',
    'CountrySelectRenderer.php',
    'DashboardGreetingRenderer.php',
    'DashboardHolidayRenderer.php',
    'DashboardReferenceRenderer.php',
    'LoadingScheduleRenderer.php',
    'RouteDistanceRenderer.php',
    'VatReportFormatter.php',
    'auth/device-pairing.php',
    'auth/invitation.php',
    'system/monthly-vat-report.php',
    'users/impersonate.php',
    'users/profile.php',
    'users/reassign.php',
    'users/role.php',
    'dashboard/index.php',
    'settings/dashboard-greetings.php',
    'settings/country-regions.php',
    'users/edit.php',
] as $view) {
    $source = (string)file_get_contents($root.'/app/Views/'.$view);
    if ($source === '' || preg_match('/Database::|->(?:query|prepare|execute)\s*\(|offer_setting_value\s*\(|\$pdo\b/', $source)) {
        $fail('UID-/Werkzeug-/Benutzeransicht benötigt vorbereitete Daten: '.$view);
    }
}
foreach (['AuthenticationController','UserAdministrationController','DashboardGreetingController','RouteDistanceController'] as $class) {
    $source = (string)file_get_contents($root.'/app/Http/Controller/'.$class.'.php');
    if (preg_match('/RouteHandlerService::|->(?:query|prepare|exec)\s*\(/', $source)) {
        $fail('Benannter Controller darf keine Übergangs-Handler oder SQL verwenden: '.$class);
    }
}

// Outlook-Kontaktbeschreibung bleibt außerhalb des Frontcontrollers und der HTTP-Schicht.
$calendarContacts = (string)file_get_contents($root.'/app/Services/LeadCalendarContactService.php');
if (preg_match('/\$_(?:POST|GET|REQUEST|SESSION|SERVER)\b|Database::pdo|Auth::/', $calendarContacts)) {
    $fail('Outlook-Kontaktdaten benötigen explizite PDO-Verbindung und Leadwerte.');
}
$calendarDescription = (string)file_get_contents($root.'/app/Views/LeadCalendarDescriptionRenderer.php');
if (preg_match('/Database::|->(?:query|prepare|execute)\s*\(|\$pdo\b/', $calendarDescription)) {
    $fail('Outlook-Beschreibung benötigt vorbereitete Kontaktdaten.');
}

$leadAddressOptions = (string)file_get_contents($root.'/app/Services/LeadAddressOptionsService.php');
if ($leadAddressOptions === '' || preg_match('/\$_(?:POST|GET|REQUEST|SESSION|SERVER)\b|Database::pdo|Auth::|\bdb_table_(?:exists|columns)\s*\(/', $leadAddressOptions)) {
    $fail('Lead-Adressauswahl benötigt eine ausdrücklich übergebene PDO-Verbindung.');
}

$assignmentSelection = (string)file_get_contents($root.'/app/Services/WeMailAssignmentSelectionService.php');
if (preg_match('/\$_(?:POST|GET|REQUEST|SESSION|SERVER)\b|Database::pdo|Auth::/', $assignmentSelection)) {
    $fail('WeMail-Firmenauswahl benötigt explizite PDO-/Nachrichten-/Auswahldaten.');
}
$assignmentLookup = (string)file_get_contents($root.'/app/Http/Controller/WeMailAssignmentLookupController.php');
if (preg_match('/->(?:query|prepare|exec)\s*\(/', $assignmentLookup)) {
    $fail('WeMail-Lookupcontroller darf keinen Datenzugriff enthalten.');
}
