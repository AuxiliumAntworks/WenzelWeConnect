<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use Throwable;
use DateTimeImmutable;
use DateTimeZone;

final class CustomerShowService
{
    public function pageData(PDO $pdo, int $id, array $query, array &$state, array $permissions, bool $salesAllowed, ?array $offerContext=null): array
    {
    try { \App\Services\OfferContactSchemaService::ensureCustomerDefaults($pdo); } catch (Throwable $e) { error_log('Customer default offer contacts show init failed: '.$e->getMessage()); }
    try { \App\Services\CustomerPaymentTermsService::ensureSchema($pdo); } catch (Throwable $e) { error_log('Customer payment terms show init failed: '.$e->getMessage()); }
    try { \App\Services\CustomerHierarchySchemaService::ensure($pdo); } catch (Throwable $e) { error_log('Customer company hierarchy show init failed: '.$e->getMessage()); }
    try { \App\Services\CustomerAddressSchemaService::ensure($pdo); } catch (Throwable $e) { error_log('Customer addresses show init failed: '.$e->getMessage()); }
    try { \App\Services\CustomerAccessSchemaService::ensure($pdo); } catch (Throwable $e) { error_log('Customer request access show init failed: '.$e->getMessage()); }
    try { $loadSecuringProfile = LoadSecuringService::customerProfile($pdo, $id); } catch (Throwable $e) { $loadSecuringProfile=['text'=>'','images'=>[]]; error_log('Customer load securing show failed: '.$e->getMessage()); }
    $stmt=$pdo->prepare('SELECT * FROM customers WHERE id=:id'); $stmt->execute([':id'=>$id]); $c=$stmt->fetch(); if(!$c){throw new \RuntimeException('Kunde nicht gefunden.', 404);}
    if($offerContext!==null)$c=(new \App\Tenancy\TenantCustomerRelation($pdo))->overlay($c,$offerContext['tenant']);
    $customerTags=[];
    if (\App\Core\DatabaseSchema::tableExists($pdo, 'customer_tags') && \App\Core\DatabaseSchema::tableExists($pdo, 'customer_tag_assignments')) {
        $stmt=$pdo->prepare('SELECT t.id,t.name,t.color,t.description,t.is_active FROM customer_tags t JOIN customer_tag_assignments a ON a.tag_id=t.id WHERE a.customer_id=:id ORDER BY t.is_active DESC,t.sort_order,t.name');
        $stmt->execute([':id'=>$id]);
        $customerTags=$stmt->fetchAll() ?: [];
    }
    $companyHierarchy = \App\Services\CustomerHierarchyService::hierarchy($pdo, $id);
    $customerRequestAccess = $offerContext!==null?null:\App\Services\CustomerAccessService::find($pdo, $id);
    $paymentDiscountTiers = $offerContext!==null?(new \App\Tenancy\TenantCustomerRelation($pdo))->tiers($offerContext['tenant'],$id):\App\Services\CustomerPaymentTermsService::discountTiers($pdo, $id);
    $numbers=[]; $contacts=[]; $addresses=[];
    if (\App\Core\DatabaseSchema::tableExists($pdo, 'customer_system_numbers')) { $stmt=$pdo->prepare("SELECT * FROM customer_system_numbers WHERE customer_id=:id AND system_code<>'SN' ORDER BY system_code"); $stmt->execute([':id'=>$id]); $numbers=$stmt->fetchAll(); }
    if (\App\Core\DatabaseSchema::tableExists($pdo, 'customer_contacts')) { $contactArchiveWhere=\App\Core\DatabaseSchema::hasColumn($pdo, 'customer_contacts','status')?" AND COALESCE(cc.status,'active')<>'archived'":''; $contactAddressJoin=\App\Core\DatabaseSchema::hasColumn($pdo, 'customer_contacts','customer_address_id')?' LEFT JOIN customer_addresses ca ON ca.id=cc.customer_address_id AND ca.customer_id=cc.customer_id AND ca.address_type="branch"':''; $contactAddressSelect=$contactAddressJoin!==''?',ca.label AS branch_label,ca.name AS branch_name,ca.city AS branch_city':',NULL AS branch_label,NULL AS branch_name,NULL AS branch_city'; $stmt=$pdo->prepare('SELECT cc.*'.$contactAddressSelect.' FROM customer_contacts cc'.$contactAddressJoin.' WHERE cc.customer_id=:id'.$contactArchiveWhere.' ORDER BY cc.is_primary DESC,cc.last_name,cc.first_name'); $stmt->execute([':id'=>$id]); $contacts=$stmt->fetchAll(); }
    if (\App\Core\DatabaseSchema::tableExists($pdo, 'customer_addresses')) { $stmt=$pdo->prepare("SELECT ca.*,cei.source_customer_number AS shippingnet_customer_number,cei.external_address_id AS shippingnet_address_number FROM customer_addresses ca LEFT JOIN customer_external_ids cei ON cei.id=(SELECT MAX(cei2.id) FROM customer_external_ids cei2 WHERE cei2.customer_address_id=ca.id AND cei2.source='shippingnet' AND cei2.is_active=1) WHERE ca.customer_id=:id ORDER BY ca.is_default DESC,ca.address_type,ca.city"); $stmt->execute([':id'=>$id]); $addresses=$stmt->fetchAll(); }
    \App\Services\VatCheckSchemaService::ensure($pdo);
    $vatChecks = [];
    if (\App\Core\DatabaseSchema::tableExists($pdo, 'customer_vat_checks')) { $stmt=$pdo->prepare('SELECT * FROM customer_vat_checks WHERE customer_id=:id ORDER BY checked_at DESC, id DESC LIMIT 50'); $stmt->execute([':id'=>$id]); $vatChecks=$stmt->fetchAll(); }

    \App\Services\LeadSchemaService::ensure($pdo);
    if($offerContext!==null){
        $scopedLeads=(new \App\Tenancy\TenantCustomerLeads($pdo))->page($offerContext['actor'],$offerContext['tenant'],$id);
        $customerLeadCount=$scopedLeads['count'];$customerLeads=$scopedLeads['rows'];
    } else {
    $leadWhere='l.customer_id=:id'.(\App\Core\DatabaseSchema::hasColumn($pdo, 'leads','deleted_at')?' AND l.deleted_at IS NULL':'');
    $leadCountStmt=$pdo->prepare('SELECT COUNT(*) FROM leads l WHERE '.$leadWhere);
    $leadCountStmt->execute([':id'=>$id]);
    $customerLeadCount=(int)($leadCountStmt->fetchColumn() ?: 0);
    $leadUserFirstNameSelect=\App\Core\DatabaseSchema::hasColumn($pdo, 'users','first_name')?',u.first_name user_first_name':',NULL user_first_name';
    $leadUserLastNameSelect=\App\Core\DatabaseSchema::hasColumn($pdo, 'users','last_name')?',u.last_name user_last_name':',NULL user_last_name';
    $leadStmt=$pdo->prepare('SELECT l.*,o.offer_number,u.name user_name'.$leadUserFirstNameSelect.$leadUserLastNameSelect.' FROM leads l LEFT JOIN offers o ON o.id=l.offer_id LEFT JOIN users u ON u.id=l.responsible_user_id WHERE '.$leadWhere.' ORDER BY COALESCE(l.start_at,l.created_at) DESC,l.id DESC LIMIT 100');
    $leadStmt->execute([':id'=>$id]);
    $customerLeads=$leadStmt->fetchAll();
    }
    $customerPresentationTemplates=[];
    if ($offerContext===null && !empty($permissions['customers.edit']) && !empty($permissions['newsletters.manage']) && \App\Core\DatabaseSchema::tableExists($pdo,'newsletter_campaign_templates')) {
        try { $customerPresentationTemplates=(new NewsletterService($pdo))->campaignTemplates('presentation'); }
        catch (Throwable $e) { error_log('Customer presentation templates load failed: '.$e->getMessage()); }
    }

    $customerOffers = [];
    $customerOfferCount = 0;
    if ($offerContext!==null) {
        $scopedOffers=(new \App\Tenancy\TenantCustomerOffers($pdo))->page($offerContext['actor'],$offerContext['tenant'],$id);
        $customerOffers=$scopedOffers['rows'];$customerOfferCount=$scopedOffers['count'];
    } elseif (\App\Core\DatabaseSchema::tableExists($pdo, 'offers')) {
        OfferCompanyService::ensureSchema($pdo);
        $offerWhere = 'o.customer_id=:id';
        if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offers', 'hidden_at')) { $offerWhere .= ' AND o.hidden_at IS NULL'; }
        $offerCountStmt = $pdo->prepare('SELECT COUNT(*) FROM offers o WHERE '.$offerWhere);
        $offerCountStmt->execute([':id'=>$id]);
        $customerOfferCount = (int)($offerCountStmt->fetchColumn() ?: 0);
        $offerOwnerSelect = \App\Core\DatabaseSchema::hasColumn($pdo, 'offers', 'created_by') ? ',owner.name AS owner_name,owner.email AS owner_email' : ',NULL AS owner_name,NULL AS owner_email';
        $offerOwnerJoin = \App\Core\DatabaseSchema::hasColumn($pdo, 'offers', 'created_by') ? ' LEFT JOIN users owner ON owner.id=o.created_by' : '';
        $offerStmt = $pdo->prepare('SELECT o.*,oc.name AS offer_company_name,oc.number_prefix AS offer_company_prefix'.$offerOwnerSelect.' FROM offers o LEFT JOIN offer_companies oc ON oc.id=o.offer_company_id'.$offerOwnerJoin.' WHERE '.$offerWhere.' ORDER BY COALESCE(o.updated_at,o.created_at) DESC,o.id DESC LIMIT 100');
        $offerStmt->execute([':id'=>$id]);
        $customerOffers = $offerStmt->fetchAll();
    }
    $customerOfferCompanies=[];
    foreach($customerOffers as $customerOffer){$companyId=(int)($customerOffer['offer_company_id']??0);if($companyId>0)$customerOfferCompanies[$companyId]=(string)($customerOffer['offer_company_name']??'');}
    asort($customerOfferCompanies,SORT_NATURAL|SORT_FLAG_CASE);
    $customerTenders = [];
    $customerTenderCount = 0;
    $customerTendersVisible = !empty($permissions['tenders.view']) && \App\Core\DatabaseSchema::tableExists($pdo, 'tenders');
    if ($customerTendersVisible && $offerContext!==null) {
        $scopedTenders=(new \App\Tenancy\TenantCustomerTenders($pdo))->page($offerContext['actor'],$offerContext['tenant'],$id);
        $customerTenderCount=$scopedTenders['count'];$customerTenders=$scopedTenders['rows'];
    } elseif ($customerTendersVisible) {
        try {
            $tenderCountStmt = $pdo->prepare('SELECT COUNT(*) FROM tenders WHERE customer_id=:id');
            $tenderCountStmt->execute([':id'=>$id]);
            $customerTenderCount = (int)($tenderCountStmt->fetchColumn() ?: 0);
            $tenderStmt = $pdo->prepare('SELECT t.*,u.name owner_name,pc.name processor_name FROM tenders t LEFT JOIN users u ON u.id=t.owner_user_id LEFT JOIN wenzel_contacts pc ON pc.id=t.processor_contact_id WHERE t.customer_id=:id ORDER BY COALESCE(t.submission_deadline,t.updated_at,t.created_at) DESC,t.id DESC LIMIT 100');
            $tenderStmt->execute([':id'=>$id]);
            $customerTenders = $tenderStmt->fetchAll() ?: [];
        } catch (Throwable $e) {
            $customerTendersVisible = false;
            $customerTenders = [];
            $customerTenderCount = 0;
            error_log('Customer tenders panel failed: '.$e->getMessage());
        }
    }
    if($offerContext!==null && $customerTendersVisible){$customerTenderStatusLabels=TenderCatalogService::statuses(false);}
    $customerCommercialCount = $customerOfferCount + $customerTenderCount;

    $customerDocumentsReady = false;
    $customerDocumentCount = 0;
    $customerDocuments = [];
    if($offerContext!==null){
        $scopedDocuments=(new \App\Tenancy\TenantCustomerDocuments($pdo))->page($offerContext['actor'],$offerContext['tenant'],$id);
        $customerDocumentsReady=true;$customerDocumentCount=$scopedDocuments['count'];
        $customerDocuments=$scopedDocuments['documents'];$customerAddressMaps=$scopedDocuments['maps'];
    } else {
    try {
        $customerDocumentsReady = CustomerDocumentService::ready($pdo);
        if ($customerDocumentsReady) {
            $documentCountStmt = $pdo->prepare('SELECT COUNT(*) FROM customer_documents WHERE customer_id=:id');
            $documentCountStmt->execute([':id'=>$id]);
            $customerDocumentCount = (int)($documentCountStmt->fetchColumn() ?: 0);
            $documentStmt = $pdo->prepare('SELECT d.*,cc.salutation contact_salutation,cc.title contact_title,cc.first_name contact_first_name,cc.last_name contact_last_name,u.name created_by_name,
                (SELECT COUNT(*) FROM customer_document_access_log l WHERE l.document_id=d.id) download_count
                FROM customer_documents d
                LEFT JOIN customer_contacts cc ON cc.id=d.customer_contact_id
                LEFT JOIN users u ON u.id=d.created_by
                WHERE d.customer_id=:id
                ORDER BY COALESCE(d.updated_at,d.created_at) DESC,d.id DESC LIMIT 100');
            $documentStmt->execute([':id'=>$id]);
            $customerDocuments = $documentStmt->fetchAll() ?: [];
        }
    } catch (Throwable $e) {
        $customerDocumentsReady = false;
        error_log('Customer documents panel failed: '.$e->getMessage());
    }

    $customerAddressMaps = (new AddressMapSnapshotService())->forCustomer($pdo, $id);
    $customerDocumentCount += count($customerAddressMaps);

    }

    $companyRelationshipCount = max(0, count((array)($companyHierarchy['group'] ?? [])) - 1);
    $customerRouteCount = 0;
    try {
        RouteDistanceService::ensureSchema($pdo);
        $routeCountStmt = $pdo->prepare('SELECT COUNT(*) FROM customer_routes WHERE customer_id=:customer_id');
        $routeCountStmt->execute([':customer_id'=>$id]);
        $customerRouteCount = (int)($routeCountStmt->fetchColumn() ?: 0);
    } catch (Throwable) {}

    $customerRevenueReady = false;
    $customerRevenueCount = 0;
    $customerRevenueTotals = [];
    $customerRevenueBySource = [];
    $customerRevenueByAddress = [];
    $customerRevenueByMonth = [];
    $customerRevenueByTeam = [];
    $customerGroupRevenueTotals = [];
    $customerExternalIds = [];
    $customerRevenueYears = [];
    $customerRevenueYear = (int)(new DateTimeImmutable('now', new DateTimeZone('Europe/Vienna')))->format('Y');
    $customerRevenueSelection = (string)$customerRevenueYear;
    $customerRevenueIsTotal = false;
    $customerRevenuePeriodLabel = (string)$customerRevenueYear;
    $customerRevenuePeriodSentence = 'Jahr '.$customerRevenueYear;
    $customerRevenueRange = ['from'=>$customerRevenueYear.'-01-01','to'=>$customerRevenueYear.'-12-31'];
    $tenantRevenue=null;
    if($offerContext!==null){
        if(!empty($permissions['revenue.view'])){
            $tenantRevenue=(new \App\Tenancy\TenantCustomerRevenue($pdo))->page($offerContext['actor'],$offerContext['tenant'],$id,$query['revenue_year']??'');
            $customerRevenueReady=$tenantRevenue['ready'];$customerRevenueCount=$tenantRevenue['count'];
            $customerRevenueTotals=['booking_count'=>$customerRevenueCount];
        }
    } elseif (!empty($permissions['revenue.view']) && RevenueReportingService::isReady($pdo)) {
        try {
            $customerRevenueReady = true;
            $groupIds = array_values(array_unique(array_filter(array_map('intval', RevenueReportingService::customerGroupIds($pdo, $id)), static fn(int $value): bool => $value > 0)));
            if (!$groupIds) { $groupIds = [$id]; }

            $yearPlaceholders = [];
            $yearParams = [];
            foreach ($groupIds as $yearIndex => $groupId) {
                $placeholder = ':customer_revenue_year_id_'.$yearIndex;
                $yearPlaceholders[] = $placeholder;
                $yearParams[$placeholder] = $groupId;
            }
            $yearStmt = $pdo->prepare('SELECT DISTINCT YEAR(period_month) AS revenue_year FROM revenue_facts WHERE customer_id IN ('.implode(',', $yearPlaceholders).') AND period_month IS NOT NULL ORDER BY revenue_year DESC');
            $yearStmt->execute($yearParams);
            $customerRevenueYears = array_values(array_filter(array_map('intval', $yearStmt->fetchAll(PDO::FETCH_COLUMN) ?: []), static fn(int $year): bool => $year >= 2000 && $year <= 2100));

            $currentRevenueYear = (int)(new DateTimeImmutable('now', new DateTimeZone('Europe/Vienna')))->format('Y');
            if (!$customerRevenueYears) { $customerRevenueYears = [$currentRevenueYear]; }
            $defaultRevenueYear = in_array($currentRevenueYear, $customerRevenueYears, true)
                ? $currentRevenueYear
                : (int)($customerRevenueYears[0] ?? $currentRevenueYear);

            if (!isset($state['customer_revenue_years']) || !is_array($state['customer_revenue_years'])) {
                $state['customer_revenue_years'] = [];
            }
            $requestedRevenueSelection = trim((string)($query['revenue_year'] ?? ''));
            $rememberedRevenueSelection = trim((string)($state['customer_revenue_years'][$id] ?? ''));
            $isValidRevenueSelection = static function (string $selection) use ($customerRevenueYears): bool {
                if ($selection === 'all') { return true; }
                return ctype_digit($selection) && in_array((int)$selection, $customerRevenueYears, true);
            };
            if ($isValidRevenueSelection($requestedRevenueSelection)) {
                $customerRevenueSelection = $requestedRevenueSelection;
            } elseif ($isValidRevenueSelection($rememberedRevenueSelection)) {
                $customerRevenueSelection = $rememberedRevenueSelection;
            } else {
                $customerRevenueSelection = (string)$defaultRevenueYear;
            }

            $customerRevenueIsTotal = $customerRevenueSelection === 'all';
            $firstRevenueYear = (int)min($customerRevenueYears);
            $lastRevenueYear = (int)max($customerRevenueYears);
            if ($customerRevenueIsTotal) {
                $customerRevenueYear = $defaultRevenueYear;
                $customerRevenueRange = ['from'=>$firstRevenueYear.'-01-01','to'=>$lastRevenueYear.'-12-31'];
                $customerRevenuePeriodLabel = $firstRevenueYear === $lastRevenueYear ? (string)$firstRevenueYear : 'Gesamt '.$firstRevenueYear.'–'.$lastRevenueYear;
                $customerRevenuePeriodSentence = $firstRevenueYear === $lastRevenueYear ? 'Jahr '.$firstRevenueYear : 'Gesamtzeitraum '.$firstRevenueYear.'–'.$lastRevenueYear;
            } else {
                $customerRevenueYear = (int)$customerRevenueSelection;
                $customerRevenueRange = ['from'=>$customerRevenueYear.'-01-01','to'=>$customerRevenueYear.'-12-31'];
                $customerRevenuePeriodLabel = (string)$customerRevenueYear;
                $customerRevenuePeriodSentence = 'Jahr '.$customerRevenueYear;
            }
            $state['customer_revenue_years'][$id] = $customerRevenueSelection;

            $revenueFilters = ['from'=>$customerRevenueRange['from'],'to'=>$customerRevenueRange['to'],'customer_id'=>$id];
            $customerRevenueTotals = RevenueReportingService::totals($pdo, $revenueFilters);
            $customerRevenueBySource = RevenueReportingService::aggregate($pdo, $revenueFilters, 'source');
            $customerRevenueByAddress = RevenueReportingService::aggregate($pdo, $revenueFilters, 'address');
            $customerRevenueByMonth = RevenueReportingService::aggregate($pdo, $revenueFilters, 'month');
            $customerRevenueByTeam = RevenueReportingService::aggregate($pdo, $revenueFilters, 'team');
            $countStmt = $pdo->prepare('SELECT COUNT(*) FROM revenue_facts WHERE customer_id=:customer_id');
            $countStmt->execute([':customer_id'=>$id]);
            $customerRevenueCount = (int)($countStmt->fetchColumn() ?: 0);
            $customerGroupRevenueTotals = RevenueReportingService::totals($pdo, ['from'=>$customerRevenueRange['from'],'to'=>$customerRevenueRange['to'],'customer_ids'=>$groupIds]);
            $externalStmt = $pdo->prepare('SELECT cei.*,ca.label AS address_label,ca.name AS address_name,ca.street AS address_street,ca.zip AS address_zip,ca.city AS address_city FROM customer_external_ids cei LEFT JOIN customer_addresses ca ON ca.id=cei.customer_address_id WHERE cei.customer_id=:customer_id AND cei.is_active=1 ORDER BY cei.source,cei.customer_address_id,COALESCE(cei.external_address_id,""),COALESCE(cei.source_customer_number,"")');
            $externalStmt->execute([':customer_id'=>$id]);
            $customerExternalIds = $externalStmt->fetchAll() ?: [];
        } catch (Throwable $e) {
            $customerRevenueReady = false;
            error_log('Customer revenue panel failed: '.$e->getMessage());
        }
    }

    $customerOfferStatusLabels = \App\Services\OfferStatusService::options($pdo);
    $customerOffers = \App\Views\OfferStatusRenderer::rows($customerOffers, $customerOfferStatusLabels);
    $customerOfferContactsError=(string)($state['customer_offer_contacts_error']??'');
    unset($state['customer_offer_contacts_error']);
    $canManageSales=$salesAllowed || (int)($c['default_sales_contact_id'] ?? 0) === 0;
    $leadStatusLabels = \App\Services\LeadCatalogService::statuses($pdo, false);
    $shippingnetMainOverview = CustomerExternalNumberService::shippingnet($pdo, $id, null);
    $shippingnetAddressStatus = [];
    try { $shippingnetAddressStatus = (new ShippingnetAddressRepository($pdo))->customerStatus($id); } catch (\PDOException) { /* Migration 311 may still be pending during rollout. */ }
    $shippingnetMainAddress = $shippingnetMainOverview;
    $customerDefaultProcessorOptions = $offerContext!==null?(new \App\Tenancy\TenantCustomerRelation($pdo))->contactOptions($offerContext['tenant'],'processor'):OfferContactRoleService::options($pdo, 'processor');
    $customerDefaultSalesOptions = $offerContext!==null?(new \App\Tenancy\TenantCustomerRelation($pdo))->contactOptions($offerContext['tenant'],'sales'):OfferContactRoleService::options($pdo, 'sales');
    $customerDefaultContactLabels = OfferContactDefaultService::customerDefaultLabels($pdo, $c);
    $customerRegionName = \App\Services\CountryRegionService::name($pdo, (int)($c['region_id'] ?? 0));
    foreach ($addresses as &$address) { $address['region_name'] = \App\Services\CountryRegionService::name($pdo, (int)($address['region_id'] ?? 0)); }
    unset($address);
    $data = get_defined_vars();
    unset($data['pdo'], $data['state']);
    return $data;
    }
}
