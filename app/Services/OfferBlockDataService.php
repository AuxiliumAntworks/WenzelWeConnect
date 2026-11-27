<?php
declare(strict_types=1);

namespace App\Services;

final class OfferBlockDataService
{
    public static function config(array $block): array {
        $raw = $block['config_json'] ?? null;

        // In einigen Workflows liegt config_json bereits als dekodiertes Array vor.
        // Ein erzwungener String-Cast würde dann "Array to string conversion" auslösen.
        if (is_array($raw)) {
            return $raw;
        }

        if ($raw === null || $raw === '') {
            return [];
        }

        if (!is_scalar($raw)) {
            return [];
        }

        $raw = trim((string)$raw);
        if ($raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    public static function configWithEditor(array $block, string $editor): array {
        $config = self::config($block);
        $config['editor'] = $editor;
        return $config;
    }

    public static function defaultDataWithEditor(array $block, string $editor, array $post): array {
        $raw = (string)($block['default_data_json'] ?? '');
        $data = [];
        if ($raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $data = $decoded;
            }
        }

        $data['amount'] = (string)($data['amount'] ?? '');
        $data['percent'] = (string)($data['percent'] ?? '');
        $data['source_url'] = (string)($data['source_url'] ?? '');
        $data['adjustment_timing'] = (string)($data['adjustment_timing'] ?? '');
        $data['free_fields'] = (isset($data['free_fields']) && is_array($data['free_fields'])) ? $data['free_fields'] : ['field_1'=>'', 'field_2'=>''];
        $data['loaded_from_block'] = true;

        if ($editor === 'scale') {
            if (empty($data['scale_headers']) || !is_array($data['scale_headers'])) {
                $data['scale_headers'] = ['Staffel', 'Wert', 'Hinweis'];
            }
            if (empty($data['scale_rows']) || !is_array($data['scale_rows'])) {
                $rows = \App\Services\OfferBlockTextParser::rowsFromText((string)($block['default_content'] ?? ''));
                $data['scale_rows'] = $rows ?: [['Stufe 1', '', '']];
            }
        } elseif ($editor === 'table') {
            if (empty($data['table_headers']) || !is_array($data['table_headers'])) {
                $data['table_headers'] = ['Spalte 1', 'Spalte 2', 'Spalte 3'];
            }
            if (empty($data['table_rows']) || !is_array($data['table_rows'])) {
                $data['table_rows'] = [['', '', '']];
            }
        } elseif ($editor === 'destination') {
            if (empty($data['destinations']) || !is_array($data['destinations'])) {
                $data['destinations'] = ['pickup' => \App\Services\OfferDestinationService::emptyRow('pickup'), 'delivery' => \App\Services\OfferDestinationService::emptyRow('delivery')];
            }
        } elseif ($editor === 'service_options') {
            if (empty($data['service_options']) || !is_array($data['service_options'])) {
                $data['service_options'] = [\App\Services\OfferServiceOptionsService::emptyItem()];
            }
        } elseif ($editor === 'warehouse_logistics') {
            $data['editor'] = 'warehouse_logistics';
            $data += \App\Services\OfferWarehouseService::dataFromPost($post, $data);
        } elseif ($editor === 'intermodal_route') {
            $data['editor'] = 'intermodal_route';
            $data['intermodal'] = \App\Services\IntermodalOfferService::effectiveData($data['intermodal'] ?? $data);
        } elseif ($editor === 'ftl_price_list') {
            $data['editor'] = 'ftl_price_list';
            $data['ftl_price_list'] = FtlPriceListService::normalize($data['ftl_price_list'] ?? []);
        } elseif ($editor === 'sea_freight') {
            $data['editor'] = 'sea_freight';
            $data['sea_freight'] = \App\Services\SeaFreightOfferService::effectiveData($data['sea_freight'] ?? $data);
        } elseif ($editor === 'special_transport') {
            // Bausteinvorlage: nur den Katalog führen (Pflege in der Bausteinbearbeitung).
            $section = is_array($data['special_transport'] ?? null) ? $data['special_transport'] : [];
            $data['editor'] = 'special_transport';
            $data['special_transport'] = ['catalog' => \App\Services\SpecialTransportOfferService::catalog($section['catalog'] ?? null)];
        } elseif ($editor === 'freight_spot') {
            $data['editor'] = 'freight_spot';
            $data['spot_service_date_from'] = (string)($data['spot_service_date_from'] ?? '');
            $data['spot_service_date_to'] = (string)($data['spot_service_date_to'] ?? '');
            $data['spot_transit_time'] = (string)($data['spot_transit_time'] ?? '');
            $data['spot_service_description'] = (string)($data['spot_service_description'] ?? '');
            $spotPdfPriceSettings = \App\Services\OfferFreightSpotService::pdfPriceSettings($data);
            $spotPdfTotalSettings = \App\Services\OfferFreightSpotService::pdfTotalSettings($data);
            $data['spot_show_ltl_unit_prices_pdf'] = $spotPdfPriceSettings['ltl'];
            $data['spot_show_ftl_unit_prices_pdf'] = $spotPdfPriceSettings['ftl'];
            $data['spot_pdf_price_settings_v2'] = $spotPdfPriceSettings['explicit'];
            $data['spot_show_ltl_total_price_pdf'] = $spotPdfTotalSettings['ltl'];
            $data['spot_show_ftl_total_price_pdf'] = $spotPdfTotalSettings['ftl'];
            $data['spot_pdf_total_settings_v1'] = $spotPdfTotalSettings['explicit'];
            // Legacy-Feld nur als technische Kompatibilitätsinformation weiterführen.
            $data['spot_show_unit_prices_pdf'] = $spotPdfPriceSettings['ltl'] || $spotPdfPriceSettings['ftl'];
            if (empty($data['spot_rows']) || !is_array($data['spot_rows'])) {
                $data['spot_rows'] = [\App\Services\OfferFreightSpotService::emptyRow()];
            }
        } elseif ($editor === 'logistics_group') {
            $data['editor'] = 'logistics_group';
            $data['loaded_from_block'] = true;
        } elseif ($editor === 'contact_placeholder') {
            $data['editor'] = 'contact_placeholder';
            $data['is_locked'] = true;
            $data['placeholder_source'] = $data['placeholder_source'] ?? \App\Services\OfferBlockEditorRegistry::contactPlaceholderDefaultSource($block);
            $data['loaded_from_block'] = true;
        }

        return $data;
    }

    public static function defaultData(array $block): array {
        $defaultData = [];
        if (array_key_exists('default_data_json', $block) && !empty($block['default_data_json'])) {
            $decoded = json_decode((string)$block['default_data_json'], true);
            if (is_array($decoded)) {
                $defaultData = $decoded;
            }
        }
        return array_merge([
            'amount' => '',
            'percent' => '',
            'source_url' => '',
            'adjustment_timing' => '',
            'free_fields' => [
                'field_1' => '',
                'field_2' => '',
            ],
            'scale_headers' => ['Staffel', 'Wert', 'Hinweis'],
            'scale_rows' => [],
            'table_headers' => [],
            'table_rows' => [],
            'destinations' => [
                'pickup' => \App\Services\OfferDestinationService::emptyRow('pickup'),
                'delivery' => \App\Services\OfferDestinationService::emptyRow('delivery'),
            ],
            'service_options' => [],
            'spot_service_date_from' => '',
            'spot_service_date_to' => '',
            'spot_transit_time' => '',
            'spot_service_description' => '',
            'spot_dispatcher_user_id' => 0,
            'spot_dispatcher_source' => '',
            'spot_price_request_id' => 0,
            'spot_show_ltl_unit_prices_pdf' => false,
            'spot_show_ftl_unit_prices_pdf' => false,
            'spot_pdf_price_settings_v2' => false,
            'spot_show_ltl_relation_total_price_pdf' => false,
            'spot_show_ltl_total_price_pdf' => true,
            'spot_show_ftl_total_price_pdf' => true,
            'spot_pdf_total_settings_v1' => false,
            'spot_show_unit_prices_pdf' => false,
            'spot_rows' => [],
            'intermodal' => \App\Services\IntermodalOfferService::emptyData(),
            'loaded_from_block' => true,
        ], $defaultData);
    }

    public static function instanceData(array $block): array {
        $data = [];
        if (!empty($block['data_json'])) {
            $decoded = json_decode((string)$block['data_json'], true);
            if (is_array($decoded)) {
                $data = $decoded;
            }
        }
        $freeFields = $data['free_fields'] ?? [];
        if (!is_array($freeFields)) {
            $freeFields = [];
        }
        $spotPdfPriceSettings = \App\Services\OfferFreightSpotService::pdfPriceSettings($data);
        $spotPdfTotalSettings = \App\Services\OfferFreightSpotService::pdfTotalSettings($data);
        return [
            'amount' => (string)($data['amount'] ?? ''),
            'percent' => (string)($data['percent'] ?? ''),
            'source_url' => (string)($data['source_url'] ?? ''),
            'adjustment_timing' => (string)($data['adjustment_timing'] ?? ''),
            'free_fields' => [
                'field_1' => (string)($freeFields['field_1'] ?? ''),
                'field_2' => (string)($freeFields['field_2'] ?? ''),
            ],
            'scale_headers' => (isset($data['scale_headers']) && is_array($data['scale_headers'])) ? $data['scale_headers'] : \App\Services\OfferBlockDataService::scaleHeadersForOutput($data, $block),
            'scale_rows' => (isset($data['scale_rows']) && is_array($data['scale_rows'])) ? $data['scale_rows'] : [],
            'scale_rows_touched' => (bool)($data['scale_rows_touched'] ?? false),
            'svs_prohibited_customer' => !empty($data['svs_prohibited_customer']),
            'svs_standard' => is_array($data['svs_standard'] ?? null) ? $data['svs_standard'] : [],
            'lvs_prohibited_customer' => !empty($data['lvs_prohibited_customer']),
            'lvs_standard' => is_array($data['lvs_standard'] ?? null) ? $data['lvs_standard'] : [],
            'table_headers' => (isset($data['table_headers']) && is_array($data['table_headers'])) ? $data['table_headers'] : [],
            'table_rows' => (isset($data['table_rows']) && is_array($data['table_rows'])) ? $data['table_rows'] : [],
            'table_rows_touched' => (bool)($data['table_rows_touched'] ?? false),
            'destinations' => \App\Services\OfferDestinationService::normalize($data),
            'service_options' => \App\Services\OfferServiceOptionsService::normalizeOptions($data),
            'additional_transit_page_break_before' => !empty($data['additional_transit_page_break_before']),
            'additional_transit_options' => is_array($data['additional_transit_options'] ?? null) ? $data['additional_transit_options'] : null,
            'additional_services_offer_specific' => !empty($data['additional_services_offer_specific']) || !empty($data['service_options_offer_specific']) || in_array(strtolower(trim((string)($data['service_options_source'] ?? ''))), ['offer_snapshot','offer_specific'], true),
            'service_options_offer_specific' => !empty($data['service_options_offer_specific']) || !empty($data['additional_services_offer_specific']),
            'service_options_source' => (string)($data['service_options_source'] ?? ''),
            // Die Frachtart ist Instanzdatum der Frachtmatrix bzw. Logistik-Gruppe.
            // Sie muss beim normalisierten Laden erhalten bleiben, damit Laufzeiten
            // und Zusatzleistungen nach Stückgut/LTL/FTL gefiltert werden können.
            'freight_type' => (string)($data['freight_type'] ?? ''),
            'spot_service_date_from' => (string)($data['spot_service_date_from'] ?? ''),
            'spot_service_date_to' => (string)($data['spot_service_date_to'] ?? ''),
            'spot_transit_time' => (string)($data['spot_transit_time'] ?? ''),
            'spot_service_description' => (string)($data['spot_service_description'] ?? ''),
            'spot_dispatcher_user_id' => max(0, (int)($data['spot_dispatcher_user_id'] ?? 0)),
            'spot_dispatcher_source' => (string)($data['spot_dispatcher_source'] ?? ''),
            'spot_price_request_id' => max(0, (int)($data['spot_price_request_id'] ?? 0)),
            'spot_show_ltl_unit_prices_pdf' => $spotPdfPriceSettings['ltl'],
            'spot_show_ftl_unit_prices_pdf' => $spotPdfPriceSettings['ftl'],
            'spot_pdf_price_settings_v2' => $spotPdfPriceSettings['explicit'],
            'spot_show_ltl_relation_total_price_pdf' => !empty($data['spot_show_ltl_relation_total_price_pdf']),
            'spot_show_ltl_total_price_pdf' => $spotPdfTotalSettings['ltl'],
            'spot_show_ftl_total_price_pdf' => $spotPdfTotalSettings['ftl'],
            'spot_pdf_total_settings_v1' => $spotPdfTotalSettings['explicit'],
            'spot_show_unit_prices_pdf' => $spotPdfPriceSettings['ltl'] || $spotPdfPriceSettings['ftl'],
            'spot_rows' => \App\Services\OfferFreightSpotService::normalizeRows($data['spot_rows'] ?? []),
            'spot_tours' => OfferFreightTourService::normalize($data['spot_tours'] ?? []),
            // v436: Zuordnungen des Überbausteins Logistik-Leistungen müssen beim erneuten Laden
            // und beim Speichern erhalten bleiben. Bisher wurden logistics_child_ids zwar in
            // data_json geschrieben, aber von self::instanceData() nicht zurückgegeben.
            // Folge: Nach dem Speichern wirkten die Häkchen wieder falsch bzw. die PDF-Ausgabe
            // konnte auf die automatische Fallback-Auswahl zurückfallen.
            'logistics_child_ids' => (isset($data['logistics_child_ids']) && is_array($data['logistics_child_ids'])) ? array_values(array_unique(array_filter(array_map('intval', $data['logistics_child_ids'])))) : [],
            // v437: Merker, ob die Auswahl im Überbaustein bewusst gespeichert wurde.
            // Wichtig: Eine bewusst leere Auswahl darf nicht wieder als "alle Bausteine" interpretiert werden.
            'logistics_child_ids_touched' => !empty($data['logistics_child_ids_touched']),
            'contact_child_ids' => (isset($data['contact_child_ids']) && is_array($data['contact_child_ids'])) ? array_values(array_unique(array_filter(array_map('intval', $data['contact_child_ids'])))) : [],
            'contact_child_ids_touched' => !empty($data['contact_child_ids_touched']),
            'booking_headline' => (string)($data['booking_headline'] ?? ''),
            'booking_intro_text' => (string)($data['booking_intro_text'] ?? ''),
            'booking_footer_text' => (string)($data['booking_footer_text'] ?? ''),
            'selected_service_id' => \App\Services\OfferServiceOptionsService::selectedServiceIdFromData($data),
            'transit_scale_overrides' => OfferTransitScaleService::overrides($data),
            'transit_time_overrides' => OfferTransitScaleService::timeOverrides($data),
            OfferServiceCatalogSnapshot::KEY => OfferServiceCatalogSnapshot::fromData($data),
            // v1067: Lagerlogistik-Daten beim Einlesen der Angebotsinstanz erhalten.
            'editor' => (string)($data['editor'] ?? ''),
            'warehouse' => \App\Services\OfferWarehouseService::effectiveData($data),
            'intermodal' => \App\Services\IntermodalOfferService::effectiveData($data['intermodal'] ?? $data),
            'ftl_price_list' => FtlPriceListService::normalize($data['ftl_price_list'] ?? []),
            'sea_freight' => \App\Services\SeaFreightOfferService::effectiveData($data['sea_freight'] ?? $data),
            // Rohstand; Katalogübernahme erst mit Bausteinbezug (SpecialTransportOfferService::forBlock).
            'special_transport' => is_array($data['special_transport'] ?? null) ? $data['special_transport'] : [],
            'page_break_before' => !empty($data['page_break_before']),
            'page_break_after' => !empty($data['page_break_after']),
            'page_break_mode' => \App\Services\OfferBlockPageFlowService::normalizeMode($data['page_break_mode'] ?? null),
            'keep_together' => array_key_exists('keep_together', $data) ? (bool)$data['keep_together'] : \App\Services\OfferBlockPageFlowService::defaultKeepTogether($block),
            // v185: Textausrichtung ist Bestandteil der Instanzdaten.
            // In v184 wurde sie zwar gespeichert, beim erneuten Laden aber nicht mehr
            // zurückgegeben; dadurch war Blocksatz im bestehenden Angebot scheinbar
            // nicht auswählbar und die PDF-Ausgabe fiel wieder auf linksbündig zurück.
            'text_align' => \App\Services\OfferTextAlignmentService::normalize($data['text_align'] ?? ($block['default_text_align'] ?? 'left')),
            'post_content' => (string)($data['post_content'] ?? ''),
            OfferFreightLoadingUnits::DATA => OfferFreightLoadingUnits::snapshot($data),
            OfferFreightPriceUnit::DATA => OfferFreightPriceUnit::snapshot($data),
            'freight_tariff_set_id' => (int)($data['freight_tariff_set_id'] ?? $data['tariff_set_id'] ?? 0),
            'loaded_from_block' => (bool)($data['loaded_from_block'] ?? true),
        ];
    }

    public static function libraryDefaultDataFromJoin(array $block): array {
        $raw = (string)($block['library_default_data_json'] ?? '');
        if ($raw === '' && isset($block['default_data_json'])) {
            $raw = (string)$block['default_data_json'];
        }
        if ($raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    /** Only structural child IDs; intentionally avoids unrelated catalog/settings expansion. */
    public static function structureChildData(array $block): array {
        $data = json_decode((string)($block['data_json'] ?? ''), true);
        $data = is_array($data) ? $data : [];
        $normalize = static fn($ids): array => is_array($ids) ? array_values(array_unique(array_filter(array_map('intval', $ids)))) : [];
        $logistics = $normalize($data['logistics_child_ids'] ?? []);
        $contacts = $normalize($data['contact_child_ids'] ?? []);
        if (!$contacts && OfferBlockEditorRegistry::kind($block) === 'contact_group') {
            $contacts = $normalize(self::libraryDefaultDataFromJoin($block)['contact_child_ids'] ?? []);
        }
        return ['logistics_child_ids'=>$logistics, 'contact_child_ids'=>$contacts];
    }

    public static function effectiveInstanceData(array $block): array {
        $kind = \App\Services\OfferBlockEditorRegistry::kind($block);
        $data = self::instanceData($block);
        $defaults = self::libraryDefaultDataFromJoin($block);
        if (!isset($defaults['text_align']) && isset($block['default_text_align'])) {
            $defaults['text_align'] = \App\Services\OfferTextAlignmentService::normalize((string)$block['default_text_align']);
        }
        if (!isset($data['text_align'])) {
            $data['text_align'] = \App\Services\OfferTextAlignmentService::normalize($defaults['text_align'] ?? 'left');
        }

        $mergeMissing = static function (array $current, array $fallback, array $keys): array {
            foreach ($keys as $key) {
                $isMissing = !array_key_exists($key, $current)
                    || $current[$key] === null
                    || $current[$key] === ''
                    || (is_array($current[$key]) && $current[$key] === []);
                if ($isMissing && array_key_exists($key, $fallback)) {
                    $current[$key] = $fallback[$key];
                }
            }
            return $current;
        };

        if ($kind === 'scale') {
            $scaleTouched = !empty($data['scale_rows_touched']);
            $data = $mergeMissing($data, $defaults, ['scale_headers', 'amount', 'percent', 'source_url', 'adjustment_timing', 'free_fields']);
            if (!$scaleTouched) {
                $data = $mergeMissing($data, $defaults, ['scale_rows']);
            }
            if (!$scaleTouched && (empty($data['scale_rows']) || !is_array($data['scale_rows']))) {
                $sourceText = trim((string)($block['content'] ?? ''));
                if ($sourceText === '') {
                    $sourceText = trim((string)($block['library_default_content'] ?? ''));
                }
                $rows = \App\Services\OfferBlockTextParser::rowsFromText($sourceText);
                if ($rows) {
                    $data['scale_rows'] = $rows;
                }
            }
            if (empty($data['scale_headers']) || !is_array($data['scale_headers'])) {
                $data['scale_headers'] = \App\Services\OfferBlockDataService::scaleHeadersForOutput($data, $block);
            }
        } elseif ($kind === 'table') {
            // Nutzerauftrag 10.11.2026: Eine im Angebotsbaustein bewusst geleerte Tabelle bleibt leer
            // und wird nicht aus den Standardzeilen der Bausteinvorlage aufgefüllt.
            $data = $mergeMissing($data, $defaults, !empty($data['table_rows_touched']) ? ['table_headers'] : ['table_headers', 'table_rows']);
        } elseif ($kind === 'destination') {
            $data = $mergeMissing($data, $defaults, ['destinations']);
            $data['destinations'] = \App\Services\OfferDestinationService::normalize($data);
        } elseif ($kind === 'service_options') {
            $data = $mergeMissing($data, $defaults, ['service_options', 'selected_service_id']);
            $data['service_options'] = \App\Services\OfferServiceOptionsService::normalizeOptions($data);
        } elseif ($kind === 'warehouse_logistics') {
            $merged = array_replace_recursive($defaults, $data);
            foreach (['warehouse_locations','warehouse_external_locations'] as $selectionKey) {
                foreach ([$data, $data['warehouse'] ?? [], $data['warehouse_data'] ?? [], $data['lagerlogistik'] ?? []] as $source) {
                    if (is_array($source) && array_key_exists($selectionKey, $source)) { $merged[$selectionKey] = $source[$selectionKey]; break; }
                }
            }
            $warehouse = \App\Services\OfferWarehouseService::effectiveData($merged);
            $data['editor'] = 'warehouse_logistics';
            $data['warehouse'] = $warehouse;
        } elseif ($kind === 'intermodal_route') {
            $merged = array_replace_recursive($defaults, $data);
            $data['editor'] = 'intermodal_route';
            $data['intermodal'] = \App\Services\IntermodalOfferService::effectiveData($merged['intermodal'] ?? $merged);
        } elseif ($kind === 'ftl_price_list') {
            $data['editor'] = 'ftl_price_list';
            // An explicitly empty offer snapshot must never reload current catalog prices.
            $data['ftl_price_list'] = FtlPriceListService::normalize($data['ftl_price_list'] ?? []);
        } elseif ($kind === 'sea_freight') {
            $merged = array_replace_recursive($defaults, $data);
            $data['editor'] = 'sea_freight';
            $data['sea_freight'] = \App\Services\SeaFreightOfferService::effectiveData($merged['sea_freight'] ?? $merged);
        } elseif ($kind === 'special_transport') {
            $data['editor'] = 'special_transport';
            $data['special_transport'] = \App\Services\SpecialTransportOfferService::forBlock($block, $data);
        } elseif ($kind === 'freight_spot') {
            $data = $mergeMissing($data, $defaults, ['spot_service_date_from', 'spot_service_date_to', 'spot_transit_time', 'spot_service_description', 'spot_dispatcher_user_id', 'spot_dispatcher_source', 'spot_price_request_id', 'spot_show_ltl_unit_prices_pdf', 'spot_show_ftl_unit_prices_pdf', 'spot_pdf_price_settings_v2', 'spot_show_ltl_relation_total_price_pdf', 'spot_show_ltl_total_price_pdf', 'spot_show_ftl_total_price_pdf', 'spot_pdf_total_settings_v1', 'spot_show_unit_prices_pdf', 'spot_rows', 'spot_tours']);
            $spotPdfPriceSettings = \App\Services\OfferFreightSpotService::pdfPriceSettings($data);
            $spotPdfTotalSettings = \App\Services\OfferFreightSpotService::pdfTotalSettings($data);
            $data['spot_show_ltl_unit_prices_pdf'] = $spotPdfPriceSettings['ltl'];
            $data['spot_show_ftl_unit_prices_pdf'] = $spotPdfPriceSettings['ftl'];
            $data['spot_pdf_price_settings_v2'] = $spotPdfPriceSettings['explicit'];
            $data['spot_show_ltl_total_price_pdf'] = $spotPdfTotalSettings['ltl'];
            $data['spot_show_ftl_total_price_pdf'] = $spotPdfTotalSettings['ftl'];
            $data['spot_pdf_total_settings_v1'] = $spotPdfTotalSettings['explicit'];
            $data['spot_show_unit_prices_pdf'] = $spotPdfPriceSettings['ltl'] || $spotPdfPriceSettings['ftl'];
            $data['spot_rows'] = \App\Services\OfferFreightSpotService::normalizeRows($data['spot_rows'] ?? []);
            if (!$data['spot_rows']) { $data['spot_rows'] = [\App\Services\OfferFreightSpotService::emptyRow()]; }
        } elseif ($kind === 'contact_group') {
            $data = $mergeMissing($data, $defaults, ['contact_child_ids', 'contact_child_ids_touched']);
            $data['editor'] = 'contact_group';
            $data['contact_child_ids'] = (isset($data['contact_child_ids']) && is_array($data['contact_child_ids'])) ? array_values(array_unique(array_filter(array_map('intval', $data['contact_child_ids'])))) : [];
            $data['contact_child_ids_touched'] = !empty($data['contact_child_ids_touched']);
        } elseif ($kind === 'contact_placeholder') {
            $data = $mergeMissing($data, $defaults, ['placeholder_source', 'is_locked', 'booking_headline', 'booking_intro_text', 'booking_footer_text']);
            $config = self::config($block);
            $data['editor'] = 'contact_placeholder';
            $data['is_locked'] = true;
            $data['placeholder_source'] = $data['placeholder_source'] ?? ($config['placeholder_source'] ?? $config['source'] ?? \App\Services\OfferBlockEditorRegistry::contactPlaceholderDefaultSource($block));
        }

        $data['text_align'] = \App\Services\OfferTextAlignmentService::normalize($data['text_align'] ?? ($defaults['text_align'] ?? ($block['default_text_align'] ?? 'left')));
        $data['post_content'] = (string)($data['post_content'] ?? '');
        return $data;
    }

    public static function scaleHeadersForOutput(array $data, array $block = []): array {
        $headers = $data['scale_headers'] ?? [];
        if (is_string($headers)) {
            $headers = \App\Services\OfferBlockTextParser::headersFromText($headers);
        }
        if (!is_array($headers) || !$headers) {
            if (\App\Services\OfferBlockEditorRegistry::isFuelSurcharge($block)) {
                return ['Dieselpreis-Bereich', 'Zuschlag', 'Hinweis'];
            }
            return ['Staffel', 'Wert', 'Hinweis'];
        }
        $headers = array_values(array_filter(array_map(static fn($v) => trim((string)$v), $headers), static fn($v) => $v !== ''));
        return $headers ?: ['Staffel', 'Wert', 'Hinweis'];
    }

    public static function scaleContentLooksLikeOnlyRows(string $content): bool {
        $content = trim($content);
        if ($content === '') { return false; }
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/u', $content) ?: []), static fn($v) => $v !== ''));
        if (!$lines) { return false; }
        $pipeLines = 0;
        foreach ($lines as $line) {
            if (str_contains($line, '|')) { $pipeLines++; }
        }
        // Nur dann als reine Staffeldaten behandeln, wenn praktisch jede Zeile eine Pipe-Spaltenstruktur hat.
        return $pipeLines > 0 && $pipeLines >= max(1, count($lines) - 1);
    }

    public static function normalizeScaleRowsForOutput(array $rows): array {
        $normalized = [];
        foreach ($rows as $row) {
            if (is_string($row)) {
                $normalized = array_merge($normalized, \App\Services\OfferBlockTextParser::rowsFromText($row));
                continue;
            }
            if (!is_array($row)) {
                continue;
            }
            if (count($row) === 1 && isset($row[0]) && is_string($row[0]) && function_exists('editorjs_is_json') && editorjs_is_json($row[0])) {
                $normalized = array_merge($normalized, \App\Services\OfferBlockTextParser::rowsFromText($row[0]));
                continue;
            }
            $clean = [];
            foreach ($row as $cell) {
                if (is_array($cell)) {
                    $cell = json_encode($cell, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
                }
                $clean[] = \App\Services\OfferBlockTextParser::normalizeCurrencyToken((string)$cell);
            }
            if (implode('', $clean) !== '') {
                $normalized[] = $clean;
            }
        }
        return $normalized;
    }

    public static function additionalInfoItems(array $data): array {
        $items = [];
        $source = trim((string)($data['source_url'] ?? ''));
        $timing = trim((string)($data['adjustment_timing'] ?? ''));
        $freeFields = $data['free_fields'] ?? [];
        if (!is_array($freeFields)) { $freeFields = []; }
        $field1 = trim((string)($freeFields['field_1'] ?? ''));
        $field2 = trim((string)($freeFields['field_2'] ?? ''));

        if ($source !== '') { $items[] = ['Quelle', $source]; }
        if ($timing !== '') { $items[] = ['Preisanpassung', $timing]; }
        if ($field1 !== '') { $items[] = ['Zusatzinfo 1', $field1]; }
        if ($field2 !== '') { $items[] = ['Zusatzinfo 2', $field2]; }
        return $items;
    }
}
