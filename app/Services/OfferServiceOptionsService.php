<?php
declare(strict_types=1);

namespace App\Services;

final class OfferServiceOptionsService
{
    public static function matchesRecipientCountry(array $service, string $recipientCountry): bool {
        $recipientCountry = strtoupper(trim($recipientCountry));
        if ($recipientCountry === '') { return true; }
        $countries = $service['countries'] ?? [];
        if (!is_array($countries) || !$countries) { return true; }
        foreach ($countries as $country) {
            if (strtoupper(trim((string)$country)) === $recipientCountry) { return true; }
        }
        return false;
    }

    public static function filterServicesByRecipientCountry(array $services, string $recipientCountry): array {
        $recipientCountry = strtoupper(trim($recipientCountry));
        if ($recipientCountry === '') { return $services; }
        return array_values(array_filter($services, static fn($service) => is_array($service) && self::matchesRecipientCountry($service, $recipientCountry)));
    }

    public static function priceModes(): array {
        return array_map(static fn(array $row): string => $row['label'], OfferServiceParameterTexts::current());
    }

    public static function defaultPriceModes(): array {
        return [
            'absolute' => 'Aufpreis je Lieferung in EUR',
            'per_package' => 'je Paket',
            'per_booking' => 'je Buchung',
            'per_aviso' => 'je Aviso',
            'per_sms' => 'Je SMS',
            'per_time_slot_booking' => 'je Zeitfensterbuchung',
            'percent' => 'Aufpreis je Lieferung in %',
            'percent_freight' => '% der Frachtkosten',
            'percent_freight_surcharge' => '% Aufschlag auf die Frachtkosten',
            'percent_goods_value' => '% vom Warenwert',
            'percent_collection' => '% des einzuhebenden Betrags',
            'absolute_collection' => '€ des einzuhebenden Betrags',
            'man_15' => '€ pro Mann und angefangenen 15 Minuten',
            'man_30' => '€ pro Mann und angefangenen 30 Minuten',
            'man_hour' => '€ pro Mann und angefangener Stunde',
            'on_request' => 'Auf Anfrage möglich',
        ];
    }

    public static function priceModeAllowed(string $mode, ?array $texts = null): bool {
        if (array_key_exists($mode, self::defaultPriceModes())) return true;
        return OfferServiceCustomParameter::kind($mode) !== null && isset(($texts ?? OfferServiceParameterTexts::current())[$mode]);
    }

    public static function isPercentage(string $mode): bool {
        return in_array($mode, ['percent_freight','percent_freight_surcharge','percent','percent_collection','percent_goods_value'], true)
            || OfferServiceCustomParameter::kind($mode) === 'percent';
    }

    public static function emptyItem(): array {
        return [
            'title' => '',
            'description' => '',
            'transit_time' => '',
            'category_code' => '',
            'category_codes' => [],
            'price_mode' => 'absolute',
            'price_value' => '',
            'minimum_value' => '',
            'linked_service_option_id' => 0,
            'price_note' => '',
            'scale_rows' => [],
            'countries' => [],
        ];
    }

