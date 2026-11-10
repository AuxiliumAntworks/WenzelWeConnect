<?php
declare(strict_types=1);
namespace App\Services;

use PDO;

/**
 * Gemeinsame Zeilenaufbereitung für die Angebotsliste und die Angebotsliste im Kundenbereich
 * (Nutzerauftrag 04.11.2026: beide Listen inhaltlich gleich). Arbeitet nur auf den bereits
 * berechtigten, angezeigten Zeilen; je Anreicherung höchstens eine Abfrage, keine Schreibzugriffe.
 */
final class OfferListRowService
{
    /** @param array<int,array<string,mixed>> $offers
     *  @return array{offers:array<int,array<string,mixed>>,canViewOfferSalesPotential:bool}
     */
    public function prepare(PDO $pdo, array $offers, int $tenantId = 0): array
    {
        $offers = (new OfferListContactService())->enrich($pdo, $offers);
        if (!$tenantId) {
            $offers = (new OfferListApprovalService())->enrich($pdo, $offers);
            $offers = (new OfferListDownloadService())->enrich($pdo, $offers);
        }
        if (!$tenantId) {
            // Widerrufsvorbehalt „bis auf Widerruf“: eine Abfrage für die Unternehmen gekennzeichneter Angebote.
            $revocationTexts = OfferValidityRevocation::listTexts($pdo, $offers);
            foreach ($offers as &$offer) { $offer['validity_revocation_text'] = $revocationTexts[(int)($offer['id'] ?? 0)] ?? ''; }
            unset($offer);
        }
        $canViewOfferSalesPotential = !$tenantId && OfferSalesPotentialAccess::allowed() && OfferSalesPotentialService::ready($pdo);
        if (!$canViewOfferSalesPotential) {
            foreach ($offers as &$offer) { unset($offer['expected_revenue'], $offer['expected_revenue_period'], $offer['closing_probability']); }
            unset($offer);
        }
        return ['offers'=>$offers, 'canViewOfferSalesPotential'=>$canViewOfferSalesPotential];
    }
}
