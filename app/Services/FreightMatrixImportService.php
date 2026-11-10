<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use PDO;
use RuntimeException;
use Throwable;

final class FreightMatrixImportService
{
    public function completePreviewCountry(PDO $pdo, int $setId, array $validation): array
    {
        if ((!in_array(($validation['schema'] ?? ''), ['zone_blocks', 'single_price_zones'], true) && empty($validation['uses_selected_matrix_country'])) || ($validation['country_code'] ?? '') !== '') {
            return $validation;
        }
        $stmt = $pdo->prepare('SELECT * FROM freight_tariff_sets WHERE id=:id LIMIT 1');
        $stmt->execute([':id'=>$setId]);
        $set = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $validation['country_code'] = strtoupper((string)($set['country_code'] ?? ''));
        if (!empty($validation['uses_selected_matrix_country'])) {
            $validation['metadata']['lm'] = (string)(($set['pallet_type_name'] ?? '') ?: ($set['loading_equipment_name'] ?? '') ?: ($set['pallet_type_code'] ?? '') ?: ($set['loading_equipment_code'] ?? ''));
        }
        return $validation;
    }

    public function import(PDO $pdo, int $setId, string $input, bool $replacePrices = true, bool $createMissingZones = true, string $senderLocation = '', ?string $priceBasis = null, ?string $destinationCountry = null, ?array $prevalidated = null): array
    {
        if (method_exists($pdo, 'auditEnabled') && method_exists($pdo, 'withoutAudit') && $pdo->auditEnabled()) {
            return $pdo->withoutAudit(fn(PDO $db): array => $this->import(
                $db,
                $setId,
                $input,
                $replacePrices,
                $createMissingZones,
                $senderLocation,
                $priceBasis,
                $destinationCountry,
                $prevalidated
            ));
        }
        if ($setId <= 0) { throw new RuntimeException('Keine Matrix ausgewählt.'); }
        $setStmt = $pdo->prepare('SELECT s.*, zm.name AS zone_model_name, zm.sender_location_label AS zone_model_sender_location FROM freight_tariff_sets s LEFT JOIN freight_zone_models zm ON zm.id=s.zone_model_id WHERE s.id=:id LIMIT 1');
        $setStmt->execute([':id'=>$setId]);
        $set = $setStmt->fetch();
        if (!$set) { throw new RuntimeException('Matrix wurde nicht gefunden.'); }
    
        // Neuer KI-Importablauf: das bereits geprüfte Ergebnis (FreightMatrixLayoutImport) wird übernommen, nicht der Text erneut gelesen.
        $validation = OfferFreightImportCountry::apply($prevalidated ?? FreightMatrixImportSelection::validate($input, $priceBasis), $destinationCountry);
        if (empty($validation['ok'])) {
            throw new RuntimeException(implode("\n", $validation['errors'] ?? ['CSV ist nicht importfähig.']));
        }
        FreightMatrixRowHint::assertImportable($pdo, $validation);
        // Nutzerentscheidung 09.11.2026: tier load units must match the matrix before anything is written.
        $tierUnit = FreightMatrixTierUnit::resolve($pdo, $set, $validation);
        if ($tierUnit !== null) { $validation = FreightMatrixTierUnit::apply($validation, $tierUnit); }
    
        if (in_array(($validation['schema'] ?? ''), FreightMatrixBundleParser::SCHEMAS, true)) {
            FreightMatrixBundleParser::assertMatrix($set, $validation['schema']);
        }

        // Prices and their explicit basis are one atomic import, including direct imports.
        if($priceBasis!==null&&!$pdo->inTransaction()){
            // Existing lazy schema helpers must run before the import transaction, never commit it implicitly.
            FreightMatrixCatalogService::deletedZoneGuardReady($pdo);
            FreightPalletSchemaService::ensureShortLabel($pdo);
            $pdo->beginTransaction();
            try{$result=$this->import($pdo,$setId,$input,$replacePrices,$createMissingZones,$senderLocation,$priceBasis,$destinationCountry,$prevalidated);$pdo->commit();return $result;}
            catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
        }
        FreightMatrixImportPriceBasis::record($pdo,$setId,$priceBasis);
        if ($tierUnit !== null) { FreightMatrixTierUnit::assign($pdo, $setId, $tierUnit); }

        if (($validation['schema'] ?? '') === FreightMatrixPalletToll::SCHEMA) {
            return FreightMatrixPalletTollStorage::import($pdo, $setId, $validation, $replacePrices);
        }
        if (($validation['schema'] ?? '') === 'ibc_destinations') {
            return FreightMatrixDestinationStorage::import($pdo, $setId, $validation, $replacePrices);
        }
        if (($validation['schema'] ?? '') === 'parcel_country_weights') {
            return FreightMatrixCountryParcelStorage::import($pdo, $setId, $validation, $replacePrices);
        }

        // Text-zone imports must never leave prices, names and geographic mappings half updated.
        if (FreightMatrixZoneText::isTextZones($validation) && !$pdo->inTransaction()) {
            $pdo->beginTransaction();
            try {
                $result = $this->import($pdo, $setId, $input, $replacePrices, $createMissingZones, $senderLocation, $priceBasis, $destinationCountry, $prevalidated);
                $pdo->commit();
                return $result;
            } catch (Throwable $error) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                throw $error;
            }
        }
        $textZoneLabels = FreightMatrixZoneText::isTextZones($validation)
            ? (array)$validation['metadata']['zone_labels'] : [];

