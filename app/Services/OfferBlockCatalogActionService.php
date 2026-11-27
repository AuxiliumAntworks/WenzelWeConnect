<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use PDO;

final class OfferBlockCatalogActionService
{
    public function handle(PDO $pdo): never
    {
            $action = (string)($_POST['action'] ?? 'save_block');
            if ($action === '') { $action = 'save_block'; }
            if ($action === 'renumber_templates') {
                $tplStmt = $pdo->query('SELECT b.id, b.code AS block_code, b.name AS library_name, b.block_type, b.default_display_number AS display_number, b.default_display_number, b.sort_order, b.group_code, g.default_number_prefix AS group_default_number_prefix, g.sort_order AS group_sort_order FROM offer_blocks b LEFT JOIN offer_block_groups g ON g.code=b.group_code WHERE b.is_active=1 ORDER BY b.default_display_number, COALESCE(g.sort_order,999999), b.sort_order, b.id');
                $templateBlocks = $tplStmt ? $tplStmt->fetchAll() : [];
                $orderedTemplateBlocks = \App\Services\OfferStructureService::sortBlocks($templateBlocks);
                $newDisplayNumbers = \App\Services\OfferBlockNumberingService::renumberTemplates($orderedTemplateBlocks);
    
                $position = 1;
                foreach ($orderedTemplateBlocks as $tplBlock) {
                    $newNumber = (string)($newDisplayNumbers[(int)$tplBlock['id']] ?? trim((string)($tplBlock['display_number'] ?? '')));
                    $upd = $pdo->prepare('UPDATE offer_blocks SET default_display_number=:default_display_number, sort_order=:sort_order, updated_by=:updated_by, updated_at=NOW() WHERE id=:id');
                    $upd->execute([
                        ':default_display_number' => $newNumber,
                        ':sort_order' => $position * 10,
                        ':updated_by' => current_user_id(),
                        ':id' => (int)$tplBlock['id'],
                    ]);
                    $position++;
                }
    
                Audit::log('offer.block_templates.renumbered', current_user_id(), 'offer_blocks', 'templates', [
                    'count' => count($templateBlocks),
                    'mode' => 'automatic_offer_structure',
                ]);
                redirect('/system/offers/blocks/?saved=1');
            }
            if ($action === 'renumber_templates_and_offers') {
                $tplStmt = $pdo->query('SELECT b.id, b.code AS block_code, b.name AS library_name, b.block_type, b.default_display_number AS display_number, b.default_display_number, b.sort_order, b.group_code, g.default_number_prefix AS group_default_number_prefix, g.sort_order AS group_sort_order FROM offer_blocks b LEFT JOIN offer_block_groups g ON g.code=b.group_code WHERE b.is_active=1 ORDER BY b.default_display_number, COALESCE(g.sort_order,999999), b.sort_order, b.id');
                $templateBlocks = $tplStmt ? $tplStmt->fetchAll() : [];
                $orderedTemplateBlocks = \App\Services\OfferStructureService::sortBlocks($templateBlocks);
                $newDisplayNumbers = \App\Services\OfferBlockNumberingService::renumberTemplates($orderedTemplateBlocks);
    
                $position = 1;
                foreach ($orderedTemplateBlocks as $tplBlock) {
                    $newNumber = (string)($newDisplayNumbers[(int)$tplBlock['id']] ?? trim((string)($tplBlock['display_number'] ?? '')));
                    $upd = $pdo->prepare('UPDATE offer_blocks SET default_display_number=:default_display_number, sort_order=:sort_order, updated_by=:updated_by, updated_at=NOW() WHERE id=:id');
                    $upd->execute([
                        ':default_display_number' => $newNumber,
                        ':sort_order' => $position * 10,
                        ':updated_by' => current_user_id(),
                        ':id' => (int)$tplBlock['id'],
                    ]);
                    $position++;
                }
    
                $offersStmt = $pdo->query('SELECT DISTINCT offer_id FROM offer_block_instances WHERE is_enabled=1 ORDER BY offer_id');
                $offerIds = $offersStmt ? array_map('intval', $offersStmt->fetchAll(PDO::FETCH_COLUMN)) : [];
                $updatedOfferBlocks = 0;
    
                foreach ($offerIds as $offerIdForRenumber) {
                    $stmt = $pdo->prepare('SELECT
                obi.id,
                obi.block_id,
                obi.title,
                obi.content,
                obi.data_json,
                obi.display_number,
                obi.document_sort_order,
                obi.sort_order,
                COALESCE(NULLIF(obi.group_code, ""), NULLIF(ob.group_code, "")) AS group_code,
                COALESCE(NULLIF(obi.group_code, ""), NULLIF(ob.group_code, "")) AS resolved_group_code,
                COALESCE(gi.default_number_prefix, gb.default_number_prefix) AS group_default_number_prefix,
                COALESCE(gi.sort_order, gb.sort_order) AS group_sort_order,
                ob.code AS library_code,
                ob.code AS block_code,
                ob.default_display_number AS library_default_display_number,
                ob.default_data_json AS library_default_data_json,
                ob.default_text_align,
                ob.config_json,
                ob.block_type,
                ob.name AS library_name
            FROM offer_block_instances obi
            LEFT JOIN offer_blocks ob ON ob.id=obi.block_id
            LEFT JOIN offer_block_groups gi ON gi.code=NULLIF(obi.group_code, "")
            LEFT JOIN offer_block_groups gb ON gb.code=NULLIF(ob.group_code, "")
            WHERE obi.offer_id=:offer_id AND obi.is_enabled=1');
                    $stmt->execute([':offer_id' => $offerIdForRenumber]);
                    $offerBlocks = $stmt->fetchAll();
                    if (!$offerBlocks) { continue; }
    
                    \App\Services\OfferStructureService::applyAuto($pdo, (int)$offerIdForRenumber, false);
                    $updatedOfferBlocks += count($offerBlocks);
                }
    
                Audit::log('offer.blocks.global_renumbered', current_user_id(), 'offer_blocks', 'global', [
                    'template_count' => count($templateBlocks),
                    'offers_count' => count($offerIds),
                    'offer_block_count' => $updatedOfferBlocks,
                    'mode' => 'automatic_offer_structure',
                ]);
                redirect('/system/offers/blocks/?saved=1&renumbered=all');
            }
            if ($action === 'change_block_editor_kind') {
                if (!current_user_is_admin()) {
                    http_response_code(403);
                    exit('Zugriff verweigert. Diese Funktion ist nur für Admins verfügbar.');
                }
                $id = (int)($_POST['id'] ?? 0);
                $newEditorKind = trim((string)($_POST['editor_kind'] ?? ''));
                $allowedEditorKinds = array_keys(\App\Services\OfferBlockEditorRegistry::options());
                if ($id <= 0 || !in_array($newEditorKind, $allowedEditorKinds, true)) {
                    redirect('/system/offers/blocks/?edit='.$id.'&error=editor_kind');
                }
                $stmt = $pdo->prepare('SELECT * FROM offer_blocks WHERE id=:id LIMIT 1');
                $stmt->execute([':id'=>$id]);
                $blockForTypeChange = $stmt->fetch();
                if (!$blockForTypeChange) {
                    redirect('/system/offers/blocks/?error=notfound');
                }
                $oldEditorKind = \App\Services\OfferBlockEditorRegistry::kind($blockForTypeChange);
                $config = \App\Services\OfferBlockDataService::configWithEditor($blockForTypeChange, $newEditorKind);
                $defaultDataForNewKind = \App\Services\OfferBlockDataService::defaultDataWithEditor($blockForTypeChange, $newEditorKind, $_POST);
                $newDefaultDataJson = json_encode($defaultDataForNewKind, JSON_UNESCAPED_UNICODE);
                $pdo->prepare('UPDATE offer_blocks SET config_json=:config_json, default_data_json=:default_data_json, updated_by=:updated_by, updated_at=NOW() WHERE id=:id')->execute([
                    ':config_json'=>json_encode($config, JSON_UNESCAPED_UNICODE),
                    ':default_data_json'=>$newDefaultDataJson,
                    ':updated_by'=>current_user_id(),
                    ':id'=>$id,
                ]);
                if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_block_instances')) {
                    $instanceRowsStmt = $pdo->prepare('SELECT id, content, data_json FROM offer_block_instances WHERE block_id=:block_id AND is_enabled=1');
                    $instanceRowsStmt->execute([':block_id'=>$id]);
                    $instanceRows = $instanceRowsStmt->fetchAll();
                    $instanceUpdate = $pdo->prepare('UPDATE offer_block_instances SET data_json=:data_json, updated_by=:updated_by, updated_at=NOW() WHERE id=:id');
                    foreach ($instanceRows as $instanceRow) {
                        $instanceData = [];
                        if (!empty($instanceRow['data_json'])) {
                            $decodedInstanceData = json_decode((string)$instanceRow['data_json'], true);
                            if (is_array($decodedInstanceData)) { $instanceData = $decodedInstanceData; }
                        }
                        // Nur fehlende Struktur ergänzen: manuelle Werte im Angebot bleiben erhalten.
                        if ($newEditorKind === 'scale' && (empty($instanceData['scale_rows']) || !is_array($instanceData['scale_rows']))) {
                            $rowsFromInstanceText = \App\Services\OfferBlockTextParser::rowsFromText((string)($instanceRow['content'] ?? ''));
                            $instanceData['scale_headers'] = $defaultDataForNewKind['scale_headers'] ?? ['Staffel', 'Wert', 'Hinweis'];
                            $instanceData['scale_rows'] = $rowsFromInstanceText ?: ($defaultDataForNewKind['scale_rows'] ?? [['Stufe 1', '', '']]);
                        } elseif ($newEditorKind === 'table' && (empty($instanceData['table_rows']) || !is_array($instanceData['table_rows']))) {
                            $instanceData['table_headers'] = $defaultDataForNewKind['table_headers'] ?? ['Spalte 1', 'Spalte 2', 'Spalte 3'];
                            $instanceData['table_rows'] = $defaultDataForNewKind['table_rows'] ?? [['', '', '']];
                        } elseif ($newEditorKind === 'destination' && empty($instanceData['destinations'])) {
                            $instanceData['destinations'] = $defaultDataForNewKind['destinations'] ?? ['pickup' => \App\Services\OfferDestinationService::emptyRow('pickup'), 'delivery' => \App\Services\OfferDestinationService::emptyRow('delivery')];
                        } elseif ($newEditorKind === 'service_options' && empty($instanceData['service_options'])) {
                            $instanceData['service_options'] = $defaultDataForNewKind['service_options'] ?? [\App\Services\OfferServiceOptionsService::emptyItem()];
                        }
                        $instanceData['loaded_from_block'] = $instanceData['loaded_from_block'] ?? true;
                        $instanceUpdate->execute([
                            ':data_json'=>json_encode(array_merge($defaultDataForNewKind, $instanceData), JSON_UNESCAPED_UNICODE),
                            ':updated_by'=>current_user_id(),
                            ':id'=>(int)$instanceRow['id'],
                        ]);
                    }
                }
                Audit::log('offer.block.editor_kind_changed', current_user_id(), 'offer_block', (string)$id, [
                    'old_editor_kind'=>$oldEditorKind,
                    'new_editor_kind'=>$newEditorKind,
                    'code'=>(string)($blockForTypeChange['code'] ?? ''),
                ]);
                redirect('/system/offers/blocks/?edit='.$id.'&saved=1');
            }
    
            if ($action === 'soft_delete_block' || $action === 'delete_block') {
                // Bausteinverwaltung ist Admin-Funktion. Superadmin-only war in der Praxis zu eng:
                // normale Admins sahen/bedienten die Bausteinverwaltung, konnten aber nicht löschen.
                // Route ist bereits mit offers.blocks geschützt. Wer diese Verwaltung bedienen darf, darf Bausteine deaktivieren.
                $id = (int)($_POST['id'] ?? 0);
                if ($id <= 0) { redirect('/system/offers/blocks?error=notfound'); }
                $stmt = $pdo->prepare('SELECT * FROM offer_blocks WHERE id=:id LIMIT 1');
                $stmt->execute([':id'=>$id]);
                $deleteBlock = $stmt->fetch();
                if (!$deleteBlock) { redirect('/system/offers/blocks?error=notfound'); }
    
                $usedCount = 0;
                if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_block_instances')) {
                    $usedStmt = $pdo->prepare('SELECT COUNT(*) FROM offer_block_instances WHERE block_id=:id');
                    $usedStmt->execute([':id'=>$id]);
                    $usedCount = (int)$usedStmt->fetchColumn();
                }
    
                // Sicherheitsprinzip: Bestehende Angebote dürfen nie beschädigt werden.
                // Deshalb wird grundsätzlich soft-deleted/deaktiviert. Alte offer_block_instances bleiben erhalten.
                $set = ['is_active=0', 'is_required=0', 'updated_by=:updated_by', 'updated_at=NOW()'];
                $params = [':updated_by'=>current_user_id(), ':id'=>$id];
                if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_blocks', 'deleted_at')) { $set[] = 'deleted_at=NOW()'; }
                if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_blocks', 'deleted_by')) {
                    $set[] = 'deleted_by=:deleted_by';
                    $params[':deleted_by'] = current_user_id();
                }
                $pdo->prepare('UPDATE offer_blocks SET '.implode(', ', $set).' WHERE id=:id')->execute($params);
    
