<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Views\ViewRenderer;

final class OfferDiagnosticService
{
    public function freightPdfCheck(): void
    {
        require_login();Auth::requirePermission('offers.view');\App\Http\OfferModuleAccess::requireReady();$pdo=Database::pdo();
        $offerId=(int)($_GET['offer_id']??$_POST['offer_id']??0);
        // Paket C-II-d d5 (decision D10, 25.11.2026): viewing needs the offer read right of the working tenant; re-enabling a
        // block needs the block edit right like removing one (offers.edit, tenant edit action, edit lock) – also for Wenzel.
        if($offerId>0)\App\Tenancy\LegacyOfferTenantGate::offer($offerId,'view');
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
            csrf_check();$action=(string)($_POST['action']??'');
            if($action==='enable_block_instance'){Auth::requirePermission('offers.edit');if($offerId>0){\App\Tenancy\LegacyOfferTenantGate::offer($offerId);if(\App\Services\OfferEditLockService::blockIsLocked($pdo,$offerId))\App\Http\OfferEditAccess::blockPage($pdo,$offerId);}$blockInstanceId=(int)($_POST['block_instance_id']??0);if($offerId>0&&$blockInstanceId>0){$stmt=$pdo->prepare('UPDATE offer_block_instances SET is_enabled=1,updated_by=:uid,updated_at=NOW() WHERE id=:id AND offer_id=:offer_id');$stmt->execute([':uid'=>current_user_id(),':id'=>$blockInstanceId,':offer_id'=>$offerId]);Audit::log('offer.block.enabled_from_freight_pdf_check',current_user_id(),'offer_block_instance',(string)$blockInstanceId,['offer_id'=>$offerId]);}redirect('/system/offers/freight-pdf-check?offer_id='.$offerId.'&enabled=1');}
        }
        $rows=$offerId>0?\App\Services\OfferPdfDataService::rows($pdo, $offerId, current_user_id()):['blocks'=>[],'freight'=>[]];$disabledFreightBlocks=[];$freightBlocks=[];$fallbackRows=[];
        if($offerId>0){$stmt=$pdo->prepare('SELECT obi.*,ob.name library_name,ob.code library_code,ob.block_type,ob.group_code library_group_code FROM offer_block_instances obi LEFT JOIN offer_blocks ob ON ob.id=obi.block_id WHERE obi.offer_id=:offer_id AND COALESCE(obi.is_enabled,0)=0 ORDER BY obi.sort_order,obi.id');$stmt->execute([':offer_id'=>$offerId]);foreach($stmt->fetchAll() as $candidate){$candidate['block_code']=$candidate['block_code']??$candidate['library_code']??$candidate['code']??'';$candidate['group_code']=$candidate['group_code']?:($candidate['library_group_code']??'');if(\App\Services\OfferBlockEditorRegistry::isFreightMatrix($candidate)){$disabledFreightBlocks[]=$candidate;}}foreach(($rows['blocks']??[]) as $candidate){if(\App\Services\OfferBlockEditorRegistry::isFreightMatrix($candidate)){$freightBlocks[]=$candidate;}}$fallbackRows=\App\Services\OfferFreightPdfDataService::anyRowsForOffer($rows,$rows['blocks']??[],$offerId);}
        $freightPreviewHtml = $fallbackRows ? \App\Views\OfferFreightPdfRenderer::html(OfferFreightPdfDataService::prepare($fallbackRows, null)) : '';
        echo (new ViewRenderer())->render('offers/freight-pdf-check',get_defined_vars());
    }

    public function loadBlockCheck(): void
    {
        require_login();Auth::requirePermission('offers.edit');\App\Http\OfferModuleAccess::requireReady();\App\Http\OfferBlockPrerequisites::requireBlocks();
        $pdo = Database::pdo();
        $blocksReady = OfferBlockReadinessService::blocks($pdo);
        $blockEditorReady = OfferBlockReadinessService::editor($pdo);
        $requestUri = (string)($_SERVER['REQUEST_URI'] ?? '');
        $scriptFilename = (string)($_SERVER['SCRIPT_FILENAME'] ?? '');
        echo (new ViewRenderer())->render('offers/load-block-check', compact('blocksReady', 'blockEditorReady', 'requestUri', 'scriptFilename'));
    }
}