    public static function normalizeItem($item): array {
        $base = self::emptyItem();
        if (!is_array($item)) { return $base; }
        // Missing types in historical offer copies remain additional services.
        if (array_key_exists('service_type', $item)) {
            $base['service_type'] = OfferServiceCatalogService::typeNormalize($item['service_type']);
        }
        $base['title'] = trim((string)($item['title'] ?? ''));
        $base['description'] = self::descriptionNormalize($item['description'] ?? '');
        $base['transit_time'] = trim((string)($item['transit_time'] ?? ''));
        $categoryCodes = \App\Services\OfferServiceCatalogService::categoryCodesFromDb($item['category_codes'] ?? ($item['category_codes_json'] ?? []), $item['category_code'] ?? null);
        $base['category_codes'] = $categoryCodes;
        $base['category_code'] = (string)($categoryCodes[0] ?? '');
        $mode = strtolower(trim((string)($item['price_mode'] ?? 'absolute')));
        if (array_key_exists('price_texts', $item)) { $base['price_texts'] = OfferServiceParameterTexts::snapshot($item['price_texts']); }
        if (str_starts_with($mode, 'custom_') && (OfferServiceCustomParameter::kind($mode) === null || !isset($base['price_texts'][$mode]))) {
            throw new \DomainException('Der Textstand des eigenen Leistungsparameters fehlt. Bitte neu laden.');
        }
        $base['price_mode'] = self::priceModeAllowed($mode, $base['price_texts'] ?? []) ? $mode : 'absolute';
        if (isset($base['price_texts'])) {
            $base['price_texts'] = array_filter($base['price_texts'], static fn(string $key): bool => OfferServiceCustomParameter::kind($key) === null || $key === $mode, ARRAY_FILTER_USE_KEY);
        }
        $base['price_value'] = ($base['price_mode'] === 'on_request') ? '' : self::priceToTwoDecimals($item['price_value'] ?? '');
        $base['minimum_value'] = ($base['price_mode'] === 'on_request') ? '' : self::priceToTwoDecimals($item['minimum_value'] ?? '');
        $base['linked_service_option_id'] = max(0, (int)($item['linked_service_option_id'] ?? 0));
        $base['price_note'] = trim((string)($item['price_note'] ?? ''));
        $base['scale_rows'] = self::scaleRowsNormalize($item['scale_rows'] ?? ($item['scale_json'] ?? []));
        $countries = $item['countries'] ?? [];
        if (is_string($countries)) {
            $countries = preg_split('/[,;\s]+/u', $countries) ?: [];
        }
        if (!is_array($countries)) { $countries = []; }
        $clean = [];
        foreach ($countries as $country) {
            $code = strtoupper(trim((string)$country));
            if ($code !== '') { $clean[$code] = $code; }
        }
        $base['countries'] = array_values($clean);
        // Nur gesetzt bei „je Relation berechnen“; bestehende Angebotskopien bleiben unverändert.
        if (IntermodalServiceSurcharge::normalize($item[IntermodalServiceSurcharge::KEY] ?? '') === IntermodalServiceSurcharge::PER_RELATION) {
            $base[IntermodalServiceSurcharge::KEY] = IntermodalServiceSurcharge::PER_RELATION;
        }
        return $base;
    }

    public static function filterServicesByType(array $services, string $serviceType): array {
        $serviceType = \App\Services\OfferServiceCatalogService::typeNormalize($serviceType);
        return array_values(array_filter(
            $services,
            static fn($service): bool => is_array($service) && \App\Services\OfferServiceCatalogService::typeFromRow($service) === $serviceType
        ));
    }

    /** The existing additional-services block also owns explicitly classified surcharges. */
    public static function isAdditionalType(array $service): bool {
        return in_array(OfferServiceCatalogService::typeFromRow($service), ['additional_service', 'surcharge'], true);
    }

    public static function filterAdditionalTypes(array $services): array {
        return array_values(array_filter($services, static fn($service): bool => is_array($service) && self::isAdditionalType($service)));
    }

    /** Saved metadata only: never infer a surcharge from a name or today's catalog. */
    public static function pdfGroups(array $items): array {
        $groups = ['transit' => [], 'additional' => [], 'surcharge' => []];
        foreach ($items as $item) {
            $group = (int)($item['source_service_id'] ?? 0) > 0 ? 'transit'
                : (($item['service_type'] ?? '') === 'surcharge' ? 'surcharge' : 'additional');
            $groups[$group][] = $item;
        }
        return $groups;
    }

    public static function additionalServicesHasFreightMatrixContext(array $block): bool {
        $offerId = (int)($block['offer_id'] ?? 0);
        if ($offerId <= 0) { return false; }
        $blocks = \App\Services\OfferLogisticsContextService::blocksForOffer($offerId);
        if (!$blocks) { return false; }
        $parent = \App\Services\OfferLogisticsContextService::parentForChild($blocks, (int)($block['id'] ?? 0));
        if ($parent) {
            $sections = \App\Services\OfferLogisticsContextService::groupSections($blocks, $parent);
            foreach ((array)($sections['freight'] ?? []) as $freightBlock) {
                if (\App\Services\OfferBlockEditorRegistry::isFreightMatrix((array)$freightBlock)) { return true; }
            }
            return false;
        }
        foreach ($blocks as $candidate) {
            if (\App\Services\OfferBlockEditorRegistry::isFreightMatrix((array)$candidate)) { return true; }
        }
        return false;
    }

