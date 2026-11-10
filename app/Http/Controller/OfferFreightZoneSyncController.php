<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\OfferFreightZonePlzSync;

/** Nutzerauftrag 09.11.2026: "PLZ aus Zonenmodell übernehmen" on the offer freight page (sysadmin, open offer, exclusive tariff set). */
final class OfferFreightZoneSyncController extends AbstractController
{
    public function apply(): void
    {
        \require_login();
        \csrf_check();
        $offerId = (int)($_POST['offer_id'] ?? 0);
        $blockId = (int)($_POST['block_instance_id'] ?? 0);
        $setId = (int)($_POST['tariff_set_id'] ?? 0);
        $back = '/system/offers/freight?offer_id='.$offerId.'&block_instance_id='.$blockId.'&tariff_set_id='.$setId;
        if ($offerId <= 0 || $blockId <= 0 || $setId <= 0) $this->redirect('/system/offers', 303);
        \App\Tenancy\LegacyOfferTenantGate::requireBlock($offerId, $blockId);
        $actor = (int)\current_user_id();
        if (Auth::viewAsRoleId() || !Auth::isSysadmin($actor)) {
            http_response_code(403);
            echo 'Die PLZ-Übernahme ist nur für aktive globale Sysadmins verfügbar.';
            return;
        }
        $result = OfferFreightZonePlzSync::apply(Database::pdo(), $actor, $offerId, $blockId, $setId, (string)($_POST['revision'] ?? ''));
        if ($result['ok']) $this->redirect($back.'&zone_plz_synced='.$result['changed'].'#freight-zone-model', 303);
        $_SESSION['freight_zone_plz_error'] = $result['message'];
        $this->redirect($back.'&zone_plz_failed=1#freight-zone-model', 303);
    }
}