        $countryCode = strtoupper((string)($validation['country_code'] ?? ''));
        if ($countryCode === '') { $countryCode = strtoupper(substr((string)($set['country_code'] ?? 'AT'), 0, 2)); }
        $validation['country_code'] = $countryCode;
        $zoneNumbers = array_values(array_map('intval', (array)($validation['zone_numbers'] ?? [])));
        if (!$zoneNumbers) { throw new RuntimeException('Keine Zonennummern in der Kopfzeile gefunden.'); }
    
        if ($countryCode !== strtoupper((string)($set['country_code'] ?? ''))) {
            $pdo->prepare('UPDATE freight_tariff_sets SET country_code=:country, updated_by=:uid, updated_at=NOW() WHERE id=:id')
                ->execute([':country'=>$countryCode, ':uid'=>current_user_id(), ':id'=>$setId]);
        }
    
        if ($senderLocation === '') {
            $senderLocation = trim((string)($set['zone_model_sender_location'] ?? $set['country_scope'] ?? ''));
        }
        $zoneModelImport = \App\Services\ZoneModelService::detectOrCreate($pdo, $setId, $validation, $createMissingZones, $senderLocation);
        if ($textZoneLabels && (int)($zoneModelImport['zone_model_id'] ?? 0) <= 0) {
            throw new RuntimeException('Das Textzonenmodell konnte nicht zugeordnet werden. Bitte Absendeort und die Option zum Anlegen fehlender Zonen prüfen.');
        }
        $isParcelShipping = !empty($validation['metadata']['is_parcel_shipping']);
        if ($isParcelShipping && \App\Core\DatabaseSchema::cachedHasColumn($pdo, 'freight_zone_models', 'is_parcel_shipping')) {
            $parcelZoneModelId = (int)($zoneModelImport['zone_model_id'] ?? 0);
            if ($parcelZoneModelId <= 0) { $parcelZoneModelId = (int)($set['zone_model_id'] ?? 0); }
            if ($parcelZoneModelId > 0) {
                $pdo->prepare('UPDATE freight_zone_models SET is_parcel_shipping=1, updated_by=:uid, updated_at=NOW() WHERE id=:id')
                    ->execute([':uid'=>current_user_id(), ':id'=>$parcelZoneModelId]);
                $zoneModelImport['parcel_shipping_marked'] = true;
                $zoneModelImport['parcel_zone_model_id'] = $parcelZoneModelId;
            }
        }
    
