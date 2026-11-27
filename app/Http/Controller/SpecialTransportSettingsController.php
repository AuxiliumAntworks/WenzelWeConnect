<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Http\OfferBlockPrerequisites;
use App\Services\SpecialTransportOfferService;
use App\Services\SpecialTransportSettingsService;
use App\Services\SpecialTransportValidationException;
use DomainException;

/** Einstellungen → „Projekt- u. Sondertransporte“: globaler Katalog (gleiche Zugriffsregel wie die Bausteinpflege). */
final class SpecialTransportSettingsController extends AbstractController
{
    public function index(): void
    {
        \require_login();
        Auth::requirePermission('offers.blocks');
        \App\Http\OfferModuleAccess::requireReady();
        OfferBlockPrerequisites::requireBlocks();
        $pdo = Database::pdo();
        $service = new SpecialTransportSettingsService();
        $isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
        $blockId = (int)(($isPost ? $_POST : $_GET)['block_id'] ?? 0);
        $error = '';
        $errorField = '';
        $formCatalog = null;
        if ($isPost) {
            \csrf_check();
            try {
                $counts = $service->save($pdo, $blockId, $_POST, (int)\current_user_id());
                Audit::log('offer.block.special_transport.catalog.updated', \current_user_id(), 'offer_block', (string)$blockId, $counts);
                $this->redirect('/system/settings/special-transport?block_id='.$blockId.'&saved=1');
            } catch (SpecialTransportValidationException $exception) {
                // Eingaben erhalten, Feld markieren (globale Pflichtfeldregel 20.10.2026).
                http_response_code(422);
                $error = $exception->getMessage();
                $errorField = $exception->field();
                $formCatalog = SpecialTransportOfferService::catalogFormFromPost($_POST);
            } catch (DomainException $exception) {
                http_response_code(409);
                $error = $exception->getMessage();
            }
        }
        $blocks = $service->blocks($pdo);
        $selected = null;
        foreach ($blocks as $block) {
            if ((int)$block['id'] === $blockId) { $selected = $block; break; }
        }
        if ($selected === null && $blockId === 0) { $selected = $blocks[0] ?? null; }
        echo $this->render('settings/special-transport', [
            'blocks' => $blocks, 'selectedBlock' => $selected, 'error' => $error, 'errorField' => $errorField,
            'catalog' => $formCatalog ?? ($selected ? $service->catalog($selected) : []),
            'revision' => $selected ? (is_string($_POST['revision'] ?? null) && $formCatalog !== null ? $_POST['revision'] : $service->revision($selected)) : '',
        ]);
    }
}