                // Nicht mehr in Vorlagensets anbieten, damit deaktivierte Bausteine nicht über Vorlagen neu geladen werden.
                if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_block_template_items')) {
                    $cleanup = $pdo->prepare('DELETE FROM offer_block_template_items WHERE block_id=:id');
                    $cleanup->execute([':id'=>$id]);
                }
    
                Audit::log('offer.block.soft_deleted', current_user_id(), 'offer_block', (string)$id, [
                    'code'=>(string)($deleteBlock['code'] ?? ''),
                    'name'=>(string)($deleteBlock['name'] ?? ''),
                    'used_in_offer_blocks'=>$usedCount,
                    'mode'=>'admin_soft_delete_preserve_offer_instances',
                ]);
                redirect('/system/offers/blocks?deleted=1&used='.(int)$usedCount);
            }
            if ($action === 'restore_block') {
                // Route ist bereits mit offers.blocks geschützt. Wer diese Verwaltung bedienen darf, darf Bausteine wiederherstellen.
                $id = (int)($_POST['id'] ?? 0);
                if ($id <= 0) { redirect('/system/offers/blocks/?error=notfound'); }
                $set = ['is_active=1', 'updated_by=:updated_by', 'updated_at=NOW()'];
                $params = [':updated_by'=>current_user_id(), ':id'=>$id];
                if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_blocks', 'deleted_at')) { $set[] = 'deleted_at=NULL'; }
                if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_blocks', 'deleted_by')) { $set[] = 'deleted_by=NULL'; }
                $pdo->prepare('UPDATE offer_blocks SET '.implode(', ', $set).' WHERE id=:id')->execute($params);
                Audit::log('offer.block.restored', current_user_id(), 'offer_block', (string)$id);
                redirect('/system/offers/blocks/?restored=1&edit='.$id);
            }
            if ($action === 'create_block') {
                $kind = (string)($_POST['new_block_kind'] ?? 'free_text');
                if (!in_array($kind, ['free_text','scale','table','destination','service_options','contact_placeholder','acceptance_signature','interleaf'], true)) { $kind = 'free_text'; }
                $name = trim((string)($_POST['new_block_name'] ?? ''));
                if ($name === '') {
                    $name = $kind === 'scale' ? 'Neue Staffel' : ($kind === 'table' ? 'Neue Tabelle' : ($kind === 'destination' ? 'Destinationen' : ($kind === 'service_options' ? 'Laufzeiten' : ($kind === 'contact_placeholder' ? 'Kontakt' : 'Neuer Freitext'))));
                }
                if ($kind === 'acceptance_signature' && trim((string)($_POST['new_block_name'] ?? '')) === '') {
                    $name = 'Schriftliche Angebotsannahme';
                }
                if ($kind === 'interleaf' && trim((string)($_POST['new_block_name'] ?? '')) === '') {
                    $name = 'Zwischenblatt';
                }
                $baseCode = 'custom.' . ($kind === 'free_text' ? 'text' : ($kind === 'contact_placeholder' ? 'contact' : $kind)) . '.' . \App\Services\OfferBlockNameService::slug($name);
                $code = $baseCode;
                $i = 2;
                while (true) {
                    $check = $pdo->prepare('SELECT COUNT(*) FROM offer_blocks WHERE code=:code');
                    $check->execute([':code'=>$code]);
                    if ((int)$check->fetchColumn() === 0) { break; }
                    $code = $baseCode . '_' . $i++;
                }
                $categoryCode = $kind === 'acceptance_signature' ? 'contact' : 'terms';
                $categoryId = (int)$pdo->query('SELECT id FROM offer_block_categories WHERE code='.$pdo->quote($categoryCode).' LIMIT 1')->fetchColumn();
                if ($categoryId <= 0) { $categoryId = (int)$pdo->query('SELECT id FROM offer_block_categories ORDER BY sort_order,id LIMIT 1')->fetchColumn(); }
                $groupCode = trim((string)($_POST['new_block_group_code'] ?? ''));
                if ($groupCode === '') { $groupCode = $kind === 'contact_placeholder' ? 'company_contact' : ($kind === 'scale' ? 'surcharges' : 'terms'); }
                $groupCode = \App\Services\OfferBlockCategoryService::normalizeGroupCode($pdo, $groupCode, $kind, $code);
                $sectorCodes = $_POST['new_block_sector_codes'] ?? [];
                if (!is_array($sectorCodes)) { $sectorCodes = [$sectorCodes]; }
                if (!$sectorCodes && isset($_POST['new_block_sector_code'])) { $sectorCodes = [(string)$_POST['new_block_sector_code']]; }
                $sectorCode = \App\Services\OfferBlockSectorService::saveCodes($pdo, 0, $sectorCodes, 'general');
                $maxSort = (int)$pdo->query('SELECT COALESCE(MAX(sort_order),500)+10 FROM offer_blocks')->fetchColumn();
                $prefixStmt = $pdo->prepare('SELECT default_number_prefix FROM offer_block_groups WHERE code=:code LIMIT 1');
                $prefixStmt->execute([':code' => $groupCode]);
                $groupPrefix = \App\Services\OfferBlockNumberingService::groupPrefix($prefixStmt->fetchColumn() ?: '');
                $defaultDisplayNumber = '';
                if ($groupPrefix !== '') {
                    $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM offer_blocks WHERE group_code=:group_code AND is_active=1');
                    $cntStmt->execute([':group_code' => $groupCode]);
                    $defaultDisplayNumber = $groupPrefix . '.' . ((int)$cntStmt->fetchColumn() + 1);
                }
                $defaultData = [
                    'amount' => '', 'percent' => '', 'source_url' => '', 'adjustment_timing' => '',
                    'free_fields' => ['field_1'=>'','field_2'=>''],
                    'scale_rows' => $kind === 'scale' ? [['Stufe 1', '', '']] : [],
                    'table_headers' => $kind === 'table' ? ['Spalte 1', 'Spalte 2', 'Spalte 3'] : [],
                    'table_rows' => $kind === 'table' ? [['', '', '']] : [],
                    'destinations' => $kind === 'destination' ? ['pickup' => \App\Services\OfferDestinationService::emptyRow('pickup'), 'delivery' => \App\Services\OfferDestinationService::emptyRow('delivery')] : [],
                    'service_options' => $kind === 'service_options' ? [\App\Services\OfferServiceOptionsService::emptyItem()] : [],
                    'text_align' => 'justify',
                    'page_break_mode' => 'none',
                    'keep_together' => false,
                    'loaded_from_block' => true,
                    'default_edit_status' => 'open',
                ];
                if ($kind === 'interleaf') {
                    // Nutzerentscheidung 10.11.2026: eigene Seite, Überschrift und Freitext zentriert.
                    $defaultData['page_break_mode'] = 'before_after';
                    $defaultData['text_align'] = 'center';
                }
                if ($kind === 'contact_placeholder') {
                    $defaultData['editor'] = 'contact_placeholder';
                    $defaultData['is_locked'] = true;
                    $defaultData['placeholder_source'] = 'offer_contacts';
                    $defaultData['keep_together'] = true;
                }
                $insertColumns = 'category_id, code, name, description, block_type, group_code, default_display_number, default_title, default_content, default_data_json, config_json, is_required, is_repeatable, sort_order, is_active, created_by, updated_by, created_at, updated_at';
                $insertValues = ':category_id, :code, :name, :description, :block_type, :group_code, :default_display_number, :default_title, :default_content, :default_data_json, :config_json, 0, 1, :sort_order, 1, :created_by, :updated_by, NOW(), NOW()';
                if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_blocks', 'sector_code')) { $insertColumns = str_replace('group_code,', 'group_code, sector_code,', $insertColumns); $insertValues = str_replace(':group_code,', ':group_code, :sector_code,', $insertValues); }
                if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_blocks', 'default_text_align')) { $insertColumns = str_replace('default_content,', 'default_content, default_text_align,', $insertColumns); $insertValues = str_replace(':default_content,', ':default_content, :default_text_align,', $insertValues); }
                $stmt = $pdo->prepare('INSERT INTO offer_blocks ('.$insertColumns.') VALUES ('.$insertValues.')');
                $executeParams = [
                    ':category_id'=>$categoryId,
                    ':code'=>$code,
                    ':name'=>$name,
                    ':description'=>$kind === 'acceptance_signature' ? 'Unterschriften von Kunde und Mandant mit jeweils Ort und Datum.' : ($kind === 'scale' ? 'Individuell angelegter Staffel-Baustein.' : ($kind === 'table' ? 'Individuell angelegter Tabellen-Baustein.' : ($kind === 'destination' ? 'Strukturierter Baustein für Abhol- und Lieferadresse.' : ($kind === 'service_options' ? 'Strukturierter Baustein für Laufzeiten und Leistungen.' : ($kind === 'contact_placeholder' ? 'Gesperrter Platzhalter-Baustein. Inhalt kommt aus Kontakt-/Firmendaten.' : ($kind === 'interleaf' ? 'Eigene PDF-Seite mit großer Überschrift ohne Nummerierung und Freitext.' : 'Individuell angelegter Freitext-Baustein.')))))),
                    ':block_type'=>\App\Services\OfferBlockCategoryService::deriveType($groupCode, $kind, $code),
                    ':group_code'=>$groupCode,
                    ':default_display_number'=>$defaultDisplayNumber,
                    ':default_title'=>$name,
                    ':default_content'=>'',
                    ':default_text_align'=>$kind === 'interleaf' ? 'center' : 'justify',
                    ':default_data_json'=>json_encode($defaultData, JSON_UNESCAPED_UNICODE),
                    ':config_json'=>json_encode(['editor'=>$kind], JSON_UNESCAPED_UNICODE),
                    ':sort_order'=>$maxSort,
                    ':created_by'=>current_user_id(),
                    ':updated_by'=>current_user_id(),
                ];
                if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_blocks', 'sector_code')) { $executeParams[':sector_code'] = $sectorCode; }
                if (!\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_blocks', 'default_text_align')) { unset($executeParams[':default_text_align']); }
                $stmt->execute($executeParams);
                $newId = (int)$pdo->lastInsertIdForTable('offer_blocks');
                \App\Services\OfferBlockSectorService::saveCodes($pdo, $newId, $sectorCodes, $sectorCode);
                Audit::log('offer.block.created', current_user_id(), 'offer_block', (string)$newId, ['code'=>$code, 'kind'=>$kind, 'sectors'=>$sectorCodes]);
                redirect('/system/offers/blocks/?edit='.$newId.'&saved=1');
            }
            if ($action !== 'save_block') {
                redirect('/system/offers/blocks/?error=unknown_action');
            }
    
            $id = (int)($_POST['id'] ?? 0);
    
            // v609: Beim Speichern muss der aktuelle Bibliotheksbaustein vor jeder
            // Ableitung (Editor-Art, Kategorie, bisherige Werte) geladen werden.
            // Zuvor wurde $editBlock erst im späteren GET-Rendering aufgebaut und war
            // im POST-Pfad nicht definiert. Das führte beim Speichern zu einem Fatal
            // Error/HTTP 500 in \App\Services\OfferBlockEditorRegistry::kind().
            $editBlock = null;
            if ($id > 0) {
                $editStmt = $pdo->prepare('SELECT * FROM offer_blocks WHERE id=:id LIMIT 1');
                $editStmt->execute([':id' => $id]);
                $editBlock = $editStmt->fetch() ?: null;
            }
            if ($id <= 0 || !$editBlock) {
                redirect('/system/offers/blocks/?error=notfound');
            }
    
            $existingDefaultData = \App\Services\OfferBlockDataService::defaultData($editBlock);
            $defaultPageBreakMode = \App\Services\OfferBlockPageFlowService::normalizeMode($_POST['default_page_break_mode'] ?? 'none');
            $defaultPageBreakBefore = in_array($defaultPageBreakMode, ['before','before_after'], true) ? 1 : 0;
            $defaultPageBreakAfter = in_array($defaultPageBreakMode, ['after','before_after'], true) ? 1 : 0;
            $defaultKeepTogether = isset($_POST['default_keep_together']) ? 1 : 0;
            $postedDefaultTextAlign = \App\Services\OfferTextAlignmentService::normalize($_POST['default_text_align'] ?? 'left');
            $defaultData = [
                'text_align' => $postedDefaultTextAlign,
                'page_break_mode' => $defaultPageBreakMode,
                'keep_together' => (bool)$defaultKeepTogether,
                'amount' => trim((string)($_POST['default_amount'] ?? '')),
                'percent' => trim((string)($_POST['default_percent'] ?? '')),
                'source_url' => trim((string)($_POST['default_source_url'] ?? '')),
                'adjustment_timing' => trim((string)($_POST['default_adjustment_timing'] ?? '')),
                'free_fields' => [
                    'field_1' => trim((string)($_POST['default_field_1'] ?? '')),
                    'field_2' => trim((string)($_POST['default_field_2'] ?? '')),
                ],
                'scale_headers' => isset($_POST['default_scale_headers_text']) ? \App\Services\OfferBlockTextParser::headersFromText((string)$_POST['default_scale_headers_text']) : ['Staffel', 'Wert', 'Hinweis'],
                'scale_rows' => isset($_POST['default_scale_rows_text']) ? \App\Services\OfferBlockTextParser::rowsFromText((string)$_POST['default_scale_rows_text']) : [],
                'table_headers' => isset($_POST['default_table_headers_text']) ? array_map('trim', explode('|', (string)$_POST['default_table_headers_text'])) : [],
                'table_rows' => isset($_POST['default_table_rows_text']) ? \App\Services\OfferBlockTextParser::rowsFromText((string)$_POST['default_table_rows_text']) : [],
                'destinations' => isset($_POST['default_pickup_label']) || isset($_POST['default_delivery_label']) ? [
                    'pickup' => \App\Services\OfferDestinationService::fromPost($_POST, 'default_pickup', 'pickup'),
                    'delivery' => \App\Services\OfferDestinationService::fromPost($_POST, 'default_delivery', 'delivery'),
                ] : \App\Services\OfferDestinationService::normalize([]),
                'service_options' => isset($_POST['default_service_title']) ? \App\Services\OfferServiceOptionsService::optionsFromPost($_POST, 'default_service') : [],
                'selected_service_id' => isset($_POST['default_selected_service_id']) ? (int)$_POST['default_selected_service_id'] : null,
                'post_content' => trim((string)($_POST['default_post_content'] ?? '')),
                // Nutzerentscheidung 23.11.2026: keine Standard-Frachtmatrix in der Bibliothek (Matrix nur im Angebot).
                'freight_tariff_set_id' => 0,
                'page_break_before' => (bool)$defaultPageBreakBefore,
                'page_break_after' => (bool)$defaultPageBreakAfter,
                'loaded_from_block' => true,
                'default_edit_status' => \App\Services\OfferBlockEditStatusService::normalize($_POST['default_edit_status'] ?? 'open'),
            ];
            if (\App\Services\OfferBlockEditorRegistry::kind($editBlock) === 'intermodal_route') {
                // Intermodal-Vorbelegung erhalten; Besonderheiten für neue Relationen aus der Bausteinpflege.
                $defaultData = \App\Services\IntermodalRelationData::libraryDefaults($defaultData, $existingDefaultData, $_POST);
            }
            $defaultContentToSave = trim((string)($_POST['default_content'] ?? ''));
            if (\App\Services\OfferSwapFeeService::applies($editBlock)) {
                // Nutzerauftrag 11.11.2026: Tauschgebühren-Zeilen im Bausteinstandard; ohne Formularmarker bleiben sie erhalten.
                if (isset($existingDefaultData[\App\Services\OfferSwapFeeService::KEY])) {
                    $defaultData[\App\Services\OfferSwapFeeService::KEY] = $existingDefaultData[\App\Services\OfferSwapFeeService::KEY];
                }
                try {
                    [$defaultContentToSave, $defaultData] = \App\Services\OfferSwapFeeService::forSave(
                        $editBlock, $defaultContentToSave, $defaultData, $_POST, \App\Services\OfferSwapFeeService::catalog($pdo)
                    );
                } catch (\App\Services\OfferSwapFeeValidationException $exception) {
                    redirect('/system/offers/blocks/?edit='.$id.'&error=swap_fees');
                }
            }
            if (\App\Services\OfferBlockEditorRegistry::kind($editBlock) === 'sea_freight') {
                // Sea-freight catalogs are maintained on their own settings page.
                // General block edits must preserve them, including explicitly empty lists.
                $defaultData['editor'] = 'sea_freight';
                $defaultData['sea_freight'] = isset($existingDefaultData['sea_freight']) && is_array($existingDefaultData['sea_freight'])
                    ? $existingDefaultData['sea_freight']
                    : [];
            }
            if (\App\Services\OfferBlockEditorRegistry::kind($editBlock) === 'special_transport') {
                // Der Katalog wird auf der eigenen Einstellungsseite gepflegt (Nutzerentscheidung 26.11.2026);
                // die allgemeine Bausteinpflege übernimmt ihn unverändert, auch eine bewusst leere Liste.
                $defaultData['editor'] = 'special_transport';
                $defaultData['special_transport'] = isset($existingDefaultData['special_transport']) && is_array($existingDefaultData['special_transport'])
                    ? $existingDefaultData['special_transport']
                    : [];
            }
            if ($id > 0) {
                $postedBlockName = trim((string)($_POST['block_name'] ?? ''));
                $postedBlockCode = trim((string)($_POST['block_code'] ?? ''));
                $postedBlockDescription = trim((string)($_POST['block_description'] ?? ''));
                $postedCategoryId = (int)($editBlock['category_id'] ?? 0);
                if ($postedBlockName === '') { $postedBlockName = 'Baustein'; }
                if ($postedBlockCode === '') { $postedBlockCode = 'custom.block.' . \App\Services\OfferBlockNameService::slug($postedBlockName); }
                $postedBlockCode = preg_replace('/[^a-zA-Z0-9_.-]+/', '.', $postedBlockCode);
                $postedBlockCode = trim((string)$postedBlockCode, '.');
                if ($postedBlockCode === '') { $postedBlockCode = 'custom.block.' . $id; }
                $catCheck = $pdo->prepare('SELECT COUNT(*) FROM offer_block_categories WHERE id=:id');
                $catCheck->execute([':id'=>$postedCategoryId]);
                if ((int)$catCheck->fetchColumn() <= 0) {
                    $postedCategoryId = (int)$pdo->query('SELECT id FROM offer_block_categories ORDER BY sort_order,id LIMIT 1')->fetchColumn();
                }
                $codeCheck = $pdo->prepare('SELECT COUNT(*) FROM offer_blocks WHERE code=:code AND id<>:id');
                $codeCheck->execute([':code'=>$postedBlockCode, ':id'=>$id]);
                if ((int)$codeCheck->fetchColumn() > 0) {
                    redirect('/system/offers/blocks/?edit='.$id.'&error=duplicate_code');
                }
                $postedGroupCode = trim((string)($_POST['group_code'] ?? ''));
                $postedEditorKind = \App\Services\OfferBlockEditorRegistry::kind($editBlock);
                $originalGroupCode = (string)($editBlock['group_code'] ?? '');
                $requiredGroupCode = \App\Services\OfferBlockCategoryService::requiredGroupCode($postedEditorKind, $postedBlockCode);
                $postedGroupCode = \App\Services\OfferBlockCategoryService::normalizeGroupCode($pdo, $postedGroupCode, $postedEditorKind, $postedBlockCode);
                $postedBlockType = \App\Services\OfferBlockCategoryService::deriveType($postedGroupCode, $postedEditorKind, $postedBlockCode);
                if (\App\Services\OfferPdfDocumentService::isIntroBlock(array_merge($editBlock, [
                    'code' => $postedBlockCode,
                    'block_code' => $postedBlockCode,
                    'group_code' => $postedGroupCode,
                    'block_type' => $postedBlockType,
                ]))) {
                    $defaultData['cooperation_intro_template'] = trim((string)($_POST['cooperation_intro_template'] ?? ($existingDefaultData['cooperation_intro_template'] ?? \App\Services\CooperationTemplateService::defaultTemplate())));
                }
                $postedStructureAreaKey = trim((string)($_POST['structure_area_key'] ?? ''));
                $validStructureRules = \App\Services\OfferStructureService::rules(true);
                if ($postedStructureAreaKey !== '' && !isset($validStructureRules[$postedStructureAreaKey])) {
                    redirect('/system/offers/blocks/?edit='.$id.'&error=invalid_structure_area');
                }
                if ($postedStructureAreaKey !== '' && $postedEditorKind === 'interleaf'
                    && !(new \App\Services\OfferStructureLayout($validStructureRules))->isInterleafArea($postedStructureAreaKey)) {
                    // Nutzerentscheidung 10.11.2026: Zwischenblatt nur in Hauptbereichen, nie unter einem Überbaustein.
                    redirect('/system/offers/blocks/?edit='.$id.'&error=invalid_structure_area');
                }
                $postedDefaultNumber = trim((string)($_POST['default_display_number'] ?? ''));
                // v292: Die Standardnummer ist eine bewusst administrierbare Vorgabe.
                // Sie darf nicht beim einzelnen Speichern automatisch durch einen früheren Kategorien-Präfix
                // überschrieben werden. Genau das verhinderte z.B. bei Kontakt/Platzhalter-Bausteinen
                // das Speichern von "0" bzw. leerer Nummer. Nummerierung und Reihung erfolgen automatisch über die Angebotsstruktur.
                if (in_array($postedDefaultNumber, ['—', '–', '-'], true)) {
                    $postedDefaultNumber = '';
                }
                $postedDefaultNumber = str_replace(',', '.', $postedDefaultNumber);
                if ($postedDefaultNumber === '0.0') { $postedDefaultNumber = '0'; }
                $postedSectorCodes = $_POST['sector_codes'] ?? [];
                if (!is_array($postedSectorCodes)) { $postedSectorCodes = [$postedSectorCodes]; }
                if (!$postedSectorCodes && isset($_POST['sector_code'])) { $postedSectorCodes = [(string)$_POST['sector_code']]; }
                $postedSectorCode = \App\Services\OfferBlockSectorService::saveCodes($pdo, $id, $postedSectorCodes, 'general');
                $setParts = [
                    'category_id=:category_id',
                    'code=:code',
                    'name=:name',
                    'description=:description',
                    'block_type=:block_type',
                    'group_code=:group_code',
                    'structure_area_key=:structure_area_key',
                    'default_display_number=:default_display_number',
                    'default_title=:default_title',
                    'default_content=:default_content',
                    'default_data_json=:default_data_json',
                    'sort_order=:sort_order',
                    'is_required=:is_required',
                    'is_repeatable=:is_repeatable',
                    'is_active=:is_active',
                    'updated_by=:updated_by',
                    'updated_at=NOW()',
                ];
                if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_blocks', 'sector_code')) {
                    $setParts[] = 'sector_code=:sector_code';
                }
                if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_blocks', 'default_text_align')) {
                    $setParts[] = 'default_text_align=:default_text_align';
                }
                $params = [
                    ':category_id'=>$postedCategoryId,
                    ':code'=>$postedBlockCode,
                    ':name'=>$postedBlockName,
                    ':description'=>$postedBlockDescription,
                    ':block_type'=>$postedBlockType,
                    ':group_code'=>$postedGroupCode,
                    ':structure_area_key'=>$postedStructureAreaKey !== '' ? $postedStructureAreaKey : null,
                    ':default_display_number'=>$postedDefaultNumber,
                    ':default_title'=>trim((string)($_POST['default_title'] ?? '')),
                    ':default_content'=>$defaultContentToSave,
                    ':default_text_align'=>$postedDefaultTextAlign,
                    ':default_data_json'=>json_encode($defaultData, JSON_UNESCAPED_UNICODE),
                    ':sort_order'=>(int)($_POST['sort_order'] ?? 100),
                    ':is_required'=>isset($_POST['is_required']) ? 1 : 0,
                    ':is_repeatable'=>isset($_POST['is_repeatable']) ? 1 : 0,
                    ':is_active'=>isset($_POST['is_active']) ? 1 : 0,
                    ':updated_by'=>current_user_id(),
                    ':id'=>$id,
                ];
                if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_blocks', 'sector_code')) {
                    $params[':sector_code'] = $postedSectorCode;
                }
                if (!\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_blocks', 'default_text_align')) {
                    unset($params[':default_text_align']);
                }
                if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_blocks', 'default_page_break_before')) {
                    $setParts[] = 'default_page_break_before=:default_page_break_before';
                    $params[':default_page_break_before'] = $defaultPageBreakBefore;
                }
                if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_blocks', 'default_page_break_after')) {
                    $setParts[] = 'default_page_break_after=:default_page_break_after';
                    $params[':default_page_break_after'] = $defaultPageBreakAfter;
                }
                $stmt = $pdo->prepare('UPDATE offer_blocks SET '.implode(', ', $setParts).' WHERE id=:id');
                $stmt->execute($params);
    
                // Die Strukturzuordnung ist eine globale Stammdatendefinition. Bestehende
                // Angebotsinstanzen dieses Bausteins werden als Snapshot aktualisiert und
                // anschließend je Angebot vollständig neu hierarchisiert/nummeriert.
                $affectedStructureOfferIds = [];
                if ($postedStructureAreaKey !== '' && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_block_instances')) {
                    $offerIdStmt = $pdo->prepare('SELECT DISTINCT offer_id FROM offer_block_instances WHERE block_id=:block_id AND is_enabled=1');
                    $offerIdStmt->execute([':block_id'=>$id]);
                    $affectedStructureOfferIds = array_map('intval', $offerIdStmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
                    $pdo->prepare('UPDATE offer_block_instances SET structure_area=:structure_area, updated_by=:updated_by, updated_at=NOW() WHERE block_id=:block_id AND is_enabled=1')->execute([
                        ':structure_area'=>$postedStructureAreaKey,
                        ':updated_by'=>current_user_id(),
                        ':block_id'=>$id,
                    ]);
                    foreach ($affectedStructureOfferIds as $affectedOfferId) {
                        \App\Services\OfferStructureService::applyAuto($pdo, $affectedOfferId, false);
                    }
                }
                $appliedExistingAlignCount = 0;
                if (isset($_POST['apply_default_text_align_existing'])) {
                    $appliedExistingAlignCount = \App\Services\OfferTextAlignmentService::applyToExistingInstances($id, $postedDefaultTextAlign, \current_user_id());
                }
                $appliedExistingStatusCount = 0;
                if (isset($_POST['apply_default_edit_status_existing'])) {
                    $appliedExistingStatusCount = \App\Services\OfferBlockEditStatusService::applyDefaultToInstances($pdo, $id, (string)($defaultData['default_edit_status'] ?? 'open'), current_user_id());
                }
                Audit::log('offer.block.updated', current_user_id(), 'offer_block', (string)$id, [
                    'code'=>$postedBlockCode,
                    'name'=>$postedBlockName,
                    'category_id'=>$postedCategoryId,
                    'group_code'=>$postedGroupCode,
                    'previous_group_code'=>$originalGroupCode,
                    'group_changed'=>$originalGroupCode !== $postedGroupCode,
                    'group_locked'=>$requiredGroupCode !== '',
                    'block_type'=>$postedBlockType,
                    'structure_area_key'=>$postedStructureAreaKey,
                    'structure_offers_updated'=>count($affectedStructureOfferIds ?? []),
                    'text_align'=>$postedDefaultTextAlign,
                    'applied_existing_instances'=>$appliedExistingAlignCount,
                    'default_edit_status'=>$defaultData['default_edit_status'] ?? 'open',
                    'applied_existing_edit_status'=>$appliedExistingStatusCount ?? 0,
                    'sea_extra_definitions'=>$postedEditorKind === 'sea_freight' ? count($defaultData['sea_freight']['extra_definitions'] ?? []) : null,
                    'sea_carrier_options'=>$postedEditorKind === 'sea_freight' ? count($defaultData['sea_freight']['carrier_options'] ?? []) : null,
                    'sea_incoterm_definitions'=>$postedEditorKind === 'sea_freight' ? count($defaultData['sea_freight']['incoterm_definitions'] ?? []) : null,
                    'special_transport_included'=>$postedEditorKind === 'special_transport' ? count($defaultData['special_transport']['catalog']['included'] ?? []) : null,
                    'special_transport_excluded'=>$postedEditorKind === 'special_transport' ? count($defaultData['special_transport']['catalog']['excluded'] ?? []) : null,
                ]);
            }
            redirect('/system/offers/blocks/?edit='.$id.'&saved=1'.(((int)($appliedExistingAlignCount ?? 0) > 0) ? '&align_applied='.(int)$appliedExistingAlignCount : '').(((int)($appliedExistingStatusCount ?? 0) > 0) ? '&status_applied='.(int)$appliedExistingStatusCount : ''));
    
    }
}
