<?php
declare(strict_types=1);

namespace App\Services;

/** Normalizes Tagespreis rows and calculates relation prices without request globals. */
final class OfferFreightSpotService
{
    public static function relationPageBreak(mixed $value): string {
        return is_string($value) && in_array($value, ['none', 'before', 'after', 'both'], true) ? $value : 'none';
    }

    public static function isCustomLoadingUnit(array $row): bool {
        $code = mb_strtolower(trim((string)($row['loading_unit_code'] ?? $row['lademittel_code'] ?? '')), 'UTF-8');
        $label = mb_strtolower(trim((string)($row['loading_unit_label'] ?? $row['lademittel'] ?? '')), 'UTF-8');
        return in_array($code, ['custom', 'sonderformat', 'special', 'special_format'], true)
            || str_contains($label, 'sonderformat');
    }

    public static function customLoadingName(array $row): string {
        if (!self::isCustomLoadingUnit($row) || !is_string($row['loading_unit_custom_name'] ?? null)) { return ''; }
        $name = preg_replace('/[\\p{Z}\\s\\p{Cc}]+/u', ' ', $row['loading_unit_custom_name']) ?? '';
        return mb_substr(trim($name), 0, 180, 'UTF-8');
    }

    public static function emptyRow(): array {
        return [
            'spot_type'=>'ltl',
            'sender_stops'=>[],
            'recipient_stops'=>[],
            'sender_country'=>'AT',
            'sender_zip'=>'',
            'recipient_country'=>'AT',
            'recipient_zip'=>'',
            'quantity'=>'1',
            'price_up_to_quantity'=>'0',
            'loading_unit_code'=>'',
            'loading_unit_label'=>'',
            'loading_type'=>'',
            'loading_type_other'=>'',
            'dimensions'=>'',
            'weight_kg'=>'',
            'pallet_height_cm'=>'',
            'description'=>'',
            'price'=>'',
            'adr'=>'0',
            'b2c'=>'0',
            'aviso'=>'0',
            'tail_lift'=>'0',
            'pallet_exchange'=>'0',
        ];
    }

