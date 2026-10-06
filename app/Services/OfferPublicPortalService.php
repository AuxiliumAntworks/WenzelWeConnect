<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
final class OfferPublicPortalService
{
    public static function pageData(PDO $pdo,array $offer,array $query, ?array $contacts = null): array
    {
        $processorContact = $contacts !== null ? ($contacts['processor'] ?? null) : \App\Services\OfferContactAssignmentService::visibleContactByRole((int)$offer['id'], 'processor', $pdo);
        $salesContact = $contacts !== null ? ($contacts['sales'] ?? null) : \App\Services\OfferContactAssignmentService::visibleContactByRole((int)$offer['id'], 'sales', $pdo);
        $fmtDate = static function($value): string { $ts = strtotime((string)$value); return $ts ? date('d.m.Y', $ts) : '—'; };
        $fmtDateTime = static function($value): string { $ts = strtotime((string)$value); return $ts ? date('d.m.Y, H:i') . ' Uhr' : '—'; };
        $customerContactName = \App\Services\OfferPortalPresentationService::contactName($offer);
        $defaultCustomerEmail = trim((string)($offer['contact_email'] ?: $offer['customer_email']));
        $done = (string)($query['done'] ?? '');
        $error = (string)($query['error'] ?? '');
    
        $portalStatusRaw = (string)($offer['customer_response_status'] ?: ($offer['status'] ?? ''));
        $portalStatusLabel = \App\Services\OfferPortalPresentationService::statusLabel($portalStatusRaw);
        $portalStatusClass = \App\Services\OfferPortalPresentationService::statusClass($portalStatusRaw);
        $offerAccepted = ($portalStatusRaw === 'accepted' || (string)($offer['status'] ?? '') === 'accepted');
        $acceptedAt = $offer['accepted_at'] ?? null;
        if (!$acceptedAt && $offerAccepted) { $acceptedAt = $offer['customer_response_at'] ?? null; }
    
        $portalStyle=OfferPortalPresentationService::style($pdo);
        $portalFooter=OfferPortalPresentationService::footerSettings($pdo);
        return get_defined_vars();
    }
}
