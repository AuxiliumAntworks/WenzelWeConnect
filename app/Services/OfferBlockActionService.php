<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use Throwable;

final class OfferBlockActionService
{
    public function loadGroup(): void
    {
        require_login(); Auth::requirePermission('offers.edit'); \App\Http\OfferModuleAccess::requireReady(); \App\Http\OfferBlockPrerequisites::requireBlocks(); $pdo=Database::pdo();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { redirect('/system/offers'); }
        csrf_check();
        $offerId=(int)($_POST['offer_id'] ?? 0); \App\Tenancy\LegacyOfferTenantGate::offer($offerId);
        if (OfferServiceGroupPolicy::ready($pdo) || OfferServiceGroupPolicy::offerHasGroups($pdo,$offerId)) { redirect('/system/offers/show?id='.$offerId.'&service_groups_reload=1#offer-blocks'); }
        $groupCode=trim((string)($_POST['group_code'] ?? ''));
        $blockId=(int)($_POST['block_id'] ?? 0);
        if (!$offerId || $groupCode === '') { redirect('/system/offers'); }
        if (\App\Services\OfferEditLockService::blockIsLocked($pdo, $offerId)) {
            \App\Http\OfferEditAccess::blockPage($pdo, $offerId);
        }
    
        if ($blockId > 0) {
            $stmt=$pdo->prepare('SELECT * FROM offer_blocks WHERE id=:id AND group_code=:group_code AND is_active=1');
            $stmt->execute([':id'=>$blockId, ':group_code'=>$groupCode]);
            $block=$stmt->fetch();
        } else {
            $block=\App\Services\OfferValidationService::defaultBlockForGroup($pdo, $offerId, $groupCode);
            if ($block) {
                $stmt=$pdo->prepare('SELECT * FROM offer_blocks WHERE id=:id AND is_active=1');
                $stmt->execute([':id'=>(int)$block['id']]);
                $block=$stmt->fetch();
            }
        }
        if (!$block) { redirect(\App\Services\OfferValidationService::returnUrl($offerId, 'validation_missing_group=1')); }
    
        if (empty($block['is_repeatable'])) {
            $exists=$pdo->prepare('SELECT COUNT(*) FROM offer_block_instances WHERE offer_id=:offer_id AND block_code=:code AND is_enabled=1');
            $exists->execute([':offer_id'=>$offerId, ':code'=>(string)$block['code']]);
            if ((int)$exists->fetchColumn() > 0) { redirect(\App\Services\OfferValidationService::returnUrl($offerId, 'saved=1')); }
        }
        $maxStmt=$pdo->prepare('SELECT COALESCE(MAX(sort_order),0)+10 FROM offer_block_instances WHERE offer_id=:id');
        $maxStmt->execute([':id'=>$offerId]);
        $sort=(int)$maxStmt->fetchColumn();
        $config = \App\Services\OfferBlockDataService::config($block);
        $pageHint = isset($config['page']) ? 'Seite '.$config['page'] : (isset($config['page_from']) ? 'ab Seite '.$config['page_from'] : null);
        \App\Services\OfferBlockInstanceService::create($pdo, $block, $offerId, $sort, current_user_id(), $pageHint);
        if ((string)($block['code'] ?? '') === 'wenzel.contact_group') { OfferContactBlockService::ensureChildren($pdo, $offerId, current_user_id()); }
        \App\Services\OfferStructureService::applyAuto($pdo, $offerId);
        Audit::log('offer.validation.block_group_loaded', current_user_id(), 'offer', (string)$offerId, ['group_code'=>$groupCode,'block'=>(string)$block['code']]);
        redirect(\App\Services\OfferValidationService::returnUrl($offerId, 'saved=1'));
    }