        // Landbezogene Zonen sicherstellen.
        if (!$textZoneLabels && \App\Services\FreightMatrixCatalogService::countryZonesReady() && $createMissingZones) {
            foreach ($zoneNumbers as $zoneNumber) {
                $pdo->prepare('INSERT INTO freight_country_zones (country_code, zone_number, zone_name, description, sort_order, created_at, updated_at)
                    VALUES (:country,:zone_number,:zone_name,NULL,:sort_order,NOW(),NOW())
                    ON DUPLICATE KEY UPDATE zone_name=VALUES(zone_name), sort_order=VALUES(sort_order), updated_at=NOW()')
                    ->execute([
                        ':country'=>$countryCode,
                        ':zone_number'=>$zoneNumber,
                        ':zone_name'=>'Zone '.$zoneNumber,
                        ':sort_order'=>$zoneNumber*10,
                    ]);
            }
            \App\Services\FreightMatrixCatalogService::syncCountryZonesToSet($pdo, $setId);
        }
    
        // Matrixzonen sicherstellen und mappen.
        $zoneMap = [];
        foreach ($zoneNumbers as $zoneNumber) {
            $find = $pdo->prepare('SELECT id FROM freight_tariff_zones WHERE tariff_set_id=:set_id AND zone_number=:zone_number LIMIT 1');
            $find->execute([':set_id'=>$setId, ':zone_number'=>$zoneNumber]);
            $zoneId = (int)$find->fetchColumn();
            if ($zoneId <= 0 && $createMissingZones) {
                $zoneId = $this->insertId($pdo, static function(PDO $db) use ($setId, $zoneNumber): void {
                    $db->prepare('INSERT INTO freight_tariff_zones (tariff_set_id, zone_number, zone_name, description, sort_order, created_at, updated_at)
                        VALUES (:set_id,:zone_number,:zone_name,NULL,:sort_order,NOW(),NOW())')
                        ->execute([':set_id'=>$setId, ':zone_number'=>$zoneNumber, ':zone_name'=>'Zone '.$zoneNumber, ':sort_order'=>$zoneNumber*10]);
                });
            }
            if ($zoneId <= 0) { throw new RuntimeException('Zone '.$zoneNumber.' ist in der Matrix nicht vorhanden.'); }
            if ($textZoneLabels) {
                $pdo->prepare('UPDATE freight_tariff_zones SET zone_name=:name, updated_at=NOW() WHERE id=:id AND tariff_set_id=:set_id')
                    ->execute([':name'=>$textZoneLabels[$zoneNumber], ':id'=>$zoneId, ':set_id'=>$setId]);
                // These six zones are explicitly text-based. Never retain an old PLZ match on them.
                $pdo->prepare('DELETE FROM freight_tariff_zone_plz_ranges WHERE zone_id=:id')->execute([':id'=>$zoneId]);
            }
            $zoneMap[$zoneNumber] = $zoneId;
        }
    
        if ($replacePrices) {
            $pdo->prepare('DELETE FROM freight_tariff_prices WHERE tariff_set_id=:set_id')->execute([':set_id'=>$setId]);
            $pdo->prepare('DELETE FROM freight_tariff_price_rows WHERE tariff_set_id=:set_id')->execute([':set_id'=>$setId]);
        }
    
        $importedRows = 0;
        $importedPrices = 0;
        $sort = 10;
        // Hints are written only when the import carries them, so a re-import
        // without a „Hinweis“ column keeps manually maintained hints.
        $hintUpdate = FreightMatrixRowHint::hasHints($validation)
            ? $pdo->prepare('UPDATE freight_tariff_price_rows SET hint_text=:hint WHERE id=:id AND tariff_set_id=:set_id') : null;
        $isPalletTier = in_array(($validation['schema'] ?? ''), ['pallet_tier_text_zones', 'pallet_tier_postal_zones'], true);
        $loadingUnitShortLabel = $isPalletTier ? 'Pal.' : (($validation['schema'] ?? '') === 'pallet_weight_text_zones' ? 'EWP' : \App\Services\FreightMatrixCatalogService::loadingUnitShortLabel($pdo, $set));
    
        foreach ((array)($validation['rows'] ?? []) as $parsedRow) {
            $rowKey = trim((string)($parsedRow['row_key'] ?? ''));
            $mode = strtoupper(trim((string)($parsedRow['mode'] ?? 'FP')));
            if (!in_array($mode, ['FP','VP'], true)) { $mode = 'FP'; }
            if ($rowKey === '') { continue; }
    
            $palletCount = $isPalletTier ? (int)$parsedRow['pallet_count'] : max(1, (int)($parsedRow['pallet_count'] ?? $rowKey));
            $weightFrom = isset($parsedRow['weight_from_kg']) && $parsedRow['weight_from_kg'] !== null ? (float)$parsedRow['weight_from_kg'] : null;
            $weightTo = isset($parsedRow['weight_to_kg']) && $parsedRow['weight_to_kg'] !== null ? (float)$parsedRow['weight_to_kg'] : null;
            $info = trim((string)($parsedRow['info'] ?? ''));
            $tierLabel = \App\Services\FreightMatrixCatalogService::weightTierLabel($weightFrom, $weightTo);
            $parsedLabel = trim((string)($parsedRow['label'] ?? ''));
            $parsedMeasureUnit = trim((string)($parsedRow['measure_unit'] ?? ''));
            // A final weight tariff is a labelled price row, without a weight bound or calculation.
            $isAdditionalWeight = in_array(($validation['schema'] ?? ''), ['freight_weight_zones', 'freight_weight_text_zones'], true) && !empty($parsedRow['is_additional_weight']);
            $displayLabel = $parsedLabel !== '' && ($parsedMeasureUnit !== '' || $isPalletTier || $isAdditionalWeight || in_array(($validation['schema'] ?? ''), FreightMatrixBundleParser::SCHEMAS, true))
                ? $parsedLabel
                : ($tierLabel ?: \App\Services\FreightMatrixCatalogService::priceRowLabel($palletCount, $loadingUnitShortLabel));
    
            $rowId = 0;
            if (!$replacePrices) {
                $rowStmt = $pdo->prepare('SELECT id FROM freight_tariff_price_rows WHERE tariff_set_id=:set_id AND pallet_count=:pallet_count AND weight_from_kg <=> :weight_from AND weight_to_kg <=> :weight_to'.($isAdditionalWeight ? ' AND row_label=:additional_label' : '').' ORDER BY id LIMIT 1');
                $rowParams = [':set_id'=>$setId, ':pallet_count'=>$palletCount, ':weight_from'=>$weightFrom, ':weight_to'=>$weightTo];
                if ($isAdditionalWeight) { $rowParams[':additional_label'] = $displayLabel; }
                $rowStmt->execute($rowParams);
                $rowId = (int)$rowStmt->fetchColumn();
            }
            if ($rowId > 0) {
                $pdo->prepare('UPDATE freight_tariff_price_rows SET row_label=:row_label, info_text=:info_text, sort_order=:sort_order, updated_at=NOW() WHERE id=:id')
                    ->execute([':row_label'=>$displayLabel, ':info_text'=>$info !== '' ? $info : null, ':sort_order'=>$sort, ':id'=>$rowId]);
            } else {
                $rowId = $this->insertId($pdo, static function(PDO $db) use ($setId, $palletCount, $weightFrom, $weightTo, $displayLabel, $info, $sort): void {
                    $stmt = $db->prepare('INSERT INTO freight_tariff_price_rows (tariff_set_id, pallet_count, weight_from_kg, weight_to_kg, row_label, info_text, sort_order, created_at, updated_at)
                        VALUES (:set_id,:pallet_count,:weight_from,:weight_to,:row_label,:info_text,:sort_order,NOW(),NOW())');
                    $stmt->execute([
                        ':set_id'=>$setId,
                        ':pallet_count'=>$palletCount,
                        ':weight_from'=>$weightFrom,
                        ':weight_to'=>$weightTo,
                        ':row_label'=>$displayLabel,
                        ':info_text'=>$info !== '' ? $info : null,
                        ':sort_order'=>$sort,
                    ]);
                });
            }
            if ($rowId <= 0 || !\App\Services\ZoneModelService::rowExists($pdo, 'freight_tariff_price_rows', $rowId)) {
                throw new RuntimeException('Die neu angelegte Preiszeile konnte nicht eindeutig ermittelt werden.');
            }
            if ($hintUpdate !== null) {
                $hint = FreightMatrixRowHint::clean((string)($parsedRow['hint'] ?? ''));
                $hintUpdate->execute([':hint'=>$hint !== '' ? $hint : null, ':id'=>$rowId, ':set_id'=>$setId]);
            }
    
            $importedRows++;
            foreach ($zoneNumbers as $zoneNumber) {
                $price = $parsedRow['prices'][$zoneNumber] ?? null;
                if ($price === null) { continue; }
                $zoneId = (int)($zoneMap[$zoneNumber] ?? 0);
                if ($zoneId <= 0) { continue; }
                $pdo->prepare('INSERT INTO freight_tariff_prices (tariff_set_id, price_row_id, zone_id, net_price, currency, created_at, updated_at)
                    VALUES (:set_id,:row_id,:zone_id,:price,:currency,NOW(),NOW())
                    ON DUPLICATE KEY UPDATE net_price=VALUES(net_price), currency=VALUES(currency), updated_at=NOW()')
                    ->execute([
                        ':set_id'=>$setId,
                        ':row_id'=>$rowId,
                        ':zone_id'=>$zoneId,
                        ':price'=>$price,
                        ':currency'=>trim((string)($set['currency'] ?? 'EUR')) ?: 'EUR',
                    ]);
                $importedPrices++;
            }
            $sort += 10;
        }
    
        return [
            'country_code' => $countryCode,
            'zones' => count($zoneNumbers),
            'rows' => $importedRows,
            'prices' => $importedPrices,
            'replace_prices' => $replacePrices,
            'zone_model_id' => (int)($zoneModelImport['zone_model_id'] ?? 0),
            'zone_model_action' => (string)($zoneModelImport['action'] ?? 'none'),
            'parcel_shipping' => $isParcelShipping,
            'parcel_shipping_marked' => !empty($zoneModelImport['parcel_shipping_marked']),
        ];
    }

    public function createTariffSet(PDO $pdo, array $validation, array $basis): int
    {
        if (method_exists($pdo, 'auditEnabled') && method_exists($pdo, 'withoutAudit') && $pdo->auditEnabled()) {
            return $pdo->withoutAudit(fn (PDO $db): int => $this->createTariffSet($db, $validation, $basis));
        }

        $countryCode = strtoupper(substr(trim((string)($validation['country_code'] ?? '')), 0, 2));
        if ($countryCode === '') {
            $countryCode = strtoupper(substr(trim((string)($basis['country_code'] ?? 'AT')), 0, 2));
        }
        if ($countryCode === '') { $countryCode = 'AT'; }
        $zoneCount = count((array)($validation['zone_numbers'] ?? []));
        $senderLocation = trim((string)($basis['sender_location'] ?? ''));
        $loadUnitName = trim((string)($basis['load_unit_name'] ?? ''));
        $loadUnitCode = strtoupper(trim((string)($basis['load_unit_code'] ?? '')));
        if ($loadUnitName === '') { $loadUnitName = $loadUnitCode !== '' ? $loadUnitCode : 'Lademittel'; }
        if ($loadUnitCode === '') { $loadUnitCode = preg_replace('/[^A-Z0-9]+/', '_', strtoupper($loadUnitName)) ?: 'LM'; }
        $weightFrom = \App\Services\FreightMatrixParser::decimalOrNull($basis['weight_from'] ?? '');
        $weightTo = \App\Services\FreightMatrixParser::decimalOrNull($basis['weight_to'] ?? '');
        $length = \App\Services\FreightMatrixParser::decimalOrNull($basis['length_cm'] ?? '');
        $width = \App\Services\FreightMatrixParser::decimalOrNull($basis['width_cm'] ?? '');
        $height = \App\Services\FreightMatrixParser::decimalOrNull($basis['height_cm'] ?? '');
        $stackable = trim((string)($basis['stackable'] ?? ''));
        $matrixName = trim((string)($basis['matrix_name'] ?? ''));
        if ($matrixName === '') {
            $matrixName = \App\Services\FreightMatrixFormatService::generatedMatrixName([
                'tariff_basis'=>($validation['schema'] ?? '') === FreightMatrixPalletToll::SCHEMA ? FreightMatrixPalletToll::BASIS : (($validation['schema'] ?? '') === 'ibc_destinations' ? FreightMatrixDestinationParser::BASIS : ''),
                'country_code'=>$countryCode,
                'country_scope'=>$senderLocation,
                'pallet_type_name'=>$loadUnitName,
                'loading_equipment_name'=>$loadUnitName,
                'max_weight_from_kg'=>$weightFrom,
                'max_weight_to_kg'=>$weightTo,
                'pallet_height_cm'=>$height,
                'stackable'=>$stackable,
            ], [
                'country_code'=>$countryCode,
                'origin_label'=>$senderLocation,
                'destination_label'=>$countryCode,
                'pallet_type_name'=>$loadUnitName,
                'weight_from'=>$weightFrom,
                'weight_to'=>$weightTo,
                'height_cm'=>$height,
                'stackable'=>$stackable,
            ], $zoneCount);
        }
        $matrixKey = 'offer_import_'.date('Ymd_His').'_'.substr(sha1($matrixName.random_int(1, PHP_INT_MAX)), 0, 8);
        $stmt = $pdo->prepare('INSERT INTO freight_tariff_sets (name, description, tariff_basis, country_code, zone_model_id, country_scope, pallet_type_code, pallet_type_name, pallet_length_cm, pallet_width_cm, pallet_height_cm, loading_equipment_code, loading_equipment_name, max_weight_kg, max_weight_from_kg, max_weight_to_kg, matrix_key, currency, is_default, is_active, created_by, updated_by, created_at, updated_at) VALUES (:name,:description,:tariff_basis,:country_code,NULL,:country_scope,:pallet_type_code,:pallet_type_name,:pallet_length_cm,:pallet_width_cm,:pallet_height_cm,:loading_equipment_code,:loading_equipment_name,:max_weight_kg,:max_weight_from_kg,:max_weight_to_kg,:matrix_key,"EUR",0,1,:created_by,:updated_by,NOW(),NOW())');
        $stmt->execute([
            ':name'=>$matrixName,
            ':description'=>'',
            ':tariff_basis'=>in_array(($validation['schema'] ?? ''), [FreightMatrixPalletToll::SCHEMA, 'pallet_tier_postal_zones'], true) ? 'custom' : $loadUnitCode,
            ':country_code'=>$countryCode,
            ':country_scope'=>$senderLocation,
            ':pallet_type_code'=>$loadUnitCode,
            ':pallet_type_name'=>$loadUnitName,
            ':pallet_length_cm'=>$length,
            ':pallet_width_cm'=>$width,
            ':pallet_height_cm'=>$height,
            ':loading_equipment_code'=>$loadUnitCode,
            ':loading_equipment_name'=>$loadUnitName,
            ':max_weight_kg'=>$weightTo,
            ':max_weight_from_kg'=>$weightFrom,
            ':max_weight_to_kg'=>$weightTo,
            ':matrix_key'=>$matrixKey,
            ':created_by'=>current_user_id(),
            ':updated_by'=>current_user_id(),
        ]);
        $setId = (int)$pdo->lastInsertId();
        if ($setId <= 0 || !\App\Services\ZoneModelService::rowExists($pdo, 'freight_tariff_sets', $setId)) {
            $findSet = $pdo->prepare('SELECT id FROM freight_tariff_sets WHERE matrix_key=:matrix_key ORDER BY id DESC LIMIT 1');
            $findSet->execute([':matrix_key'=>$matrixKey]);
            $setId = (int)($findSet->fetchColumn() ?: 0);
        }
        return $setId;
    }

    public function copyTariffMatrix(PDO $pdo, int $sourceId, array $overrides = []): int
    {
        if (method_exists($pdo, 'auditEnabled') && method_exists($pdo, 'withoutAudit') && $pdo->auditEnabled()) {
            return $pdo->withoutAudit(fn (PDO $db): int => $this->copyTariffMatrix($db, $sourceId, $overrides));
        }

        \App\Services\FreightPalletSchemaService::ensureHeight($pdo);
        $sourceStmt = $pdo->prepare('SELECT * FROM freight_tariff_sets WHERE id=:id LIMIT 1');
        $sourceStmt->execute([':id' => $sourceId]);
        $src = $sourceStmt->fetch();
        if (!$src) { throw new RuntimeException('Quellmatrix wurde nicht gefunden.'); }
    
        $newName = trim((string)($overrides['name'] ?? ''));
        if ($newName === '') { $newName = 'Kopie von ' . (string)$src['name']; }
        $countryCode = strtoupper(substr(trim((string)($overrides['country_code'] ?? ($src['country_code'] ?? 'AT'))), 0, 2));
        if ($countryCode === '') { $countryCode = 'AT'; }
        $countryScope = trim((string)($overrides['country_scope'] ?? ($src['country_scope'] ?? '')));
        $zoneModelId = (int)($overrides['zone_model_id'] ?? ($src['zone_model_id'] ?? 0));
        $validFrom = trim((string)($overrides['valid_from'] ?? ($src['valid_from'] ?? '')));
        $validTo = trim((string)($overrides['valid_to'] ?? ($src['valid_to'] ?? '')));
        $description = array_key_exists('description', $overrides) ? trim((string)$overrides['description']) : (string)($src['description'] ?? '');
        $palletLength = array_key_exists('pallet_length_cm', $overrides) && $overrides['pallet_length_cm'] !== '' ? (float)str_replace(',', '.', (string)$overrides['pallet_length_cm']) : ($src['pallet_length_cm'] ?? null);
        $palletWidth = array_key_exists('pallet_width_cm', $overrides) && $overrides['pallet_width_cm'] !== '' ? (float)str_replace(',', '.', (string)$overrides['pallet_width_cm']) : ($src['pallet_width_cm'] ?? null);
        $palletHeight = array_key_exists('pallet_height_cm', $overrides) && $overrides['pallet_height_cm'] !== '' ? (float)str_replace(',', '.', (string)$overrides['pallet_height_cm']) : ($src['pallet_height_cm'] ?? null);
    
        $palletCode = trim((string)($overrides['pallet_type_code'] ?? ($src['pallet_type_code'] ?? '')));
        $palletName = trim((string)($overrides['pallet_type_name'] ?? ($src['pallet_type_name'] ?? '')));
        $loadingEquipmentCode = trim((string)($overrides['loading_equipment_code'] ?? ($src['loading_equipment_code'] ?? '')));
        $loadingEquipmentName = trim((string)($overrides['loading_equipment_name'] ?? ($src['loading_equipment_name'] ?? '')));
        $weightFrom = array_key_exists('max_weight_from_kg', $overrides) && $overrides['max_weight_from_kg'] !== '' ? (float)$overrides['max_weight_from_kg'] : (float)($src['max_weight_from_kg'] ?? 0);
        $weightTo = array_key_exists('max_weight_to_kg', $overrides) && $overrides['max_weight_to_kg'] !== '' ? (float)$overrides['max_weight_to_kg'] : ($src['max_weight_to_kg'] ?? $src['max_weight_kg'] ?? null);
        $copyPrices = !array_key_exists('copy_prices', $overrides) || (bool)$overrides['copy_prices'];
    
        $pdo->beginTransaction();
        try {
            $matrixKey = $countryCode.'|'.($zoneModelId ?: 'ZM').'|'.($palletCode ?: 'PAL').'|'.$weightFrom.'-'.($weightTo !== null && $weightTo !== '' ? $weightTo : 'open').'|'.$loadingEquipmentCode.'|copy-'.date('YmdHis');
            $pdo->prepare('INSERT INTO freight_tariff_sets (name, description, tariff_basis, country_code, zone_model_id, country_scope, pallet_type_code, pallet_type_name, pallet_length_cm, pallet_width_cm, pallet_height_cm, loading_equipment_code, loading_equipment_name, max_weight_kg, max_weight_from_kg, max_weight_to_kg, matrix_key, valid_from, valid_to, currency, is_default, is_active, created_by, updated_by, created_at, updated_at) VALUES (:name,:description,:tariff_basis,:country_code,:zone_model_id,:country_scope,:pallet_type_code,:pallet_type_name,:pallet_length_cm,:pallet_width_cm,:pallet_height_cm,:loading_equipment_code,:loading_equipment_name,:max_weight_kg,:max_weight_from_kg,:max_weight_to_kg,:matrix_key,:valid_from,:valid_to,:currency,0,1,:created_by,:updated_by,NOW(),NOW())')->execute([
                ':name' => $newName,
                ':description' => $description,
                ':tariff_basis' => FreightMatrixPalletToll::isMatrix($src) ? 'custom' : (string)($src['tariff_basis'] ?? 'PAL'),
                ':country_code' => $countryCode,
                ':zone_model_id' => $zoneModelId > 0 ? $zoneModelId : null,
                ':country_scope' => $countryScope,
                ':pallet_type_code' => $palletCode,
                ':pallet_type_name' => $palletName,
                ':pallet_length_cm' => $palletLength,
                ':pallet_width_cm' => $palletWidth,
                ':pallet_height_cm' => ($palletHeight !== '' ? $palletHeight : null),
                ':loading_equipment_code' => $loadingEquipmentCode,
                ':loading_equipment_name' => $loadingEquipmentName,
                ':max_weight_kg' => $weightTo !== '' ? $weightTo : null,
                ':max_weight_from_kg' => $weightFrom,
                ':max_weight_to_kg' => $weightTo !== '' ? $weightTo : null,
                ':matrix_key' => $matrixKey,
                ':valid_from' => $validFrom !== '' ? $validFrom : null,
                ':valid_to' => $validTo !== '' ? $validTo : null,
                ':currency' => (string)($src['currency'] ?? 'EUR'),
                ':created_by' => current_user_id(),
                ':updated_by' => current_user_id(),
            ]);
            $newSetId = (int)$pdo->lastInsertId();
            FreightMatrixImportPriceBasis::record($pdo,$newSetId,$src['import_price_basis']??null);
    
            $zoneMap = [];
            $zones = $pdo->prepare('SELECT * FROM freight_tariff_zones WHERE tariff_set_id=:id ORDER BY zone_number ASC, sort_order ASC, id ASC');
            $zones->execute([':id' => $sourceId]);
            foreach ($zones->fetchAll() as $z) {
                $pdo->prepare('INSERT INTO freight_tariff_zones (tariff_set_id, zone_number, zone_name, description, sort_order, created_at, updated_at) VALUES (:set,:zone_number,:zone_name,:description,:sort_order,NOW(),NOW())')->execute([
                    ':set' => $newSetId,
                    ':zone_number' => $z['zone_number'],
                    ':zone_name' => $z['zone_name'],
                    ':description' => $z['description'],
                    ':sort_order' => $z['sort_order'],
                ]);
                $newZoneId = (int)$pdo->lastInsertId();
                $zoneMap[(int)$z['id']] = $newZoneId;
    
                if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_tariff_zone_plz_ranges')) {
                    $plz = $pdo->prepare('SELECT * FROM freight_tariff_zone_plz_ranges WHERE zone_id=:id ORDER BY sort_order, plz_from, plz_to');
                    $plz->execute([':id' => (int)$z['id']]);
                    foreach ($plz->fetchAll() as $pr) {
                        $pdo->prepare('INSERT INTO freight_tariff_zone_plz_ranges (zone_id,country_code,plz_from,plz_to,label,sort_order,created_at,updated_at) VALUES (:zone,:country_code,:plz_from,:plz_to,:label,:sort_order,NOW(),NOW())')->execute([
                            ':zone' => $newZoneId,
                            ':country_code' => $countryCode,
                            ':plz_from' => $pr['plz_from'],
                            ':plz_to' => $pr['plz_to'],
                            ':label' => $pr['label'],
                            ':sort_order' => $pr['sort_order'],
                        ]);
                    }
                }
            }
    
            $rowMap = [];
            $rows = $pdo->prepare('SELECT * FROM freight_tariff_price_rows WHERE tariff_set_id=:id ORDER BY sort_order,pallet_count');
            $rows->execute([':id' => $sourceId]);
            foreach ($rows->fetchAll() as $r) {
                $pdo->prepare('INSERT INTO freight_tariff_price_rows (tariff_set_id,pallet_count,weight_from_kg,weight_to_kg,row_label,info_text,sort_order,created_at,updated_at) VALUES (:set,:pallet_count,:weight_from_kg,:weight_to_kg,:row_label,:info_text,:sort_order,NOW(),NOW())')->execute([
                    ':set' => $newSetId,
                    ':pallet_count' => $r['pallet_count'],
                    ':weight_from_kg' => $r['weight_from_kg'] ?? null,
                    ':weight_to_kg' => $r['weight_to_kg'] ?? null,
                    ':row_label' => $r['row_label'],
                    ':info_text' => $r['info_text'] ?? null,
                    ':sort_order' => $r['sort_order'],
                ]);
                $rowMap[(int)$r['id']] = (int)$pdo->lastInsertId();
                if (trim((string)($r['hint_text'] ?? '')) !== '') {
                    $pdo->prepare('UPDATE freight_tariff_price_rows SET hint_text=:hint WHERE id=:id')->execute([':hint'=>$r['hint_text'], ':id'=>$rowMap[(int)$r['id']]]);
                }
            }
    
            if ($copyPrices) {
                $prices = $pdo->prepare('SELECT * FROM freight_tariff_prices WHERE tariff_set_id=:id');
                $prices->execute([':id' => $sourceId]);
                $insertPrice = $pdo->prepare('INSERT INTO freight_tariff_prices (tariff_set_id,price_row_id,zone_id,net_price,currency,created_at,updated_at) VALUES (:set,:row,:zone,:price,:currency,NOW(),NOW())');
                foreach ($prices->fetchAll() as $pr) {
                    $oldRow = (int)$pr['price_row_id'];
                    $oldZone = (int)$pr['zone_id'];
                    if (!isset($rowMap[$oldRow], $zoneMap[$oldZone])) { continue; }
                    $insertPrice->execute([
                        ':set' => $newSetId,
                        ':row' => $rowMap[$oldRow],
                        ':zone' => $zoneMap[$oldZone],
                        ':price' => $pr['net_price'],
                        ':currency' => $pr['currency'],
                    ]);
                }
            }
    
            if (!empty($src['parcel_country_layout'])) {
                $layout=json_decode($src['parcel_country_layout'],true,512,JSON_THROW_ON_ERROR);
                $mapped=[];
                foreach ($layout['row_countries'] ?? [] as $oldId=>$country) { if (isset($rowMap[$oldId])) $mapped[$rowMap[$oldId]]=$country; }
                if (isset($layout['row_countries'])) $layout['row_countries']=$mapped;
                $pdo->prepare('UPDATE freight_tariff_sets SET parcel_country_layout=:layout WHERE id=:id')->execute([':layout'=>json_encode($layout,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),':id'=>$newSetId]);
            }

            Audit::log('freight.matrix.copied', current_user_id(), 'freight_tariff_set', (string)$newSetId, ['source_id'=>$sourceId, 'name'=>$newName, 'copy_prices'=>$copyPrices]);
            $pdo->commit();
            return $newSetId;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
    }

    public function inputFromRequest(): string
    {
        $text = (string) ($_POST['matrix_import_text'] ?? '');
        if (isset($_FILES['matrix_import_file']) && is_array($_FILES['matrix_import_file'])) {
            $error = (int) ($_FILES['matrix_import_file']['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($error === UPLOAD_ERR_OK) {
                $temporaryFile = (string) ($_FILES['matrix_import_file']['tmp_name'] ?? '');
                if ($temporaryFile !== '' && is_file($temporaryFile) && is_readable($temporaryFile)) {
                    $content = file_get_contents($temporaryFile);
                    if ($content !== false) {
                        return trim(\App\Services\FreightMatrixParser::normalizeText($content));
                    }
                }
                throw new RuntimeException('Die hochgeladene Datei konnte nicht gelesen werden.');
            }
            if ($error !== UPLOAD_ERR_NO_FILE) {
                throw new RuntimeException('CSV-Upload fehlgeschlagen. PHP-Upload-Fehlercode: '.$error);
            }
        }

        return trim(\App\Services\FreightMatrixParser::normalizeText($text));
    }

    private function insertId(PDO $pdo, callable $insert): int
    {
        $runner = static function (PDO $db) use ($insert): int {
            $insert($db);
            return (int) $db->lastInsertId();
        };

        return method_exists($pdo, 'withoutAudit')
            ? (int) $pdo->withoutAudit($runner)
            : $runner($pdo);
    }
}