    public static function automaticAdditionalFreightType(array $contextBlock): string {
        $freightType = \App\Services\OfferLogisticsContextService::freightTypeForChild(
            (int)($contextBlock['offer_id'] ?? 0),
            (int)($contextBlock['id'] ?? 0)
        );
        // Alte Angebote ohne gespeicherte Frachtart behalten ihr bisheriges
        // Stückgut-Verhalten, sofern die Gruppe eine Frachtmatrix enthält.
        if ($freightType === 'general' && self::additionalServicesHasFreightMatrixContext($contextBlock)) {
            $freightType = 'piece_goods';
        }
        return $freightType;
    }

    public static function filterServicesForAdditionalContext(array $services, array $contextBlock): array {
        $services = OfferAdditionalServiceFilter::filterTypes($services, $contextBlock);
        $override = OfferAdditionalServiceFilter::value($contextBlock);
        $freightType = $override === 'parcel' ? 'piece_goods' : ($override !== '' ? $override : self::automaticAdditionalFreightType($contextBlock));
        if ($freightType === 'general') { return $services; }
        $needsScope = $freightType === 'piece_goods' && (bool)array_filter($services, static fn($item): bool => is_array($item) && array_key_exists('piece_goods_scope', $item) && self::isAdditionalType($item));
        $areas = $needsScope ? match ($override) {
            'parcel' => ['parcel'],
            'piece_goods' => ['standard'],
            default => OfferServicePieceGoodsScope::areasForChild((int)($contextBlock['offer_id'] ?? 0), (int)($contextBlock['id'] ?? 0)),
        } : [];
        return array_values(array_filter($services, static function($service) use ($freightType, $areas): bool {
            if (!is_array($service)) { return false; }
            if ($freightType === 'piece_goods' && !OfferServicePieceGoodsScope::matches($service, $areas)) { return false; }
            return in_array($freightType, \App\Services\OfferServiceCatalogService::categoryCodesFromDb($service['category_codes'] ?? ($service['category_codes_json'] ?? []), $service['category_code'] ?? null), true);
        }));
    }

    public static function isTransitTimeBlock(array $block): bool {
        $code = \App\Services\OfferBlockEditorRegistry::codeValue($block);
        return in_array($code, ['surcharge.transit_time','transit_time'], true) || str_contains($code, 'transit_time') || str_contains($code, 'laufzeit');
    }

    public static function isAdditionalServicesBlock(array $block): bool {
        $code = \App\Services\OfferBlockEditorRegistry::codeValue($block);
        return $code === OfferServiceSections::SURCHARGE_CODE || in_array($code, ['surcharge.additional_services','additional_services'], true) || str_contains($code, 'additional_services') || str_contains($code, 'zusatzleistung');
    }

