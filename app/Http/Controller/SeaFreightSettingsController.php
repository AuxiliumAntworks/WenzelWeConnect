<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Http\OfferBlockPrerequisites;
use App\Services\SeaFreightSettingsService;
use DomainException;

final class SeaFreightSettingsController extends AbstractController
{
    public function index(): void
    {
        \require_login();
        Auth::requirePermission('offers.blocks');
        \App\Http\OfferModuleAccess::requireReady();
        OfferBlockPrerequisites::requireBlocks();
        $pdo = Database::pdo();
        $service = new SeaFreightSettingsService();
        $isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
        $blockId = (int)(($isPost ? $_POST : $_GET)['block_id'] ?? 0);
        $error = '';
        if ($isPost) {
            \csrf_check();
            try {
                $service->save($pdo, $blockId, $_POST, (int)\current_user_id());
                Audit::log('offer.block.sea_freight.settings.updated', \current_user_id(), 'offer_block', (string)$blockId);
                $this->redirect('/system/settings/sea-freight?block_id='.$blockId.'&saved=1');
            } catch (DomainException $exception) {
                $error = $exception->getMessage();
            }
        }
        $blocks = $service->blocks($pdo);
        $selectedBlock = null;
        foreach ($blocks as $block) {
            if ((int)$block['id'] === $blockId) { $selectedBlock = $block; break; }
        }
        if ($blockId === 0 && !$isPost) { $selectedBlock = $blocks[0] ?? null; }
        if (!$selectedBlock && $blockId > 0 && $error === '') { $error = 'Seefracht-Baustein nicht gefunden.'; }
        echo $this->render('settings/sea-freight', [
            'blocks'=>$blocks, 'selectedBlock'=>$selectedBlock, 'error'=>$error,
            'defaults'=>$selectedBlock ? $service->defaults($selectedBlock) : [],
            'revision'=>$selectedBlock ? $service->revision($selectedBlock) : '',
        ]);
    }
}
