<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

final class OfferCompanySignatureService
{
    public static function values(PDO $pdo, array $offer, array $fallbackValues = [], array $server = []): array {
        $tenantContacts=new \App\Tenancy\TenantCompanyContacts($pdo);
        if($tenantContacts->ready())return $tenantContacts->signatureValues($offer,$fallbackValues,$server);
        $values = $fallbackValues;
        $offerId = (int)($offer['id'] ?? $offer['offer_id'] ?? 0);
        $companyId = (int)($offer['offer_company_id'] ?? 0);
        if ($companyId <= 0 && $offerId > 0) {
            try {
                $stmt = $pdo->prepare('SELECT offer_company_id FROM offers WHERE id=:id LIMIT 1');
                $stmt->execute([':id'=>$offerId]);
                $companyId = (int)($stmt->fetchColumn() ?: 0);
            } catch (Throwable $e) {
                error_log('Offer company lookup failed for signature of offer '.$offerId.': '.$e->getMessage());
            }
        }
        if ($companyId <= 0) { return $values; }

        try {
            $company = \App\Services\OfferCompanyService::find($pdo, $companyId);
            if (!$company) { return $values; }

            $companyName = trim((string)($company['name'] ?? ''));
            if ($companyName !== '') { $values['company'] = $companyName; }

            $websiteUrl = trim((string)($company['signature_website_url'] ?? ''));
            if ($websiteUrl !== '') {
                $website = \App\Services\SignatureTemplateService::websiteValues($pdo, $websiteUrl);
                $values['website'] = $website['website'];
                $values['url'] = $website['url'];
            }

            $logoUrl = trim((string)($company['signature_logo_url'] ?? ''));
            if ($logoUrl !== '') {
                if (str_starts_with($logoUrl, '/')) {
                    $logoUrl = rtrim(\App\Services\ApplicationUrlService::publicBase($server), '/').'/'.ltrim($logoUrl, '/');
                }
                $values['logo_url'] = $logoUrl;
            }

            $address = trim((string)(($company['signature_address'] ?? '') ?: ($company['sender_address'] ?? '')));
            if ($address !== '') { $values['office'] = $address; }

            $extra = trim((string)($company['signature_extra'] ?? ''));
            if ($extra !== '') { $values['extra'] = $extra; }

            foreach ([
                'signature_phone'=>'company_phone',
                'signature_uid'=>'company_uid',
                'signature_company_register'=>'company_register',
                'signature_court'=>'company_court',
                'signature_legal_notes'=>'company_legal_notes',
                'signature_certifications'=>'company_certifications',
            ] as $column=>$key) {
                $value = trim((string)($company[$column] ?? ''));
                if ($value !== '') { $values[$key] = $value; }
            }
        } catch (Throwable $e) {
            error_log('Offer company signature resolution failed for company '.$companyId.': '.$e->getMessage());
        }
        return $values;
    }
}
