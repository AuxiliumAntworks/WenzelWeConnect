<?php
namespace App\Services;
use PDO;
use Throwable;

final class OfferBlockEditSupplementService
{
    public static function check(PDO $pdo, array $freightMatrixPicker): array {
                $checkSetId = (int)($freightMatrixPicker['selected_set_id'] ?? 0);
                $checkCountry = strtoupper(trim((string)($freightMatrixPicker['selected_country'] ?? '')));
                $checkZoneModel = trim((string)($freightMatrixPicker['selected_zone_model'] ?? ''));
                $checkPallet = trim((string)($freightMatrixPicker['selected_pallet'] ?? ''));
                $checkIssues = [];
                $checkOk = [];
                $checkWarnings = [];
                $checkSet = null;
                $zoneCount = 0;
                $rowCount = 0;
                $priceCount = 0;
                $missingCount = 0;
                $currency = '';
                if ($checkCountry === '') { $checkIssues[] = 'Kein Land ausgewählt.'; }
                if ($checkZoneModel === '') { $checkIssues[] = 'Kein Zonenmodell ausgewählt.'; }
                if ($checkPallet === '') { $checkIssues[] = 'Kein Lademittel ausgewählt.'; }
                if ($checkSetId <= 0) {
                    $checkIssues[] = 'Keine konkrete Gewicht-/Matrixauswahl gefunden.';
                } else {
                    try {
                        $setStmt = $pdo->prepare('SELECT s.*, zm.name AS zone_model_name, zm.sender_location_label AS zone_model_sender_location FROM freight_tariff_sets s LEFT JOIN freight_zone_models zm ON zm.id=s.zone_model_id WHERE s.id=:id LIMIT 1');
                        $setStmt->execute([':id'=>$checkSetId]);
                        $checkSet = $setStmt->fetch();
                        if (!$checkSet) {
                            $checkIssues[] = 'Die ausgewählte Matrix existiert nicht mehr.';
                        } elseif ((int)($checkSet['is_active'] ?? 0) !== 1) {
                            $checkIssues[] = 'Die ausgewählte Matrix ist inaktiv.';
                        } else {
                            $setCountry = strtoupper(trim((string)($checkSet['country_code'] ?? '')));
                            $setZoneModel = (string)($checkSet['zone_model_id'] ?? '');
                            if ($setZoneModel === '') { $setZoneModel = '0'; }
                            $setPallet = \App\Services\FreightMatrixCatalogService::loadingUnitCode($checkSet);
                            if ($setPallet === '') { $setPallet = 'default'; }
                            if ($checkCountry !== '' && $setCountry !== $checkCountry) { $checkIssues[] = 'Die Matrix passt nicht zum gewählten Land.'; }
                            if ($checkZoneModel !== '' && $setZoneModel !== $checkZoneModel) { $checkIssues[] = 'Die Matrix passt nicht zum gewählten Zonenmodell.'; }
                            if ($checkPallet !== '' && $setPallet !== $checkPallet) { $checkIssues[] = 'Die Matrix passt nicht zum gewählten Lademittel.'; }

                            $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM freight_tariff_zones WHERE tariff_set_id=:set_id');
                            $cntStmt->execute([':set_id'=>$checkSetId]);
                            $zoneCount = (int)$cntStmt->fetchColumn();
                            $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM freight_tariff_price_rows WHERE tariff_set_id=:set_id');
                            $cntStmt->execute([':set_id'=>$checkSetId]);
                            $rowCount = (int)$cntStmt->fetchColumn();
                            $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM freight_tariff_prices WHERE tariff_set_id=:set_id AND net_price IS NOT NULL');
                            $cntStmt->execute([':set_id'=>$checkSetId]);
                            $priceCount = (int)$cntStmt->fetchColumn();
                            $curStmt = $pdo->prepare("SELECT currency FROM freight_tariff_prices WHERE tariff_set_id=:set_id AND currency<>'' ORDER BY id LIMIT 1");
                            $curStmt->execute([':set_id'=>$checkSetId]);
                            $currency = (string)($curStmt->fetchColumn() ?: ($checkSet['currency'] ?? ''));

                            if ($zoneCount <= 0) { $checkIssues[] = 'Die Matrix enthält keine Zonen.'; }
                            else { $checkOk[] = $zoneCount.' Zone(n) vorhanden.'; }
                            if ($rowCount <= 0) { $checkIssues[] = 'Die Matrix enthält keine Gewichtsstufen/Preiszeilen.'; }
                            else { $checkOk[] = $rowCount.' Gewichtsstufe(n)/Preiszeile(n) vorhanden.'; }
                            if ($zoneCount > 0 && $rowCount > 0) {
                                $expected = $zoneCount * $rowCount;
                                $missingCount = max(0, $expected - $priceCount);
                                if ($priceCount <= 0) { $checkIssues[] = 'Es sind keine Preise hinterlegt.'; }
                                elseif ($missingCount > 0) { $checkWarnings[] = $missingCount.' von '.$expected.' Preisfeldern fehlen.'; }
                                else { $checkOk[] = 'Alle '.$expected.' Preisfelder sind gefüllt.'; }
                            }
                            if ($currency !== '') { $checkOk[] = 'Währung: '.$currency; }
                        }
                    } catch (Throwable $e) {
                        $checkIssues[] = 'Prüfung konnte technisch nicht abgeschlossen werden: '.$e->getMessage();
                    }
                }
        return compact('checkSetId', 'checkCountry', 'checkZoneModel', 'checkPallet', 'checkIssues', 'checkOk', 'checkWarnings', 'checkSet', 'zoneCount', 'rowCount', 'priceCount', 'missingCount', 'currency');
    }
    public static function position(PDO $pdo, array $block, int $offerId): array {
    $positionParts = [];
    try {
        $areaLabel = '';
        if (!empty($block['structure_area']) && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_structure_rules')) {
            $positionStmt = $pdo->prepare('SELECT label FROM offer_structure_rules WHERE area_key COLLATE utf8mb4_unicode_ci = :area COLLATE utf8mb4_unicode_ci LIMIT 1');
            $positionStmt->execute([':area'=>(string)$block['structure_area']]);
            $areaLabel = trim((string)($positionStmt->fetchColumn() ?: ''));
        }
        if (!empty($block['structure_parent_id'])) {
            $parentStmt = $pdo->prepare('SELECT title, display_number FROM offer_block_instances WHERE id=:id AND offer_id=:offer_id LIMIT 1');
            $parentStmt->execute([':id'=>(int)$block['structure_parent_id'], ':offer_id'=>$offerId]);
            $parentRow = $parentStmt->fetch() ?: [];
            $parentTitle = trim((string)($parentRow['title'] ?? ''));
            if ($parentTitle !== '') { $positionParts[] = $parentTitle; }
        }
        if ($areaLabel !== '') { $positionParts[] = $areaLabel; }
    } catch (Throwable) {}
    if (!$positionParts) { $positionParts[] = trim((string)($block['title'] ?: $block['library_name'])); }
        return $positionParts;
    }
    public static function preview(PDO $pdo, int $previewSetId): array {
        $previewSet = null; $previewZones = []; $previewRows = []; $previewPriceMap = []; $previewError = '';
        try {
                        $previewSetStmt = $pdo->prepare('SELECT s.*, zm.name AS zone_model_name, zm.sender_location_label AS zone_model_sender_location FROM freight_tariff_sets s LEFT JOIN freight_zone_models zm ON zm.id=s.zone_model_id WHERE s.id=:id LIMIT 1');
                        $previewSetStmt->execute([':id'=>$previewSetId]);
                        $previewSet = $previewSetStmt->fetch();
            if ($previewSet) {
                            $previewZonesStmt = $pdo->prepare('SELECT * FROM freight_tariff_zones WHERE tariff_set_id=:set_id ORDER BY sort_order, zone_number');
                            $previewZonesStmt->execute([':set_id'=>$previewSetId]);
                            $previewZones = $previewZonesStmt->fetchAll();
                            $previewRowsStmt = $pdo->prepare('SELECT * FROM freight_tariff_price_rows WHERE tariff_set_id=:set_id ORDER BY sort_order, pallet_count');
                            $previewRowsStmt->execute([':set_id'=>$previewSetId]);
                            $previewRows = $previewRowsStmt->fetchAll();
                            $previewPricesStmt = $pdo->prepare('SELECT price_row_id, zone_id, net_price, currency FROM freight_tariff_prices WHERE tariff_set_id=:set_id');
                            $previewPricesStmt->execute([':set_id'=>$previewSetId]);
                            $previewPriceMap = [];
                            foreach ($previewPricesStmt->fetchAll() as $pp) { $previewPriceMap[(int)$pp['price_row_id']][(int)$pp['zone_id']] = $pp; }
            }
        } catch (Throwable $e) { $previewError = $e->getMessage(); }
        return compact('previewSet','previewZones','previewRows','previewPriceMap','previewError');
    }
    public static function logisticsChildren(PDO $pdo, int $offerId, int $blockInstanceId): array {
        $eligibleLogisticsBlocks = [];
        try {
            $eligibleStmt = $pdo->prepare('SELECT obi.*, ob.name AS library_name, ob.code AS library_code, ob.structure_area_key AS library_structure_area_key, ob.block_type, ob.config_json, ob.default_title AS library_default_title, ob.default_data_json, ob.default_text_align FROM offer_block_instances obi LEFT JOIN offer_blocks ob ON ob.id=obi.block_id WHERE obi.offer_id=:offer_id AND obi.is_enabled=1 AND obi.id<>:id ORDER BY COALESCE(obi.document_sort_order, obi.sort_order), obi.sort_order, obi.id');
            $eligibleStmt->execute([':offer_id'=>$offerId, ':id'=>$blockInstanceId]);
            foreach ($eligibleStmt->fetchAll() as $candidate) {
                $candidateId = (int)($candidate['id'] ?? 0);
                if ($candidateId <= 0) { continue; }
                $candidateArea = \App\Services\OfferStructureService::area($candidate);
                $candidateParentArea = \App\Services\OfferStructureService::parentAreaForChild($candidateArea);
                if ($candidateParentArea === 'logistics_container') {
                    $eligibleLogisticsBlocks[] = $candidate;
                }
            }
        } catch (Throwable $e) { $eligibleLogisticsBlocks = []; }
        return $eligibleLogisticsBlocks;
    }
    public static function contactChildren(PDO $pdo, int $offerId, int $blockInstanceId): array {
        $eligibleContactBlocks = [];
        $assignedElsewhere = \App\Services\OfferContactBlockService::childIdsAssignedElsewhere($pdo, (int)$offerId, (int)$blockInstanceId);
        try {
            $eligibleStmt = $pdo->prepare('SELECT obi.*, ob.name AS library_name, ob.code AS library_code, ob.structure_area_key AS library_structure_area_key, ob.block_type, ob.config_json, ob.default_title AS library_default_title, ob.default_data_json, ob.default_text_align FROM offer_block_instances obi LEFT JOIN offer_blocks ob ON ob.id=obi.block_id WHERE obi.offer_id=:offer_id AND obi.is_enabled=1 AND obi.id<>:id ORDER BY COALESCE(obi.document_sort_order, obi.sort_order), obi.sort_order, obi.id');
            $eligibleStmt->execute([':offer_id'=>$offerId, ':id'=>$blockInstanceId]);
            foreach ($eligibleStmt->fetchAll() as $candidate) {
                $candidateId = (int)($candidate['id'] ?? 0);
                if ($candidateId <= 0 || isset($assignedElsewhere[$candidateId])) { continue; }
                if (\App\Services\OfferContactBlockService::isCompany($candidate) || \App\Services\OfferContactBlockService::isPersons($candidate) || \App\Services\OfferContactBlockService::isBooking($candidate)) {
                    $eligibleContactBlocks[] = $candidate;
                }
            }
        } catch (Throwable $e) { $eligibleContactBlocks = []; }
        return $eligibleContactBlocks;
    }
    public static function insuranceRows(PDO $pdo): array {
        $svsRows = $pdo->query('SELECT * FROM offer_svs_insurance_scale WHERE is_active=1 ORDER BY sort_order,id')->fetchAll();
        return $svsRows;
    }
}