    public static function normalizeRows(mixed $rows): array {
        if (!is_array($rows)) { return []; }
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) { continue; }
            $spotType = strtolower(trim((string)($row['spot_type'] ?? $row['type'] ?? $row['request_type'] ?? 'ltl')));
            if (in_array($spotType, ['stueckgut','stückgut','sg'], true)) { $spotType = 'piecegut'; }
            if (!in_array($spotType, ['ltl','piecegut','ftl','other'], true)) { $spotType = 'ltl'; }
            $senderStops = \App\Services\SpotPriceRequestService::relationStops($row, 'sender');
            $recipientStops = \App\Services\SpotPriceRequestService::relationStops($row, 'recipient');
            $firstSender = \App\Services\SpotPriceRequestService::relationFirstStop($senderStops);
            $firstRecipient = \App\Services\SpotPriceRequestService::relationFirstStop($recipientStops);
            $senderCountry = strtoupper(trim((string)($firstSender['country'] ?? $row['sender_country'] ?? $row['from_country'] ?? 'AT')));
            $recipientCountry = strtoupper(trim((string)($firstRecipient['country'] ?? $row['recipient_country'] ?? $row['to_country'] ?? 'AT')));
            $senderZip = trim((string)($firstSender['zip'] ?? $row['sender_zip'] ?? $row['from_zip'] ?? ''));
            $recipientZip = trim((string)($firstRecipient['zip'] ?? $row['recipient_zip'] ?? $row['to_zip'] ?? ''));
            $quantity = trim((string)($row['quantity'] ?? $row['amount'] ?? ''));
            $loadingCode = trim((string)($row['loading_unit_code'] ?? $row['lademittel_code'] ?? ''));
            $loadingLabel = trim((string)($row['loading_unit_label'] ?? $row['lademittel'] ?? ''));
            $dimensions = trim((string)($row['dimensions'] ?? $row['abmessungen'] ?? ''));
            $weightKg = trim((string)($row['weight_kg'] ?? $row['max_weight_kg'] ?? $row['weight'] ?? $row['gewicht'] ?? ''));
            $palletHeightCm = trim((string)($row['pallet_height_cm'] ?? $row['height_cm'] ?? $row['pallet_height'] ?? $row['palettenhoehe'] ?? ''));
            $description = trim((string)($row['description'] ?? $row['beschreibung'] ?? ''));
            if ($dimensions === '' && preg_match('/(?:Abmessung(?:en)?|Größe|Grösse|Maße|Masse)\s*:?\s*(\d+(?:[.,]\d+)?\s*[×xX*]\s*\d+(?:[.,]\d+)?(?:\s*[×xX*]\s*\d+(?:[.,]\d+)?)?\s*(?:mm|cm|m)?)/iu', $description, $legacyDimensions)) {
                // Altbestand: Die Größe wurde früher teilweise nur in den freien
                // Beschreibungstext geschrieben. Für die PDF-Ausgabe wird sie wieder
                // als strukturiertes Positionsfeld behandelt.
                $dimensions = trim((string)$legacyDimensions[1]);
            }
            $price = trim((string)($row['price'] ?? $row['preis'] ?? ''));
            $relationPriceMode = strtolower(trim((string)($row['relation_price_mode'] ?? 'positions')));
            if (!in_array($relationPriceMode, ['positions','total'], true)) { $relationPriceMode = 'positions'; }
            $relationTotalPrice = trim((string)($row['relation_total_price'] ?? ''));
            $relationWeightMode = strtolower(trim((string)($row['relation_weight_mode'] ?? 'positions')));
            if (!in_array($relationWeightMode, ['positions','total'], true)) { $relationWeightMode = 'positions'; }
            $relationTotalWeightKg = trim((string)($row['relation_total_weight_kg'] ?? ''));
            $relationUid = trim((string)($row['relation_uid'] ?? $row['relation_id'] ?? ''));
            $descriptionNorm = mb_strtolower($description, 'UTF-8');
            $adrFlag = array_key_exists('adr', $row)
                ? self::boolValue($row['adr'])
                : (!preg_match('/kein\s+gefahrengut/iu', $description) && (bool)preg_match('/\badr\b|gefahrengut/iu', $description));
            $b2cFlag = array_key_exists('b2c', $row) ? self::boolValue($row['b2c']) : (str_contains($descriptionNorm, 'b2c') || str_contains($descriptionNorm, 'zustellung b2c'));
            $avisoFlag = array_key_exists('aviso', $row)
                ? self::boolValue($row['aviso'])
                : (!preg_match('/kein\s+aviso/iu', $description) && (bool)preg_match('/\baviso\b/iu', $description));
            $tailLiftFlag = array_key_exists('tail_lift', $row)
                ? self::boolValue($row['tail_lift'])
                : (!preg_match('/keine\s+ladebo?a?rdwand/iu', $description) && (bool)preg_match('/ladebordwand|ladeboardwand/iu', $description));
            $palletExchangeFlag = array_key_exists('pallet_exchange', $row) ? self::boolValue($row['pallet_exchange']) : (bool)preg_match('/lademitteltausch/iu', $description);
            $loadingType = strtolower(trim((string)($row['loading_type'] ?? '')));
            $loadingTypeOther = trim((string)($row['loading_type_other'] ?? ''));
            if (!in_array($loadingType, ['define','side','rear','side_rear','crane','other'], true)) {
                $loadingType = (str_contains($descriptionNorm, 'seiten- und heckbeladung') || str_contains($descriptionNorm, 'seiten und heckbeladung'))
                    ? 'side_rear'
                    : ((str_contains($descriptionNorm, 'bitte definieren') || str_contains($descriptionNorm, 'nicht definiert'))
                        ? 'define'
                        : (str_contains($descriptionNorm, 'kranbeladung')
                            ? 'crane'
                            : (str_contains($descriptionNorm, 'heckbeladung')
                                ? 'rear'
                                : (str_contains($descriptionNorm, 'seitliche beladung') ? 'side' : ''))));
            }
            if ($quantity === '' && $loadingCode === '' && $loadingLabel === '' && $dimensions === '' && $weightKg === '' && $palletHeightCm === '' && $description === '' && $price === '' && $senderZip === '' && $recipientZip === '') { continue; }
            $out[] = [
                'spot_type' => $spotType,
                'relation_uid' => $relationUid,
                'price_package' => trim((string)($row['price_package'] ?? '')),
                'relation_page_break' => self::relationPageBreak($row['relation_page_break'] ?? null),
                'sender_stops' => $senderStops,
                'recipient_stops' => $recipientStops,
                'sender_country' => $senderCountry !== '' ? $senderCountry : 'AT',
                'sender_zip' => $senderZip,
                'recipient_country' => $recipientCountry !== '' ? $recipientCountry : 'AT',
                'recipient_zip' => $recipientZip,
                'quantity' => $quantity !== '' ? $quantity : '1',
                'price_up_to_quantity' => self::priceUpToQuantity(array_replace($row, ['spot_type' => $spotType])) ? '1' : '0',
                'loading_unit_code' => $loadingCode,
                'loading_unit_label' => $loadingLabel,
                ...(($customName = self::customLoadingName($row)) !== '' ? ['loading_unit_custom_name' => $customName] : []),
                'dimensions' => $dimensions,
                'weight_kg' => $weightKg,
                'pallet_height_cm' => $palletHeightCm,
                'description' => $description,
                'price' => $price,
                'relation_price_mode' => $relationPriceMode,
                'relation_total_price' => $relationTotalPrice,
                'relation_weight_mode' => $relationWeightMode,
                'relation_total_weight_kg' => $relationTotalWeightKg,
                ...(($relationToll = self::relationTollValue($row['relation_toll'] ?? '')) !== '' ? ['relation_toll' => $relationToll] : []),
                ...($relationToll !== '' && self::boolValue($row['relation_toll_extra'] ?? '0') ? ['relation_toll_extra' => '1'] : []),
                // „vice versa“ nur bei Komplettladung (Nutzerauftrag 11.11.2026); Bestandszeilen bleiben ohne Schlüssel.
                ...($spotType === 'ftl' && self::boolValue($row['vice_versa'] ?? '0') ? ['vice_versa' => '1'] : []),
                'adr' => $adrFlag ? '1' : '0',
                'b2c' => $b2cFlag ? '1' : '0',
                'aviso' => $avisoFlag ? '1' : '0',
                'tail_lift' => $tailLiftFlag ? '1' : '0',
                'pallet_exchange' => $palletExchangeFlag ? '1' : '0',
                'loading_type' => $loadingType,
                'loading_type_other' => $loadingType === 'other' ? $loadingTypeOther : '',
            ];
        }
        return $out;
    }

    public static function rowHasBusinessData(array $row, ?array $countryOptions = null): bool {
        // Eine neu angelegte SPOT-Maske enthält technisch bereits eine leere LTL-/Stückgut-Relation.
        // Diese darf bei der Übernahme einer Schnell-Preisanfrage nicht als echte Angebotsposition mitgeschleppt werden.
        $values = [
            \App\Services\SpotPriceRequestService::stopsCompactLabel(array_filter((array)($row['sender_stops'] ?? []), static fn($stop): bool => is_array($stop) && SpotPriceRequestService::stopHasData($stop)), $countryOptions),
            \App\Services\SpotPriceRequestService::stopsCompactLabel(array_filter((array)($row['recipient_stops'] ?? []), static fn($stop): bool => is_array($stop) && SpotPriceRequestService::stopHasData($stop)), $countryOptions),
            $row['sender_zip'] ?? '',
            $row['recipient_zip'] ?? '',
            $row['loading_unit_code'] ?? '',
            $row['loading_unit_label'] ?? '',
            $row['dimensions'] ?? '',
            $row['weight_kg'] ?? '',
            $row['pallet_height_cm'] ?? '',
            $row['description'] ?? '',
            $row['price'] ?? '',
            $row['trailer'] ?? '',
        ];
        foreach ($values as $value) {
            if (trim((string)$value) !== '') { return true; }
        }
        // Reine Defaultwerte wie Anzahl=1, AT -> AT und deaktivierte Optionen zählen bewusst nicht als Inhalt.
        return false;
    }

    public static function filterBusinessRows(array $rows, ?array $countryOptions = null): array {
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) { continue; }
            if (self::rowHasBusinessData($row, $countryOptions)) { $out[] = $row; }
        }
        return $out;
    }

    /** Validate explicit choices in the direct-entry form without changing legacy data normalization. */
    public static function relationTypeSelectionError(array $post): ?string
    {
        // These actions have their own existing template/price-response payload.
        if (isset($post['load_current_block_template'])
            || ($post['w_save_action'] ?? '') === 'load_current_block_template'
            || isset($post['spot_takeover_action'])
            || ($post['w_save_action'] ?? '') === 'apply_spot_request'
            || ($post['save_action'] ?? '') === 'apply_spot_request') {
            return null;
        }
        if (!array_key_exists('spot_ltl_relations', $post)) { return null; }
        if (!is_array($post['spot_ltl_relations'])) {
            return 'Bitte wählen Sie für jede Stückgut-/Teilladung-Relation die Art aus.';
        }
        $position = 0;
        foreach ($post['spot_ltl_relations'] as $relation) {
            ++$position;
            if (!is_array($relation) || !in_array($relation['spot_type'] ?? null, ['ltl', 'piecegut'], true)) {
                return 'Bitte wählen Sie bei Relation '.$position.' die Art aus (Teilladung oder Stückgut).';
            }
        }
        return null;
    }

    public static function rowsFromPost(array $post, array $labelsByCode): array {
        $rows = [];

        // v1282: gleiche Direkt-Eingabelogik wie Schnell-Preisanfrage:
        // LTL/FTL werden als Relation/Länderbereich mit mehreren Positionen erfasst
        // und beim Speichern in PDF-/Angebotszeilen geflattet.
        if (isset($post['spot_ltl_relations_marker']) || isset($post['spot_ftl_relations_marker']) || isset($post['spot_ltl_relations']) || isset($post['spot_ftl_relations']) || isset($post['spot_other_rows'])) {
            foreach ((array)($post['spot_ltl_relations'] ?? []) as $relIndex => $rel) {
                if (!is_array($rel)) { continue; }
                $senderStops = \App\Services\SpotPriceRequestService::relationStops($rel, 'sender');
                $recipientStops = \App\Services\SpotPriceRequestService::relationStops($rel, 'recipient');
                $firstSender = \App\Services\SpotPriceRequestService::relationFirstStop($senderStops);
                $firstRecipient = \App\Services\SpotPriceRequestService::relationFirstStop($recipientStops);
                $senderCountry = $firstSender['country'];
                $senderZip = $firstSender['zip'];
                $recipientCountry = $firstRecipient['country'];
                $recipientZip = $firstRecipient['zip'];
                $relSpotType = \App\Services\SpotPriceRequestService::typeNormalize((string)($rel['spot_type'] ?? 'ltl'));
                if ($relSpotType === 'ftl') { $relSpotType = 'ltl'; }
                $relFlags = [
                    'spot_type' => $relSpotType,
                    'adr' => !empty($rel['adr']) ? '1' : '0',
                    'b2c' => !empty($rel['b2c']) ? '1' : '0',
                    'aviso' => !empty($rel['aviso']) ? '1' : '0',
                    'tail_lift' => !empty($rel['tail_lift']) ? '1' : '0',
                    'pallet_exchange' => !empty($rel['pallet_exchange']) ? '1' : '0',
                ];
                $flags = self::relationOptionLines($relFlags);
                $relationPriceMode = strtolower(trim((string)($rel['price_mode'] ?? 'positions')));
                if (!in_array($relationPriceMode, ['positions','total'], true)) { $relationPriceMode = 'positions'; }
                $relationTotalPrice = trim((string)($rel['total_price'] ?? ''));
                $relationUnitPrice = '';
                $relationWeightMode = strtolower(trim((string)($rel['weight_mode'] ?? 'positions')));
                if (!in_array($relationWeightMode, ['positions','total'], true)) { $relationWeightMode = 'positions'; }
                $relationTotalWeightKg = trim((string)($rel['total_weight_kg'] ?? ''));
                $relationWeightPerUnit = 0.0;
                $relationQuantity = 0.0;
                foreach ((array)($rel['positions'] ?? []) as $relationPosition) {
                    if (!is_array($relationPosition)) { continue; }
                    $quantity = self::quantityFloat((string)($relationPosition['quantity'] ?? ''));
                    $relationQuantity += $quantity > 0 ? $quantity : 1.0;
                }
                if ($relationPriceMode === 'total' && $relationTotalPrice !== '') {
                    if ($relationQuantity > 0) {
                        $relationUnitPrice = rtrim(rtrim(number_format(self::priceFloat($relationTotalPrice) / $relationQuantity, 6, '.', ''), '0'), '.');
                    }
                }
                if ($relationWeightMode === 'total' && $relationTotalWeightKg !== '' && $relationQuantity > 0) {
                    $relationWeightPerUnit = self::priceFloat($relationTotalWeightKg) / $relationQuantity;
                }
                foreach ((array)($rel['positions'] ?? []) as $pos) {
                    if (!is_array($pos)) { continue; }
                    $code = trim((string)($pos['loading_unit_code'] ?? ''));
                    $qty = trim((string)($pos['quantity'] ?? ''));
                    $descParts = [];
                    // Optionsangaben nicht in die Positionsbeschreibung schreiben.
                    // Sie werden im PDF aus adr/b2c/aviso/tail_lift genau einmal angezeigt.
                    $dimensions = trim((string)($pos['dimensions'] ?? ''));
                    $lineDesc = trim((string)($pos['description'] ?? ''));
                    if ($lineDesc !== '') { $descParts[] = $lineDesc; }
                    $row = [
                        'spot_type' => (string)($relFlags['spot_type'] ?? 'ltl'),
                        'relation_uid' => 'ltl-'.(string)$relIndex,
                        'price_package' => trim((string)($rel['price_package'] ?? '')),
                        'relation_page_break' => self::relationPageBreak($rel['relation_page_break'] ?? null),
                        'sender_stops' => $senderStops,
                        'recipient_stops' => $recipientStops,
                        'sender_country' => $senderCountry,
                        'sender_zip' => $senderZip,
                        'recipient_country' => $recipientCountry,
                        'recipient_zip' => $recipientZip,
                        'quantity' => $qty !== '' ? $qty : '1',
                        'price_up_to_quantity' => self::boolValue($pos['price_up_to_quantity'] ?? '0') ? '1' : '0',
                        'loading_unit_code' => $code,
                        'loading_unit_label' => (string)($labelsByCode[$code] ?? $code),
                        'loading_unit_custom_name' => $pos['loading_unit_custom_name'] ?? '',
                        'dimensions' => $dimensions,
                        'weight_kg' => $relationWeightMode === 'total' && $relationTotalWeightKg !== ''
                            ? rtrim(rtrim(number_format($relationWeightPerUnit * max(self::quantityFloat((string)($pos['quantity'] ?? '')), 1.0), 3, '.', ''), '0'), '.')
                            : trim((string)($pos['weight_kg'] ?? '')),
                        'pallet_height_cm' => trim((string)($pos['height_cm'] ?? $pos['pallet_height_cm'] ?? '')),
                        'description' => implode("\n", $descParts),
                        'price' => $relationPriceMode === 'total' && $relationTotalPrice !== ''
                            ? (self::boolValue($pos['price_up_to_quantity'] ?? '0')
                                ? rtrim(rtrim(number_format(self::priceFloat($relationTotalPrice) * self::rowQuantity($pos) / $relationQuantity, 6, '.', ''), '0'), '.')
                                : $relationUnitPrice)
                            : trim((string)($pos['price'] ?? '')),
                        'relation_price_mode' => $relationPriceMode,
                        'relation_total_price' => $relationPriceMode === 'total' ? $relationTotalPrice : '',
                        'relation_weight_mode' => $relationWeightMode,
                        'relation_total_weight_kg' => $relationWeightMode === 'total' ? $relationTotalWeightKg : '',
                        'relation_toll' => self::relationTollValue($rel['toll'] ?? ''),
                        'relation_toll_extra' => !empty($rel['toll_extra']) ? '1' : '0',
                        'adr' => $relFlags['adr'],
                        'b2c' => $relFlags['b2c'],
                        'aviso' => $relFlags['aviso'],
                        'tail_lift' => $relFlags['tail_lift'],
                        'pallet_exchange' => $relFlags['pallet_exchange'],
                    ];
                    $has = trim(implode('', [$row['sender_zip'],$row['recipient_zip'],$row['loading_unit_code'],$row['loading_unit_label'],$row['dimensions'],$row['weight_kg'],$row['pallet_height_cm'],$row['description'],$row['price']])) !== '';
                    if ($has) { $rows[] = $row; }
                }
            }
            foreach ((array)($post['spot_ftl_relations'] ?? []) as $relIndex => $rel) {
                if (!is_array($rel)) { continue; }
                $relation = $rel;
                $positions = array_key_exists('positions', $relation) ? (array)$relation['positions'] : [$relation];
                foreach ($positions as $position) {
                    if (!is_array($position)) { continue; }
                    // Only freight fields vary by position; addresses and options belong to the relation.
                    $rel = array_replace($relation, array_intersect_key($position, array_flip(['quantity', 'trailer', 'loading_type', 'loading_type_other', 'price'])));
                    $senderStops = \App\Services\SpotPriceRequestService::relationStops($rel, 'sender');
                    $recipientStops = \App\Services\SpotPriceRequestService::relationStops($rel, 'recipient');
                    $firstSender = \App\Services\SpotPriceRequestService::relationFirstStop($senderStops);
                    $firstRecipient = \App\Services\SpotPriceRequestService::relationFirstStop($recipientStops);
                    $senderCountry = $firstSender['country'];
                    $senderZip = $firstSender['zip'];
                    $recipientCountry = $firstRecipient['country'];
                    $recipientZip = $firstRecipient['zip'];
                    $trailer = trim((string)($rel['trailer'] ?? 'Standard-Planentrailer')) ?: 'Standard-Planentrailer';
                    $loadingTypeCode = \App\Services\FreightLoadingTypeService::normalize((string)($rel['loading_type'] ?? 'side'));
                    $loadingTypeOther = trim((string)($rel['loading_type_other'] ?? ''));
                    $loadingType = \App\Services\FreightLoadingTypeService::label($loadingTypeCode, $loadingTypeOther);
                    $relFlags = [
                        'spot_type' => 'ftl',
                        'adr' => !empty($rel['adr']) ? '1' : '0',
                        'b2c' => !empty($rel['b2c']) ? '1' : '0',
                        'aviso' => !empty($rel['aviso']) ? '1' : '0',
                        'pallet_exchange' => !empty($rel['pallet_exchange']) ? '1' : '0',
                    ];
                    // Optionsangaben nicht in die Beschreibung schreiben. Sie werden aus den strukturierten Feldern gerendert.
                    $flags = ['Beladung: '.$loadingType];
                    $lineDesc = trim((string)($rel['description'] ?? ''));
                    if ($lineDesc !== '') { $flags[] = $lineDesc; }
                    $row = [
                        'spot_type' => 'ftl',
                        'relation_uid' => 'ftl-'.(string)$relIndex,
                        'price_package' => trim((string)($rel['price_package'] ?? '')),
                        'relation_page_break' => self::relationPageBreak($rel['relation_page_break'] ?? null),
                        'sender_stops' => $senderStops,
                        'recipient_stops' => $recipientStops,
                        'sender_country' => $senderCountry,
                        'sender_zip' => $senderZip,
                        'recipient_country' => $recipientCountry,
                        'recipient_zip' => $recipientZip,
                        'quantity' => trim((string)($rel['quantity'] ?? '')) ?: '1',
                        'loading_unit_code' => '',
                        'loading_unit_label' => $trailer,
                        'loading_type' => $loadingTypeCode,
                        'loading_type_other' => $loadingTypeCode === 'other' ? $loadingTypeOther : '',
                        'dimensions' => '',
                        'weight_kg' => '',
                        'pallet_height_cm' => '',
                        'description' => implode("\n", array_filter($flags)),
                        'price' => trim((string)($rel['price'] ?? '')),
                        'relation_toll' => self::relationTollValue($relation['toll'] ?? ''),
                        'relation_toll_extra' => !empty($relation['toll_extra']) ? '1' : '0',
                        'vice_versa' => !empty($relation['vice_versa']) ? '1' : '0',
                        'adr' => $relFlags['adr'],
                        'b2c' => $relFlags['b2c'],
                        'aviso' => $relFlags['aviso'],
                        'tail_lift' => '0',
                        'pallet_exchange' => $relFlags['pallet_exchange'],
                    ];
                    $has = trim(implode('', [$row['sender_zip'],$row['recipient_zip'],$row['loading_unit_label'],$row['description'],$row['price']])) !== '';
                    if ($has) { $rows[] = $row; }
                }
            }
            foreach ((array)($post['spot_other_rows'] ?? []) as $line) {
                if (!is_array($line)) { continue; }
                $row = [
                    'spot_type' => 'other',
                    'sender_country' => strtoupper(trim((string)($line['sender_country'] ?? 'AT'))) ?: 'AT',
                    'sender_zip' => trim((string)($line['sender_zip'] ?? '')),
                    'recipient_country' => strtoupper(trim((string)($line['recipient_country'] ?? 'AT'))) ?: 'AT',
                    'recipient_zip' => trim((string)($line['recipient_zip'] ?? '')),
                    'quantity' => trim((string)($line['quantity'] ?? '')) ?: '1',
                    'loading_unit_code' => '',
                    'loading_unit_label' => trim((string)($line['label'] ?? 'Sonstige Tagespreisposition')),
                    'loading_type' => '',
                    'dimensions' => '',
                    'weight_kg' => '',
                    'pallet_height_cm' => '',
                    'description' => trim((string)($line['description'] ?? '')),
                    'price' => trim((string)($line['price'] ?? '')),
                    'adr' => '0',
                    'b2c' => '0',
                    'aviso' => '0',
                    'tail_lift' => '0',
                    'pallet_exchange' => '0',
                ];
                $has = trim(implode('', [$row['sender_zip'],$row['recipient_zip'],$row['loading_unit_label'],$row['description'],$row['price']])) !== '';
                if ($has) { $rows[] = $row; }
            }
            $rows = self::filterBusinessRows(self::normalizeRows($rows));
            return $rows;
        }

        // Legacy-Flachformular aus älteren Paketständen.
        $types = (array)($post['spot_type'] ?? []);
        $senderCountries = (array)($post['spot_sender_country'] ?? []);
        $senderZips = (array)($post['spot_sender_zip'] ?? []);
        $recipientCountries = (array)($post['spot_recipient_country'] ?? []);
        $recipientZips = (array)($post['spot_recipient_zip'] ?? []);
        $quantities = (array)($post['spot_quantity'] ?? []);
        $loadingCodes = (array)($post['spot_loading_unit_code'] ?? []);
        $weights = (array)($post['spot_weight_kg'] ?? []);
        $heights = (array)($post['spot_pallet_height_cm'] ?? []);
        $descriptions = (array)($post['spot_description'] ?? []);
        $prices = (array)($post['spot_price'] ?? []);
        $max = max(count($types), count($senderCountries), count($senderZips), count($recipientCountries), count($recipientZips), count($quantities), count($loadingCodes), count($weights), count($heights), count($descriptions), count($prices));
        for ($i=0; $i<$max; $i++) {
            $code = trim((string)($loadingCodes[$i] ?? ''));
            $type = strtolower(trim((string)($types[$i] ?? 'ltl')));
            if (in_array($type, ['stueckgut','stückgut','sg'], true)) { $type = 'piecegut'; }
            if (!in_array($type, ['ltl','piecegut','ftl','other'], true)) { $type = 'ltl'; }
            $rows[] = [
                'spot_type' => $type,
                'sender_country' => strtoupper(trim((string)($senderCountries[$i] ?? 'AT'))),
                'sender_zip' => trim((string)($senderZips[$i] ?? '')),
                'recipient_country' => strtoupper(trim((string)($recipientCountries[$i] ?? 'AT'))),
                'recipient_zip' => trim((string)($recipientZips[$i] ?? '')),
                'quantity' => trim((string)($quantities[$i] ?? '')),
                'loading_unit_code' => $code,
                'loading_unit_label' => (string)($labelsByCode[$code] ?? $code),
                'loading_type' => '',
                'dimensions' => '',
                'weight_kg' => trim((string)($weights[$i] ?? '')),
                'pallet_height_cm' => trim((string)($heights[$i] ?? '')),
                'description' => trim((string)($descriptions[$i] ?? '')),
                'price' => trim((string)($prices[$i] ?? '')),
                'adr' => '0',
                'b2c' => '0',
                'aviso' => '0',
                'tail_lift' => '0',
                'pallet_exchange' => '0',
            ];
        }
        $rows = self::filterBusinessRows(self::normalizeRows($rows));
        return $rows;
    }

    public static function relationKey(array $row): string {
        $type = strtolower((string)($row['spot_type'] ?? 'ltl'));
        if (!empty($row['price_package'])) { $type .= '|package|'.$row['price_package']; }
        $relationUid = trim((string)($row['relation_uid'] ?? ''));
        if ($relationUid !== '') { return $type.'|uid|'.$relationUid; }
        $senderStops = \App\Services\SpotPriceRequestService::relationStops($row, 'sender');
        $recipientStops = \App\Services\SpotPriceRequestService::relationStops($row, 'recipient');
        return $type.'|'.hash('sha256', json_encode([$senderStops,$recipientStops], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    }

    public static function ltlGroups(array $rows): array {
        $groups = [];
        foreach ($rows as $row) {
            if (!in_array(($row['spot_type'] ?? 'ltl'), ['ltl','piecegut'], true)) { continue; }
            $key = self::relationKey($row);
            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'spot_type' => (string)($row['spot_type'] ?? 'ltl'),
                    'relation_uid' => (string)($row['relation_uid'] ?? ''),
                    'price_package' => (string)($row['price_package'] ?? ''),
                    'relation_page_break' => self::relationPageBreak($row['relation_page_break'] ?? null),
                    'sender_stops' => \App\Services\SpotPriceRequestService::relationStops($row, 'sender'),
                    'recipient_stops' => \App\Services\SpotPriceRequestService::relationStops($row, 'recipient'),
                    'sender_country' => (string)($row['sender_country'] ?? 'AT'),
                    'sender_zip' => (string)($row['sender_zip'] ?? ''),
                    'recipient_country' => (string)($row['recipient_country'] ?? 'AT'),
                    'recipient_zip' => (string)($row['recipient_zip'] ?? ''),
                    'adr' => (string)($row['adr'] ?? '0'),
                    'b2c' => (string)($row['b2c'] ?? '0'),
                    'aviso' => (string)($row['aviso'] ?? '0'),
                    'tail_lift' => (string)($row['tail_lift'] ?? '0'),
                    'pallet_exchange' => (string)($row['pallet_exchange'] ?? '0'),
                    'price_mode' => (string)($row['relation_price_mode'] ?? 'positions'),
                    'total_price' => (string)($row['relation_total_price'] ?? ''),
                    'weight_mode' => (string)($row['relation_weight_mode'] ?? 'positions'),
                    'total_weight_kg' => (string)($row['relation_total_weight_kg'] ?? ''),
                    'toll' => (string)($row['relation_toll'] ?? ''),
                    'toll_extra' => self::relationTollExtra($row) ? '1' : '0',
                    'positions' => [],
                ];
            }
            $groups[$key]['positions'][] = $row;
        }
        // Kein künstlicher Fallback: Ohne gespeicherte Geschäftsdaten bleibt der
        // Bereich leer, bis der Benutzer ausdrücklich eine Relation hinzufügt.
        return array_values($groups);
    }

    /** Keep legacy FTL rows separate; new positions share their stored relation UID. */
    public static function ftlGroups(array $rows): array {
        $groups = [];
        foreach (self::ftlRows($rows) as $index => $row) {
            $uid = trim((string)($row['relation_uid'] ?? ''));
            $key = $uid !== '' ? 'uid:'.$uid.'|package:'.($row['price_package'] ?? '') : 'legacy:'.$index;
            if (!isset($groups[$key])) {
                $groups[$key] = $row;
                $groups[$key]['positions'] = [];
            }
            $groups[$key]['positions'][] = [
                'quantity' => $row['quantity'] ?? '1',
                'trailer' => $row['loading_unit_label'] ?? 'Standard-Planentrailer',
                'loading_type' => $row['loading_type'] ?? 'define',
                'loading_type_other' => $row['loading_type_other'] ?? '',
                'price' => $row['price'] ?? '',
            ];
        }
        return array_values($groups);
    }

    public static function ftlRows(array $rows): array {
        $out = [];
        foreach ($rows as $row) { if (($row['spot_type'] ?? '') === 'ftl') { $out[] = $row; } }
        return $out;
    }

    public static function otherRows(array $rows): array {
        $out = [];
        foreach ($rows as $row) { if (($row['spot_type'] ?? '') === 'other') { $out[] = $row; } }
        return $out;
    }

    public static function decimalFloat(string $value): float {
        $value = trim(str_replace(["\xc2\xa0", "'"], [' ', ''], $value));
        if ($value === '' || !preg_match('/\d/u', $value)) { return 0.0; }
        // Erlaubt Eingaben wie "85,00", "85,00 EUR", "EUR 85,00" oder "1.250,50".
        $value = preg_replace('/[^0-9,\.\-]/u', '', $value) ?? '';
        if ($value === '' || !preg_match('/\d/u', $value)) { return 0.0; }
        $commaPos = strrpos($value, ',');
        $dotPos = strrpos($value, '.');
        if ($commaPos !== false && $dotPos !== false) {
            if ($commaPos > $dotPos) {
                $value = str_replace('.', '', $value);
                $value = str_replace(',', '.', $value);
            } else {
                $value = str_replace(',', '', $value);
            }
        } elseif ($commaPos !== false) {
            $value = str_replace('.', '', $value);
            $value = str_replace(',', '.', $value);
        } elseif (substr_count($value, '.') > 1) {
            $last = strrpos($value, '.');
            $value = str_replace('.', '', substr($value, 0, $last)) . substr($value, $last);
        }
        return is_numeric($value) ? (float)$value : 0.0;
    }

    public static function priceFloat(string $value): float {
        return self::decimalFloat($value);
    }

    public static function quantityFloat(string $value): float {
        return self::decimalFloat($value);
    }

    public static function boolValue(mixed $value): bool {
        if (is_bool($value)) { return $value; }
        $v = mb_strtolower(trim((string)$value), 'UTF-8');
        return in_array($v, ['1','yes','ja','true','on'], true);
    }

    public static function relationOptionLines(array $row): array {
        $type = strtolower(trim((string)($row['spot_type'] ?? $row['type'] ?? 'ltl')));
        if ($type === 'other') { return []; }
        $lines = [];
        $lines[] = self::boolValue($row['adr'] ?? '0') ? 'Gefahrengut (ADR)' : 'kein Gefahrengut (ADR)';
        $lines[] = self::boolValue($row['b2c'] ?? '0') ? 'Zustellung B2C' : 'Zustellung B2B';
        $lines[] = self::boolValue($row['aviso'] ?? '0') ? 'Aviso' : 'kein Aviso';
        $lines[] = self::boolValue($row['pallet_exchange'] ?? '0') ? 'Lademitteltausch' : 'kein Palettentausch';
        if ($type !== 'ftl') {
            $lines[] = self::boolValue($row['tail_lift'] ?? '0') ? 'Ladebordwand' : 'keine Ladebordwand';
        }
        return $lines;
    }

    public static function rowQuantity(array $row): float {
        $quantityRaw = '';
        foreach (['quantity', 'amount', 'package_count', 'loading_unit_count', 'pallet_count', 'count'] as $key) {
            if (array_key_exists($key, $row) && trim((string)$row[$key]) !== '') {
                $quantityRaw = (string)$row[$key];
                break;
            }
        }
        $quantity = self::quantityFloat($quantityRaw);
        // Leere/ungültige Mengen dürfen einen vorhandenen Positionspreis nicht auf 0 setzen.
        return $quantity > 0 ? $quantity : 1.0;
    }

    public static function unitPrice(array $row): float {
        foreach (['price', 'unit_price', 'einzelpreis'] as $key) {
            if (array_key_exists($key, $row) && trim((string)$row[$key]) !== '') {
                return self::priceFloat((string)$row[$key]);
            }
        }
        return 0.0;
    }

    public static function priceUpToQuantity(array $row): bool {
        $type = strtolower(trim((string)($row['spot_type'] ?? $row['type'] ?? 'ltl')));
        return in_array($type, ['ltl', 'piecegut', 'stueckgut', 'stückgut', 'sg'], true)
            && self::boolValue($row['price_up_to_quantity'] ?? '0');
    }

    public static function totalPrice(array $row): float {
        return self::unitPrice($row) * (self::priceUpToQuantity($row) ? 1.0 : self::rowQuantity($row));
    }

    public static function relationTotalPrice(array $rows): ?float {
        $total = null;
        foreach ($rows as $row) {
            if (trim((string)($row['price'] ?? $row['unit_price'] ?? '')) === '') { continue; }
            $total = ($total ?? 0.0) + self::totalPrice($row);
        }
        return $total;
    }

    /**
     * Mautkosten je Relation (Nutzerauftrag 11.11.2026): fixer EUR-Betrag, der in jeder
     * Zeile der Relation mitgeführt, aber je Relation nur einmal gezählt wird.
     * Leere, ungültige, nicht positive oder überlange Eingaben ergeben keinen Mautbetrag.
     */
    /** Komplettladungs-Relation gilt auch in Gegenrichtung (Checkbox „vice versa“, Nutzerauftrag 11.11.2026). */
    public static function relationViceVersa(array $row): bool {
        return strtolower(trim((string)($row['spot_type'] ?? ''))) === 'ftl' && self::boolValue($row['vice_versa'] ?? '0');
    }

    public static function relationTollValue(mixed $value): string {
        if (!is_scalar($value)) { return ''; }
        $value = trim((string)$value);
        if ($value === '' || mb_strlen($value, 'UTF-8') > 40) { return ''; }
        return self::priceFloat($value) > 0 ? $value : '';
    }

    public static function relationToll(array $row): float {
        $value = self::relationTollValue($row['relation_toll'] ?? '');
        return $value !== '' ? self::priceFloat($value) : 0.0;
    }

    /** „Maut extra ausweisen“: eigene Zeile „zzgl. Mautkosten“, in keiner Summe enthalten. */
    public static function relationTollExtra(array $row): bool {
        return self::relationToll($row) > 0 && self::boolValue($row['relation_toll_extra'] ?? '0');
    }

    /** Mautanteil, der in Relations-, Transportart- und Paketsummen eingeht. */
    public static function relationTollInTotal(array $row): float {
        return self::relationTollExtra($row) ? 0.0 : self::relationToll($row);
    }

    /** Positionssumme zuzüglich eingerechneter Maut; null, wenn weder Preis noch eingerechnete Maut erfasst ist. */
    public static function relationTotalWithToll(array $rows): ?float {
        $total = self::relationTotalPrice($rows);
        $first = $rows ? (array)reset($rows) : [];
        $toll = self::relationTollInTotal($first);
        return $toll > 0 ? ($total ?? 0.0) + $toll : $total;
    }

    /**
     * v1430: LTL-/Stückgut- und FTL-Preise werden im PDF getrennt gesteuert.
     * Das v1429-Feld spot_show_unit_prices_pdf war ein gemeinsamer Schalter. Bei noch
     * nicht migrierten Datenständen wird sein Zustand deshalb zunächst für beide neuen
     * Optionen übernommen. Nach dem ersten Speichern gilt ausschließlich die getrennte
     * v2-Konfiguration und beide Optionen können unabhängig geändert werden.
     */
    public static function pdfPriceSettings(array $data): array {
        $explicit = !empty($data['spot_pdf_price_settings_v2']);
        if ($explicit) {
            return [
                'ltl' => !empty($data['spot_show_ltl_unit_prices_pdf']),
                'ftl' => !empty($data['spot_show_ftl_unit_prices_pdf']),
                'explicit' => true,
            ];
        }
        $legacyEnabled = !empty($data['spot_show_unit_prices_pdf']);
        return [
            'ltl' => !empty($data['spot_show_ltl_unit_prices_pdf']) || $legacyEnabled,
            'ftl' => !empty($data['spot_show_ftl_unit_prices_pdf']) || $legacyEnabled,
            'explicit' => false,
        ];
    }

    /**
     * v1431: Gesamtpreise für Stückgut/LTL und FTL werden unabhängig gesteuert.
     * Bestehende Angebote hatten immer eine sichtbare Gesamtsumme. Solange die
     * neue Einstellung noch nicht explizit gespeichert wurde, bleiben deshalb beide
     * transportartbezogenen Gesamtpreise aktiviert; dadurch verschwindet kein Preis.
     */
    public static function pdfTotalSettings(array $data): array {
        $explicit = !empty($data['spot_pdf_total_settings_v1']);
        if ($explicit) {
            return [
                'ltl' => !empty($data['spot_show_ltl_total_price_pdf']),
                'ftl' => !empty($data['spot_show_ftl_total_price_pdf']),
                'explicit' => true,
            ];
        }
        return [
            'ltl' => true,
            'ftl' => true,
            'explicit' => false,
        ];
    }
}
