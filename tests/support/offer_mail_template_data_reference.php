<?php
declare(strict_types=1);

namespace App\Services;

use Throwable;
use App\Core\Database;

final class OfferMailTemplateDataReference
{
    public static function values(array $offer, array $user): array {
        $userName = (string)($user['name'] ?? $user['username'] ?? '');
        $userEmail = (string)($user['email'] ?? '');
        $userSignature = \App\Services\OfferSignatureService::effectiveUserPlain($user, \current_user_id());
        $contactName = trim((string)(($offer['first_name'] ?? $offer['contact_first_name'] ?? '') . ' ' . ($offer['last_name'] ?? $offer['contact_last_name'] ?? '')));
        $offerId = (int)($offer['id'] ?? 0);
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
        $map = [
            '{{offer_number}}' => (string)($offer['offer_number'] ?? ''),
            '{{offer.number}}' => (string)($offer['offer_number'] ?? ''),
            '{{customer_name}}' => (string)($offer['customer_name'] ?? ''),
            '{{customer.name}}' => (string)($offer['customer_name'] ?? ''),
            '{{offer_title}}' => (string)($offer['title'] ?? ''),
            '{{offer.title}}' => (string)($offer['title'] ?? ''),
            '{{offer_portal_url}}' => $portalUrl,
            '{{offer.portal_url}}' => $portalUrl,
            '{{offer_admin_url}}' => \App\Services\ApplicationUrlService::offer(\App\Core\Database::optionalPdo(), $_SERVER, $offerId),
            '{{offer.admin_url}}' => \App\Services\ApplicationUrlService::offer(\App\Core\Database::optionalPdo(), $_SERVER, $offerId),
            '{{offer_url}}' => $portalUrl !== '' ? $portalUrl : \App\Services\ApplicationUrlService::offer(\App\Core\Database::optionalPdo(), $_SERVER, $offerId),
            '{{offer.url}}' => $portalUrl !== '' ? $portalUrl : \App\Services\ApplicationUrlService::offer(\App\Core\Database::optionalPdo(), $_SERVER, $offerId),
            '{{user_name}}' => $userName,
            '{{user.name}}' => $userName,
            '{{user_email}}' => $userEmail,
            '{{user.email}}' => $userEmail,
            '{{user_signature}}' => $userSignature,
            '{{user.signature}}' => $userSignature,
            '{{customer_contact}}' => $contactName,
            '{{customer.contact_name}}' => $contactName,
            '{{customer_briefanrede}}' => \App\Services\OfferTextVariableService::letterSalutation($offer),
            '{{customer_letter_salutation}}' => \App\Services\OfferTextVariableService::letterSalutation($offer),
            '{{customer.briefanrede}}' => \App\Services\OfferTextVariableService::letterSalutation($offer),
            '{{customer.letter_salutation}}' => \App\Services\OfferTextVariableService::letterSalutation($offer),
            '{{customer_salutation_formal}}' => \App\Services\OfferTextVariableService::salutationFormal($offer, false),
            '{{customer.salutation_formal}}' => \App\Services\OfferTextVariableService::salutationFormal($offer, false),
            '{customer_salutation_formal}' => \App\Services\OfferTextVariableService::salutationFormal($offer, false),
            '{{customer_salutation_formal_comma}}' => \App\Services\OfferTextVariableService::salutationFormal($offer, true),
            '{{customer.salutation_formal_comma}}' => \App\Services\OfferTextVariableService::salutationFormal($offer, true),
            '{customer_salutation_formal_comma}' => \App\Services\OfferTextVariableService::salutationFormal($offer, true),
            '{{customer_salutation_short}}' => \App\Services\OfferTextVariableService::salutationShort($offer),
            '{{customer.salutation_short}}' => \App\Services\OfferTextVariableService::salutationShort($offer),
            '{{customer_lastname}}' => \App\Services\OfferTextVariableService::contactLastName($offer),
            '{{customer.lastname}}' => \App\Services\OfferTextVariableService::contactLastName($offer),
            '{offer.number}' => (string)($offer['offer_number'] ?? ''),
            '{offer.title}' => (string)($offer['title'] ?? ''),
            '{offer.valid_until}' => (string)($offer['valid_until'] ?? ''),
            '{offer.url}' => $portalUrl !== '' ? $portalUrl : \App\Services\ApplicationUrlService::offer(\App\Core\Database::optionalPdo(), $_SERVER, $offerId),
            '{offer.admin_url}' => \App\Services\ApplicationUrlService::offer(\App\Core\Database::optionalPdo(), $_SERVER, $offerId),
            '{offer.portal_url}' => $portalUrl,
            '{customer.name}' => (string)($offer['customer_name'] ?? ''),
            '{customer.email}' => (string)(($offer['contact_email'] ?? '') ?: ($offer['customer_email'] ?? '')),
            '{customer.contact_name}' => $contactName,
            '{customer.briefanrede}' => \App\Services\OfferTextVariableService::letterSalutation($offer),
            '{customer.letter_salutation}' => \App\Services\OfferTextVariableService::letterSalutation($offer),
            '{customer.salutation_formal}' => \App\Services\OfferTextVariableService::salutationFormal($offer, false),
            '{customer.salutation_formal_comma}' => \App\Services\OfferTextVariableService::salutationFormal($offer, true),
            '{customer.salutation_short}' => \App\Services\OfferTextVariableService::salutationShort($offer),
            '{customer.lastname}' => \App\Services\OfferTextVariableService::contactLastName($offer),
            '{user.name}' => $userName,
            '{user.email}' => $userEmail,
            '{user.signature}' => $userSignature,
            '{company}' => (string)($companySignatureValues['company'] ?? ''),
            '{company.name}' => (string)($companySignatureValues['company'] ?? ''),
            '{company.website}' => (string)($companySignatureValues['website'] ?? ''),
            '{company.url}' => (string)($companySignatureValues['url'] ?? ''),
            '{company.address}' => (string)($companySignatureValues['office'] ?? ''),
            '{company.logo_url}' => MailLogoService::signatureUrl((string)($companySignatureValues['logo_url'] ?? '')),
            '{company.extra}' => (string)($companySignatureValues['extra'] ?? ''),
            '{company.phone}' => (string)($companySignatureValues['company_phone'] ?? ''),
            '{company.uid}' => (string)($companySignatureValues['company_uid'] ?? ''),
            '{company.register}' => (string)($companySignatureValues['company_register'] ?? ''),
            '{company.court}' => (string)($companySignatureValues['company_court'] ?? ''),
            '{company.legal_notes}' => (string)($companySignatureValues['company_legal_notes'] ?? ''),
            '{company.certifications}' => (string)($companySignatureValues['company_certifications'] ?? ''),
            '{mandant.signatur.innendienst}' => $processorSignature,
            '{mandant.innendienst.signatur}' => $processorSignature,
            '{{mandant_signatur_innendienst}}' => $processorSignature,
            '{{mandant_innendienst_signatur}}' => $processorSignature,
            '{{mandant.signatur.innendienst}}' => $processorSignature,
            '{{mandant.innendienst.signatur}}' => $processorSignature,
            '{mandant.signature.processor}' => $processorSignature,
            '{{mandant_signature_processor}}' => $processorSignature,
            '{mandant.signatur.aussendienst}' => $salesSignature,
            '{mandant.aussendienst.signatur}' => $salesSignature,
            '{{mandant_signatur_aussendienst}}' => $salesSignature,
            '{{mandant_aussendienst_signatur}}' => $salesSignature,
            '{{mandant.signatur.aussendienst}}' => $salesSignature,
            '{{mandant.aussendienst.signatur}}' => $salesSignature,
            '{mandant.signature.sales}' => $salesSignature,
            '{{mandant_signature_sales}}' => $salesSignature,
            '{mandant_innendienst_name}' => \App\Services\OfferSignatureService::contactValue($processorContact, 'name'),
            '{mandant_innendienst_funktion}' => \App\Services\OfferSignatureService::contactValue($processorContact, 'role_title'),
            '{mandant_innendienst_email}' => \App\Services\OfferSignatureService::contactValue($processorContact, 'email'),
            '{mandant_innendienst_telefon}' => \App\Services\OfferSignatureService::contactValue($processorContact, 'phone'),
            '{mandant_aussendienst_name}' => \App\Services\OfferSignatureService::contactValue($salesContact, 'name'),
            '{mandant_aussendienst_funktion}' => \App\Services\OfferSignatureService::contactValue($salesContact, 'role_title'),
            '{mandant_aussendienst_anrede}' => \App\Services\OfferSignatureService::contactValue($salesContact, 'salutation'),
            '{mandant_aussendienst_nachname}' => \App\Services\OfferSignatureService::contactValue($salesContact, 'last_name'),
            '{mandant_aussendienst_vorname}' => \App\Services\OfferSignatureService::contactValue($salesContact, 'first_name'),
            '{mandant_aussendienst_email}' => \App\Services\OfferSignatureService::contactValue($salesContact, 'email'),
            '{mandant_aussendienst_telefon}' => \App\Services\OfferSignatureService::contactValue($salesContact, 'phone'),
        ];
        return \App\Services\OfferTextVariableService::withBraceAliases($map) + MailCompanyVariableService::values(Database::optionalPdo(), $offer);
    }
}