    public static function scaleRowsNormalize($raw): array {
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                // Editor.js-Daten duerfen niemals als Staffelzeilen interpretiert werden.
                // Sonst landet bei leerem Editor z.B. die Version "2.31.6" als Wert im Feld.
                if (isset($decoded['blocks']) && array_key_exists('version', $decoded)) {
                    $lines = [];
                    foreach (($decoded['blocks'] ?? []) as $block) {
                        if (!is_array($block)) { continue; }
                        $data = $block['data'] ?? [];
                        if (!is_array($data)) { continue; }
                        $text = trim(strip_tags((string)($data['text'] ?? '')));
                        if ($text !== '') { $lines[] = $text; }
                    }
                    $raw = $lines ? implode("
    ", $lines) : '';
                } else {
                    $raw = $decoded;
                }
            }
            if (is_string($raw)) {
                $rows = [];
                foreach (preg_split('/\R/u', $raw) ?: [] as $line) {
                    $line = trim((string)$line);
                    if ($line === '') { continue; }
                    $parts = array_map('trim', explode('|', $line));
                    $rows[] = [
                        'label' => $parts[0] ?? '',
                        'runtime' => $parts[1] ?? '',
                        'price' => $parts[2] ?? '',
                        'note' => $parts[3] ?? '',
                    ];
                }
                $raw = $rows;
            }
        }
        if (is_array($raw) && isset($raw['blocks']) && array_key_exists('version', $raw)) { return []; }
        if (!is_array($raw)) { return []; }
        $out = [];
        foreach ($raw as $row) {
            if (is_string($row)) {
                $parts = array_map('trim', explode('|', $row));
                $row = ['label'=>$parts[0] ?? '', 'runtime'=>$parts[1] ?? '', 'price'=>$parts[2] ?? '', 'note'=>$parts[3] ?? ''];
            }
            if (!is_array($row)) { continue; }
            $clean = [
                'label' => trim((string)($row['label'] ?? $row['staffel'] ?? '')),
                'runtime' => trim((string)($row['runtime'] ?? $row['transit_time'] ?? '')),
                'price' => trim((string)($row['price'] ?? $row['value'] ?? '')),
                'note' => trim((string)($row['note'] ?? $row['hint'] ?? '')),
            ];
            if ($clean['label'] !== '' || $clean['runtime'] !== '' || $clean['price'] !== '' || $clean['note'] !== '') { $out[] = $clean; }
        }
        return $out;
    }

    public static function scaleRowsFromText(string $text): array {
        return self::scaleRowsNormalize($text);
    }

    public static function scaleRowsToText($raw): string {
        $rows = self::scaleRowsNormalize($raw);
        $lines = [];
        foreach ($rows as $row) {
            $parts = [
                trim((string)($row['label'] ?? '')),
                trim((string)($row['runtime'] ?? '')),
                trim((string)($row['price'] ?? '')),
                trim((string)($row['note'] ?? '')),
            ];
            while ($parts && end($parts) === '') { array_pop($parts); }
            if ($parts) { $lines[] = implode(' | ', $parts); }
        }
        return implode("\n", $lines);
    }

    public static function selectedServiceIdFromData(array $data): int {
        return (int)($data['selected_service_id'] ?? $data['service_id'] ?? 0);
    }

    public static function optionsNonEmpty(array $data): array {
        $items = self::normalizeOptions($data);
        $out = [];
        foreach ($items as $item) {
            $title = trim((string)($item['title'] ?? ''));
            $description = trim((string)($item['description'] ?? ''));
            $runtime = trim((string)($item['transit_time'] ?? ''));
            $price = trim((string)($item['price_value'] ?? ''));
            $countries = $item['countries'] ?? [];
            $scaleRows = $item['scale_rows'] ?? [];
            if ($title !== '' || $description !== '' || $runtime !== '' || $price !== '' || (is_array($countries) && $countries) || (is_array($scaleRows) && $scaleRows)) {
                $out[] = $item;
            }
        }
        return $out;
    }

    public static function additionalServicesUseOfferSnapshot(array $data): bool {
        $source = strtolower(trim((string)($data['service_options_source'] ?? '')));
        return !empty($data['additional_services_offer_specific'])
            || !empty($data['service_options_offer_specific'])
            || $source === 'offer_snapshot'
            || $source === 'offer_specific';
    }

    /** Keep copies outside the displayed filter when saving the visible rows. */
    public static function additionalOptionsFromPost(array $block, array $data, array $post): array {
        $items = self::optionsFromPost($post);
        if (!self::isAdditionalServicesBlock($block)
            || !self::additionalServicesUseOfferSnapshot($data)
            || (OfferAdditionalServiceFilter::value($block) === '' && !array_key_exists(OfferAdditionalServiceFilter::KEY, $post)
                && OfferAdditionalServiceFilter::typeValue($block) === '' && !array_key_exists(OfferAdditionalServiceFilter::TYPE_KEY, $post))) {
            return $items;
        }
        $country = OfferLogisticsContextService::recipientCountryForLogisticsChild((int)($block['offer_id'] ?? 0), (int)($block['id'] ?? 0));
        $stored = self::optionsNonEmpty($data);
        $visible = self::filterServicesForAdditionalContext(self::filterServicesByRecipientCountry($stored, $country), $block);
        // Preserve relative order of hidden rows while replacing only displayed rows.
        $result = [];
        $visibleIndex = 0;
        $postedIndex = 0;
        foreach ($stored as $item) {
            if (isset($visible[$visibleIndex]) && $item === $visible[$visibleIndex]) {
                $visibleIndex++;
                if (isset($items[$postedIndex])) $result[] = $items[$postedIndex++];
            } else {
                $result[] = $item;
            }
        }
        return array_merge($result, array_slice($items, $postedIndex));
    }

    /** $liveCatalog: heutiger Zentralkatalog (Katalogauswahl im Editor); sonst die Katalogkopie des Bausteins (11.11.2026). */
    public static function additionalServicesSnapshotForBlock(array $block, bool $liveCatalog = false): array {
        $offerId = (int)($block['offer_id'] ?? 0);
        $blockInstanceId = (int)($block['id'] ?? 0);
        $selectedId = $offerId > 0 ? \App\Services\OfferLogisticsContextService::selectedTransitServiceIdForLogisticsChild($offerId, $blockInstanceId) : 0;
        $recipientCountry = \App\Services\OfferLogisticsContextService::recipientCountryForLogisticsChild($offerId, $blockInstanceId);
        $items = [];
        $services = self::filterAdditionalTypes(
            self::filterServicesForAdditionalContext(self::filterServicesByRecipientCountry($liveCatalog
                ? \App\Services\OfferServiceCatalogService::centralServices(true)
                : OfferServiceCatalogSnapshot::services(OfferServiceCatalogSnapshot::dataOf($block), true), $recipientCountry), $block)
        );
        $parameterTexts = OfferServiceParameterTexts::current();
        foreach ($services as $service) {
            if ($selectedId > 0 && (int)($service['id'] ?? 0) === $selectedId) { continue; }
            $service['included'] = false;
            $row = self::normalizeItem(OfferServiceParameterTexts::capture($service, $parameterTexts));
            if ($row['title'] !== '' || $row['description'] !== '' || $row['transit_time'] !== '' || $row['price_value'] !== '' || $row['scale_rows'] || $row['countries']) {
                $items[] = $row;
            }
        }
        return $items;
    }

    public static function outputItems(array $block, array $data): array {
        $block = OfferAdditionalServiceFilter::withData($block, $data);
        return array_merge(self::baseOutputItems($block, $data), OfferAdditionalTransitService::forOutput($block, $data));
    }

    public static function baseOutputItems(array $block, array $data): array {
        if (self::isTransitTimeBlock($block)) {
            $selectedId = self::selectedServiceIdFromData($data);
            $recipientCountry = \App\Services\OfferLogisticsContextService::recipientCountryForLogisticsChild((int)($block['offer_id'] ?? 0), (int)($block['id'] ?? 0));
            $availableServices = self::filterServicesForAdditionalContext(
                self::filterServicesByRecipientCountry(OfferServiceCatalogSnapshot::services($data, true), $recipientCountry),
                $block
            );
            $availableServices = self::filterServicesByType($availableServices, 'transit_time');
            $service = $selectedId > 0 ? OfferServiceCatalogSnapshot::byId($data, $selectedId) : null;
            if ($service && !self::matchesRecipientCountry($service, $recipientCountry)) { $service = null; }
            if ($service && !self::filterServicesForAdditionalContext([$service], $block)) { $service = null; }
            if ($service && !self::filterServicesByType([$service], 'transit_time')) { $service = null; }
            if (!$service) {
                foreach ($availableServices as $candidate) { $service = $candidate; break; }
            }
            if (!$service) { return []; }
            $service = OfferTransitScaleService::apply($service, $data);
            $service['included'] = true;
            $service['price_value'] = '';
            return [$service];
        }
        if (self::isAdditionalServicesBlock($block)) {
            // Zusatzleistungen können seit v1184 als angebotsspezifische Kopie geführt werden.
            // Sobald übernommen wurde, darf die PDF-/HTML-Ausgabe nicht mehr live aus den
            // zentralen Einstellungen kommen, sondern ausschließlich aus den Bausteindaten.
            if (self::additionalServicesUseOfferSnapshot($data)) {
                $snapshotItems = self::optionsNonEmpty($data);
                $recipientCountry = \App\Services\OfferLogisticsContextService::recipientCountryForLogisticsChild(
                    (int)($block['offer_id'] ?? 0),
                    (int)($block['id'] ?? 0)
                );
                return self::filterServicesForAdditionalContext(
                    self::filterServicesByRecipientCountry($snapshotItems, $recipientCountry),
                    $block
                );
            }
            $selectedId = 0;
            $offerId = (int)($block['offer_id'] ?? 0);
            if ($offerId > 0) { $selectedId = \App\Services\OfferLogisticsContextService::selectedTransitServiceIdForLogisticsChild($offerId, (int)($block['id'] ?? 0)); }
            $items = [];
            $recipientCountry = \App\Services\OfferLogisticsContextService::recipientCountryForLogisticsChild($offerId, (int)($block['id'] ?? 0));
            $services = self::filterAdditionalTypes(
                self::filterServicesForAdditionalContext(self::filterServicesByRecipientCountry(OfferServiceCatalogSnapshot::services($data, true), $recipientCountry), $block)
            );
            $parameterTexts = OfferServiceParameterTexts::forBlock($block);
            foreach ($services as $service) {
                if ($selectedId > 0 && (int)$service['id'] === $selectedId) { continue; }
                $service['included'] = false;
                $items[] = OfferServiceParameterTexts::capture($service, $parameterTexts);
            }
            return $items;
        }
        return self::normalizeOptions($data);
    }

    public static function normalizeOptions(array $data): array {
        $items = $data['service_options'] ?? [];
        if (!is_array($items)) { $items = []; }
        $out = [];
        foreach ($items as $item) {
            $row = self::normalizeItem($item);
            if ($row['title'] !== '' || $row['description'] !== '' || $row['transit_time'] !== '' || $row['price_value'] !== '' || $row['scale_rows'] || $row['countries']) {
                $out[] = $row;
            }
        }
        if (!$out) {
            $out[] = self::emptyItem();
        }
        return $out;
    }

    /**
     * Leistungsbeschreibung (Editor.js seit 25.11.2026): ein leerer Editor speichert ein JSON-Dokument
     * ohne sichtbaren Inhalt; dieses gilt wie bisher als leere Beschreibung.
     */
    public static function descriptionNormalize(mixed $value): string {
        $value = trim(is_scalar($value) ? (string)$value : '');
        if ($value !== '' && editorjs_is_json($value) && !editorjs_has_visible_content($value)) { return ''; }
        return $value;
    }

    public static function optionsFromPost(array $post, string $prefix = 'service'): array {
        $titles = $post[$prefix.'_title'] ?? [];
        $descriptions = $post[$prefix.'_description'] ?? [];
        $runtimes = $post[$prefix.'_transit_time'] ?? [];
        $scaleRows = $post[$prefix.'_scale_rows'] ?? [];
        $modes = $post[$prefix.'_price_mode'] ?? [];
        $texts = $post[$prefix.'_price_texts'] ?? [];
        $values = $post[$prefix.'_price_value'] ?? [];
        $minimums = $post[$prefix.'_minimum_value'] ?? [];
        $linked = $post[$prefix.'_linked_service_option_id'] ?? [];
        $notes = $post[$prefix.'_price_note'] ?? [];
        $countries = $post[$prefix.'_countries'] ?? [];
        $countryTexts = $post[$prefix.'_countries_text'] ?? [];
        $categoryTexts = $post[$prefix.'_category_codes_text'] ?? [];
        $types = $post[$prefix.'_service_type'] ?? [];
        $relationCalculations = $post[$prefix.'_'.IntermodalServiceSurcharge::KEY] ?? [];
        if (!is_array($titles)) { $titles = []; }
        $out = [];
        $max = max(count($titles), count((array)$descriptions), count((array)$modes), count((array)$values));
        for ($i = 0; $i < $max; $i++) {
            $item = [
                'title' => $titles[$i] ?? '',
                'description' => is_array($descriptions) ? ($descriptions[$i] ?? '') : '',
                'transit_time' => is_array($runtimes) ? ($runtimes[$i] ?? '') : '',
                'scale_rows' => is_array($scaleRows) ? self::scaleRowsFromText((string)($scaleRows[$i] ?? '')) : [],
                'price_mode' => is_array($modes) ? ($modes[$i] ?? 'absolute') : 'absolute',
                'price_texts' => is_array($texts) ? ($texts[$i] ?? null) : null,
                'price_value' => is_array($values) ? ($values[$i] ?? '') : '',
                'minimum_value' => is_array($minimums) ? ($minimums[$i] ?? '') : '',
                'linked_service_option_id' => is_array($linked) ? (int)($linked[$i] ?? 0) : 0,
                'price_note' => is_array($notes) ? ($notes[$i] ?? '') : '',
                'countries' => (is_array($countries) && isset($countries[$i]) && is_array($countries[$i]))
                    ? $countries[$i]
                    : (is_array($countryTexts) ? (string)($countryTexts[$i] ?? '') : ''),
                'category_codes' => is_array($categoryTexts) ? (string)($categoryTexts[$i] ?? '') : '',
                IntermodalServiceSurcharge::KEY => is_array($relationCalculations) ? ($relationCalculations[$i] ?? '') : '',
            ];
            if (is_array($types) && isset($types[$i]) && $types[$i] !== '') {
                $item['service_type'] = is_string($types[$i]) ? $types[$i] : 'additional_service';
            }
            $row = self::normalizeItem($item);
            if ($row['title'] !== '' || $row['description'] !== '' || $row['price_value'] !== '' || $row['countries']) {
                $out[] = $row;
            }
        }
        return $out;
    }

    public static function priceToTwoDecimals(mixed $value): string {
        $raw = trim((string)$value);
        if ($raw === '') { return ''; }
        $normalized = str_replace([' ', ','], ['', '.'], $raw);
        if (!is_numeric($normalized)) { return $raw; }
        return number_format((float)$normalized, 2, '.', '');
    }

    public static function formData(array $items, string $prefix = 'service', array $contextBlock = [], array $contextData = []): array {
        $contextBlock = OfferAdditionalServiceFilter::withData($contextBlock, $contextData);
        $model = self::formDataValues($items,$prefix,$contextBlock,$contextData) + ['countryOptions'=>OfferCountryChoiceService::options(\App\Core\Database::pdo())];
        if ($model['view'] === 'edit-form') { $model['referenceServices'] = OfferServiceCatalogService::centralServices(false); }
        if (self::isTransitTimeBlock($contextBlock) || self::isAdditionalServicesBlock($contextBlock)) {
            $offerId = (int)($contextBlock['offer_id'] ?? 0);
            $childId = (int)($contextBlock['id'] ?? 0);
            $freightType = self::automaticAdditionalFreightType($contextBlock);
            $model['serviceFilters'] = [
                'country' => OfferLogisticsContextService::recipientCountryForLogisticsChild($offerId, $childId),
                'freight_type' => $freightType,
                'freight_override' => OfferAdditionalServiceFilter::value($contextBlock),
                'freight_options' => self::isAdditionalServicesBlock($contextBlock) ? OfferAdditionalServiceFilter::options() : [],
                'type_override' => OfferAdditionalServiceFilter::typeValue($contextBlock),
                'type_options' => self::isAdditionalServicesBlock($contextBlock) && OfferServiceSections::fixedType($contextBlock) === null ? OfferAdditionalServiceFilter::typeOptions() : [],
                'service_type' => self::isTransitTimeBlock($contextBlock) ? 'transit_time' : (OfferServiceSections::fixedType($contextBlock) ?? 'additional_service'),
                'fixed_type' => OfferServiceSections::fixedType($contextBlock),
            ];
        }
        if ((self::isAdditionalServicesBlock($contextBlock) || OfferServiceSections::ownsOptionalTransit($contextBlock)) && $prefix === 'service') {
            if ($model['view'] === 'edit-form' && self::additionalServicesUseOfferSnapshot($contextData)) {
                // Read today's catalog independently of the saved offer copies, using
                // exactly the same country/type/category rules as the initial takeover.
                $model['catalogItems'] = self::additionalServicesSnapshotForBlock($contextBlock, true);
            }
            if (OfferServiceSections::ownsOptionalTransit($contextBlock)) {
                $model['additionalTransitPageBreak'] = !empty($contextData['additional_transit_page_break_before']);
                $model['additionalTransitItems'] = OfferAdditionalTransitService::forEditing($contextBlock, $contextData);
            }
            $model['isSurchargeContext'] = OfferServiceSections::isSurcharge($contextBlock);
        }
        return $model;
    }

    private static function formDataValues(array $items, string $prefix = 'service', array $contextBlock = [], array $contextData = []): array {
        $isAdditionalServicesContext = self::isAdditionalServicesBlock($contextBlock);
        $isTransitTimeContext = self::isTransitTimeBlock($contextBlock);
        $additionalServicesOfferSnapshot = $isAdditionalServicesContext && self::additionalServicesUseOfferSnapshot($contextData);
        if (\App\Services\OfferServiceCatalogService::tableReady() && !$additionalServicesOfferSnapshot && ($isTransitTimeContext || $isAdditionalServicesContext || str_starts_with($prefix, 'default_service'))) {
            $recipientCountry = \App\Services\OfferLogisticsContextService::recipientCountryForLogisticsChild((int)($contextBlock['offer_id'] ?? 0), (int)($contextBlock['id'] ?? 0));
            $services = self::filterServicesByRecipientCountry(OfferServiceCatalogSnapshot::services($contextData, true), $recipientCountry);
            if ($isAdditionalServicesContext || $isTransitTimeContext) {
                $services = self::filterServicesForAdditionalContext($services, $contextBlock);
                $services = $isTransitTimeContext ? self::filterServicesByType($services, 'transit_time') : self::filterAdditionalTypes($services);
            }
            if ($isTransitTimeContext && $prefix === 'service') {
                $freightTypeLabel = \App\Services\OfferLogisticsContextService::freightTypeLabel(\App\Services\OfferLogisticsContextService::freightTypeForChild((int)($contextBlock['offer_id'] ?? 0), (int)($contextBlock['id'] ?? 0)));
                $selectedId = self::selectedServiceIdFromData($contextData);
                $servicesById = [];
                foreach ($services as $availableService) {
                    $availableId = (int)($availableService['id'] ?? 0);
                    if ($availableId > 0) { $servicesById[$availableId] = $availableService; }
                }
                if ($selectedId <= 0 || !isset($servicesById[$selectedId])) {
                    $selectedId = $services ? (int)($services[0]['id'] ?? 0) : 0;
                }
                $services = array_map(static fn(array $service): array => OfferTransitScaleService::apply($service, $contextData), $services);
                return ['view' => 'transit-form', 'services' => $services, 'selectedId' => $selectedId, 'freightTypeLabel' => $freightTypeLabel];
            }
            if ($isAdditionalServicesContext) {
                $offerId = (int)($contextBlock['offer_id'] ?? 0);
                $selectedId = $offerId > 0 ? \App\Services\OfferLogisticsContextService::selectedTransitServiceIdForLogisticsChild($offerId, (int)($contextBlock['id'] ?? 0)) : 0;
                $texts = OfferServiceParameterTexts::forBlock($contextBlock);
                $services = array_map(static fn(array $service): array => OfferServiceParameterTexts::capture($service, $texts), $services);
                return ['view' => 'central-additional-form', 'services' => $services, 'selectedId' => $selectedId, 'contextBlock' => $contextBlock];
            }
            if (str_starts_with($prefix, 'default_service')) {
                return ['view' => 'central-notice'];
            }
        }
        $items = self::normalizeOptions(['service_options' => $items]);
        if ($additionalServicesOfferSnapshot) {
            $recipientCountry = \App\Services\OfferLogisticsContextService::recipientCountryForLogisticsChild(
                (int)($contextBlock['offer_id'] ?? 0),
                (int)($contextBlock['id'] ?? 0)
            );
            $items = self::filterServicesForAdditionalContext(
                self::filterServicesByRecipientCountry($items, $recipientCountry),
                $contextBlock
            );
        }
        $items = array_values(array_filter($items, static fn($item) => trim((string)($item['title'] ?? '')) !== '' || trim((string)($item['description'] ?? '')) !== '' || trim((string)($item['price_value'] ?? '')) !== '' || !empty($item['countries'])));
        if (!$items) {
            $emptyItem = self::emptyItem();
            if ($isAdditionalServicesContext && OfferAdditionalServiceFilter::typeValue($contextBlock) === 'surcharge') $emptyItem['service_type'] = 'surcharge';
            $items = [$emptyItem];
        }
        $relationCalculationContext = $isAdditionalServicesContext && $prefix === 'service'
            && self::automaticAdditionalFreightType($contextBlock) === IntermodalServiceSurcharge::FREIGHT_TYPE;
        return ['view' => 'edit-form', 'items' => $items, 'prefix' => $prefix, 'isAdditionalServicesContext' => $isAdditionalServicesContext, 'relationCalculationContext' => $relationCalculationContext];
    }
}
