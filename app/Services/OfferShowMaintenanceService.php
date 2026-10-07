<?php
declare(strict_types=1);
namespace App\Services;
use App\Auth\Auth;
use PDO;
use Throwable;
final class OfferShowMaintenanceService
{
    public function run(PDO $pdo,array $offer,bool $locked): array
    {
        $result=['automaticIntroTemplateApplied'=>0,'automaticIntroTemplateTitle'=>'','errors'=>[]];
        if(!\App\Services\OfferBlockReadinessService::blocks($pdo))return $result;
        try { OfferContactCatalogService::ensureContactGroup($pdo); } catch(Throwable $e) { $result['errors'][]='Kontaktbaustein: '.$e->getMessage(); }
        try { OfferContactCatalogService::ensureBookingPlaceholder($pdo); } catch(Throwable $e) { $result['errors'][]='Auftragskontakt-Baustein: '.$e->getMessage(); }
        // Explicit user decision: opening an offer with read-only rights must not persist its structure.
        if(\App\Services\OfferBlockReadinessService::editor($pdo)&&!$locked&&Auth::can('offers.edit')){try{\App\Services\OfferStructureService::applyAuto($pdo,(int)$offer['id'],false);}catch(Throwable $e){$result['errors'][]='Automatische Bausteinstruktur: '.$e->getMessage();}}
        try {
            if(!$locked&&Auth::can('offers.edit')){$result['automaticIntroTemplateTitle']=\App\Services\OfferContactRoleService::isPureDailyPriceOffer($pdo, (int)$offer['id'])?'Einleitung * Tagespreis':'Einleitung * Standard';$result['automaticIntroTemplateApplied']=\App\Services\OfferTextTemplateService::applyAutomaticIntro($pdo, (int)$offer['id'], \current_user_id());}
        } catch(Throwable $e) { $result['errors'][]='Automatische Einleitung: '.$e->getMessage(); }
        return $result;
    }
}