    public function loadBlock(): void
    {
        require_login(); Auth::requirePermission('offers.edit'); \App\Http\OfferModuleAccess::requireReady(); \App\Http\OfferBlockPrerequisites::requireBlocks(); $pdo=Database::pdo();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            page_start('Baustein konnte nicht geladen werden', 'Der Baustein-Ladehandler wurde ohne POST-Daten aufgerufen.');
            echo '<div class="uk-alert-danger" uk-alert><h3>POST-Daten fehlen</h3><p>Das passiert meist durch einen Server-Redirect von <code>/system/offers/load-block</code> auf <code>/system/offers/load-block/</code>. In v40 wurden die Formular-Actions auf die Slash-Variante korrigiert.</p></div>';
            echo '<div class="w-form-panel"><table class="uk-table uk-table-divider"><tr><th>REQUEST_METHOD</th><td><code>'.e($_SERVER['REQUEST_METHOD'] ?? '').'</code></td></tr><tr><th>REQUEST_URI</th><td><code>'.e($_SERVER['REQUEST_URI'] ?? '').'</code></td></tr><tr><th>SCRIPT_FILENAME</th><td><code>'.e($_SERVER['SCRIPT_FILENAME'] ?? '').'</code></td></tr></table><a class="uk-button uk-button-default" href="/system/offers">Zurück</a></div>';
            page_end(); exit;
        }
        OfferContactCatalogService::ensureContactGroup($pdo);
        $offerId = (int)($_POST['offer_id'] ?? 0); \App\Tenancy\LegacyOfferTenantGate::offer($offerId);
        if (OfferServiceGroupPolicy::ready($pdo) || OfferServiceGroupPolicy::offerHasGroups($pdo,$offerId)) { redirect('/system/offers/show?id='.$offerId.'&service_groups_reload=1#offer-blocks'); }
        $blockId = (int)($_POST['block_id'] ?? 0);
        $stmt=$pdo->prepare('SELECT * FROM offer_blocks WHERE id=:id AND is_active=1');
        $stmt->execute([':id'=>$blockId]);
        $block=$stmt->fetch();
        if (!$offerId || !$block) { redirect('/system/offers'); }
        try { OfferCompanyService::assertOfferBlocksAllowed($pdo, $offerId, $block); }
        catch (OfferCompanyRuleViolation $exception) { redirect('/system/offers/show?id='.$offerId.'&company_rule='.OfferCompanyService::violationCode($exception)); }
        if (\App\Services\OfferEditLockService::blockIsLocked($pdo, $offerId)) {
            \App\Http\OfferEditAccess::blockPage($pdo, $offerId);
        }
    
        if (empty($block['is_repeatable'])) {
            $exists=$pdo->prepare('SELECT COUNT(*) FROM offer_block_instances WHERE offer_id=:offer_id AND block_code=:code AND is_enabled=1');
            $exists->execute([':offer_id'=>$offerId, ':code'=>$block['code']]);
            if ((int)$exists->fetchColumn() > 0) {
                redirect('/system/offers/show?id='.$offerId.'&saved=1');
            }
        }
    
        $maxStmt=$pdo->prepare('SELECT COALESCE(MAX(sort_order),0)+10 FROM offer_block_instances WHERE offer_id=:id');
        $maxStmt->execute([':id'=>$offerId]);
        $sort=(int)$maxStmt->fetchColumn();
    
        $config = \App\Services\OfferBlockDataService::config($block);
        $pageHint = isset($config['page']) ? 'Seite '.$config['page'] : (isset($config['page_from']) ? 'ab Seite '.$config['page_from'] : null);
    
