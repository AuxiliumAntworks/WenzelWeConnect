<?php
declare(strict_types=1);
namespace App\Services;
use PDO;

/** Resolves contact output before the PDF renderer is entered. */
final class OfferContactPresentationService
{
    public static function company(?int $offerId=null): array
    {
        return OfferContactDataService::companyData($offerId ? ['id'=>$offerId] : []) + ['baseFontSize'=>OfferPdfSettingsService::baseFontSize(),'graphics'=>self::companyGraphics($offerId)];
    }

    /** Grafiken am Ende des Bausteins „Unternehmen“ aus den Firmendaten des Angebotsmandanten. */
    private static function companyGraphics(?int $offerId): array
    {
        $pdo=\App\Core\Database::optionalPdo();
        if(!$pdo)return [];
        $graphics=new \App\Tenancy\TenantCompanyGraphics($pdo);$contacts=new \App\Tenancy\TenantCompanyContacts($pdo);
        if(!$graphics->ready()||!$contacts->ready())return [];
        return $graphics->forPdf($contacts->tenantForOffer($offerId ? ['id'=>$offerId] : []));
    }

    public static function persons(PDO $pdo, ?int $offerId, array $outputData = []): array
    {
        return OfferContactAssignmentService::personsForPdf($pdo, $offerId, $outputData);
    }

    public static function booking(?int $offerId): array
    {
        return OfferContactDataService::bookingRowsForPdf($offerId);
    }

    public static function context(PDO $pdo, int $offerId, array $outputData = []): array
    {
        $suppressed = [];
        foreach (['company','persons','booking'] as $key) {
            $suppressed[$key] = OfferContactBlockService::childDeletedOrSuppressed($pdo, $offerId, $key);
        }
        return ['processorLabel'=>OfferContactPdfDefaults::processorLabelForOffer($pdo,$offerId), 'company'=>self::company($offerId), 'persons'=>self::persons($pdo,$offerId,$outputData),
            'booking'=>self::booking($offerId), 'suppressed'=>$suppressed];
    }

    public static function prepareRows(PDO $pdo, array $rows, int $offerId): array
    {
        $needed = false;
        foreach ((array)($rows['blocks'] ?? []) as $block) {
            if (OfferContactBlockService::isGroup($block) || OfferBlockEditorRegistry::isContactPlaceholder($block)) { $needed = true; break; }
        }
        if (!$needed) { return $rows; }
        $context = $rows['_contactPresentation'] ?? self::context($pdo,$offerId);
        // Angebotsweise Auswahl „Funktion im Kontaktbaustein“: einmal je PDF lesen.
        $functionSelection = OfferContactFunctionPdfService::forOffer($pdo, $offerId);
        $context['persons'] = OfferContactFunctionPdfService::contactBlockPersons((array)($context['persons'] ?? []), $functionSelection);
        $rows['_contactPresentation'] = $context;
        foreach ($rows['blocks'] as &$block) {
            if (!OfferBlockEditorRegistry::isContactPlaceholder($block) || isset($block['_contactPresentation'])) { continue; }
            $blockContext = $context;
            $blockContext['persons'] = OfferContactFunctionPdfService::contactBlockPersons(self::persons($pdo,$offerId,OfferBlockDataService::effectiveInstanceData($block)), $functionSelection);
            $block['_contactPresentation'] = $blockContext;
        }
        unset($block);
        return $rows;
    }

    public static function assignment(PDO $pdo, int $offerId, array $offer, ?int $userId, bool $canManageSales): array
    {
        $roles=OfferContactRoleService::config($pdo,$offer);
        unset($roles['area_lead']);
        $isPureDailyPriceOffer=$offerId>0 && OfferContactRoleService::isPureDailyPriceOffer($pdo,$offerId);
        $state=OfferContactAssignmentService::state($pdo,$offerId,$offer,$userId);
        $selected=$state['contacts'];$pdf=$state['pdf'];
        $derivedAreaLeadContexts=$isPureDailyPriceOffer?[]:OfferContactAreaService::leadContextsForDispatchers($pdo,(array)($selected['dispatcher']??[]),OfferContactDepartmentService::stored($pdo,$offerId)['dispatcher']??[]);
        return compact('roles','isPureDailyPriceOffer','selected','pdf','derivedAreaLeadContexts','canManageSales');
    }
}
