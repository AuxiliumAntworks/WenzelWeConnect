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
    /**
     * Decision E2 (26.11.2026): bounded projection of the tenant offer lists with exactly the row data of the previous
     * list (status, approval, download, validity, sales potential); no large text columns. Existing columns only.
     */
    public const TENANT_COLUMNS = ['id','customer_id','offer_number','title','project_name','offer_date','valid_until','status',
        'created_at','updated_at','spot_dispatcher_user_id','offer_company_id','approval_status','downloaded_at','accepted_at',
        'customer_response_at','customer_response_status','valid_until_revocable','expected_revenue','expected_revenue_period','closing_probability'];

    public static function tenantColumns(PDO $pdo): string
    {
        $available = \App\Core\DatabaseSchema::columns($pdo, 'offers');
        return implode(',', array_map(static fn(string $column): string => 'o.'.$column,
            array_values(array_filter(self::TENANT_COLUMNS, static fn(string $column): bool => isset($available[$column])))));
    }

    /** Previous customer list order (last change first); created_at where updated_at is missing. */
    public static function tenantOrder(PDO $pdo): string
    {
        return \App\Core\DatabaseSchema::hasColumn($pdo, 'offers', 'updated_at') ? 'COALESCE(o.updated_at,o.created_at) DESC,o.id DESC' : 'o.created_at DESC,o.id DESC';
    }

    public function prepare(PDO $pdo, array $offers, int $tenantId = 0): array
    {
        $offers = (new OfferListContactService())->enrich($pdo, $offers);
        // Decision E2 (26.11.2026): approval, download and validity details also in the tenant path; every enrichment
        // reads only the already authorized, displayed offers.
        $offers = (new OfferListApprovalService())->enrich($pdo, $offers);
        $offers = (new OfferListDownloadService())->enrich($pdo, $offers);
        // Widerrufsvorbehalt „bis auf Widerruf“: eine Abfrage für die Unternehmen gekennzeichneter Angebote.
        $revocationTexts = OfferValidityRevocation::listTexts($pdo, $offers);
        foreach ($offers as &$offer) { $offer['validity_revocation_text'] = $revocationTexts[(int)($offer['id'] ?? 0)] ?? ''; }
        unset($offer);
        if ($tenantId) {
            $actor = (int)(\App\Auth\Auth::user()['id'] ?? 0);
            // Decision A2: tenant right "Umsatzpotenzial ansehen"; decision E2: row actions by tenant right and object scope.
            $canViewOfferSalesPotential = \App\Tenancy\TenantOfferSalesPotential::rights($pdo, $actor, $tenantId)['view'] && OfferSalesPotentialService::ready($pdo);
            $permitted = (new \App\Tenancy\TenantOfferListActions($pdo))->permitted($actor, $tenantId, array_column($offers, 'id'));
            foreach ($offers as &$offer) {
                $id = (int)($offer['id'] ?? 0);
                $offer['list_actions'] = ['pdf'=>isset($permitted['pdf'][$id]), 'edit'=>isset($permitted['edit'][$id]), 'approval'=>isset($permitted['approval'][$id])];
            }
            unset($offer);
        } else {
            $canViewOfferSalesPotential = OfferSalesPotentialAccess::allowed() && OfferSalesPotentialService::ready($pdo);
        }
        if (!$canViewOfferSalesPotential) {
            foreach ($offers as &$offer) { unset($offer['expected_revenue'], $offer['expected_revenue_period'], $offer['closing_probability']); }
            unset($offer);
        }
        return ['offers'=>$offers, 'canViewOfferSalesPotential'=>$canViewOfferSalesPotential];
    }
}