        \App\Services\OfferBlockInstanceService::create($pdo, $block, $offerId, $sort, current_user_id(), $pageHint);
        if ((string)($block['code'] ?? '') === 'wenzel.contact_group') { OfferContactBlockService::ensureChildren($pdo, $offerId, current_user_id()); }
        \App\Services\OfferStructureService::applyAuto($pdo, $offerId);
        Audit::log('offer.block.loaded', current_user_id(), 'offer', (string)$offerId, ['block'=>$block['code']]);
        redirect('/system/offers/show?id='.$offerId.'&saved=1');
    }

    public function ensureDefaults(): void
    {
        require_login(); Auth::requirePermission('offers.edit'); \App\Http\OfferModuleAccess::requireReady(); \App\Http\OfferBlockPrerequisites::requireBlocks();
        $offerId=(int)($_GET['offer_id'] ?? 0); \App\Tenancy\LegacyOfferTenantGate::offer($offerId);
        if ($offerId) {
            \App\Services\OfferBlockInstanceService::ensureDefaults(Database::pdo(), $offerId, current_user_id());
            Audit::log('offer.blocks.default_loaded', current_user_id(), 'offer', (string)$offerId);
        }
        redirect('/system/offers/show?id='.$offerId.'&saved=1');
    }

    public function remove(): void
    {
        require_login(); Auth::requirePermission('offers.edit'); \App\Http\OfferModuleAccess::requireReady(); \App\Http\OfferBlockPrerequisites::requireBlocks(); \App\Http\OfferBlockPrerequisites::requireEditor(); $pdo=Database::pdo();
        $offerId=(int)($_GET['offer_id'] ?? 0); \App\Tenancy\LegacyOfferTenantGate::offer($offerId);
        $id=(int)($_GET['id'] ?? 0);
        if ($offerId && \App\Services\OfferEditLockService::blockIsLocked($pdo, $offerId)) {
            \App\Http\OfferEditAccess::blockPage($pdo, $offerId);
        }
        if ($offerId && $id) {
            $removedBlock = [];
            try {
                $rb=$pdo->prepare('SELECT * FROM offer_block_instances WHERE id=:id AND offer_id=:offer_id LIMIT 1');
                $rb->execute([':id'=>$id, ':offer_id'=>$offerId]);
                $removedBlock = $rb->fetch() ?: [];
            } catch (Throwable) { $removedBlock = []; }
            if (OfferServiceGroupPolicy::isGroup($removedBlock)) { redirect('/system/offers/service-groups?offer_id='.$offerId.'&action=delete&group_id='.$id); }
            if (OfferServiceGroupPolicy::isLegacyGroup($removedBlock) && OfferServiceGroupService::hasAssignedChildren($pdo,$offerId,$id)) {
                $groups=new OfferServiceGroupService($pdo);
                $groups->mutate((int)current_user_id(),$offerId,OfferServiceGroupService::revision($groups->rows($offerId)),'remove_legacy',['group_id'=>$id]);
            } else {
                $stmt=$pdo->prepare('UPDATE offer_block_instances SET is_enabled=0, updated_by=:uid, updated_at=NOW() WHERE id=:id AND offer_id=:offer_id');
                $stmt->execute([':uid'=>current_user_id(), ':id'=>$id, ':offer_id'=>$offerId]);
            }
    
            // Kontakt-Child aus dem Kontakt-Gesamtbaustein austragen. Dadurch bleibt
            // ein bewusst geloeschter Ansprechpartner-/Auftragskontakt-/Firmenkontakt-
            // Baustein auch nach PDF-Erzeugung entfernt.
            if ($removedBlock && method_exists(\App\Services\OfferBlockEditorRegistry::class, 'isContactPlaceholder') && \App\Services\OfferBlockEditorRegistry::isContactPlaceholder($removedBlock)) {
                try {
                    $groupStmt=$pdo->prepare('SELECT id,data_json FROM offer_block_instances WHERE offer_id=:offer_id AND block_code="wenzel.contact_group" AND is_enabled=1 ORDER BY id DESC LIMIT 1');
                    $groupStmt->execute([':offer_id'=>$offerId]);
                    $group=$groupStmt->fetch() ?: [];
                    if ($group) {
                        $data=json_decode((string)($group['data_json'] ?? ''), true);
                        if (!is_array($data)) { $data=[]; }
                        $data['editor']='contact_group';
                        $data['loaded_from_block']=true;
                        $oldIds=(array)($data['contact_child_ids'] ?? []);
                        $data['contact_child_ids']=array_values(array_filter(array_map('intval', $oldIds), static fn(int $childId): bool => $childId > 0 && $childId !== $id));
                        $data['contact_child_ids_touched']=true;
                        $source=\App\Services\OfferContactBlockService::placeholderSource($removedBlock, \App\Services\OfferBlockDataService::effectiveInstanceData($removedBlock));
                        $suppressed=(array)($data['contact_child_suppressed_sources'] ?? []);
                        if ($source !== '' && !in_array($source, $suppressed, true)) { $suppressed[]=$source; }
                        $data['contact_child_suppressed_sources']=array_values($suppressed);
                        $pdo->prepare('UPDATE offer_block_instances SET data_json=:j, updated_at=NOW() WHERE id=:id')->execute([':j'=>json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES), ':id'=>(int)$group['id']]);
                    }
                } catch (Throwable $e) { error_log('contact child remove marker failed: '.$e->getMessage()); }
            }
    
            \App\Services\OfferStructureService::applyAuto($pdo, $offerId, false);
            Audit::log('offer.block.removed', current_user_id(), 'offer', (string)$offerId, ['instance_id'=>$id, 'block_code'=>(string)($removedBlock['block_code'] ?? '')]);
        }
        redirect('/system/offers/show?id='.$offerId.'&saved=1');
    }

    public function clear(): void
    {
        require_login(); Auth::requirePermission('offers.edit'); \App\Http\OfferModuleAccess::requireReady(); \App\Http\OfferBlockPrerequisites::requireBlocks(); $pdo=Database::pdo();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('/system/offers');
        }
        $offerId=(int)($_POST['offer_id'] ?? 0); \App\Tenancy\LegacyOfferTenantGate::offer($offerId);
        if (!$offerId) {
            redirect('/system/offers');
        }
        $exists=$pdo->prepare('SELECT COUNT(*) FROM offers WHERE id=:id');
        $exists->execute([':id'=>$offerId]);
        if ((int)$exists->fetchColumn() === 0) {
            redirect('/system/offers');
        }
        if (\App\Services\OfferEditLockService::blockIsLocked($pdo, $offerId)) {
            \App\Http\OfferEditAccess::blockPage($pdo, $offerId);
        }
        csrf_check();
        $result=(new OfferBlockResetService($pdo))->reset($offerId, (int)current_user_id());
        redirect('/system/offers/show?id='.$offerId.'&blocks_cleared='.(int)$result['count'].'&defaults_loaded='.(int)$result['defaults_loaded']);
    }

    public function renumber(): void
    {
        require_login(); Auth::requirePermission('offers.edit'); \App\Http\OfferModuleAccess::requireReady(); \App\Http\OfferBlockPrerequisites::requireBlocks(); \App\Http\OfferBlockPrerequisites::requireEditor(); $pdo=Database::pdo();
        $offerId = (int)($_POST['offer_id'] ?? $_GET['offer_id'] ?? 0); \App\Tenancy\LegacyOfferTenantGate::offer($offerId);
        if ($offerId) { \App\Services\OfferStructureService::applyAuto($pdo, $offerId, false); }
        redirect('/system/offers/show?id='.$offerId.'&saved=1');
    }

    public function move(): void
    {
        require_login(); Auth::requirePermission('offers.edit'); \App\Http\OfferModuleAccess::requireReady(); \App\Http\OfferBlockPrerequisites::requireBlocks(); \App\Http\OfferBlockPrerequisites::requireEditor(); $pdo=Database::pdo();
        $offerId = (int)($_GET['offer_id'] ?? $_POST['offer_id'] ?? 0); \App\Tenancy\LegacyOfferTenantGate::offer($offerId);
        $blockId = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
        $direction = strtolower(trim((string)($_GET['direction'] ?? $_POST['direction'] ?? '')));
        if (!$offerId || !$blockId || !in_array($direction, ['up','down'], true)) { redirect('/system/offers/show?id='.$offerId); }
        if (\App\Services\OfferEditLockService::blockIsLocked($pdo, $offerId)) { \App\Http\OfferEditAccess::blockPage($pdo, $offerId); }
        if (OfferServiceGroupPolicy::offerHasGroups($pdo,$offerId)) {
            $check=$pdo->prepare('SELECT service_group_kind,service_group_id FROM offer_block_instances WHERE offer_id=? AND id=?');$check->execute([$offerId,$blockId]);$moving=$check->fetch()?:[];
            if(OfferServiceGroupPolicy::isGroup($moving)||(int)($moving['service_group_id']??0)>0)redirect('/system/offers/show?id='.$offerId.'&service_groups_reload=1#offer-blocks');
        }
        $moved = \App\Services\OfferStructureService::moveBlock($pdo, $offerId, $blockId, $direction);
        Audit::log('offer.block.moved', current_user_id(), 'offer', (string)$offerId, ['block_id'=>$blockId,'direction'=>$direction,'moved'=>$moved]);
        redirect('/system/offers/show?id='.$offerId.'&saved=1&moved='.(int)$moved.'#moved-'.$blockId);
    }

    public function loadTemplate(): void
    {
        require_login(); Auth::requirePermission('offers.edit'); \App\Http\OfferModuleAccess::requireReady(); \App\Http\OfferBlockPrerequisites::requireBlocks(); $pdo=Database::pdo();
        csrf_check();
        $offerId = (int)($_POST['offer_id'] ?? 0); \App\Tenancy\LegacyOfferTenantGate::offer($offerId);
        if (OfferServiceGroupPolicy::ready($pdo) || OfferServiceGroupPolicy::offerHasGroups($pdo,$offerId)) { redirect('/system/offers/show?id='.$offerId.'&service_groups_reload=1#offer-blocks'); }
        $templateId = (int)($_POST['template_id'] ?? 0);
        if (!$offerId || !$templateId || !\App\Services\OfferBlockReadinessService::templates($pdo)) {
            redirect('/system/offers/show?id='.$offerId.'&error=template');
        }
    
        $offerStmt = $pdo->prepare('SELECT id FROM offers WHERE id=:id LIMIT 1');
        $offerStmt->execute([':id'=>$offerId]);
        if (!$offerStmt->fetch()) { redirect('/system/offers'); }
        $instanceCountStmt = $pdo->prepare('SELECT COUNT(*) FROM offer_block_instances WHERE offer_id=:offer_id AND block_code NOT IN ("cover.customer","intro.signature","wenzel.contact_group","wenzel.contact_placeholder","wenzel.contact_persons_placeholder","wenzel.booking_contact_placeholder")');
        $instanceCountStmt->execute([':offer_id'=>$offerId]);
        $isInitialOfferSetup = (int)$instanceCountStmt->fetchColumn() === 0;
        if (\App\Services\OfferEditLockService::blockIsLocked($pdo, $offerId)) {
            \App\Http\OfferEditAccess::blockPage($pdo, $offerId);
        }
    
        $tplStmt = $pdo->prepare('SELECT * FROM offer_block_template_sets WHERE id=:id AND is_active=1 LIMIT 1');
        $tplStmt->execute([':id'=>$templateId]);
        $tpl = $tplStmt->fetch();
        if (!$tpl) { redirect('/system/offers/show?id='.$offerId.'&error=template'); }
        if (!\App\Services\OfferBlockTemplateTenantRelease::allows($pdo, $templateId)) { redirect('/system/offers/show?id='.$offerId.'&error=template'); }
    
        $itemStmt = $pdo->prepare('SELECT b.*
            FROM offer_block_template_items ti
            JOIN offer_blocks b ON b.id=ti.block_id
            WHERE ti.template_id=:template_id AND b.is_active=1
            ORDER BY ti.sort_order, b.sort_order, b.id');
        $itemStmt->execute([':template_id'=>$templateId]);
        $blocks = \App\Services\OfferBlockOrderingService::sortTemplates(\App\Services\OfferBlockTemplateService::withMandatoryBlocks($pdo, $itemStmt->fetchAll() ?: []));
        foreach ($blocks as $candidateBlock) {
            try { OfferCompanyService::assertOfferBlocksAllowed($pdo, $offerId, $candidateBlock); }
            catch (OfferCompanyRuleViolation $exception) { redirect('/system/offers/show?id='.$offerId.'&company_rule='.OfferCompanyService::violationCode($exception)); }
        }

        // Der Tagespreis-Baustein darf nicht als Rest einer automatischen
        // Standardbelegung im Angebot verbleiben. Eine Vorlage steuert diesen
        // fachlich optionalen Baustein ausschließlich über ihre eigene Auswahl.
        $dailyPriceBlockId = \App\Services\OfferContactRoleService::dailyPriceLibraryId();
        $dailyPriceSelected = false;
        foreach ($blocks as $templateBlock) {
            if ((int)($templateBlock['id'] ?? 0) === $dailyPriceBlockId) {
                $dailyPriceSelected = true;
                break;
            }
        }
        $removedDailyPrice = 0;
        if (!$dailyPriceSelected) {
            $removeDailyPrice = $pdo->prepare('UPDATE offer_block_instances
                SET is_enabled=0, updated_by=:updated_by, updated_at=NOW()
                WHERE offer_id=:offer_id AND block_id=:block_id AND is_enabled=1');
            $removeDailyPrice->execute([
                ':updated_by'=>current_user_id(),
                ':offer_id'=>$offerId,
                ':block_id'=>$dailyPriceBlockId,
            ]);
            $removedDailyPrice = $removeDailyPrice->rowCount();
        }
    
        $presentStmt = $pdo->prepare('SELECT block_code FROM offer_block_instances WHERE offer_id=:offer_id AND is_enabled=1');
        $presentStmt->execute([':offer_id'=>$offerId]);
        $present = array_flip(array_map('strval', array_column($presentStmt->fetchAll(), 'block_code')));
    
        $maxStmt = $pdo->prepare('SELECT COALESCE(MAX(sort_order),0)+10 FROM offer_block_instances WHERE offer_id=:offer_id');
        $maxStmt->execute([':offer_id'=>$offerId]);
        $sort = (int)$maxStmt->fetchColumn();
        if ($sort < 10) { $sort = 10; }
    
        $inserted = 0;
        $skipped = 0;
        foreach ($blocks as $block) {
            $code = (string)$block['code'];
            if (isset($present[$code]) && empty($block['is_repeatable'])) {
                $skipped++;
                continue;
            }
            $config = \App\Services\OfferBlockDataService::config($block);
            $pageHint = isset($config['page']) ? 'Seite '.$config['page'] : (isset($config['page_from']) ? 'ab Seite '.$config['page_from'] : null);
            \App\Services\OfferBlockInstanceService::create($pdo, $block, $offerId, $sort, current_user_id(), $pageHint);
            $present[$code] = true;
            $sort += 10;
            $inserted++;
        }
        OfferContactBlockService::applyTemplateSelection($pdo, $offerId, $blocks);
        \App\Services\OfferStructureService::applyAuto($pdo, $offerId);
        $processorInitialized = $isInitialOfferSetup
            && $dailyPriceSelected
            && \App\Services\OfferContactAssignmentService::initializeDailyPriceProcessor($pdo, $offerId, \current_user_id());
        Audit::log('offer.block_template.loaded', current_user_id(), 'offer', (string)$offerId, [
            'template_id'=>$templateId,
            'inserted'=>$inserted,
            'skipped'=>$skipped,
            'daily_price_selected'=>$dailyPriceSelected,
            'daily_price_removed'=>$removedDailyPrice,
            'initial_processor_assigned'=>$processorInitialized,
        ]);
        redirect('/system/offers/show?id='.$offerId.'&saved=1&template_loaded='.(int)$inserted.'&template_skipped='.(int)$skipped);
    }

}
