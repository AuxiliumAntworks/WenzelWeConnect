<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use PDO;
use RuntimeException;

final class OfferBlockEditSaveService
{
    /** @param array<string, mixed> $block */
    public function handle(PDO $pdo, int $offerId, int $blockInstanceId, array $block, int $offerCustomerIdForBlock): never
    {
            // Paket C-II-b2: price requests from the SPOT block need the tenant right "Preisanfrage stellen"; refuse before saving.
            if (isset($_POST['spot_price_request_start']) || isset($_POST['spot_price_request_send'])) \App\Tenancy\TenantPriceRequestAccess::guard('create');
            // v1293: Fallback für Browser/HTML-Konstellationen, in denen der Button-formaction
            // der Schnell-Preisanfrage-Übernahme nicht zuverlässig auf die eigene Route postet.
            // Wichtig: normaler Baustein-Speichern-POST darf trotz ausgewähltem Radio nicht übernehmen.
            $spotTakeoverRequested = isset($_POST['spot_takeover_action'])
                || (string)($_POST['w_save_action'] ?? '') === 'apply_spot_request'
                || (string)($_POST['save_action'] ?? '') === 'apply_spot_request';
            if ($spotTakeoverRequested) {
                csrf_check();
                \App\Tenancy\TenantPriceRequestAccess::guard('create');
                $requestId = (int)($_POST['spot_request_id'] ?? 0);
                if ($requestId > 0) \App\Tenancy\TenantPriceRequestAccess::requireRequest($pdo, $requestId, 'view');
                $result = \App\Services\SpotPriceRequestService::applyToBlock($pdo, $offerId, $blockInstanceId, $requestId, $_POST);
                redirect(\App\Services\SpotPriceRequestService::applyRedirectUrl($offerId, $blockInstanceId, $result, $requestId));
            }
    
            // v1437: Speichervorgänge eindeutig nach der gedrückten Aktion unterscheiden.
            // Der sichtbare Submit-Button hat Vorrang vor dem Hidden-Fallback, damit die
            // Navigation auch dann korrekt funktioniert, wenn JavaScript nicht ausgeführt wird.
            $requestedSaveAction = trim((string)($_POST['save_action'] ?? ''));
            if (isset($_POST['save_previous'])) { $requestedSaveAction = 'save_previous'; }
            if (isset($_POST['save_next'])) { $requestedSaveAction = 'save_next'; }
            if (isset($_POST['finish_save_next'])) { $requestedSaveAction = 'finish_save_next'; }
            if (isset($_POST['save_overview'])) { $requestedSaveAction = 'save_overview'; }
            if ($requestedSaveAction === '') {
                $requestedSaveAction = trim((string)($_POST['w_save_action'] ?? 'save'));
            }
            if (!in_array($requestedSaveAction, ['save', 'save_previous', 'save_next', 'finish_save_next', 'save_overview'], true)) {
                $requestedSaveAction = 'save';
            }
    
            $existingData = \App\Services\OfferBlockDataService::instanceData($block);
            $existingRawData = [];
            if (!empty($block['data_json'])) {
                $decodedExistingRawData = json_decode((string)$block['data_json'], true);
                if (is_array($decodedExistingRawData)) {
                    $existingRawData = $decodedExistingRawData;
                }
            }
    
            // Nutzerauftrag 11.11.2026: Leistungskatalog beim Speichern ins Angebot übernehmen, falls noch keine Kopie besteht.
            // Vor allen Lesewegen, damit Übernahme, weitere Laufzeiten und Ausgabe denselben Stand verwenden.
            if (OfferServiceCatalogSnapshot::applies($block) && !OfferServiceCatalogSnapshot::has($existingRawData)) {
                $capturedCatalog = OfferServiceCatalogSnapshot::capture($block);
                if ($capturedCatalog !== null) {
                    $existingRawData[OfferServiceCatalogSnapshot::KEY] = $capturedCatalog;
                    $existingData[OfferServiceCatalogSnapshot::KEY] = $capturedCatalog;
                    $block['data_json'] = json_encode($existingRawData, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                }
            }

            // Zuschlags-/Zusatzfelder werden nicht mehr im Angebots-Baustein bearbeitet.
            // Vorhandene bzw. aus der Baustein-Bibliothek geladene Werte bleiben beim Speichern erhalten.
            $pageBreakMode = \App\Services\OfferBlockPageFlowService::normalizeMode($_POST['page_break_mode'] ?? ($existingData['page_break_mode'] ?? 'none'));
            $pageBreakBefore = in_array($pageBreakMode, ['before','before_after'], true) ? 1 : 0;
            $pageBreakAfter = in_array($pageBreakMode, ['after','before_after'], true) ? 1 : 0;
            $keepTogether = isset($_POST['keep_together']) ? 1 : 0;
            // v1066: Technischen Editortyp bereits vor dem Speichern bestimmen.
            // Lagerlogistik darf nicht von einem optionalen Hidden-Marker oder einer
            // veralteten Instanz-Kategorie abhängen.
            $saveEditorKind = \App\Services\OfferBlockEditorRegistry::kind($block);
    
            $isAdditionalServicesSave = \App\Services\OfferServiceOptionsService::isAdditionalServicesBlock($block);
            $additionalFreightFilter = OfferAdditionalServiceFilter::fromPost($block, $_POST);
            $additionalTypeFilter = OfferAdditionalServiceFilter::typeFromPost($block, $_POST);
            $additionalCatalogBlock = OfferAdditionalServiceFilter::withData($block, [
                OfferAdditionalServiceFilter::KEY => $additionalFreightFilter,
                OfferAdditionalServiceFilter::TYPE_KEY => $additionalTypeFilter,
            ]);
            $takeoverAdditionalServicesRequested = $isAdditionalServicesSave && (
                isset($_POST['takeover_additional_services'])
                || (string)($_POST['takeover_additional_services_marker'] ?? '') === '1'
                || (string)($_POST['takeover_additional_services_marker'] ?? '') === 'on'
                || isset($_GET['force_takeover_additional_services'])
                || (string)($_POST['w_save_action'] ?? '') === 'takeover_additional_services'
                || (string)($_POST['save_action'] ?? '') === 'takeover_additional_services'
            );
    
            if ($takeoverAdditionalServicesRequested) {
                // v1186: Die Übernahme der zentralen Zusatzleistungen muss unmittelbar eine
                // Angebotskopie erzeugen. Der Button darf danach nicht wieder die Live-Hinweisbox
                // anzeigen. Deshalb wird der Snapshot hier als eigene, robuste Aktion gespeichert
                // und danach direkt in denselben Baustein zurückgeleitet.
                $rawExistingData = [];
                $decodedExistingData = json_decode((string)($block['data_json'] ?? ''), true);
                if (is_array($decodedExistingData)) { $rawExistingData = $decodedExistingData; }
                $serviceOptionsPayload = \App\Services\OfferServiceOptionsService::additionalServicesSnapshotForBlock($additionalCatalogBlock);
                $snapshotData = array_replace($rawExistingData, [
                    'editor' => 'service_options',
                    'service_options' => $serviceOptionsPayload,
                    'additional_transit_options' => OfferAdditionalTransitService::fromPost($block, $existingRawData, $_POST),
                    'additional_transit_page_break_before' => OfferAdditionalTransitService::pageBreakFromPost($block, $existingRawData, $_POST),
                    'additional_services_offer_specific' => true,
                    'service_options_offer_specific' => true,
                    'service_options_source' => 'offer_snapshot',
                    OfferAdditionalServiceFilter::KEY => $additionalFreightFilter,
                    OfferAdditionalServiceFilter::TYPE_KEY => $additionalTypeFilter,
                ]);
                if (isset($_POST['post_content'])) { $snapshotData['post_content'] = trim((string)$_POST['post_content']); }
                if (isset($_POST['content'])) { $snapshotData['content_intro_preserved'] = true; }
    
                $snapshotJson = json_encode($snapshotData, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                if ($snapshotJson === false) {
                    throw new RuntimeException('Die Zusatzleistungen konnten nicht als Angebotskopie gespeichert werden: '.json_last_error_msg());
                }
                $snapshotStmt = $pdo->prepare('UPDATE offer_block_instances SET content=:content, data_json=:data_json, updated_by=:updated_by, updated_at=NOW() WHERE id=:id AND offer_id=:offer_id');
                $snapshotStmt->execute([
                    ':content' => trim((string)($_POST['content'] ?? ($block['content'] ?? ''))),
                    ':data_json' => $snapshotJson,
                    ':updated_by' => current_user_id(),
                    ':id' => $blockInstanceId,
                    ':offer_id' => $offerId,
                ]);
                Audit::log('offer.additional_services.snapshot.created', current_user_id(), 'offer_block', (string)$blockInstanceId, [
                    'offer_id' => $offerId,
                    'items' => count($serviceOptionsPayload),
                ]);
                redirect('/system/offers/block-edit/?offer_id='.$offerId.'&id='.$blockInstanceId.'&saved=1&services_snapshot=1');
            }
    
            $reloadCurrentBlockTemplateRequested = (string)($_POST['w_save_action'] ?? '') === 'load_current_block_template' || isset($_POST['load_current_block_template']);
            if ($reloadCurrentBlockTemplateRequested) {
                \App\Services\OfferBlockTemplateService::reloadInstanceFromCurrentLibrary($pdo, (int)$offerId, (int)$blockInstanceId, $block, $_POST, current_user_id());
                \App\Services\OfferStructureService::applyAuto($pdo, (int)$offerId, false);
                redirect('/system/offers/block-edit/?offer_id='.$offerId.'&id='.$blockInstanceId.'&saved=1&template_loaded=1');
            }
    
            $existingAdditionalServicesSnapshot = $isAdditionalServicesSave && \App\Services\OfferServiceOptionsService::additionalServicesUseOfferSnapshot($existingData);
            $additionalServicesSnapshotAfterSave = $existingAdditionalServicesSnapshot;
            if ($isAdditionalServicesSave && ((string)($_POST['takeover_additional_services_marker'] ?? '') === '1' || isset($_POST['takeover_additional_services']))) {
                $serviceOptionsPayload = \App\Services\OfferServiceOptionsService::additionalServicesSnapshotForBlock($additionalCatalogBlock);
                $additionalServicesSnapshotAfterSave = true;
            } elseif (isset($_POST['service_title'])) {
                $serviceOptionsPayload = \App\Services\OfferServiceOptionsService::additionalOptionsFromPost($block, $existingData, $_POST);
                if ($isAdditionalServicesSave) { $additionalServicesSnapshotAfterSave = true; }
            } else {
                $serviceOptionsPayload = $existingData['service_options'] ?? [];
            }
    
            $existingSpotPdfPriceSettings = \App\Services\OfferFreightSpotService::pdfPriceSettings($existingData);
            $spotPdfSettingsPosted = isset($_POST['spot_pdf_price_settings_present']);
            $spotShowLtlUnitPricesPdf = $spotPdfSettingsPosted
                ? !empty($_POST['spot_show_ltl_unit_prices_pdf'])
                : (bool)$existingSpotPdfPriceSettings['ltl'];
            $spotShowFtlUnitPricesPdf = $spotPdfSettingsPosted
                ? !empty($_POST['spot_show_ftl_unit_prices_pdf'])
                : (bool)$existingSpotPdfPriceSettings['ftl'];
            $existingSpotPdfTotalSettings = \App\Services\OfferFreightSpotService::pdfTotalSettings($existingData);
            $spotPdfTotalSettingsPosted = isset($_POST['spot_pdf_total_settings_present']);
            $spotShowLtlTotalPricePdf = $spotPdfTotalSettingsPosted
                ? !empty($_POST['spot_show_ltl_total_price_pdf'])
                : (bool)$existingSpotPdfTotalSettings['ltl'];
            $spotShowFtlTotalPricePdf = $spotPdfTotalSettingsPosted
                ? !empty($_POST['spot_show_ftl_total_price_pdf'])
                : (bool)$existingSpotPdfTotalSettings['ftl'];
    
            $intermodalData = ($saveEditorKind === 'intermodal_route' || isset($_POST['intermodal_form_present']))
                ? (new IntermodalBlockService())->saveData($pdo, $existingData['intermodal'] ?? $existingData, $_POST)
                : IntermodalOfferService::effectiveData($existingData['intermodal'] ?? $existingData);

            $dataJson = [
                'amount' => isset($_POST['amount']) ? trim((string)$_POST['amount']) : ($existingData['amount'] ?? ''),
                'percent' => isset($_POST['percent']) ? trim((string)$_POST['percent']) : ($existingData['percent'] ?? ''),
                'source_url' => isset($_POST['source_url']) ? trim((string)$_POST['source_url']) : ($existingData['source_url'] ?? ''),
                'adjustment_timing' => isset($_POST['adjustment_timing']) ? trim((string)$_POST['adjustment_timing']) : ($existingData['adjustment_timing'] ?? ''),
                'free_fields' => [
                    'field_1' => isset($_POST['free_field_1']) ? trim((string)$_POST['free_field_1']) : ($existingData['free_fields']['field_1'] ?? ''),
                    'field_2' => isset($_POST['free_field_2']) ? trim((string)$_POST['free_field_2']) : ($existingData['free_fields']['field_2'] ?? ''),
                ],
                'scale_headers' => isset($_POST['scale_headers_text']) ? \App\Services\OfferBlockTextParser::headersFromText((string)$_POST['scale_headers_text'], \App\Services\OfferBlockDataService::scaleHeadersForOutput($existingData, $block)) : ($existingData['scale_headers'] ?? \App\Services\OfferBlockDataService::scaleHeadersForOutput($existingData, $block)),
                'scale_rows' => isset($_POST['scale_rows_text']) ? \App\Services\OfferBlockTextParser::rowsFromText((string)$_POST['scale_rows_text']) : ($existingData['scale_rows'] ?? []),
                // v220: Wenn der User die Staffel im Angebotsbaustein bearbeitet und leer speichert,
                // ist das eine bewusste leere Staffel. Dann darf nicht wieder aus Stammdaten oder
                // zentraler Treibstofftabelle zurückgefüllt werden.
                'scale_rows_touched' => isset($_POST['scale_rows_text']) ? true : (bool)($existingData['scale_rows_touched'] ?? false),
                'table_headers' => isset($_POST['table_headers_text']) ? array_map('trim', explode('|', (string)$_POST['table_headers_text'])) : ($existingData['table_headers'] ?? []),
                'table_rows' => isset($_POST['table_rows_text']) ? \App\Services\OfferBlockTextParser::rowsFromText((string)$_POST['table_rows_text']) : ($existingData['table_rows'] ?? []),
                // Nutzerauftrag 10.11.2026: Wie bei der Staffel ist eine im Angebot leer gespeicherte
                // Tabelle bewusst leer; PDF und Vorschau füllen sie nicht aus der Vorlage auf.
                'table_rows_touched' => isset($_POST['table_rows_text']) ? true : (bool)($existingData['table_rows_touched'] ?? false),
                'destinations' => isset($_POST['pickup_label']) || isset($_POST['delivery_label']) ? [
                    'pickup' => \App\Services\OfferDestinationService::fromPost($_POST, 'pickup', 'pickup'),
                    'delivery' => \App\Services\OfferDestinationService::fromPost($_POST, 'delivery', 'delivery'),
                ] : ($existingData['destinations'] ?? \App\Services\OfferDestinationService::normalize([])),
                'service_options' => $serviceOptionsPayload,
                'service_parameter_texts' => $existingRawData['service_parameter_texts'] ?? null,
                'transit_scale_overrides' => OfferTransitScaleService::fromPost($block, $existingRawData, $_POST),
                'transit_time_overrides' => OfferTransitScaleService::timeFromPost($block, $existingRawData, $_POST),
                'additional_transit_options' => OfferAdditionalTransitService::fromPost($block, $existingRawData, $_POST),
                'additional_transit_page_break_before' => OfferAdditionalTransitService::pageBreakFromPost($block, $existingRawData, $_POST),
                // v436: Checkboxen senden bei leerer Auswahl kein Feld. Der Hidden-Marker zeigt,
                // dass die Logistik-Zuordnung bewusst gespeichert wurde. Dadurch können sowohl
                // Teilmengen als auch eine leere Auswahl korrekt persistiert werden.
                'logistics_child_ids' => isset($_POST['logistics_child_ids_marker']) ? array_values(array_unique(array_filter(array_map('intval', (array)($_POST['logistics_child_ids'] ?? []))))) : ($existingData['logistics_child_ids'] ?? []),
                'logistics_child_ids_touched' => isset($_POST['logistics_child_ids_marker']) ? true : (bool)($existingData['logistics_child_ids_touched'] ?? false),
                'contact_child_ids' => isset($_POST['contact_child_ids_marker']) ? array_values(array_unique(array_filter(array_map('intval', (array)($_POST['contact_child_ids'] ?? []))))) : ($existingData['contact_child_ids'] ?? []),
                'contact_child_ids_touched' => isset($_POST['contact_child_ids_marker']) ? true : (bool)($existingData['contact_child_ids_touched'] ?? false),
                'booking_headline' => isset($_POST['booking_headline']) ? trim((string)$_POST['booking_headline']) : ($existingData['booking_headline'] ?? ''),
                'booking_intro_text' => isset($_POST['booking_intro_text']) ? trim((string)$_POST['booking_intro_text']) : ($existingData['booking_intro_text'] ?? ''),
                'booking_footer_text' => isset($_POST['booking_footer_text']) ? trim((string)$_POST['booking_footer_text']) : ($existingData['booking_footer_text'] ?? ''),
                'spot_service_date_from' => isset($_POST['spot_service_date_from']) ? trim((string)$_POST['spot_service_date_from']) : ($existingData['spot_service_date_from'] ?? ''),
                'spot_service_date_to' => isset($_POST['spot_service_date_to']) ? trim((string)$_POST['spot_service_date_to']) : ($existingData['spot_service_date_to'] ?? ''),
                'spot_transit_time' => isset($_POST['spot_transit_time']) ? trim((string)$_POST['spot_transit_time']) : ($existingData['spot_transit_time'] ?? ''),
                'spot_service_description' => isset($_POST['spot_service_description']) ? trim((string)$_POST['spot_service_description']) : ($existingData['spot_service_description'] ?? ''),
                'spot_dispatcher_user_id' => isset($_POST['spot_dispatcher_user_id']) ? (int)$_POST['spot_dispatcher_user_id'] : (int)($existingData['spot_dispatcher_user_id'] ?? 0),
                'spot_dispatcher_source' => (string)($existingData['spot_dispatcher_source'] ?? ''),
                'spot_price_request_id' => (int)($existingData['spot_price_request_id'] ?? 0),
                'spot_show_ltl_unit_prices_pdf' => $spotShowLtlUnitPricesPdf,
                'spot_show_ftl_unit_prices_pdf' => $spotShowFtlUnitPricesPdf,
                'spot_pdf_price_settings_v2' => $spotPdfSettingsPosted ? true : (bool)$existingSpotPdfPriceSettings['explicit'],
                'spot_show_ltl_relation_total_price_pdf' => isset($_POST['spot_pdf_relation_total_settings_present']) ? !empty($_POST['spot_show_ltl_relation_total_price_pdf']) : !empty($existingData['spot_show_ltl_relation_total_price_pdf']),
                'spot_show_ltl_total_price_pdf' => $spotShowLtlTotalPricePdf,
                'spot_show_ftl_total_price_pdf' => $spotShowFtlTotalPricePdf,
                'spot_pdf_total_settings_v1' => $spotPdfTotalSettingsPosted ? true : (bool)$existingSpotPdfTotalSettings['explicit'],
                // Legacy-Feld bleibt als OR-Wert bestehen, wird für die neue PDF-Ausgabe aber nicht mehr ausgewertet.
                'spot_show_unit_prices_pdf' => $spotShowLtlUnitPricesPdf || $spotShowFtlUnitPricesPdf,
                'spot_rows' => (isset($_POST['spot_quantity']) || isset($_POST['spot_ltl_relations_marker']) || isset($_POST['spot_ftl_relations_marker']) || isset($_POST['spot_ltl_relations']) || isset($_POST['spot_ftl_relations']) || isset($_POST['spot_other_rows'])) ? \App\Services\OfferFreightSpotService::rowsFromPost($_POST, \App\Services\LoadEquipmentCatalogService::labels($pdo)) : ($existingData['spot_rows'] ?? []),
                'selected_service_id' => isset($_POST['selected_service_id']) ? (int)$_POST['selected_service_id'] : ($existingData['selected_service_id'] ?? null),
                'warehouse' => ($saveEditorKind === 'warehouse_logistics' || isset($_POST['warehouse_form_present']))
                    ? \App\Services\OfferWarehouseService::dataFromPost($_POST, \App\Services\OfferWarehouseService::effectiveData($existingData))
                    : (isset($existingData['warehouse']) && is_array($existingData['warehouse']) ? $existingData['warehouse'] : \App\Services\OfferWarehouseService::effectiveData($existingData)),
                'intermodal' => $intermodalData,
                'page_break_before' => (bool)$pageBreakBefore,
                'page_break_after' => (bool)$pageBreakAfter,
                'page_break_mode' => $pageBreakMode,
                'keep_together' => (bool)$keepTogether,
                'text_align' => \App\Services\OfferTextAlignmentService::normalize($_POST['text_align'] ?? ($existingData['text_align'] ?? ($block['default_text_align'] ?? 'left'))),
                'post_content' => trim((string)($_POST['post_content'] ?? ($existingData['post_content'] ?? ''))),
                'loaded_from_block' => $existingData['loaded_from_block'] ?? null,
            ];
    
            if (OfferServiceCatalogSnapshot::applies($block) && OfferServiceCatalogSnapshot::has($existingRawData)) {
                $dataJson[OfferServiceCatalogSnapshot::KEY] = $existingRawData[OfferServiceCatalogSnapshot::KEY];
            }
            if (OfferManualOrder::rank($block)>0) $dataJson['offer_manual_order']=OfferManualOrder::rank($block);

            if (OfferServiceGroupLayout::hasDestinationFreightOrder($block)) {
                $dataJson['destination_freight_manual_order'] = true;
            }

            if (\App\Services\OfferPdfDocumentService::isIntroBlock($block)) {
                // Die automatische Standard-/Tagespreisvorlage darf eine anschließend
                // manuell bearbeitete Einleitung beim Redirect nicht erneut überschreiben.
                // \App\Services\OfferBlockDataService::instanceData() gibt diese technischen Merker bewusst nicht
                // zurück; deshalb werden sie aus dem unveränderten data_json übernommen.
                foreach (['auto_intro_template_applied', 'auto_text_template_id', 'auto_text_template_title'] as $introMetaKey) {
                    if (array_key_exists($introMetaKey, $existingRawData)) {
                        $dataJson[$introMetaKey] = $existingRawData[$introMetaKey];
                    }
                }
                $dataJson['auto_intro_template_profile'] = \App\Services\OfferContactRoleService::isPureDailyPriceOffer($pdo, $offerId)
                    ? 'daily_price'
                    : 'standard';
                $dataJson['auto_intro_template_manually_edited'] = true;
            }
    
            if ($saveEditorKind === 'warehouse_logistics') {
                // Lagerlogistik immer kanonisch unter data_json.warehouse speichern.
                $warehousePayload = \App\Services\OfferWarehouseService::dataFromPost($_POST, \App\Services\OfferWarehouseService::effectiveData($existingData));
                $dataJson['editor'] = 'warehouse_logistics';
                $dataJson['warehouse'] = $warehousePayload;
    
                // Root-Felder für ältere Renderer/Bestandsdaten spiegeln.
                foreach ($warehousePayload as $warehouseKey => $warehouseValue) {
                    $dataJson[$warehouseKey] = $warehouseValue;
                }
            }
    
            if ($saveEditorKind === 'intermodal_route') {
                $dataJson['editor'] = 'intermodal_route';
                $dataJson['intermodal'] = $intermodalData;
            }

            if ($saveEditorKind === 'ftl_price_list') {
                $dataJson['editor'] = 'ftl_price_list';
                $dataJson['ftl_price_list'] = FtlPriceListService::fromPost(
                    $_POST, $existingData['ftl_price_list'] ?? [], CountryCatalogService::options($pdo)
                );
            }

            if ($saveEditorKind === 'sea_freight') {
                $existingSeaFreightData = $existingData['sea_freight'] ?? $existingData;
                $existingSeaFreightData = array_replace(
                    $existingSeaFreightData,
                    \App\Services\SeaFreightOfferService::catalogsForBlockInstance($block)
                );
                $existingSeaFreightData['load_equipment_options'] = \App\Services\LoadEquipmentCatalogService::optionsForCategory($pdo, 'sea_freight');
                $dataJson['editor'] = 'sea_freight';
                try {
                    $dataJson['sea_freight'] = \App\Services\SeaFreightOfferService::dataFromPost(
                        $existingSeaFreightData,
                        \App\Services\SeaFreightOfferService::validUntilForOffer($pdo, $offerId),
                        \App\Services\SeaFreightOfferService::definitionsForBlockInstance($block)
                    );
                } catch (\InvalidArgumentException $exception) {
                    http_response_code(422);
                    echo (new \App\Views\ViewRenderer())->render('offers/sea-freight-validation-error', [
                        'message' => $exception->getMessage(), 'offerId' => $offerId, 'blockInstanceId' => $blockInstanceId,
                    ]);
                    exit;
                }
            }
    
            if ($saveEditorKind === 'special_transport') {
                // Nutzerauftrag 26.11.2026: Eingabefehler (SpecialTransportValidationException) zeigt der Controller
                // auf derselben Seite mit markiertem Feld an; bis hierher wurde nichts gespeichert.
                $dataJson['editor'] = 'special_transport';
                $dataJson['special_transport'] = \App\Services\SpecialTransportOfferService::dataFromPost(
                    $_POST,
                    is_array($existingData['special_transport'] ?? null) ? $existingData['special_transport'] : [],
                    \App\Services\SpecialTransportOfferService::catalogForInstance($block)
                );
            }

            if ($saveEditorKind === 'freight_spot') {
                $dataJson['editor'] = 'freight_spot';
                try {
                    $dataJson['spot_tours'] = OfferFreightTourService::fromPost(
                        $_POST, (array)($existingData['spot_tours'] ?? []), CountryCatalogService::options($pdo)
                    );
                } catch (\InvalidArgumentException $exception) {
                    http_response_code(422);
                    echo (new \App\Views\ViewRenderer())->render('offers/spot/tour-validation-error', [
                        'message'=>$exception->getMessage(), 'offerId'=>$offerId, 'blockInstanceId'=>$blockInstanceId,
                    ]);
                    exit;
                }

                $validDispatcherIds = \App\Services\SpotPriceRequestService::filterDispatcherUserIds($pdo, [(int)($dataJson['spot_dispatcher_user_id'] ?? 0)]);
                $dataJson['spot_dispatcher_user_id'] = (int)($validDispatcherIds[0] ?? 0);
                if ($dataJson['spot_dispatcher_user_id'] > 0 && trim((string)$dataJson['spot_dispatcher_source']) === '') {
                    $dataJson['spot_dispatcher_source'] = 'manual';
                } elseif ($dataJson['spot_dispatcher_user_id'] <= 0) {
                    $dataJson['spot_dispatcher_source'] = '';
                }
            }
    
            if (OfferServiceSections::separated($block)) $dataJson[OfferServiceSections::KEY] = 1;
            if ($isAdditionalServicesSave) {
                $dataJson[OfferAdditionalServiceFilter::KEY] = $additionalFreightFilter;
                $dataJson[OfferAdditionalServiceFilter::TYPE_KEY] = $additionalTypeFilter;
                $dataJson['editor'] = 'service_options';
                $dataJson['additional_services_offer_specific'] = (bool)$additionalServicesSnapshotAfterSave;
                $dataJson['service_options_offer_specific'] = (bool)$additionalServicesSnapshotAfterSave;
                $dataJson['service_options_source'] = $additionalServicesSnapshotAfterSave ? 'offer_snapshot' : 'central_live';
                if ($additionalServicesSnapshotAfterSave && empty($dataJson['service_options'])) {
                    $dataJson['service_options'] = [];
                }
            }
    
            if (\App\Services\OfferBlockEditorRegistry::isLogisticsGroup($block)) {
                $dataJson['editor'] = 'logistics_group';
                $dataJson['loaded_from_block'] = true;
                $dataJson['freight_type'] = \App\Services\OfferLogisticsContextService::normalizeFreightType(
                    $_POST['freight_type'] ?? ($existingData['freight_type'] ?? 'general')
                );
                if (isset($_POST['logistics_child_ids_marker'])) {
                    $filteredChildIds = [];
                    foreach ((array)($dataJson['logistics_child_ids'] ?? []) as $childId) {
                        $childId = (int)$childId;
                        if ($childId > 0) { $filteredChildIds[$childId] = true; }
                    }
                    $dataJson['logistics_child_ids'] = array_keys($filteredChildIds);
                }
            }
    
            if (\App\Services\OfferContactBlockService::isGroup($block)) {
                $dataJson['editor'] = 'contact_group';
                $dataJson['loaded_from_block'] = true;
                if (isset($_POST['contact_child_ids_marker'])) {
                    $assignedElsewhere = \App\Services\OfferContactBlockService::childIdsAssignedElsewhere($pdo, (int)$offerId, (int)$blockInstanceId);
                    $filteredChildIds = [];
                    foreach ((array)($dataJson['contact_child_ids'] ?? []) as $childId) {
                        $childId = (int)$childId;
                        if ($childId > 0 && !isset($assignedElsewhere[$childId])) { $filteredChildIds[$childId] = true; }
                    }
                    $dataJson['contact_child_ids'] = array_keys($filteredChildIds);
                }
            }
    
            if (\App\Services\OfferBlockEditorRegistry::isContactPlaceholder($block)) {
                $config = \App\Services\OfferBlockDataService::config($block);
                $dataJson['editor'] = 'contact_placeholder';
                $dataJson['is_locked'] = true;
                $placeholderSource = $existingData['placeholder_source'] ?? ($config['placeholder_source'] ?? $config['source'] ?? 'offer_contacts');
                if (!is_scalar($placeholderSource)) {
                    $placeholderSource = 'offer_contacts';
                }
                $dataJson['placeholder_source'] = (string)$placeholderSource;
                // Preserve historical role settings until the offer-wide controls are saved.
                // Posted block controls are intentionally ignored.
                $historicalContactData = json_decode((string)($block['data_json'] ?? ''), true);
                if (is_array($historicalContactData['contact_output_roles'] ?? null)) {
                    $dataJson['contact_output_roles'] = $historicalContactData['contact_output_roles'];
                }

                $postContent = $existingData['post_content'] ?? '';
                $dataJson['post_content'] = is_scalar($postContent) ? (string)$postContent : '';

            }
    
            if (\App\Services\OfferPaymentTermsService::isPaymentTermsBlock($block)) {
                // Keine aufgelösten Kundenwerte als versteckte Momentaufnahme mitspeichern.
                foreach (['content', 'payment_terms_text', 'invoice_cycle_text', 'payment_terms_source', 'invoice_cycle_source', 'daily_price'] as $snapshotKey) {
                    unset($dataJson[$snapshotKey]);
                }
                $dataJson['editor'] = 'free_text';
                $dataJson['system_content'] = 'customer_payment_terms';
                $dataJson['content_mode'] = 'variables';
                $dataJson['default_edit_status'] = 'complete';
                $dataJson['loaded_from_block'] = true;
            }

            [$savedContent, $dataJson] = OfferSvsProhibitedCustomerService::forSave(
                $block, $existingRawData, $dataJson, $_POST
            );
            if (OfferLvsProhibitedCustomerService::applies($block)) {
                [$savedContent, $dataJson] = OfferLvsProhibitedCustomerService::forSave(
                    $block, $existingRawData, $dataJson, $_POST
                );
            }
            // Nutzerauftrag 11.11.2026: Tauschgebühren-Zeilen; Inhalt wird daraus wie bisher erzeugt.
            [$savedContent, $dataJson] = OfferSwapFeeService::forSave(
                $block, $savedContent, $dataJson, $_POST, OfferSwapFeeService::applies($block) ? OfferSwapFeeService::catalog($pdo) : []
            );
    
            $setParts = [
                'group_code=:group_code',
                'display_number=:display_number',
                'document_sort_order=:document_sort_order',
                'title=:title',
                'content=:content',
                'data_json=:data_json',
                'page_hint=:page_hint',
                'edit_status=:edit_status',
                'required_hint=:required_hint',
                'updated_by=:updated_by',
                'updated_at=NOW()',
            ];
            $params = [
                ':group_code'=>(string)($block['group_code'] ?? ''),
                ':display_number'=>(string)($block['display_number'] ?? ''),
                ':document_sort_order'=>(int)($block['document_sort_order'] ?? 100),
                ':title'=>trim((string)($_POST['title'] ?? '')),
                ':content'=>\App\Services\OfferPaymentTermsService::isPaymentTermsBlock($block)
                    ? \App\Services\OfferPaymentTermsService::contentTemplate()
                    : (\App\Services\OfferBlockEditorRegistry::isContactPlaceholder($block) ? (string)($block['content'] ?? '') : $savedContent),
                ':data_json'=>(function(array $payload): string {
                    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                    if ($json === false) {
                        throw new RuntimeException('Die Bausteindaten konnten nicht als JSON gespeichert werden: '.json_last_error_msg());
                    }
                    return $json;
                })($dataJson),
                ':page_hint'=>trim((string)($_POST['page_hint'] ?? '')),
                ':edit_status'=>$requestedSaveAction === 'finish_save_next'
                    ? 'complete'
                    : (in_array(trim((string)($_POST['edit_status'] ?? 'open')), ['open', 'complete', 'skipped'], true)
                        ? trim((string)($_POST['edit_status'] ?? 'open'))
                        : 'open'),
                ':required_hint'=>trim((string)($_POST['required_hint'] ?? ($block['required_hint'] ?? ''))),
                ':updated_by'=>current_user_id(),
                ':id'=>$blockInstanceId,
                ':offer_id'=>$offerId,
            ];
            if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_instances', 'page_break_before')) {
                $setParts[] = 'page_break_before=:page_break_before';
                $params[':page_break_before'] = $pageBreakBefore;
            }
            if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_instances', 'page_break_after')) {
                $setParts[] = 'page_break_after=:page_break_after';
                $params[':page_break_after'] = $pageBreakAfter;
            }
    
            if ($saveEditorKind === 'ftl_price_list') {
                FtlPriceListWriteService::execute($pdo, (int)current_user_id(), $offerId, $blockInstanceId,
                    is_string($_POST['ftl_price_revision'] ?? null) ? $_POST['ftl_price_revision'] : '', $setParts, $params);
            } else {
                $updateStmt = $pdo->prepare('UPDATE offer_block_instances SET '.implode(', ', $setParts).' WHERE id=:id AND offer_id=:offer_id');
                $updateStmt->execute($params);
            }
            // Paket C-II-b2 (W1): the dispatcher list is tenant-aware (SpotPriceRequestService::dispatcherUsers).
            if ($saveEditorKind === 'freight_spot') {
                \App\Services\OfferSpotDispatcherService::save($pdo, (int)$offerId, (int)$dataJson['spot_dispatcher_user_id']);
            }
    
            if (\App\Services\OfferPdfDocumentService::isIntroBlock($block)) {
                $verifyIntroStmt = $pdo->prepare('SELECT content, data_json FROM offer_block_instances WHERE id=:id AND offer_id=:offer_id LIMIT 1');
                $verifyIntroStmt->execute([':id'=>$blockInstanceId, ':offer_id'=>$offerId]);
                $storedIntro = $verifyIntroStmt->fetch(PDO::FETCH_ASSOC) ?: [];
                $storedIntroData = json_decode((string)($storedIntro['data_json'] ?? ''), true);
                if ((string)($storedIntro['content'] ?? '') !== (string)$params[':content']
                    || !is_array($storedIntroData)
                    || trim((string)($storedIntroData['auto_intro_template_profile'] ?? '')) === ''
                    || empty($storedIntroData['auto_intro_template_manually_edited'])
                ) {
                    throw new RuntimeException('Der Einleitungstext wurde nicht vollständig gespeichert.');
                }
            }
    
            if ($saveEditorKind === 'warehouse_logistics') {
                // Erst nach dem UPDATE erneut lesen und alle Felder verifizieren.
                $verifyStmt = $pdo->prepare('SELECT data_json FROM offer_block_instances WHERE id=:id AND offer_id=:offer_id LIMIT 1');
                $verifyStmt->execute([':id'=>$blockInstanceId, ':offer_id'=>$offerId]);
                $verifyRaw = (string)($verifyStmt->fetchColumn() ?: '');
                $verifyData = $verifyRaw !== '' ? json_decode($verifyRaw, true) : null;
                $storedWarehouse = is_array($verifyData) ? \App\Services\OfferWarehouseService::effectiveData($verifyData) : [];
                $expectedWarehouse = (array)($dataJson['warehouse'] ?? []);
    
                $normalizeWarehouseVerifyValue = static function ($value) {
                    if (is_array($value)) {
                        $value = array_values(array_map(static fn($v) => trim((string)$v), $value));
                        sort($value);
                        return $value;
                    }
                    return trim((string)$value);
                };
                $failedWarehouseFields = [];
                foreach ($expectedWarehouse as $field => $expectedValue) {
                    $storedValue = $storedWarehouse[$field] ?? (is_array($expectedValue) ? [] : '');
                    if ($normalizeWarehouseVerifyValue($storedValue) !== $normalizeWarehouseVerifyValue($expectedValue)) {
                        $failedWarehouseFields[] = (string)$field;
                    }
                }
                if (!is_array($verifyData)
                    || !isset($verifyData['warehouse'])
                    || !is_array($verifyData['warehouse'])
                    || $failedWarehouseFields
                ) {
                    throw new RuntimeException(
                        'Die Lagerlogistik-Daten wurden nicht vollständig gespeichert'
                        .($failedWarehouseFields ? ': '.implode(', ', $failedWarehouseFields) : '.')
                    );
                }
            }
    
            if (\App\Services\OfferBlockEditorRegistry::isLogisticsGroup($block) && isset($_POST['logistics_child_ids_marker'])) {
                \App\Services\OfferStructureService::syncSelectedChildren($pdo, (int)$offerId, (int)$blockInstanceId, 'logistics_container', (array)($dataJson['logistics_child_ids'] ?? []));
            }
            \App\Services\OfferStructureService::applyAuto($pdo, (int)$offerId, false);
            try {
                OfferCompanyService::assertOfferBlocksAllowed($pdo, (int)$offerId);
            } catch (OfferCompanyRuleViolation $exception) {
                $pdo->prepare('UPDATE offer_block_instances SET title=:title,content=:content,data_json=:data_json,updated_at=NOW() WHERE id=:id AND offer_id=:offer_id')->execute([
                    ':title'=>$block['title']??null, ':content'=>$block['content']??null, ':data_json'=>$block['data_json']??null,
                    ':id'=>$blockInstanceId, ':offer_id'=>$offerId,
                ]);
                redirect('/system/offers/show?id='.$offerId.'&company_rule='.OfferCompanyService::violationCode($exception));
            }
            if ($saveEditorKind === 'freight_spot' && (isset($_POST['spot_price_request_start']) || isset($_POST['spot_price_request_send']))) {
                redirect('/system/offers/price-requests/create?source_offer_id='.$offerId.'&source_block_instance_id='.$blockInstanceId);
            }
            if ($requestedSaveAction === 'save_previous') {
                $previousBlockId = OfferStructureService::previousBlockId($pdo, $offerId, $blockInstanceId);
                redirect(OfferBlockNavigationService::previousUrl($offerId, $previousBlockId));
            }
            if (in_array($requestedSaveAction, ['save_next', 'finish_save_next'], true)) {
                $freightStep = OfferBlockEditorRegistry::isFreightMatrix($block);
                $nextBlockId = $freightStep ? 0 : OfferStructureService::nextBlockId($pdo, $offerId, $blockInstanceId);
                redirect(OfferBlockNavigationService::nextUrl($offerId, $blockInstanceId, $nextBlockId, $freightStep, true, $requestedSaveAction === 'finish_save_next'));
            }
            if ($requestedSaveAction === 'save_overview') {
                redirect('/system/offers/show?id='.$offerId.'&saved=1&block_saved=1');
            }
            redirect('/system/offers/block-edit/?offer_id='.$offerId.'&id='.$blockInstanceId.'&saved=1');
    }
}
