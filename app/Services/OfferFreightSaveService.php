<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

final class OfferFreightSaveService
{
    public function handle(PDO $pdo, int $offerId, int $blockInstanceId, int $lineId): never
    {
            if (($_POST[OfferFreightLoadingUnits::FIELD.'_present'] ?? '') !== '1') {
                $_POST = OfferFreightBasisScope::preparePost($pdo, $_POST);
            }
            $action = (string)($_POST['action'] ?? 'save_line');
            $matrixSubmitAction = (string)($_POST['matrix_submit_action'] ?? '');
            if (in_array($matrixSubmitAction, ['save_offer_matrix', 'save_offer_matrix_and_previous', 'save_offer_matrix_and_next', 'save_offer_matrix_and_close', 'finish_offer_matrix_and_next', 'sort_offer_matrix_rows_by_label', 'delete_offer_matrix'], true)) {
                $action = $matrixSubmitAction;
            }
            if (isset($_POST['move_row_up'])) { $action = 'move_offer_matrix_row'; $_POST['price_row_id'] = $_POST['move_row_up']; $_POST['direction'] = 'up'; }
            if (isset($_POST['move_row_down'])) { $action = 'move_offer_matrix_row'; $_POST['price_row_id'] = $_POST['move_row_down']; $_POST['direction'] = 'down'; }
            if (isset($_POST['delete_offer_matrix_row'])) { $action = 'delete_offer_matrix_row'; $_POST['price_row_id'] = $_POST['delete_offer_matrix_row']; }
            if (isset($_POST['freight_text_present']) && !in_array($action, ['save_offer_matrix','save_offer_matrix_and_previous','save_offer_matrix_and_next','save_offer_matrix_and_close','finish_offer_matrix_and_next'], true)) {
                OfferFreightTextService::remember($offerId, $blockInstanceId, $_POST, '');
            }
            // Nutzerauftrag 23.11.2026: Frachtmatrix nur im Angebot – zentrale Übernahme-/Auswahlwege entfallen.
            if (in_array($action, ['freight_assistant_apply','insert_matrix','push_offer_matrix_to_general','save_offer_matrix_basis','save_offer_matrix_as_new_general'], true)) {
                http_response_code(410); header('Cache-Control: no-store'); exit(\e('Diese Funktion steht nicht mehr zur Verfügung: Frachtmatrizen werden nur noch im jeweiligen Angebot gespeichert.'));
            }
            $postedSetId=(int)($_POST['tariff_set_id'] ?? 0);
            // Further tenants: no writes to shared catalogs (decision C5); own tariff sets stay editable.
            \App\Tenancy\LegacyOfferTenantGate::tariff($postedSetId, in_array($action, ['save_price_matrix','renumber_offer_matrix_rows','move_offer_matrix_row','add_offer_matrix_row'], true));
            // Nutzerauftrag 23.11.2026: Matrix nur im Angebot – Schreiben nur auf die Matrix des eigenen Bausteins.
            if ($postedSetId > 0) {
                try { FreightMatrixOwnership::assertEditable($pdo, $postedSetId, (int)$offerId, (int)$blockInstanceId); }
                catch (RuntimeException $ownershipError) { http_response_code(403); header('Cache-Control: no-store'); exit(\e($ownershipError->getMessage())); }
            }
            $countryParcel=false;
            $palletToll=false;
            $hasMatrixLayout = ($postedSetId > 0 || !empty($_POST['offer_line_price']))
                && \App\Core\DatabaseSchema::hasColumn($pdo, 'freight_tariff_sets', 'parcel_country_layout');
            if ($postedSetId>0) {
                $typeStmt=$pdo->prepare('SELECT tariff_basis,'.($hasMatrixLayout ? 'parcel_country_layout' : 'NULL AS parcel_country_layout').' FROM freight_tariff_sets WHERE id=:id');
                $typeStmt->execute([':id'=>$postedSetId]);
                $matrixSet=$typeStmt->fetch(PDO::FETCH_ASSOC) ?: [];
                $matrixType=$matrixSet['tariff_basis'] ?? '';
                $countryParcel=$matrixType===FreightMatrixCountryParcelStorage::BASIS;
                $palletToll=FreightMatrixPalletToll::isMatrix($matrixSet);
            }
            // Type comes from persisted offer lines as well as the form's selected set.
            if (is_array($_POST['offer_line_price'] ?? null) && $_POST['offer_line_price']) {
                $ids=array_map('intval',array_keys($_POST['offer_line_price']));
                $readTypes=$pdo->prepare('SELECT DISTINCT l.tariff_set_id,s.tariff_basis,'.($hasMatrixLayout ? 's.parcel_country_layout' : 'NULL AS parcel_country_layout').' FROM offer_freight_tariff_lines l JOIN freight_tariff_sets s ON s.id=l.tariff_set_id WHERE l.offer_id=? AND '.($blockInstanceId>0 ? 'l.block_instance_id=?' : 'l.block_instance_id IS NULL').' AND l.id IN ('.implode(',',array_fill(0,count($ids),'?')).')');
                $typeParams=[$offerId];if($blockInstanceId>0)$typeParams[]=$blockInstanceId;
                $readTypes->execute(array_merge($typeParams,$ids));
                foreach ($readTypes->fetchAll(PDO::FETCH_ASSOC) as $stored) {
                    $storedSet = (int)$stored['tariff_set_id'];
                    $storedPalletToll = FreightMatrixPalletToll::isMatrix($stored);
                    if (!$storedPalletToll && $stored['tariff_basis'] !== FreightMatrixCountryParcelStorage::BASIS) continue;
                    if ($storedSet !== $postedSetId) redirect('/system/offers/freight?offer_id='.$offerId.'&block_instance_id='.$blockInstanceId.'&tariff_set_id='.$storedSet.($storedPalletToll ? '&pallet_toll_error=1' : '&parcel_matrix_error=quantity').'#customer-matrix');
                    if ($storedPalletToll) $palletToll = true; else $countryParcel = true;
                }
            }
            if ($countryParcel && in_array($action,['renumber_offer_matrix_rows','convert_offer_matrix_prices','add_offer_matrix_row','save_price_matrix'],true)) {
                redirect('/system/offers/freight?offer_id='.$offerId.'&block_instance_id='.$blockInstanceId.'&tariff_set_id='.$postedSetId.'&parcel_matrix_error=quantity#customer-matrix');
            }
            if ($countryParcel && is_array($_POST['offer_line_price'] ?? null)) {
                foreach ($_POST['offer_line_price'] as $price) {
                    if (!is_string($price) || !preg_match('/^\d{1,10}(?:[,.]\d{1,2})?$/D',trim($price))) {
                        if (session_status()===PHP_SESSION_ACTIVE) $_SESSION['parcel_price_draft_'.$offerId.'_'.$blockInstanceId]=$_POST['offer_line_price'];
                        if (isset($_POST['freight_text_present'])) OfferFreightTextService::remember($offerId, $blockInstanceId, $_POST, 'Bitte gültige Paketpreise eingeben. Deine Eingaben wurden erhalten.');
                        redirect('/system/offers/freight?offer_id='.$offerId.'&block_instance_id='.$blockInstanceId.'&tariff_set_id='.$postedSetId.'&parcel_matrix_error=price#customer-matrix');
                    }
                }
            }
    
            if ($action === 'delete_line') {
                $deleteId = (int)($_POST['line_id'] ?? 0);
                if ($deleteId > 0) {
                    $pdo->prepare('DELETE FROM offer_freight_tariff_lines WHERE id=:id AND offer_id=:offer_id')->execute([':id'=>$deleteId, ':offer_id'=>$offerId]);
                }
                redirect('/system/offers/freight?offer_id='.$offerId.($blockInstanceId ? '&block_instance_id='.$blockInstanceId : '').'&saved=1');
            }
    
            if (in_array($action, ['delete_offer_matrix', 'delete_all_lines'], true)) {
                $this->deleteOfferMatrix($pdo, $offerId, $blockInstanceId);
                redirect('/system/offers/freight?offer_id='.$offerId.($blockInstanceId ? '&block_instance_id='.$blockInstanceId : '').'&matrix_deleted=1#customer-matrix');
            }
    
            if ($action === 'import_offer_excel_matrix') {
                $tariffSetId = 0;
                // Frachttabelle aus dem Generator (Nutzerauftrag 25.11.2026): Angabenblock über der Tabelle vor dem Parsen entfernen.
                $rawExcel = FreightTableHeaderBlock::strip((string)($_POST['excel_matrix_data'] ?? ''));
                $returnBase = '/system/offers/freight/?offer_id='.(int)$offerId.'&block_instance_id='.(int)$blockInstanceId;
                try {
                    if (trim($rawExcel) === '') { throw new RuntimeException('Keine Excel-Daten eingefügt.'); }
                    $priceBasis = FreightMatrixImportSelection::fromRequest($_POST);
                    $destinationCountry = OfferFreightImportCountry::fromPost($_POST);
                    // Neuer KI-Importablauf (Vertragsversion 3): geprüftes Ergebnis aus dem Entwurf, beim Schreiben erneut geprüft (assertForWrite).
                    $layoutDraft = is_string($_POST['freight_ai_token'] ?? null) ? FreightMatrixAiDraft::get($_POST['freight_ai_token'], $offerId, $blockInstanceId) : null;
                    $prevalidated = (($layoutDraft['price_contract_version'] ?? null) === 3) ? $layoutDraft['preview'] : null;
                    $validation = $prevalidated ?? FreightMatrixImportSelection::validate($rawExcel, $priceBasis);
                    if ($prevalidated === null && empty($validation['ok']) && is_string($priceBasis)) {
                        // Nutzerentscheidungen 10.11.2026: feste Regeln R1–R6, nur wenn kein bestehender Parser die Tabelle erkennt.
                        $ruled = FreightMatrixRuleRecognizer::recognize($rawExcel, $priceBasis, $this->ruleZoneKind($_POST), $this->ruleLoadUnit($pdo, (string)($_POST['freight_load_unit_code'] ?? '')));
                        if ($ruled['ok']) { $validation = $prevalidated = $ruled['result']; }
                        elseif ($ruled['applicable']) { $validation['errors'] = $ruled['errors']; }
                    }
                    $validation = OfferFreightImportCountry::apply($validation, $destinationCountry);
                    if (empty($validation['ok'])) { throw new RuntimeException(implode(' ', array_map('strval', $validation['errors'] ?? ['Excel-Tabelle konnte nicht gelesen werden.']))); }
                    $freightType = $this->resolveFreightType($offerId, $blockInstanceId, $_POST['freight_type'] ?? 'piece_goods');
                    if (!in_array($freightType, ['piece_goods', 'ltl', 'ftl'], true)) {
                        throw new RuntimeException('Bitte eine gültige Frachtart wählen.');
                    }
                    $senderCountry = strtoupper(substr(trim((string)($_POST['freight_sender_country'] ?? '')), 0, 2));
                    $senderZip = trim((string)($_POST['freight_sender_zip'] ?? ''));
                    $senderCity = trim((string)($_POST['freight_sender_city'] ?? ''));
                    if ($senderCountry === '' || !preg_match('/^[A-Z]{2}$/', $senderCountry)) { throw new RuntimeException('Bitte das Absenderland erfassen.'); }
                    // Nutzerentscheidung 12.11.2026: Absender-PLZ/-Ort sind ausgeblendet und freiwillig; gespeicherte Werte kommen verdeckt mit.
                    if (trim((string)($validation['country_code'] ?? '')) === '') {
                        $validation['country_code'] = $senderCountry;
                    }
                    $senderLocation = trim($senderCountry.' '.$senderZip.' '.$senderCity);
                    $loadUnitCode = trim((string)($_POST['freight_load_unit_code'] ?? ''));
                    if ($loadUnitCode === '') { throw new RuntimeException('Bitte ein Lademittel aus den Einstellungen wählen.'); }
                    if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_pallet_types')) { throw new RuntimeException('Lademittel-Einstellungen sind nicht verfügbar.'); }
                    \App\Services\FreightPalletSchemaService::ensureShortLabel($pdo);
                    $loadUnitStmt = $pdo->prepare('SELECT code,name,short_label FROM freight_pallet_types WHERE code=:code AND is_active=1 LIMIT 1');
                    $loadUnitStmt->execute([':code'=>$loadUnitCode]);
                    $loadUnit = $loadUnitStmt->fetch();
                    if (!$loadUnit) { throw new RuntimeException('Bitte ein gültiges aktives Lademittel aus den Einstellungen wählen.'); }
                    $basis = [
                        'country_code'=>(string)($validation['country_code'] ?? ''),
                        'sender_location'=>$senderLocation,
                        'matrix_name'=>'',
                        'load_unit_code'=>(string)($loadUnit['code'] ?? ''),
                        'load_unit_name'=>(string)($loadUnit['name'] ?? $loadUnitCode),
                        'weight_from'=>trim((string)($_POST['freight_weight_from'] ?? '')),
                        'weight_to'=>trim((string)($_POST['freight_weight_to'] ?? '')),
                        'length_cm'=>trim((string)($_POST['freight_length_cm'] ?? '')),
                        'width_cm'=>trim((string)($_POST['freight_width_cm'] ?? '')),
                        'height_cm'=>trim((string)($_POST['freight_height_cm'] ?? '')),
                        'stackable'=>trim((string)($_POST['freight_stackable'] ?? '')),
                    ];
                    $logisticsParentId = 0;
                    if ($blockInstanceId > 0) {
                        $logisticsParent = \App\Services\OfferLogisticsContextService::parentForChild(\App\Services\OfferLogisticsContextService::blocksForOffer($offerId), $blockInstanceId);
                        $logisticsParentId = (int)($logisticsParent['id'] ?? 0);
                    }
    
                    $pdo->beginTransaction();
                    if (isset($_POST['freight_ai_token'])) { FreightMatrixAiDraft::assertForWrite($pdo, $offerId, $blockInstanceId, $_POST['freight_ai_token']); }
                    $matrixImport = new FreightMatrixImportService();
                    $tariffSetId = $matrixImport->createTariffSet($pdo, $validation, $basis);
                    if ($tariffSetId <= 0) { throw new RuntimeException('Frachtmatrix konnte nicht angelegt werden.'); }
                    // Decision W4: in the tenant offer path the imported set belongs to the importing tenant.
                    \App\Tenancy\LegacyOfferResourceFilter::ownImported($pdo, $tariffSetId);
                    // Nutzerauftrag 23.11.2026: die importierte Matrix gehört genau diesem Angebotsbaustein.
                    \App\Services\FreightMatrixOwnership::assign($pdo, $tariffSetId, (int)$offerId, (int)$blockInstanceId);
                    $importResult = $matrixImport->import($pdo, $tariffSetId, $rawExcel, true, true, $senderLocation, $priceBasis, $destinationCountry, $prevalidated);
                    $deleteSql = 'DELETE FROM offer_freight_tariff_lines WHERE offer_id=:offer_id'.($blockInstanceId > 0 ? ' AND block_instance_id=:block_instance_id' : ' AND block_instance_id IS NULL');
                    $deleteParams = [':offer_id'=>$offerId];
                    if ($blockInstanceId > 0) { $deleteParams[':block_instance_id']=$blockInstanceId; }
                    // Nutzerentscheidung 12.11.2026: offer hints survive a re-import by row label unless the import brings „Hinweis“.
                    $rememberedRowHints = OfferFreightRowHint::rememberForImport($pdo, $offerId, $blockInstanceId);
                    $pdo->prepare($deleteSql)->execute($deleteParams);
                    $insertedCells = \App\Services\OfferFreightMatrixService::materialize($pdo, $offerId, $tariffSetId, $blockInstanceId, current_user_id(), true);
                    OfferFreightRowHint::applyAfterImport($pdo, $offerId, $blockInstanceId, $tariffSetId, $rememberedRowHints, $validation);
                    if ($blockInstanceId > 0) {
                        \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_type', $freightType);
                        if ($logisticsParentId > 0) {
                            \App\Services\OfferBlockInstanceService::setValue($pdo, $logisticsParentId, 'freight_type', $freightType);
                        }
                        \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_tariff_set_id', $tariffSetId);
                        \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_assistant_origin_label', $senderLocation);
                        \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_sender_country', $senderCountry);
                        \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_sender_zip', $senderZip);
                        \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_sender_city', $senderCity);
                        \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_country_code', (string)($validation['country_code'] ?? ''));
                        // Nutzerauftrag 23.11.2026: kein zentrales Zonenmodell mehr; Name als Kopie aus der Matrix.
                        \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_zone_model_id', '');
                        \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_zone_model_name', trim((string)($importResult['zone_model_name'] ?? '')));
                        \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_pallet_type_code', (string)$basis['load_unit_code']);
                        \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_pallet_type_name', (string)$basis['load_unit_name']);
                        \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_pallet_length_cm', (string)$basis['length_cm']);
                        \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_pallet_width_cm', (string)$basis['width_cm']);
                        \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_pallet_height_cm', (string)$basis['height_cm']);
                        \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_stackable', (string)$basis['stackable']);
                        \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_weight_from', (string)$basis['weight_from']);
                        \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_weight_to', (string)$basis['weight_to']);
                        // Nutzerentscheidung 09.11.2026: the import price basis fills „Preis der Matrix“.
                        OfferFreightPriceUnit::applyImport($pdo, $offerId, $blockInstanceId, $priceBasis, (int)current_user_id());
                    }
                    if (isset($_POST['freight_ai_token']) || (FreightMatrixZoneText::isTextZones($validation) || in_array(($validation['schema'] ?? ''), [FreightMatrixPalletToll::SCHEMA,'parcel_country_weights','ibc_destinations','pallet_tier_postal_zones'], true))) {
                        if (OfferFreightMatrixService::syncSnapshot($pdo,$offerId,$tariffSetId,$blockInstanceId,current_user_id())<=0) {
                            throw new RuntimeException('Der Matrix-Angebotsstand konnte nicht vollständig gespeichert werden.');
                        }
                    }
                    if (is_string($_POST['freight_ai_token'] ?? null)) { FreightMatrixAiDraft::recordWrite($pdo, $offerId, $blockInstanceId, $tariffSetId, $_POST['freight_ai_token']); }
                    $pdo->commit();
                    if (!isset($_POST['freight_ai_token']) && !(FreightMatrixZoneText::isTextZones($validation) || in_array(($validation['schema'] ?? ''), [FreightMatrixPalletToll::SCHEMA,'parcel_country_weights','ibc_destinations','pallet_tier_postal_zones'], true))) {
                        \App\Services\OfferFreightMatrixService::syncSnapshot($pdo, $offerId, $tariffSetId, $blockInstanceId, current_user_id());
                    }
                    if (is_string($_POST['freight_ai_token'] ?? null)) { FreightMatrixAiDraft::forget($_POST['freight_ai_token']); }
                    if (session_status() === PHP_SESSION_ACTIVE) { unset($_SESSION['freight_import_draft_'.$offerId.'_'.$blockInstanceId]); }
    
                    $return = $returnBase.'&country_code='.rawurlencode((string)($validation['country_code'] ?? '')).'&zone_model_id='.(int)($importResult['zone_model_id'] ?? 0).'&pallet_type_code='.rawurlencode((string)$basis['load_unit_code']).'&tariff_set_id='.$tariffSetId.'&excel_imported=1&excel_rows='.(int)($importResult['rows'] ?? 0).'&excel_cells='.(int)$insertedCells.'&zone_model_action='.rawurlencode((string)($importResult['zone_model_action'] ?? 'none')).'#customer-matrix';
                    redirect($return);
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) { $pdo->rollBack(); }
                    if (is_string($_POST['freight_ai_token'] ?? null)) {
                        try { $rawExcel = FreightMatrixAiDraft::get($_POST['freight_ai_token'], $offerId, $blockInstanceId)['source']; } catch (Throwable) {}
                    }
                    if (session_status() === PHP_SESSION_ACTIVE) {
                        $_SESSION['freight_import_draft_'.$offerId.'_'.$blockInstanceId] = [
                            'excel_matrix_data'=>$rawExcel,
                            'matrix_import_price_basis'=>is_string($_POST['matrix_import_price_basis'] ?? null) ? $_POST['matrix_import_price_basis'] : '',
                            'matrix_import_zone_kind'=>is_string($_POST['matrix_import_zone_kind'] ?? null) ? $_POST['matrix_import_zone_kind'] : '',
                            'freight_type'=>(string)($_POST['freight_type'] ?? 'piece_goods'),
                            'freight_sender_country'=>(string)($_POST['freight_sender_country'] ?? ''),
                            'freight_sender_zip'=>(string)($_POST['freight_sender_zip'] ?? ''),
                            'freight_sender_city'=>(string)($_POST['freight_sender_city'] ?? ''),
                            'freight_load_unit_code'=>(string)($_POST['freight_load_unit_code'] ?? ''),
                            'freight_weight_from'=>(string)($_POST['freight_weight_from'] ?? ''),
                            'freight_weight_to'=>(string)($_POST['freight_weight_to'] ?? ''),
                            'freight_length_cm'=>(string)($_POST['freight_length_cm'] ?? ''),
                            'freight_width_cm'=>(string)($_POST['freight_width_cm'] ?? ''),
                            'freight_height_cm'=>(string)($_POST['freight_height_cm'] ?? ''),
                            'freight_stackable'=>(string)($_POST['freight_stackable'] ?? ''),
                        ] + (array_key_exists('freight_destination_country', $_POST) ? ['freight_destination_country'=>is_string($_POST['freight_destination_country']) ? $_POST['freight_destination_country'] : ''] : []);
                    }
                    $errorReference = OfferFreightImportFeedback::remember($offerId, $blockInstanceId, $e->getMessage());
                    redirect($returnBase.($tariffSetId > 0 ? '&tariff_set_id='.$tariffSetId : '').'&excel_import_error='.rawurlencode($errorReference).'#freight-excel-import');
                }
            }
    
