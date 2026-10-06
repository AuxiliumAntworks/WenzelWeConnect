<?php
declare(strict_types=1);

namespace App\Services;

use Throwable;
use App\Core\Database;

final class OfferMailTemplateDataService
{
    public static function values(array $offer, array $user): array {
        $userSignature = \App\Services\OfferSignatureService::effectiveUserPlain($user, \current_user_id());
        $offerId = (int)($offer['id'] ?? 0);
        $companySignatureValues = self::companyValues($offer);
        $userId = (int)($user['id'] ?? 0);
        if ($offerId > 0 && $userId > 0) {
            try {
                $signatureValues = \App\Services\UserSignatureService::effectiveValues(Database::pdo(), $userId);
                $userSignature = \App\Views\UserSignatureRenderer::plain(\App\Services\OfferCompanySignatureService::values(\App\Core\Database::pdo(), $offer, $signatureValues, $_SERVER));
            } catch (Throwable $e) {
                error_log('Offer company signature values failed for offer '.$offerId.': '.$e->getMessage());
            }
        }
        $portalUrl = \App\Tenancy\TenantOfferMailPortalContext::url(Database::pdo(), $offer)
            ?? (($offerId > 0 && is_callable([\App\Services\OfferPortalTokenService::class, 'url'])) ? \App\Services\OfferPortalTokenService::url(Database::pdo(), $offerId, $_SERVER) : '');
        $processorContact = $offerId > 0 ? \App\Services\OfferSignatureService::contactForRole($offerId, 'processor', \current_user_id()) : null;
        $salesContact = $offerId > 0 ? \App\Services\OfferSignatureService::contactForRole($offerId, 'sales', \current_user_id()) : null;
        $processorSignature = $offerId > 0 ? \App\Views\OfferSignatureRenderer::plainForRole($offerId, 'processor', false, \current_user_id()) : '';
        $salesSignature = $offerId > 0 ? \App\Views\OfferSignatureRenderer::plainForRole($offerId, 'sales', false, \current_user_id()) : '';
        return OfferMailVariableMap::build($offer, $user, $userSignature,
            $processorContact, $salesContact, $processorSignature, $salesSignature,
            $companySignatureValues, $portalUrl,
            ApplicationUrlService::offer(Database::optionalPdo(), $_SERVER, $offerId),
            MailLogoService::signatureUrl((string)($companySignatureValues['logo_url'] ?? '')),
            OfferTextVariableService::letterSalutation($offer), OfferTextVariableService::salutationFormal($offer, false),
            MailCompanyVariableService::values(Database::optionalPdo(), $offer),
            UserPhoneVariableService::forUser(Database::optionalPdo(), $user));
    }
    /** Shared company inputs; callers supply the existing database/settings context. */
    public static function companyValues(array $offer): array
    {
        $signatureWebsite = \App\Services\SignatureTemplateService::websiteValues(\App\Core\Database::pdo());
        $globalCompanyContact = \App\Services\OfferContactDataService::companyData($offer);
        $globalCompanyCentral = is_array($globalCompanyContact['central'] ?? null) ? $globalCompanyContact['central'] : [];
        $companySignatureValues = \App\Services\OfferCompanySignatureService::values(\App\Core\Database::pdo(), $offer, [
            'company'=>\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'signature_company_name', \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_from_name', 'Wenzel Logistics')),
            'website'=>$signatureWebsite['website'],
            'url'=>$signatureWebsite['url'],
            'logo_url'=>\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'signature_logo_url', ''),
            'office'=>'',
            'extra'=>'',
            'company_phone'=>(string)($globalCompanyCentral['phone'] ?? ''),
            'company_uid'=>(string)($globalCompanyCentral['uid'] ?? ''),
            'company_register'=>(string)($globalCompanyCentral['company_register'] ?? ''),
            'company_court'=>(string)($globalCompanyCentral['court'] ?? ''),
            'company_legal_notes'=>(string)($globalCompanyCentral['legal_notes'] ?? ''),
            'company_certifications'=>(string)($globalCompanyCentral['certifications'] ?? ''),
        ], $_SERVER);
        if (trim((string)($companySignatureValues['logo_url'] ?? '')) === '') {
            $companySignatureValues['logo_url'] = TenantMailLogoService::forRecord(Database::pdo(), $offer);
        }
        return $companySignatureValues;
    }

}
