<?php
declare(strict_types=1);
namespace App\Services;
use PDO;

/** Existing list orchestration; tenant mode avoids runtime schema writes and unscoped choices. */
final class OfferListPageService
{
    public function data(PDO $pdo, array $query, int $user, array $actor, int $tenantId = 0): array
    {
        if (!$tenantId) {
            OfferCompanyService::ensureSchema($pdo);
            OfferVisibilitySchemaService::ensure($pdo);
            OfferApprovalSchemaService::ensure($pdo);
        }
        $q = trim((string)($query['q'] ?? ''));
        $status = trim((string)($query['status'] ?? ''));
        $personFilters = \App\Services\OfferListPersonFilterService::input($query);
        $personPredicates = \App\Services\OfferListPersonFilterService::predicates($pdo, $personFilters, $q);
        $offerCompanyId = max(0, (int)($query['offer_company_id'] ?? 0));
        $scope = trim((string)($query['scope'] ?? ''));
        if ($scope === 'all') { $scope = ''; }
        if (!in_array($scope, ['', 'mine', 'approvals'], true)) { $scope = ''; }

        $statusOptions = $tenantId ? $this->statusOptions($pdo) : OfferStatusService::options($pdo);
        $approvalScopeActive = $scope === 'approvals';
        $approvalSchemaReady = \App\Core\DatabaseSchema::hasColumn($pdo, 'offers', 'approval_status') && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_approvals');
        $approvalContactIds = [];
        $approvalContactLabels = [];
        $offerListScope = null;
        $filter = $tenantId ? \App\Tenancy\OfferReadFilter::forUser($user, $tenantId) : ['where'=>[], 'params'=>[]];
        $where = $filter['where'];
        $params = $filter['params'];

        if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offers', 'hidden_at')) { $where[] = 'o.hidden_at IS NULL'; }
        if ($scope === 'mine' && $tenantId) {
            $where[] = \App\Tenancy\OfferReadFilter::own($user);
            $offerListScope = ['label'=>'Ersteller oder zugeordneter Kundenbetreuer', 'description'=>'selbst erstellt oder als Kundenbetreuer zugeordnet'];
        } elseif ($scope === 'mine') {
            $offerListScope = \App\Services\DashboardOfferScopeService::scope($user, $pdo, $actor, 'o');
            $where[] = '('.implode(' OR ', $offerListScope['where']).')';
            $params = array_merge($params, $offerListScope['params']);
        } elseif ($approvalScopeActive && $tenantId) {
            // Paket C-II-d, D11 (12.11.2026): reviewer identity limited to the working tenant's internal contacts.
            $approvalScope = \App\Tenancy\TenantOfferApprovalListScope::forUser($pdo, $actor, $tenantId);
            $approvalContactIds = $approvalSchemaReady ? $approvalScope['contactIds'] : [];
            $approvalContactLabels = \App\Services\OfferContactLabelService::labels($pdo, $approvalContactIds);
            $where = array_merge($where, $approvalSchemaReady ? $approvalScope['where'] : ['1=0']);
            $params = array_merge($params, $approvalSchemaReady ? $approvalScope['params'] : []);
        } elseif ($approvalScopeActive) {
            $approvalContactIds = \App\Services\OfferApprovalDataService::userContactIds($pdo, $actor);
            $approvalContactLabels = \App\Services\OfferContactLabelService::labels($pdo, $approvalContactIds);
            if ($approvalSchemaReady && $approvalContactIds) {
                $placeholders = [];
                foreach ($approvalContactIds as $index => $contactId) {
                    $key = ':approval_contact_'.$index;
                    $placeholders[] = $key;
                    $params[$key] = $contactId;
                }
                $where[] = "COALESCE(o.approval_status,'not_requested') = 'requested'";
                $where[] = 'EXISTS (SELECT 1 FROM offer_approvals oa WHERE oa.offer_id=o.id AND oa.status="pending" AND oa.approver_contact_id IN ('.implode(',', $placeholders).'))';
            } else {
                $where[] = '1=0';
            }
        }
        $personFilterOptions = \App\Services\OfferListPersonFilterService::options($pdo, $where, $params);
        $where = array_merge($where, $personPredicates['where']);
        $params = array_merge($params, $personPredicates['params']);
        if ($q !== '') {
            $where[] = '(o.offer_number LIKE :q_offer OR o.title LIKE :q_title OR o.project_name LIKE :q_project OR c.name LIKE :q_customer OR c.main_customer_number LIKE :q_number OR oc.name LIKE :q_company OR '.$personPredicates['search'].')';
            $like = '%'.$q.'%';
            foreach ([':q_offer', ':q_title', ':q_project', ':q_customer', ':q_number', ':q_company'] as $key) { $params[$key] = $like; }
        }
        if ($status !== '') { $where[] = 'o.status=:status'; $params[':status'] = $status; }
        if ($offerCompanyId > 0) { $where[] = 'o.offer_company_id=:offer_company_id'; $params[':offer_company_id'] = $offerCompanyId; }

        $whereSql = $where ? ' WHERE '.implode(' AND ', $where) : '';
        $countStmt = $pdo->prepare('SELECT COUNT(*) FROM offers o JOIN customers c ON c.id=o.customer_id LEFT JOIN offer_companies oc ON oc.id=o.offer_company_id'.$whereSql);
        $countStmt->execute($params);
        $total = (int)($countStmt->fetchColumn() ?: 0);
        $pagination = \App\Services\PaginationService::state($query, $total, 25);
        $ownerSelect = \App\Core\DatabaseSchema::hasColumn($pdo, 'offers', 'created_by') ? ',owner.name owner_name,owner.email owner_email' : ',NULL owner_name,NULL owner_email';
        $ownerJoin = \App\Core\DatabaseSchema::hasColumn($pdo, 'offers', 'created_by') ? ' LEFT JOIN users owner ON owner.id=o.created_by' : '';
        $projection = $tenantId ? 'o.id,o.offer_number,o.title,o.project_name,o.offer_date,o.valid_until,o.status,o.created_at,o.spot_dispatcher_user_id'.($approvalScopeActive && $approvalSchemaReady ? ',o.approval_status' : '') : 'o.*';
        $stmt = $pdo->prepare('SELECT '.$projection.',c.name customer_name,c.main_customer_number,oc.name offer_company_name,oc.number_prefix offer_company_prefix'.$ownerSelect.' FROM offers o JOIN customers c ON c.id=o.customer_id LEFT JOIN offer_companies oc ON oc.id=o.offer_company_id'.$ownerJoin.$whereSql.' ORDER BY o.created_at DESC,o.id DESC LIMIT '.(int)$pagination['per_page'].' OFFSET '.(int)$pagination['offset']);
        $stmt->execute($params);
        // Gemeinsame Zeilenaufbereitung mit der Angebotsliste im Kundenbereich (Nutzerauftrag 04.11.2026).
        ['offers'=>$offers, 'canViewOfferSalesPotential'=>$canViewOfferSalesPotential] = (new OfferListRowService())->prepare($pdo, $stmt->fetchAll() ?: [], $tenantId);

        $title = 'Angebote';
        $subtitle = 'Vorbereitung für Angebots- und Kalkulationsprozesse mit Kundenverknüpfung, Status und Angebotsnummern.';
        if ($scope === 'mine' && $offerListScope) {
            $title = 'Meine Angebote';
            $subtitle = 'Vorgefiltert auf den angemeldeten Benutzer: '.(string)($offerListScope['label'] ?? 'Benutzerbezug').'.';
        } elseif ($approvalScopeActive) {
            $title = 'Meine Freigaben';
            $subtitle = 'Alle Angebote, die vom angemeldeten Benutzer freigegeben werden sollen.';
        }

        $offers = \App\Views\OfferStatusRenderer::rows($offers, $statusOptions, \App\Services\OfferStatusColorService::load($pdo));

        return [
            'canViewOfferSalesPotential'=>$canViewOfferSalesPotential,
            'personFilters'=>$personFilters,
            'personFilterOptions'=>$personFilterOptions,
            'q'=>$q, 'status'=>$status, 'scope'=>$scope, 'offerCompanyId'=>$offerCompanyId, 'offerCompanies'=>$tenantId ? $this->companies($pdo, $filter) : OfferCompanyService::legacyPathAll($pdo,true), 'statusOptions'=>$statusOptions,
            'approvalScopeActive'=>$approvalScopeActive, 'approvalSchemaReady'=>$approvalSchemaReady,
            'canApplyTenantSalesDefaults'=>$tenantId ? $this->canApplySalesDefaults($pdo, $user, $tenantId) : false,
            'approvalContactIds'=>$approvalContactIds, 'approvalContactLabels'=>$approvalContactLabels,
            'offerListScope'=>$offerListScope, 'offers'=>$offers, 'total'=>$total,
            'pagination'=>$pagination, 'title'=>$title, 'subtitle'=>$subtitle,
        ];
    }


    /** Paket C-II-d, D8: list action only with the existing assignment right and the tenant action right. */
    private function canApplySalesDefaults(PDO $pdo, int $user, int $tenant): bool
    {
        if (!SalesAssignmentPolicy::canManage()) return false;
        try { (new \App\Tenancy\TenantOfferAccess($pdo))->requireAction($user, $tenant, 'sales_defaults.apply'); return true; }
        catch (\DomainException) { return false; }
    }

    private function statusOptions(PDO $pdo): array
    {
        // Fixed shared status vocabulary; never seed/update statuses during a scoped read.
        return array_column(OfferStatusService::defaults(), 1, 0);
    }

    private function companies(PDO $pdo, array $filter): array
    {
        $statement = $pdo->prepare('SELECT DISTINCT oc.id,oc.name FROM offer_companies oc JOIN offers o ON o.offer_company_id=oc.id WHERE o.hidden_at IS NULL AND '.implode(' AND ', $filter['where']).' ORDER BY oc.name,oc.id');
        $statement->execute($filter['params']);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