            if ($action === 'save_price_matrix') {
                $tariffSetId = (int)($_POST['tariff_set_id'] ?? 0);
                $postedPrices = $_POST['matrix_price'] ?? [];
                if ($tariffSetId > 0 && is_array($postedPrices)) {
                    $upsert = $pdo->prepare('INSERT INTO freight_tariff_prices (tariff_set_id, price_row_id, zone_id, net_price, currency, created_at, updated_at)
                        VALUES (:tariff_set_id, :price_row_id, :zone_id, :net_price, "EUR", NOW(), NOW())
                        ON DUPLICATE KEY UPDATE net_price=VALUES(net_price), updated_at=NOW()');
                    foreach ($postedPrices as $rowId => $zoneValues) {
                        if (!is_array($zoneValues)) { continue; }
                        foreach ($zoneValues as $zoneId => $value) {
                            $raw = trim((string)$value);
                            if ($raw === '') { $raw = '0'; }
                            $netPrice = (float)str_replace(',', '.', $raw);
                            $upsert->execute([
                                ':tariff_set_id' => $tariffSetId,
                                ':price_row_id' => (int)$rowId,
                                ':zone_id' => (int)$zoneId,
                                ':net_price' => $netPrice,
                            ]);
                        }
                    }
                }
                if ($blockInstanceId > 0 && $tariffSetId > 0) { \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_tariff_set_id', $tariffSetId); }
                redirect('/system/offers/freight?offer_id='.$offerId.($blockInstanceId ? '&block_instance_id='.$blockInstanceId : '').'&tariff_set_id='.$tariffSetId.'&matrix_saved=1');
            }
    
    
            if ($action === 'sort_offer_matrix_rows_by_label') {
                $tariffSetId = (int)($_POST['tariff_set_id'] ?? 0);
                if ($tariffSetId > 0) {
                    \App\Services\FreightMatrixCatalogService::sortRowsByLabel($pdo, $tariffSetId);
                    \App\Services\OfferFreightMatrixService::rebuildLineSort($pdo, $offerId, $tariffSetId, $blockInstanceId);
                }
                redirect('/system/offers/freight?offer_id='.$offerId.($blockInstanceId ? '&block_instance_id='.$blockInstanceId : '').'&tariff_set_id='.$tariffSetId.'&matrix_rows_sorted=1#customer-matrix');
            }
    
            if ($action === 'renumber_offer_matrix_rows') {
                $tariffSetId = (int)($_POST['tariff_set_id'] ?? 0);
                $start = max(1, (int)($_POST['matrix_renumber_start'] ?? 1));
                if ($tariffSetId > 0) {
                    $setStmtForRenumber = $pdo->prepare('SELECT * FROM freight_tariff_sets WHERE id=:id LIMIT 1');
                    $setStmtForRenumber->execute([':id'=>$tariffSetId]);
                    $setForRenumber = $setStmtForRenumber->fetch() ?: [];
                    $loadingUnitShortLabel = \App\Services\FreightMatrixCatalogService::loadingUnitShortLabel($pdo, $setForRenumber);
                    $whereBlock = $blockInstanceId > 0 ? ' AND l.block_instance_id=:block_instance_id' : ' AND l.block_instance_id IS NULL';
                    $whereBlockUpdate = $blockInstanceId > 0 ? ' AND block_instance_id=:block_instance_id' : ' AND block_instance_id IS NULL';
                    $rowParams = [':offer_id'=>$offerId, ':tariff_set_id'=>$tariffSetId];
                    if ($blockInstanceId > 0) { $rowParams[':block_instance_id'] = $blockInstanceId; }
                    $rowStmt = $pdo->prepare('SELECT l.price_row_id, MIN(l.from_text) AS offer_row_label, COALESCE(NULLIF(r.row_label,""), NULLIF(l.from_text,""), NULLIF(l.route_label,""), "") AS label, COALESCE(r.pallet_count, l.pallet_count, 0) AS pallet_count, MIN(COALESCE(r.sort_order,l.sort_order,0)) AS row_sort_order FROM offer_freight_tariff_lines l LEFT JOIN freight_tariff_price_rows r ON r.id=l.price_row_id AND r.tariff_set_id=l.tariff_set_id WHERE l.offer_id=:offer_id AND l.tariff_set_id=:tariff_set_id'.$whereBlock.' AND l.price_row_id IS NOT NULL GROUP BY l.price_row_id, label, COALESCE(r.pallet_count, l.pallet_count, 0) ORDER BY row_sort_order, l.price_row_id');
                    $rowStmt->execute($rowParams);
                    $matrixRowsForRenumber = $rowStmt->fetchAll();
                    if ($matrixRowsForRenumber) {
                        $updatePriceRowLabel = $pdo->prepare('UPDATE freight_tariff_price_rows SET row_label=:row_label, sort_order=:sort_order, updated_at=NOW() WHERE id=:id AND tariff_set_id=:tariff_set_id');
                        $updateLineSql = 'UPDATE offer_freight_tariff_lines SET pallet_count=:pallet_count, from_text=:row_label, route_label=:route_label, sort_order=:sort_order, note=:note, updated_by=:uid, updated_at=NOW() WHERE offer_id=:offer_id AND tariff_set_id=:tariff_set_id AND price_row_id=:price_row_id'.($blockInstanceId > 0 ? ' AND block_instance_id=:block_instance_id' : ' AND block_instance_id IS NULL');
                        $updateLine = $pdo->prepare($updateLineSql);
                        $current = $start;
                        $sort = 10;
                        foreach ($matrixRowsForRenumber as $rowForRenumber) {
                            $priceRowId = (int)($rowForRenumber['price_row_id'] ?? 0);
                            if ($priceRowId <= 0) { continue; }
                            $oldLabel = trim((string)($rowForRenumber['label'] ?? ''));
                            if (FreightMatrixShipmentTierService::isBound($oldLabel) || OfferFreightRowLabelService::isLegacyWp($oldLabel) || OfferFreightRowLabelService::isLegacyWp((string)($rowForRenumber['offer_row_label'] ?? ''))) {
                                $sort += 10;
                                continue;
                            }
                            $newPalletCount = $current;
                            $newLabel = \App\Services\FreightMatrixCatalogService::priceRowLabel($newPalletCount, $loadingUnitShortLabel);
                            $updatePriceRowLabel->execute([
                                ':row_label'=>$newLabel,
                                ':sort_order'=>$sort,
                                ':id'=>$priceRowId,
                                ':tariff_set_id'=>$tariffSetId,
                            ]);
                            $lineParams = [
                                ':pallet_count'=>$newPalletCount,
                                ':row_label'=>OfferFreightRowLabelService::display($newLabel, (string)($rowForRenumber['offer_row_label'] ?? '')),
                                ':route_label'=>'Frachtkosten · '.$newLabel,
                                ':sort_order'=>$sort,
                                ':note'=>'Matrixzeile neu nummeriert.',
                                ':uid'=>current_user_id(),
                                ':offer_id'=>$offerId,
                                ':tariff_set_id'=>$tariffSetId,
                                ':price_row_id'=>$priceRowId,
                            ];
                            if ($blockInstanceId > 0) { $lineParams[':block_instance_id'] = $blockInstanceId; }
                            $updateLine->execute($lineParams);
                            $current++;
                            $sort += 10;
                        }
                        \App\Services\OfferFreightMatrixService::syncSnapshot($pdo, $offerId, $tariffSetId, $blockInstanceId, current_user_id());
                    }
                }
                redirect('/system/offers/freight?offer_id='.$offerId.($blockInstanceId ? '&block_instance_id='.$blockInstanceId : '').'&tariff_set_id='.$tariffSetId.'&matrix_rows_renumbered=1#customer-matrix-tools');
            }
    
            if ($action === 'convert_offer_matrix_prices') {
                $tariffSetId = (int)($_POST['tariff_set_id'] ?? 0);
                $conversionMode = (string)($_POST['matrix_price_conversion_mode'] ?? 'divide');
                $skipFromPrices = ($_POST['matrix_price_conversion_skip_from'] ?? '') === '1';
                if (!in_array($conversionMode, ['divide', 'multiply'], true)) { $conversionMode = 'divide'; }
                if ($tariffSetId > 0) {
                    $whereBlock = $blockInstanceId > 0 ? ' AND l.block_instance_id=:block_instance_id' : ' AND l.block_instance_id IS NULL';
                    $paramsRowsForConvert = [
                        ':offer_id'=>$offerId,
                        ':tariff_set_id'=>$tariffSetId,
                    ];
                    if ($blockInstanceId > 0) { $paramsRowsForConvert[':block_instance_id'] = $blockInstanceId; }
                    $rowsForConvertStmt = $pdo->prepare('SELECT l.price_row_id, COALESCE(NULLIF(l.from_text,""), NULLIF(l.route_label,""), r.row_label, "") AS row_label, COALESCE(NULLIF(l.pallet_count,0), NULLIF(r.pallet_count,0), 0) AS pallet_count, MIN(COALESCE(l.sort_order,r.sort_order,0)) AS row_sort_order FROM offer_freight_tariff_lines l LEFT JOIN freight_tariff_price_rows r ON r.id=l.price_row_id WHERE l.offer_id=:offer_id AND l.tariff_set_id=:tariff_set_id'.$whereBlock.' AND l.price_row_id IS NOT NULL GROUP BY l.price_row_id, row_label, pallet_count ORDER BY row_sort_order, l.price_row_id');
                    $rowsForConvertStmt->execute($paramsRowsForConvert);
                    $updateConvertedLine = $pdo->prepare('UPDATE offer_freight_tariff_lines SET net_price=:net_price, net_total=ROUND(quantity * :net_price_total, 2), note=:note, updated_by=:uid, updated_at=NOW() WHERE id=:id AND offer_id=:offer_id');
                    $lineSelectSql = 'SELECT id, net_price FROM offer_freight_tariff_lines WHERE offer_id=:offer_id AND tariff_set_id=:tariff_set_id AND price_row_id=:price_row_id'.($blockInstanceId > 0 ? ' AND block_instance_id=:block_instance_id' : ' AND block_instance_id IS NULL');
                    $lineSelect = $pdo->prepare($lineSelectSql);
                    foreach ($rowsForConvertStmt->fetchAll() as $rowForConvert) {
                        $priceRowId = (int)($rowForConvert['price_row_id'] ?? 0);
                        if ($priceRowId <= 0) { continue; }
                        $rowLabel = trim((string)($rowForConvert['row_label'] ?? ''));
                        // Historical WP prices have no explicit quantity; never infer one.
                        if (FreightMatrixShipmentTierService::isBound($rowLabel) || OfferFreightRowLabelService::isLegacyWp($rowLabel)) { continue; }
                        $factor = (int)($rowForConvert['pallet_count'] ?? 0);
                        if ($factor <= 0) { continue; }
                        if ($skipFromPrices && OfferFreightRowLabelService::isFrom($rowLabel)) { continue; }
                        $lineParams = [
                            ':offer_id'=>$offerId,
                            ':tariff_set_id'=>$tariffSetId,
                            ':price_row_id'=>$priceRowId,
                        ];
                        if ($blockInstanceId > 0) { $lineParams[':block_instance_id'] = $blockInstanceId; }
                        $lineSelect->execute($lineParams);
                        $note = $conversionMode === 'multiply'
                            ? 'Lademittelpreis zu Sendungspreis multipliziert. Faktor: '.$factor.'.'
                            : 'Sendungspreis zu Lademittelpreis dividiert. Faktor: '.$factor.'.';
                        foreach ($lineSelect->fetchAll() as $lineForConvert) {
                            $currentPrice = (float)($lineForConvert['net_price'] ?? 0);
                            $newPrice = $conversionMode === 'multiply' ? round($currentPrice * $factor, 2) : round($currentPrice / $factor, 2);
                            $updateConvertedLine->execute([
                                ':net_price'=>$newPrice,
                                ':net_price_total'=>$newPrice,
                                ':note'=>$note,
                                ':uid'=>current_user_id(),
                                ':id'=>(int)$lineForConvert['id'],
                                ':offer_id'=>$offerId,
                            ]);
                        }
                    }
                    \App\Services\OfferFreightMatrixService::syncSnapshot($pdo, $offerId, $tariffSetId, $blockInstanceId, current_user_id());
                }
                redirect('/system/offers/freight?offer_id='.$offerId.($blockInstanceId ? '&block_instance_id='.$blockInstanceId : '').'&tariff_set_id='.$tariffSetId.'&matrix_prices_converted='.$conversionMode.'#customer-matrix-tools');
            }
    
            if ($action === 'move_offer_matrix_row') {
                $tariffSetId = (int)($_POST['tariff_set_id'] ?? 0);
                $rowId = (int)($_POST['price_row_id'] ?? 0);
                $direction = (string)($_POST['direction'] ?? '');
                if ($tariffSetId > 0 && $rowId > 0 && in_array($direction, ['up','down'], true)) {
                    $whereBlock = $blockInstanceId > 0 ? ' AND l.block_instance_id=:block_instance_id' : ' AND l.block_instance_id IS NULL';
                    $whereBlockUpdate = $blockInstanceId > 0 ? ' AND block_instance_id=:block_instance_id' : ' AND block_instance_id IS NULL';
                    $paramsMoveRows = [':offer_id'=>$offerId, ':tariff_set_id'=>$tariffSetId];
                    if ($blockInstanceId > 0) { $paramsMoveRows[':block_instance_id'] = $blockInstanceId; }
                    $stmt = $pdo->prepare('SELECT l.price_row_id AS id, COALESCE(NULLIF(l.from_text,""), NULLIF(l.route_label,""), r.row_label, "") AS row_label, MIN(COALESCE(r.sort_order,l.sort_order,0)) AS sort_order FROM offer_freight_tariff_lines l LEFT JOIN freight_tariff_price_rows r ON r.id=l.price_row_id WHERE l.offer_id=:offer_id AND l.tariff_set_id=:tariff_set_id'.$whereBlock.' AND l.price_row_id IS NOT NULL GROUP BY l.price_row_id, row_label ORDER BY sort_order, l.price_row_id');
                    $stmt->execute($paramsMoveRows);
                    $rowsMove = $stmt->fetchAll();
                    $idx = -1;
                    foreach ($rowsMove as $i=>$rowMove) { if ((int)$rowMove['id'] === $rowId) { $idx = $i; break; } }
                    $swapIdx = $direction === 'up' ? $idx - 1 : $idx + 1;
                    if ($idx >= 0 && isset($rowsMove[$swapIdx])) {
                        $pdo->beginTransaction();
                        try {
                            $movedRow = $rowsMove[$idx];
                            $rowsMove[$idx] = $rowsMove[$swapIdx];
                            $rowsMove[$swapIdx] = $movedRow;
                            $updPriceRow = $pdo->prepare('UPDATE freight_tariff_price_rows SET sort_order=:sort_order, updated_at=NOW() WHERE id=:id AND tariff_set_id=:set_id');
                            $updateLineSql = 'UPDATE offer_freight_tariff_lines SET sort_order=:sort_order, updated_by=:uid, updated_at=NOW() WHERE offer_id=:offer_id AND tariff_set_id=:tariff_set_id AND price_row_id=:price_row_id'.$whereBlockUpdate;
                            $updOfferLine = $pdo->prepare($updateLineSql);
                            $sort = 10;
                            foreach ($rowsMove as $rowMoveSorted) {
                                $priceRowIdForSort = (int)$rowMoveSorted['id'];
                                if ($priceRowIdForSort <= 0) { continue; }
                                $updPriceRow->execute([':sort_order'=>$sort, ':id'=>$priceRowIdForSort, ':set_id'=>$tariffSetId]);
                                $lineSortParams = [
                                    ':sort_order'=>$sort,
                                    ':uid'=>current_user_id(),
                                    ':offer_id'=>$offerId,
                                    ':tariff_set_id'=>$tariffSetId,
                                    ':price_row_id'=>$priceRowIdForSort,
                                ];
                                if ($blockInstanceId > 0) { $lineSortParams[':block_instance_id'] = $blockInstanceId; }
                                $updOfferLine->execute($lineSortParams);
                                $sort += 10;
                            }
                            $pdo->commit();
                            \App\Services\OfferFreightMatrixService::syncSnapshot($pdo, $offerId, $tariffSetId, $blockInstanceId, current_user_id());
                        } catch (Throwable $e) { if ($pdo->inTransaction()) { $pdo->rollBack(); } throw $e; }
                    }
                }
                redirect('/system/offers/freight?offer_id='.$offerId.($blockInstanceId ? '&block_instance_id='.$blockInstanceId : '').'&tariff_set_id='.$tariffSetId.'&matrix_row_moved=1#customer-matrix');
            }
    
            if ($action === 'delete_offer_matrix_row') {
                $tariffSetId = (int)($_POST['tariff_set_id'] ?? 0);
                $priceRowId = (int)($_POST['price_row_id'] ?? 0);
                if ($tariffSetId > 0 && $priceRowId > 0) {
                    $whereBlock = $blockInstanceId > 0 ? ' AND (block_instance_id=:block_instance_id OR block_instance_id IS NULL)' : ' AND block_instance_id IS NULL';
                    $params = [
                        ':offer_id' => $offerId,
                        ':tariff_set_id' => $tariffSetId,
                        ':price_row_id' => $priceRowId,
                    ];
                    if ($blockInstanceId > 0) { $params[':block_instance_id'] = $blockInstanceId; }
                    $stmt = $pdo->prepare('DELETE FROM offer_freight_tariff_lines WHERE offer_id=:offer_id AND tariff_set_id=:tariff_set_id AND price_row_id=:price_row_id'.$whereBlock);
                    $stmt->execute($params);
                    \App\Services\OfferFreightMatrixService::rebuildLineSort($pdo, $offerId, $tariffSetId, $blockInstanceId);
                    \App\Services\OfferFreightMatrixService::syncSnapshot($pdo, $offerId, $tariffSetId, $blockInstanceId, current_user_id());
                }
                redirect('/system/offers/freight?offer_id='.$offerId.($blockInstanceId ? '&block_instance_id='.$blockInstanceId : '').'&tariff_set_id='.$tariffSetId.'&matrix_row_deleted=1#customer-matrix');
            }
    
            if (in_array($action, ['save_offer_matrix', 'save_offer_matrix_and_previous', 'save_offer_matrix_and_next', 'save_offer_matrix_and_close', 'finish_offer_matrix_and_next'], true)) {
                $ownsTransaction = !$pdo->inTransaction();
                if ($ownsTransaction) { $pdo->beginTransaction(); }
                try {
                    if ($palletToll) FreightMatrixPalletTollEdit::validate($pdo, $offerId, $blockInstanceId, $postedSetId, $_POST['offer_line_price'] ?? null);
                    OfferFreightTextService::save($pdo, $offerId, $blockInstanceId, $_POST, (int)current_user_id());
                    OfferFreightBulkinessService::save($pdo,$offerId,$blockInstanceId,(int)($_POST['tariff_set_id']??0),$_POST,current_user_id());
                    $this->saveEditStatus($pdo, $offerId, $blockInstanceId, $action);
                    if (array_key_exists('matrix_basis_price_unit', $_POST)) {
                        OfferFreightPriceUnit::save($pdo, $offerId, $blockInstanceId, $_POST, (int)current_user_id());
                    }
                    $saveAndClose = $action === 'save_offer_matrix_and_close';
                    $tariffSetIdForRows = (int)($_POST['tariff_set_id'] ?? 0);
                    if (isset($_POST['matrix_basis_present'])) {
                        $this->persistOfferMatrixBasis($pdo, $offerId, $blockInstanceId);
                    }
                    $postedPrices = $_POST['offer_line_price'] ?? [];
                    $updated = 0;
                    if (is_array($postedPrices)) {
                        $updateLine = $pdo->prepare('UPDATE offer_freight_tariff_lines SET net_price=:net_price, net_total=ROUND(:net_price_total * quantity, 2), note=:note, updated_by=:uid, updated_at=NOW() WHERE id=:id AND offer_id=:offer_id'.($blockInstanceId > 0 ? ' AND block_instance_id=:block_instance_id' : (($countryParcel || $palletToll) ? ' AND block_instance_id IS NULL' : '')).(($countryParcel || $palletToll) ? ' AND tariff_set_id='.(int)$tariffSetIdForRows : ''));
                        foreach ($postedPrices as $lineIdRaw => $value) {
                            $editLineId = (int)$lineIdRaw;
                            if ($editLineId <= 0) { continue; }
                            $raw = trim((string)$value);
                            if ($raw === '') { $raw = '0'; }
                            $params = [
                                ':id' => $editLineId,
                                ':offer_id' => $offerId,
                                ':net_price' => (float)str_replace(',', '.', $raw),
                                ':net_price_total' => (float)str_replace(',', '.', $raw),
                                ':note' => 'Kundenspezifisch bearbeitete Matrixposition.',
                                ':uid' => current_user_id(),
                            ];
                            if ($blockInstanceId > 0) { $params[':block_instance_id'] = $blockInstanceId; }
                            $updateLine->execute($params);
                            $updated += $updateLine->rowCount();
                        }
                    }
                    if ($tariffSetIdForRows > 0) {
                        // Only the quantity prefix belongs to this offer; the catalog stays unchanged.
                        OfferFreightRowLabelService::save($pdo, $offerId, $blockInstanceId, $tariffSetIdForRows, $_POST['offer_row_from'] ?? null, current_user_id(), $_POST['offer_row_until'] ?? null, $_POST['offer_row_per_unit'] ?? null);
                        // Nutzerentscheidung 12.11.2026: offer-owned row hints („Hinweis“), before the snapshot sync below.
                        OfferFreightRowHint::save($pdo, $offerId, $blockInstanceId, $tariffSetIdForRows, $_POST[OfferFreightRowHint::FIELD] ?? null, current_user_id());
                        \App\Services\OfferFreightMatrixService::rebuildLineSort($pdo, $offerId, $tariffSetIdForRows, $blockInstanceId);
                    }
                    if ($tariffSetIdForRows > 0) {
                        $snapshotId=\App\Services\OfferFreightMatrixService::syncSnapshot($pdo, $offerId, $tariffSetIdForRows, $blockInstanceId, current_user_id());
                        if ($snapshotId<=0 && ($countryParcel || $palletToll || isset($_POST['offer_row_until']) || isset($_POST['offer_row_per_unit']) || FreightMatrixShipmentTierService::offerUsesTiers($pdo, $offerId, $tariffSetIdForRows, $blockInstanceId))) throw new RuntimeException('Der Matrix-Angebotsstand konnte nicht vollständig gespeichert werden.');
                        if (isset($_POST['bulkiness_present']) && $snapshotId<=0) throw new RuntimeException('Der Angebotsstand konnte nicht vollständig gespeichert werden.');
                    }
                    if ($ownsTransaction) { $pdo->commit(); }
                    unset($_SESSION[OfferFreightTextService::draftKey($offerId, $blockInstanceId)]);
                } catch (Throwable $error) {
                    if ($ownsTransaction && $pdo->inTransaction()) { $pdo->rollBack(); }
                    if ($palletToll && $error instanceof \DomainException) {
                        if (isset($_POST['freight_text_present'])) OfferFreightTextService::remember($offerId, $blockInstanceId, $_POST, $error->getMessage());
                        $_SESSION[FreightMatrixPalletTollEdit::draftKey($offerId, $blockInstanceId, $postedSetId)] = $_POST;
                        redirect('/system/offers/freight?offer_id='.$offerId.'&block_instance_id='.$blockInstanceId.'&tariff_set_id='.$postedSetId.'&pallet_toll_error=1#customer-matrix');
                    }
                    if ($error instanceof \DomainException && isset($_POST['freight_text_present'])) {
                        OfferFreightTextService::remember($offerId, $blockInstanceId, $_POST, $error->getMessage());
                        if (isset($_POST['bulkiness_present'])) $_SESSION[OfferFreightBulkinessService::draftKey($offerId,$blockInstanceId,(int)($_POST['tariff_set_id']??0))]=['post'=>$_POST,'error'=>$error->getMessage()];
                        redirect('/system/offers/freight?offer_id='.$offerId.'&block_instance_id='.$blockInstanceId.'&tariff_set_id='.(int)($_POST['tariff_set_id']??0).'#freight-text-error');
                    }
                    if ($error instanceof \DomainException && isset($_POST['bulkiness_present'])) {
                        $_SESSION[OfferFreightBulkinessService::draftKey($offerId,$blockInstanceId,(int)($_POST['tariff_set_id']??0))]=['post'=>$_POST,'error'=>$error->getMessage()];
                        redirect('/system/offers/freight?offer_id='.$offerId.'&block_instance_id='.$blockInstanceId.'&tariff_set_id='.(int)($_POST['tariff_set_id']??0).'#freight-bulkiness');
                    }
                    throw $error;
                }
                unset($_SESSION[OfferFreightBulkinessService::draftKey($offerId,$blockInstanceId,$tariffSetIdForRows)]);
                if ($palletToll) unset($_SESSION[FreightMatrixPalletTollEdit::draftKey($offerId, $blockInstanceId, $postedSetId)]);
                if ($action === 'save_offer_matrix_and_previous') {
                    $previousBlockId = $blockInstanceId > 0 ? OfferStructureService::previousBlockId($pdo, $offerId, $blockInstanceId) : 0;
                    redirect(OfferBlockNavigationService::previousUrl($offerId, $previousBlockId));
                }
                if (in_array($action, ['save_offer_matrix_and_next', 'finish_offer_matrix_and_next'], true)) {
                    $nextBlockId = $blockInstanceId > 0 ? OfferStructureService::nextBlockId($pdo, $offerId, $blockInstanceId) : 0;
                    redirect(OfferBlockNavigationService::nextUrl($offerId, $blockInstanceId, $nextBlockId, false, true, $action === 'finish_offer_matrix_and_next'));
                }
                if ($saveAndClose) {
                    redirect('/system/offers/show?id='.$offerId.'&freight_matrix_saved=1');
                }
                redirect('/system/offers/freight?offer_id='.$offerId.($blockInstanceId ? '&block_instance_id='.$blockInstanceId : '').'&tariff_set_id='.$tariffSetIdForRows.'&customer_matrix_saved=1#customer-matrix');
            }
    
            if ($action === 'add_offer_matrix_row') {
                $tariffSetId = (int)($_POST['tariff_set_id'] ?? 0);
                $newRowLabel = trim((string)($_POST['new_row_label'] ?? ''));
                if (OfferFreightRowLabelService::isLegacyWp($newRowLabel)) {
                    redirect('/system/offers/freight?offer_id='.$offerId.($blockInstanceId ? '&block_instance_id='.$blockInstanceId : '').'&tariff_set_id='.$tariffSetId.'&wp_retired=1#customer-matrix-tools');
                }
                if ($newRowLabel === '') { $newRowLabel = 'Neue Zeile'; }
                if ($tariffSetId > 0) {
                    $pdo->beginTransaction();
                    try {
                        $nextStmt = $pdo->prepare('SELECT COALESCE(MAX(pallet_count),0)+1 AS next_pallet, COALESCE(MAX(sort_order),0)+10 AS next_sort FROM freight_tariff_price_rows WHERE tariff_set_id=:tariff_set_id FOR UPDATE');
                        $nextStmt->execute([':tariff_set_id'=>$tariffSetId]);
                        $next = $nextStmt->fetch() ?: ['next_pallet'=>1, 'next_sort'=>10];
                        $newPalletCount = max(1, (int)($next['next_pallet'] ?? 1));
                        $newSortOrder = max(10, (int)($next['next_sort'] ?? 10));
    
                        // Wichtig: AuditedPDO schreibt nach INSERTs selbst Audit-Datensätze.
                        // Ein direktes lastInsertId() nach einem auditierten INSERT kann deshalb die Audit-ID
                        // statt der ID aus freight_tariff_price_rows liefern. Das führt bei den
                        // kundenspezifischen Angebotszeilen zu einem ungültigen price_row_id-FK.
                        $insertPriceRow = function($db) use ($tariffSetId, $newPalletCount, $newRowLabel, $newSortOrder): int {
                            $insRow = $db->prepare('INSERT INTO freight_tariff_price_rows (tariff_set_id, pallet_count, row_label, sort_order, created_at, updated_at) VALUES (:tariff_set_id, :pallet_count, :row_label, :sort_order, NOW(), NOW())');
                            $insRow->execute([
                                ':tariff_set_id'=>$tariffSetId,
                                ':pallet_count'=>$newPalletCount,
                                ':row_label'=>$newRowLabel,
                                ':sort_order'=>$newSortOrder,
                            ]);
                            return (int)$db->lastInsertId();
                        };
                        $newPriceRowId = method_exists($pdo, 'withoutAudit')
                            ? (int)$pdo->withoutAudit($insertPriceRow)
                            : (int)$insertPriceRow($pdo);
                        if ($newPriceRowId <= 0) {
                            throw new RuntimeException('Neue Matrixzeile konnte nicht eindeutig angelegt werden.');
                        }
    
                        $zoneStmt = $pdo->prepare('SELECT id, zone_name, sort_order, zone_number FROM freight_tariff_zones WHERE tariff_set_id=:tariff_set_id ORDER BY sort_order, zone_number');
                        $zoneStmt->execute([':tariff_set_id'=>$tariffSetId]);
                        $insertLine = $pdo->prepare('INSERT INTO offer_freight_tariff_lines (offer_id, block_instance_id, tariff_set_id, zone_id, price_row_id, pallet_count, route_label, from_text, to_text, net_price, quantity, net_total, note, sort_order, created_by, updated_by, created_at, updated_at) VALUES (:offer_id, :block_instance_id, :tariff_set_id, :zone_id, :price_row_id, :pallet_count, :route_label, :from_text, :to_text, 0.00, 1.000, 0.00, :note, :sort_order, :created_by, :updated_by, NOW(), NOW())');
                        $lineSort = $newSortOrder;
                        foreach ($zoneStmt->fetchAll() as $zoneForNewRow) {
                            $insertLine->execute([
                                ':offer_id'=>$offerId,
                                ':block_instance_id'=>$blockInstanceId ?: null,
                                ':tariff_set_id'=>$tariffSetId,
                                ':zone_id'=>(int)$zoneForNewRow['id'],
                                ':price_row_id'=>$newPriceRowId,
                                ':pallet_count'=>$newPalletCount,
                                ':route_label'=>'Frachtkosten · '.$newRowLabel,
                                ':from_text'=>$newRowLabel,
                                ':to_text'=>(string)($zoneForNewRow['zone_name'] ?? ''),
                                ':note'=>'Kundenspezifisch ergänzte Matrixzeile.',
                                ':sort_order'=>$lineSort,
                                ':created_by'=>current_user_id(),
                                ':updated_by'=>current_user_id(),
                            ]);
                            $lineSort++;
                        }
                        if ($blockInstanceId > 0) { \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_tariff_set_id', $tariffSetId); }
                        $pdo->commit();
                        \App\Services\OfferFreightMatrixService::syncSnapshot($pdo, $offerId, $tariffSetId, $blockInstanceId, current_user_id());
                    } catch (Throwable $e) {
                        if ($pdo->inTransaction()) { $pdo->rollBack(); }
                        throw $e;
                    }
                }
                redirect('/system/offers/freight?offer_id='.$offerId.($blockInstanceId ? '&block_instance_id='.$blockInstanceId : '').'&tariff_set_id='.$tariffSetId.'&matrix_row_added=1#customer-matrix');
            }
    
            if ($action === 'apply_offer_matrix_zone_adjustment') {
                $tariffSetId = (int)($_POST['tariff_set_id'] ?? 0);
                $mode = trim((string)($_POST['zone_adjustment_mode'] ?? 'percent'));
                if (!in_array($mode, ['percent', 'amount'], true)) { $mode = 'percent'; }
                $valueRaw = trim((string)($_POST['zone_adjustment_value'] ?? ''));
                if ($valueRaw === '' && isset($_POST['zone_adjustment_percent'])) { $valueRaw = trim((string)$_POST['zone_adjustment_percent']); }
                if ($valueRaw === '' && isset($_POST['zone_adjustment_amount'])) { $valueRaw = trim((string)$_POST['zone_adjustment_amount']); }
                $valueRaw = str_replace([' ', "\xc2\xa0"], '', $valueRaw);
                $adjustmentValue = (float)str_replace(',', '.', $valueRaw);
                $zoneIds = $_POST['zone_adjustment_zone_ids'] ?? [];
                if (!is_array($zoneIds)) { $zoneIds = []; }
                $zoneIds = array_values(array_unique(array_filter(array_map('intval', $zoneIds), static fn($v) => $v > 0)));
                if ($tariffSetId > 0 && $zoneIds && abs($adjustmentValue) > 0.00001) {
                    $placeholders = [];
                    $paramsAdj = [
                        ':offer_id'=>$offerId,
                        ':tariff_set_id'=>$tariffSetId,
                        ':uid'=>current_user_id(),
                    ];
                    if ($blockInstanceId > 0) { $paramsAdj[':block_instance_id'] = $blockInstanceId; }
                    foreach ($zoneIds as $i=>$zid) {
                        $key = ':z'.$i;
                        $placeholders[] = $key;
                        $paramsAdj[$key] = $zid;
                    }
                    $whereBlock = $blockInstanceId > 0 ? ' AND block_instance_id=:block_instance_id' : ' AND block_instance_id IS NULL';
                    if ($mode === 'amount') {
                        // Native PDO/MySQL does not reliably allow the same named placeholder twice in one statement.
                        // Bind the fixed amount twice to avoid SQLSTATE[HY093] on the zone adjustment update.
                        $paramsAdj[':amount_price'] = $adjustmentValue;
                        $paramsAdj[':amount_total'] = $adjustmentValue;
                        $paramsAdj[':note'] = 'Zonenweise Preisänderung im Angebot: '.str_replace('.', ',', number_format($adjustmentValue, 2, '.', '')).' EUR je Preisfeld.';
                        $sql = 'UPDATE offer_freight_tariff_lines SET net_price=ROUND(GREATEST(0, net_price + :amount_price), 2), net_total=ROUND(quantity * ROUND(GREATEST(0, net_price + :amount_total), 2), 2), note=:note, updated_by=:uid, updated_at=NOW() WHERE offer_id=:offer_id AND tariff_set_id=:tariff_set_id'.$whereBlock.' AND zone_id IN ('.implode(',', $placeholders).')';
                        $adjustmentType = 'zone_amount';
                        $percentValue = null;
                        $amountValue = $adjustmentValue;
                    } else {
                        // Negative percentages are valid for reductions; final net prices are still clamped at 0.
                        $factor = 1 + ($adjustmentValue / 100);
                        $paramsAdj[':factor_price'] = $factor;
                        $paramsAdj[':factor_total'] = $factor;
                        $paramsAdj[':note'] = 'Zonenweise Preisänderung im Angebot: '.str_replace('.', ',', (string)$adjustmentValue).' %.';
                        $sql = 'UPDATE offer_freight_tariff_lines SET net_price=ROUND(GREATEST(0, net_price * :factor_price), 2), net_total=ROUND(quantity * ROUND(GREATEST(0, net_price * :factor_total), 2), 2), note=:note, updated_by=:uid, updated_at=NOW() WHERE offer_id=:offer_id AND tariff_set_id=:tariff_set_id'.$whereBlock.' AND zone_id IN ('.implode(',', $placeholders).')';
                        $adjustmentType = 'zone_percent';
                        $percentValue = $adjustmentValue;
                        $amountValue = null;
                    }
                    $pdo->prepare($sql)->execute($paramsAdj);
                    $matrixIdForAdjustment = \App\Services\OfferFreightMatrixService::syncSnapshot($pdo, $offerId, $tariffSetId, $blockInstanceId, current_user_id());
                    try {
                        $zoneNos = [];
                        if ($placeholders) {
                            $zoneNoStmt = $pdo->prepare('SELECT zone_number FROM freight_tariff_zones WHERE id IN ('.implode(',', $placeholders).') ORDER BY zone_number');
                            $zoneNoParams = [];
                            foreach ($zoneIds as $i=>$zid) { $zoneNoParams[':z'.$i] = $zid; }
                            $zoneNoStmt->execute($zoneNoParams);
                            $zoneNos = array_map('strval', array_column($zoneNoStmt->fetchAll(), 'zone_number'));
                        }
                        $hasAmountColumn = \App\Core\DatabaseSchema::hasColumn($pdo, 'offer_freight_price_adjustments', 'amount_value');
                        if ($hasAmountColumn) {
                            $pdo->prepare('INSERT INTO offer_freight_price_adjustments (offer_matrix_id,offer_id,block_instance_id,tariff_set_id,adjustment_type,percent_value,amount_value,zone_ids,zone_numbers,note,created_by,created_at) VALUES (:mid,:offer_id,:block_id,:set_id,:type,:percent,:amount,:zone_ids,:zone_numbers,:note,:uid,NOW())')->execute([
                                ':mid'=>$matrixIdForAdjustment ?: null,
                                ':offer_id'=>$offerId,
                                ':block_id'=>$blockInstanceId ?: null,
                                ':set_id'=>$tariffSetId,
                                ':type'=>$adjustmentType,
                                ':percent'=>$percentValue,
                                ':amount'=>$amountValue,
                                ':zone_ids'=>implode(',', $zoneIds),
                                ':zone_numbers'=>implode(',', $zoneNos),
                                ':note'=>$paramsAdj[':note'],
                                ':uid'=>current_user_id(),
                            ]);
                        } else {
                            $pdo->prepare('INSERT INTO offer_freight_price_adjustments (offer_matrix_id,offer_id,block_instance_id,tariff_set_id,adjustment_type,percent_value,zone_ids,zone_numbers,note,created_by,created_at) VALUES (:mid,:offer_id,:block_id,:set_id,:type,:percent,:zone_ids,:zone_numbers,:note,:uid,NOW())')->execute([
                                ':mid'=>$matrixIdForAdjustment ?: null,
                                ':offer_id'=>$offerId,
                                ':block_id'=>$blockInstanceId ?: null,
                                ':set_id'=>$tariffSetId,
                                ':type'=>$adjustmentType,
                                ':percent'=>$percentValue,
                                ':zone_ids'=>implode(',', $zoneIds),
                                ':zone_numbers'=>implode(',', $zoneNos),
                                ':note'=>$paramsAdj[':note'],
                                ':uid'=>current_user_id(),
                            ]);
                        }
                    } catch (Throwable $ignore) {}
                }
                redirect('/system/offers/freight?offer_id='.$offerId.($blockInstanceId ? '&block_instance_id='.$blockInstanceId : '').'&tariff_set_id='.$tariffSetId.'&zone_adjustment_saved=1#customer-matrix-adjustment');
            }
    
    
    
    
    
            $tariffSetId = (int)($_POST['tariff_set_id'] ?? 0) ?: null;
            $zoneId = (int)($_POST['zone_id'] ?? 0) ?: null;
            $priceRowId = (int)($_POST['price_row_id'] ?? 0) ?: null;
            if ($priceRowId !== null) {
                $checkPriceRow = $pdo->prepare('SELECT id FROM freight_tariff_price_rows WHERE id=:id'.($tariffSetId ? ' AND tariff_set_id=:tariff_set_id' : '').' LIMIT 1');
                $checkParams = [':id'=>$priceRowId];
                if ($tariffSetId) { $checkParams[':tariff_set_id'] = $tariffSetId; }
                $checkPriceRow->execute($checkParams);
                if (!$checkPriceRow->fetchColumn()) {
                    $priceRowId = null;
                }
            }
            $netPrice = (float)str_replace(',', '.', (string)($_POST['net_price'] ?? '0'));
            $quantity = (float)str_replace(',', '.', (string)($_POST['quantity'] ?? '1'));
            if ($quantity <= 0) { $quantity = 1; }
            $netTotal = round($netPrice * $quantity, 2);
    
            $data = [
                ':offer_id'=>$offerId,
                ':block_instance_id'=>$blockInstanceId ?: null,
                ':tariff_set_id'=>$tariffSetId,
                ':zone_id'=>$zoneId,
                ':price_row_id'=>$priceRowId,
                ':pallet_count'=>(int)($_POST['pallet_count'] ?? 1),
                ':route_label'=>trim((string)($_POST['route_label'] ?? '')),
                ':from_text'=>trim((string)($_POST['from_text'] ?? '')),
                ':to_text'=>trim((string)($_POST['to_text'] ?? '')),
                ':net_price'=>$netPrice,
                ':quantity'=>$quantity,
                ':net_total'=>$netTotal,
                ':note'=>trim((string)($_POST['note'] ?? '')),
                ':sort_order'=>(int)($_POST['sort_order'] ?? 100),
                ':uid'=>current_user_id(),
            ];
    
            if ($lineId > 0) {
                $data[':id'] = $lineId;
                $pdo->prepare('UPDATE offer_freight_tariff_lines SET block_instance_id=:block_instance_id, tariff_set_id=:tariff_set_id, zone_id=:zone_id, price_row_id=:price_row_id, pallet_count=:pallet_count, route_label=:route_label, from_text=:from_text, to_text=:to_text, net_price=:net_price, quantity=:quantity, net_total=:net_total, note=:note, sort_order=:sort_order, updated_by=:uid, updated_at=NOW() WHERE id=:id AND offer_id=:offer_id')->execute($data);
            } else {
                $insertData = $data;
                $insertData[':created_by'] = $data[':uid'];
                $pdo->prepare('INSERT INTO offer_freight_tariff_lines (offer_id, block_instance_id, tariff_set_id, zone_id, price_row_id, pallet_count, route_label, from_text, to_text, net_price, quantity, net_total, note, sort_order, created_by, updated_by, created_at, updated_at) VALUES (:offer_id, :block_instance_id, :tariff_set_id, :zone_id, :price_row_id, :pallet_count, :route_label, :from_text, :to_text, :net_price, :quantity, :net_total, :note, :sort_order, :created_by, :uid, NOW(), NOW())')->execute($insertData);
            }
            if ($blockInstanceId > 0 && $tariffSetId) { \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_tariff_set_id', (int)$tariffSetId); }
            redirect('/system/offers/freight?offer_id='.$offerId.($blockInstanceId ? '&block_instance_id='.$blockInstanceId : '').'&saved=1');
    }

    private function deleteOfferMatrix(PDO $pdo, int $offerId, int $blockInstanceId): void
    {
        $blockCondition = $blockInstanceId > 0
            ? 'block_instance_id=:block_instance_id'
            : 'block_instance_id IS NULL';
        $params = [':offer_id' => $offerId];
        if ($blockInstanceId > 0) { $params[':block_instance_id'] = $blockInstanceId; }

        $pdo->beginTransaction();
        try {
            if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_freight_matrices')) {
                $matrixStmt = $pdo->prepare('SELECT id FROM offer_freight_matrices WHERE offer_id=:offer_id AND '.$blockCondition.' FOR UPDATE');
                $matrixStmt->execute($params);
                $matrixIds = array_map('intval', array_column($matrixStmt->fetchAll(), 'id'));
                foreach ($matrixIds as $matrixId) {
                    if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_freight_matrix_cells')) {
                        $pdo->prepare('DELETE FROM offer_freight_matrix_cells WHERE offer_matrix_id=:matrix_id')->execute([':matrix_id' => $matrixId]);
                    }
                    if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_freight_matrix_rows')) {
                        $pdo->prepare('DELETE FROM offer_freight_matrix_rows WHERE offer_matrix_id=:matrix_id')->execute([':matrix_id' => $matrixId]);
                    }
                }
                $pdo->prepare('DELETE FROM offer_freight_matrices WHERE offer_id=:offer_id AND '.$blockCondition)->execute($params);
            }

            if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_freight_price_adjustments')) {
                $pdo->prepare('DELETE FROM offer_freight_price_adjustments WHERE offer_id=:offer_id AND '.$blockCondition)->execute($params);
            }
            $pdo->prepare('DELETE FROM offer_freight_tariff_lines WHERE offer_id=:offer_id AND '.$blockCondition)->execute($params);

            if ($blockInstanceId > 0) {
                foreach ([
                    'freight_tariff_set_id',
                    'tariff_set_id',
                    'freight_matrix_id',
                    'matrix_id',
                    'freight_matrix_basis_name',
                    'freight_matrix_basis_country_code',
                    'freight_matrix_basis_zone_model_id',
                    'freight_matrix_basis_zone_model_name',
                    'freight_matrix_basis_pallet_type_code',
                    'freight_matrix_basis_pallet_type_name',
                    'freight_matrix_basis_pallet_length_cm',
                    'freight_matrix_basis_pallet_width_cm',
                    'freight_matrix_basis_pallet_height_cm',
                    'freight_matrix_basis_stackable',
                    'freight_matrix_basis_weight_from',
                    'freight_matrix_basis_weight_to',
                    'freight_matrix_basis_country_scope',
                    'freight_matrix_basis_description',
                    'freight_matrix_basis_valid_from',
                    'freight_matrix_basis_valid_to',
                ] as $freightClearKey) {
                    \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, $freightClearKey, '');
                }
                // Nutzerauftrag 25.11.2026: Zusatz Palettenhöhe zurück auf „nicht gespeichert“ (Formular wieder mit „(maximal)“ vorbelegt).
                \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, \App\Services\FreightMatrixFormatService::PALLET_HEIGHT_NOTE_KEY, null);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
    }

    /** New dock requests persist status atomically with the matrix; old forms leave it alone. */
    private function saveEditStatus(PDO $pdo, int $offerId, int $blockInstanceId, string $action): void
    {
        $finish = $action === 'finish_offer_matrix_and_next';
        if (!$finish && !array_key_exists('edit_status', $_POST)) { return; }
        $status = $finish ? 'complete' : $_POST['edit_status'];
        if ($blockInstanceId <= 0 || !is_string($status) || !in_array($status, ['open', 'complete', 'skipped'], true)) {
            throw new RuntimeException('Ungültiger Baustein oder Bearbeitungsstatus.');
        }
        // Recheck live authority inside the write transaction, including role view and account activity.
        $actor = (int)current_user_id();
        \App\Auth\SysadminAccess::allows($pdo, $actor, true);
        if (!\App\Auth\Auth::can('offers.edit')) { throw new RuntimeException('Zugriff verweigert.'); }
        $offerStmt = $pdo->prepare('SELECT * FROM offers WHERE id=:id FOR UPDATE');
        $offerStmt->execute([':id'=>$offerId]);
        $offer = $offerStmt->fetch();
        if (!$offer || OfferEditLockService::isLocked($offer)) {
            throw new RuntimeException('Das Angebot kann derzeit nicht bearbeitet werden.');
        }
        $blockStmt = $pdo->prepare('SELECT id FROM offer_block_instances WHERE id=:id AND offer_id=:offer_id FOR UPDATE');
        $blockStmt->execute([':id'=>$blockInstanceId, ':offer_id'=>$offerId]);
        if (!$blockStmt->fetchColumn()) { throw new RuntimeException('Der Baustein gehört nicht zum Angebot.'); }
        $pdo->prepare('UPDATE offer_block_instances SET edit_status=:status, updated_by=:uid, updated_at=NOW() WHERE id=:id AND offer_id=:offer_id')
            ->execute([':status'=>$status, ':uid'=>$actor, ':id'=>$blockInstanceId, ':offer_id'=>$offerId]);
    }

    private function persistOfferMatrixBasis(PDO $pdo, int $offerId, int $blockInstanceId): void
    {
        if ($blockInstanceId <= 0) { return; }

        $freightType = $this->resolveFreightType($offerId, $blockInstanceId, $_POST['freight_type'] ?? 'piece_goods');
        if (!in_array($freightType, ['piece_goods', 'ltl', 'ftl'], true)) {
            throw new RuntimeException('Bitte eine gültige Frachtart wählen.');
        }
        $basisCountry = strtoupper(substr(trim((string)($_POST['matrix_basis_country_code'] ?? '')), 0, 2));
        // Nutzerauftrag 23.11.2026: kein zentrales Zonenmodell mehr – Zonenmodell-Angaben des Bausteins bleiben unverändert.
        $_POST = OfferFreightLoadingUnits::save($pdo, $offerId, $blockInstanceId, $_POST, (int)current_user_id());
        $basisPalletName = trim((string)($_POST['matrix_basis_pallet_type_name'] ?? ''));
        $basisPalletCode = trim((string)($_POST['matrix_basis_pallet_type_code'] ?? ''));
        if (($_POST['_loading_units_resolved'] ?? null) !== true && $basisPalletCode !== '' && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_pallet_types')) {
            $basisPalletNameStmt = $pdo->prepare('SELECT name FROM freight_pallet_types WHERE code=:code LIMIT 1');
            $basisPalletNameStmt->execute([':code'=>$basisPalletCode]);
            $basisPalletName = trim((string)($basisPalletNameStmt->fetchColumn() ?: $basisPalletName));
        }

        \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_type', $freightType);
        $logisticsParent = \App\Services\OfferLogisticsContextService::parentForChild(\App\Services\OfferLogisticsContextService::blocksForOffer($offerId), $blockInstanceId);
        $logisticsParentId = (int)($logisticsParent['id'] ?? 0);
        if ($logisticsParentId > 0) {
            \App\Services\OfferBlockInstanceService::setValue($pdo, $logisticsParentId, 'freight_type', $freightType);
        }
        \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_country_code', $basisCountry);
        // Nutzerauftrag 12.11.2026: Absenderland auch beim Bearbeiten der Grunddaten (gleicher Schlüssel wie beim Import; kein Pflichtfeld).
        if (array_key_exists('matrix_basis_sender_country', $_POST)) {
            $basisSenderCountry = strtoupper(trim((string)$_POST['matrix_basis_sender_country']));
            if ($basisSenderCountry !== '' && preg_match('/^[A-Z]{2}$/D', $basisSenderCountry) !== 1) {
                throw new RuntimeException('Bitte ein gültiges Absenderland wählen.');
            }
            \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_sender_country', $basisSenderCountry);
        }
        \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_pallet_type_code', $basisPalletCode);
        \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_pallet_type_name', $basisPalletName);
        \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_pallet_length_cm', trim((string)($_POST['matrix_basis_pallet_length_cm'] ?? '')));
        \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_pallet_width_cm', trim((string)($_POST['matrix_basis_pallet_width_cm'] ?? '')));
        \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_pallet_height_cm', trim((string)($_POST['matrix_basis_pallet_height_cm'] ?? '')));
        // Nutzerauftrag 25.11.2026: Zusatz zur Palettenhöhe; leer gespeichert = kein Zusatz im PDF.
        if (array_key_exists('matrix_basis_pallet_height_note', $_POST)) {
            \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, \App\Services\FreightMatrixFormatService::PALLET_HEIGHT_NOTE_KEY, \App\Services\FreightMatrixFormatService::palletHeightNote($_POST['matrix_basis_pallet_height_note']));
        }
        \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_stackable', trim((string)($_POST['matrix_basis_stackable'] ?? '')));
        \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_weight_from', trim((string)($_POST['matrix_basis_weight_from'] ?? '')));
        \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_weight_to', trim((string)($_POST['matrix_basis_weight_to'] ?? '')));
        \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_country_scope', trim((string)($_POST['matrix_basis_country_scope'] ?? '')));
        \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_description', trim((string)($_POST['matrix_basis_description'] ?? '')));
        \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_valid_from', trim((string)($_POST['matrix_basis_valid_from'] ?? '')));
        \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_valid_to', trim((string)($_POST['matrix_basis_valid_to'] ?? '')));
    }

    /** Zonenangaben aus dem Formular; leer, wenn das Feld nicht angezeigt wird (dann gilt die bestehende PLZ-/Freitext-Regel). */
    private function ruleZoneKind(array $post): string
    {
        $kind = $post['matrix_import_zone_kind'] ?? '';
        return is_string($kind) && in_array($kind, FreightMatrixLayoutImport::ZONE_KINDS, true) ? $kind : '';
    }

    /** Gewähltes aktives Lademittel für die Regel-Erkennung (nur im Rückfallweg, eine Abfrage). */
    private function ruleLoadUnit(PDO $pdo, string $code): array
    {
        $code = trim($code);
        if ($code === '' || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_pallet_types')) { return []; }
        FreightPalletSchemaService::ensureShortLabel($pdo);
        $stmt = $pdo->prepare('SELECT code,name,short_label FROM freight_pallet_types WHERE code=:code AND is_active=1 LIMIT 1');
        $stmt->execute([':code'=>$code]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    private function resolveFreightType(int $offerId, int $blockInstanceId, mixed $postedType): string
    {
        if ($offerId > 0 && $blockInstanceId > 0) {
            foreach (\App\Services\OfferLogisticsContextService::blocksForOffer($offerId) as $block) {
                if ((int)($block['id'] ?? 0) !== $blockInstanceId) { continue; }
                $blockType = \App\Services\OfferLogisticsContextService::freightTypeFromBlock($block);
                if (in_array($blockType, ['ltl', 'ftl'], true)) { return $blockType; }
                break;
            }
        }
        return \App\Services\OfferLogisticsContextService::normalizeFreightType($postedType, 'piece_goods');
    }
}
