<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use Throwable;
use DateTimeImmutable;
use DateTimeZone;

/** Owns complete section results, keeping mode-specific queries out of page assembly. */
final class CustomerDetailSections
{
    public function __construct(private PDO $pdo,private ?array $context) {}
    public function leads(int $id,array $query,array $permissions): array
    {
        $pdo=$this->pdo;$offerContext=$this->context;
    \App\Services\LeadSchemaService::ensure($pdo);
    $leadAccess=\App\Tenancy\LeadRequestContext::access($pdo);
    if($offerContext!==null && !$leadAccess){
        $scopedLeads=(new \App\Tenancy\TenantCustomerLeads($pdo))->page($offerContext['actor'],$offerContext['tenant'],$id);
        $customerLeadCount=$scopedLeads['count'];$customerLeads=$scopedLeads['rows'];
    } else {
    $leadWhere='l.customer_id=:id'.(\App\Core\DatabaseSchema::hasColumn($pdo, 'leads','deleted_at')?' AND l.deleted_at IS NULL':'');
    $leadParams=[':id'=>$id];$leadOfferJoin=$leadAccess?->offerJoin() ?? ['sql'=>'','params'=>[]];
    if($leadAccess){$scope=$leadAccess->filter();$leadWhere.=' AND '.$scope['where'];$leadParams+=$scope['params'];}
    $leadCountStmt=$pdo->prepare('SELECT COUNT(*) FROM leads l WHERE '.$leadWhere);
    $leadCountStmt->execute($leadParams);
    $customerLeadCount=(int)($leadCountStmt->fetchColumn() ?: 0);
    $leadUserFirstNameSelect=\App\Core\DatabaseSchema::hasColumn($pdo, 'users','first_name')?',u.first_name user_first_name':',NULL user_first_name';
    $leadUserLastNameSelect=\App\Core\DatabaseSchema::hasColumn($pdo, 'users','last_name')?',u.last_name user_last_name':',NULL user_last_name';
    $leadStmt=$pdo->prepare('SELECT l.*,o.offer_number,u.name user_name'.$leadUserFirstNameSelect.$leadUserLastNameSelect.' FROM leads l LEFT JOIN offers o ON o.id=l.offer_id'.$leadOfferJoin['sql'].' LEFT JOIN users u ON u.id=l.responsible_user_id WHERE '.$leadWhere.' ORDER BY COALESCE(l.start_at,l.created_at) DESC,l.id DESC LIMIT 100');
    $leadStmt->execute($leadParams+$leadOfferJoin['params']);
    $customerLeads=$leadStmt->fetchAll();if($leadAccess)$customerLeads=array_map($leadAccess->protect(...),$customerLeads);
    }
        return array_intersect_key(get_defined_vars(),array_flip(['customerLeadCount','customerLeads']));
    }
    public function offers(int $id,array $query,array $permissions): array
    {
        $pdo=$this->pdo;$offerContext=$this->context;
    $customerOffers = [];
    $customerOfferCount = 0;
    if ($offerContext!==null) {
        $scopedOffers=(new \App\Tenancy\TenantCustomerOffers($pdo))->page($offerContext['actor'],$offerContext['tenant'],$id);
        $customerOffers=$scopedOffers['rows'];$customerOfferCount=$scopedOffers['count'];
    } elseif (\App\Core\DatabaseSchema::tableExists($pdo, 'offers')) {
        OfferCompanyService::ensureSchema($pdo);
        $offerWhere = 'o.customer_id=:id';
        if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offers', 'hidden_at')) { $offerWhere .= ' AND o.hidden_at IS NULL'; }
        // Nutzerentscheidung 26.11.2026 (gesonderte Korrektur): der bisherige Weg zeigt nur Angebote des Bestandsmandanten
        // (ohne Mandant = Bestandsmandant), nie Angebote weiterer Mandanten desselben Kunden.
        $offerParams = [':id'=>$id];
        if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offers', 'tenant_id')) {
            $offerWhere .= ' AND (o.tenant_id=:legacy_tenant OR o.tenant_id IS NULL)';
            $offerParams[':legacy_tenant'] = \App\Tenancy\TenantLegacyOwner::id($pdo);
        }
        $offerCountStmt = $pdo->prepare('SELECT COUNT(*) FROM offers o WHERE '.$offerWhere);
        $offerCountStmt->execute($offerParams);
        $customerOfferCount = (int)($offerCountStmt->fetchColumn() ?: 0);
        $offerOwnerSelect = \App\Core\DatabaseSchema::hasColumn($pdo, 'offers', 'created_by') ? ',owner.name AS owner_name,owner.email AS owner_email' : ',NULL AS owner_name,NULL AS owner_email';
        $offerOwnerJoin = \App\Core\DatabaseSchema::hasColumn($pdo, 'offers', 'created_by') ? ' LEFT JOIN users owner ON owner.id=o.created_by' : '';
        $offerStmt = $pdo->prepare('SELECT o.*,c.name AS customer_name,c.main_customer_number,oc.name AS offer_company_name,oc.number_prefix AS offer_company_prefix'.$offerOwnerSelect.' FROM offers o JOIN customers c ON c.id=o.customer_id LEFT JOIN offer_companies oc ON oc.id=o.offer_company_id'.$offerOwnerJoin.' WHERE '.$offerWhere.' ORDER BY COALESCE(o.updated_at,o.created_at) DESC,o.id DESC LIMIT 100');
        $offerStmt->execute($offerParams);
        $customerOffers = $offerStmt->fetchAll();
    }
    // Gleiche Zeilenaufbereitung wie /system/offers (Nutzerauftrag 04.11.2026: beide Angebotslisten inhaltlich gleich).
    ['offers'=>$customerOffers, 'canViewOfferSalesPotential'=>$customerCanViewOfferSalesPotential] = (new OfferListRowService())->prepare($pdo, $customerOffers, $offerContext!==null ? (int)$offerContext['tenant'] : 0);
    $customerOfferCompanies=[];
    foreach($customerOffers as $customerOffer){$companyId=(int)($customerOffer['offer_company_id']??0);if($companyId>0)$customerOfferCompanies[$companyId]=(string)($customerOffer['offer_company_name']??'');}
    asort($customerOfferCompanies,SORT_NATURAL|SORT_FLAG_CASE);
    // Decision E1 (26.11.2026): actions of the offers tab by tenant right in the tenant path; legacy path unchanged.
    if ($offerContext!==null) {
        $offerResolver=new \App\Tenancy\OfferActionPermissionResolver($pdo);
        $customerOfferRights=['create'=>$offerResolver->resolve((int)$offerContext['actor'],(int)$offerContext['tenant'],'action.offers.create')->permissionGranted,
            'analytics'=>\App\Auth\Auth::can('offers.analytics') && $offerResolver->resolve((int)$offerContext['actor'],(int)$offerContext['tenant'],'action.offers.analytics.view')->permissionGranted];
    } else {
        $customerOfferRights=['create'=>true,'analytics'=>\App\Auth\Auth::can('offers.analytics')];
    }
        return array_intersect_key(get_defined_vars(),array_flip(['customerOffers','customerOfferCount','customerOfferCompanies','customerCanViewOfferSalesPotential','customerOfferRights']));
    }
    public function tenders(int $id,array $query,array $permissions): array
    {
        $pdo=$this->pdo;$offerContext=$this->context;
    $customerTenders = [];
    $customerTenderCount = 0;
    $customerTendersVisible = !empty($permissions['tenders.view']) && \App\Core\DatabaseSchema::tableExists($pdo, 'tenders');
    if ($customerTendersVisible && $offerContext!==null) {
        $scopedTenders=(new \App\Tenancy\TenantCustomerTenders($pdo))->page($offerContext['actor'],$offerContext['tenant'],$id);
        $customerTenderCount=$scopedTenders['count'];$customerTenders=$scopedTenders['rows'];
    } elseif ($customerTendersVisible) {
        try {
            // Nutzerentscheidung 26.11.2026 (gesonderte Korrektur): der bisherige Weg zeigt nur Ausschreibungen des
            // Bestandsmandanten (ohne Mandant = Bestandsmandant), nie Ausschreibungen weiterer Mandanten desselben Kunden.
            $tenderTenantSql = '';$tenderParams = [':id'=>$id];
            if (\App\Core\DatabaseSchema::hasColumn($pdo, 'tenders', 'tenant_id')) {
                $tenderTenantSql = ' AND (t.tenant_id=:legacy_tenant OR t.tenant_id IS NULL)';
                $tenderParams[':legacy_tenant'] = \App\Tenancy\TenantLegacyOwner::id($pdo);
            }
            $tenderCountStmt = $pdo->prepare('SELECT COUNT(*) FROM tenders t WHERE customer_id=:id'.$tenderTenantSql.' AND '.\App\Tenancy\TenantTenderTrash::activeSql($pdo));
            $tenderCountStmt->execute($tenderParams);
            $customerTenderCount = (int)($tenderCountStmt->fetchColumn() ?: 0);
            $tenderStmt = $pdo->prepare('SELECT t.*,u.name owner_name,pc.name processor_name FROM tenders t LEFT JOIN users u ON u.id=t.owner_user_id LEFT JOIN wenzel_contacts pc ON pc.id=t.processor_contact_id WHERE t.customer_id=:id'.$tenderTenantSql.' AND '.\App\Tenancy\TenantTenderTrash::activeSql($pdo).' ORDER BY COALESCE(t.submission_deadline,t.updated_at,t.created_at) DESC,t.id DESC LIMIT 100');
            $tenderStmt->execute($tenderParams);
            $customerTenders = $tenderStmt->fetchAll() ?: [];
        } catch (Throwable $e) {
            $customerTendersVisible = false;
            $customerTenders = [];
            $customerTenderCount = 0;
            error_log('Customer tenders panel failed: '.$e->getMessage());
        }
    }
    if($offerContext!==null && $customerTendersVisible){$customerTenderStatusLabels=TenderCatalogService::statuses(false);}
    // Decision E1 (26.11.2026): create/edit in the tenant path like the tenant tender list (global tenders.edit plus the
    // tenant write level for tenders, no view-as); previous path unchanged.
    $customerTenderCanWrite=\App\Auth\Auth::can('tenders.edit');
    if($offerContext!==null && $customerTenderCanWrite){
        $customerTenderCanWrite=!\App\Auth\Auth::isViewAsActive() && !\App\Auth\Auth::isImpersonating()
            && (new \App\Tenancy\TenantTenderWorkspace($pdo))->allowed((int)$offerContext['actor'],(int)$offerContext['tenant'],3);
    }
        return array_intersect_key(get_defined_vars(),array_flip(['customerTenders','customerTenderCount','customerTendersVisible','customerTenderStatusLabels','customerTenderCanWrite']));
    }
    public function documents(int $id,array $query,array $permissions): array
    {
        $pdo=$this->pdo;$offerContext=$this->context;
        if (\App\Tenancy\TenantCustomerDocumentMode::selected()) {
            try { \App\Tenancy\TenantCustomerDocumentReadiness::requireReady($pdo); }
            catch (\RuntimeException $error) {
                if ($error->getCode() !== 503) throw $error;
                // Keep the selected tenant boundary closed; never fall through to legacy reads.
                error_log('Customer document section unavailable: '.$error->getMessage());
                return ['customerDocumentsReady'=>false,'customerDocumentCount'=>0,'customerDocuments'=>[],'customerAddressMaps'=>[],
                    'customerDocumentTenantMode'=>true,'canCreateCustomerDocument'=>false,'canUploadCustomerDocument'=>false,
                    'customerDocumentUploadForm'=>null,'customerDocumentUnavailableMessage'=>'Der Dokumentbereich ist derzeit nicht verfügbar. Bitte die Administration kontaktieren.'];
            }
            $context=\App\Tenancy\TenantCustomerRelation::documentContext($pdo);
            $secret=$_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));
            $panel=(new \App\Tenancy\TenantCustomerDocumentPanels($pdo))->data($context,$id,null,$secret);
            $maps=(new AddressMapSnapshotService())->forCustomer($pdo,$id);
            if ($maps) {$q=$pdo->prepare('SELECT id FROM customer_address_maps WHERE customer_id=? AND tenant_id=?');$q->execute([$id,$context['tenant']]);$allowed=array_fill_keys($q->fetchAll(PDO::FETCH_COLUMN),true);$maps=array_values(array_filter($maps,static fn(array $row):bool=>isset($allowed[$row['id']])));}
            // Nutzerentscheidung D2 (26.11.2026): signed delete forms for the tenant's own maps (current version, right checked).
            if ($maps && \App\Auth\Auth::can('customers.edit') && !\App\Auth\Auth::isViewAsActive() && !\App\Auth\Auth::isImpersonating()) {
                try {
                    (new \App\Tenancy\TenantAddressMapAccess($pdo))->require((int)$context['actor'],(int)$context['tenant'],'action.address_map.delete');
                    $reader=new \App\Tenancy\TenantAddressMapReader($pdo,dirname(__DIR__,2));
                    foreach($maps as &$map){
                        $stored=$reader->find((int)$context['actor'],(int)$context['tenant'],(int)$map['id']);
                        $map['delete_form']=\App\Tenancy\TenantAddressMapForm::sign((int)$context['actor'],(int)$context['tenant'],(string)$context['workspace'],$id,(int)$map['id'],(string)$stored['version'],'delete',$secret);
                    }
                    unset($map);
                } catch (\Throwable) {}
            }
            return ['customerDocumentsReady'=>true,'customerDocumentCount'=>$panel['count']+count($maps),'customerDocuments'=>$panel['rows'],'customerAddressMaps'=>$maps,
                'customerDocumentTenantMode'=>true,'customerDocumentTenant'=>$context['tenant'],'canCreateCustomerDocument'=>$panel['create'],'canUploadCustomerDocument'=>$panel['upload'],'customerDocumentUploadForm'=>$panel['form']];
        }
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

        return array_intersect_key(get_defined_vars(),array_flip(['customerDocumentsReady','customerDocumentCount','customerDocuments','customerAddressMaps']));
    }
    /**
     * Revenue tab. Package B-II-b customer views, Teilpaket 6 (26.11.2026): the tenant path shows the full legacy scope
     * (E3: only the tenant's bookings, group = group customers' tenant bookings), one block per currency (U1, never summed
     * across currencies; legacy path unchanged as one block). U2: "Externe Nummern"/"Umsätze einlesen" in both paths with
     * the global right revenue.manage. U3: the chosen year is remembered per customer in the session ($state by reference;
     * tenant path additionally per tenant).
     */
    public function revenue(int $id,array $query,array $permissions,array &$state=[]): array
    {
        $pdo=$this->pdo;$offerContext=$this->context;
    $customerRevenueReady = false;
    $customerRevenueCount = 0;
    $customerRevenueTotals = [];
    $customerRevenueBySource = [];
    $customerRevenueByAddress = [];
    $customerRevenueByMonth = [];
    $customerRevenueByTeam = [];
    $customerGroupRevenueTotals = [];
    $customerRevenueBlocks = [];
    $customerExternalIds = [];
    $customerRevenueYears = [];
    $customerRevenueYear = (int)(new DateTimeImmutable('now', new DateTimeZone('Europe/Vienna')))->format('Y');
    $customerRevenueSelection = (string)$customerRevenueYear;
    $customerRevenueIsTotal = false;
    $customerRevenuePeriodLabel = (string)$customerRevenueYear;
    $customerRevenuePeriodSentence = 'Jahr '.$customerRevenueYear;
    $customerRevenueRange = ['from'=>$customerRevenueYear.'-01-01','to'=>$customerRevenueYear.'-12-31'];
    $customerTranslogicaRead=null;
    $revenueScope=null;
    $revenueStateBucket='customer_revenue_years';$revenueStateKey=(string)$id;
    if (!empty($permissions['revenue.view']) && RevenueReportingService::isReady($pdo)) {
        if ($offerContext !== null) {
            $revenueScope = (new \App\Tenancy\TenantCustomerRevenue($pdo))->scope((int)$offerContext['actor'], (int)$offerContext['tenant']);
            $revenueStateBucket = 'customer_revenue_years_tenant';
            $revenueStateKey = (int)$offerContext['tenant'].':'.$id;
        } elseif (\App\Tenancy\TenantRevenueAccess::allows($pdo, $legacyRevenueScope = \App\Tenancy\TenantRevenueAccess::current($pdo))) {
            $revenueScope = $legacyRevenueScope;
        }
    }
    if ($revenueScope !== null) {
        try {
            $customerRevenueReady = true;
            $revenueScopeSql = ' AND '.$revenueScope['where'];
            $groupIds = array_values(array_unique(array_filter(array_map('intval', RevenueReportingService::customerGroupIds($pdo, $id)), static fn(int $value): bool => $value > 0)));
            if (!$groupIds) { $groupIds = [$id]; }

            $yearPlaceholders = [];
            $yearParams = [];
            foreach ($groupIds as $yearIndex => $groupId) {
                $placeholder = ':customer_revenue_year_id_'.$yearIndex;
                $yearPlaceholders[] = $placeholder;
                $yearParams[$placeholder] = $groupId;
            }
            $yearStmt = $pdo->prepare('SELECT DISTINCT YEAR(period_month) AS revenue_year FROM revenue_facts rf WHERE customer_id IN ('.implode(',', $yearPlaceholders).') AND period_month IS NOT NULL'.$revenueScopeSql.' ORDER BY revenue_year DESC');
            $yearStmt->execute($yearParams + $revenueScope['params']);
            $customerRevenueYears = array_values(array_filter(array_map('intval', $yearStmt->fetchAll(PDO::FETCH_COLUMN) ?: []), static fn(int $year): bool => $year >= 2000 && $year <= 2100));

            $currentRevenueYear = (int)(new DateTimeImmutable('now', new DateTimeZone('Europe/Vienna')))->format('Y');
            if (!$customerRevenueYears) { $customerRevenueYears = [$currentRevenueYear]; }
            $defaultRevenueYear = in_array($currentRevenueYear, $customerRevenueYears, true)
                ? $currentRevenueYear
                : (int)($customerRevenueYears[0] ?? $currentRevenueYear);

            if (!isset($state[$revenueStateBucket]) || !is_array($state[$revenueStateBucket])) {
                $state[$revenueStateBucket] = [];
            }
            $requestedRevenueSelection = is_string($query['revenue_year'] ?? null) ? trim($query['revenue_year']) : '';
            $rememberedRevenueSelection = trim((string)($state[$revenueStateBucket][$revenueStateKey] ?? ''));
            $isValidRevenueSelection = static function (string $selection) use ($customerRevenueYears): bool {
                if ($selection === 'all') { return true; }
                return ctype_digit($selection) && in_array((int)$selection, $customerRevenueYears, true);
            };
            if ($isValidRevenueSelection($requestedRevenueSelection)) {
                $customerRevenueSelection = $requestedRevenueSelection === 'all' ? 'all' : (string)(int)$requestedRevenueSelection;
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
            $state[$revenueStateBucket][$revenueStateKey] = $customerRevenueSelection;

            // Legacy path: one block over all bookings as before. Tenant path: one block per currency of the company or
            // its group in the period (U1); without bookings one empty block.
            $revenueCurrencies = [null];
            if ($offerContext !== null) {
                $currencyStmt = $pdo->prepare('SELECT DISTINCT rf.currency_code FROM revenue_facts rf WHERE customer_id IN ('.implode(',', $yearPlaceholders).') AND rf.period_month>=:currency_from AND rf.period_month<=:currency_to'.$revenueScopeSql.' ORDER BY rf.currency_code');
                $currencyStmt->execute($yearParams + [':currency_from'=>$customerRevenueRange['from'], ':currency_to'=>$customerRevenueRange['to']] + $revenueScope['params']);
                $codes = array_values(array_filter(array_map('strval', $currencyStmt->fetchAll(PDO::FETCH_COLUMN) ?: []), static fn(string $code): bool => $code !== ''));
                if ($codes) { $revenueCurrencies = $codes; }
            }
            foreach ($revenueCurrencies as $revenueCurrency) {
                $revenueFilters = ['from'=>$customerRevenueRange['from'],'to'=>$customerRevenueRange['to'],'customer_id'=>$id,'tenant_scope'=>$revenueScope];
                if ($revenueCurrency !== null) { $revenueFilters['currency_code'] = $revenueCurrency; }
                $groupFilters = ['from'=>$customerRevenueRange['from'],'to'=>$customerRevenueRange['to'],'customer_ids'=>$groupIds,'tenant_scope'=>$revenueScope];
                if ($revenueCurrency !== null) { $groupFilters['currency_code'] = $revenueCurrency; }
                $customerRevenueBlocks[] = [
                    'currency'=>$revenueCurrency,
                    'totals'=>RevenueReportingService::totals($pdo, $revenueFilters),
                    'by_source'=>RevenueReportingService::aggregate($pdo, $revenueFilters, 'source'),
                    'by_address'=>RevenueReportingService::aggregate($pdo, $revenueFilters, 'address'),
                    'by_month'=>RevenueReportingService::aggregate($pdo, $revenueFilters, 'month'),
                    'by_team'=>RevenueReportingService::aggregate($pdo, $revenueFilters, 'team'),
                    'group_totals'=>RevenueReportingService::totals($pdo, $groupFilters),
                ];
            }
            $firstRevenueBlock = $customerRevenueBlocks[0];
            $customerRevenueTotals = $firstRevenueBlock['totals'];
            $customerRevenueBySource = $firstRevenueBlock['by_source'];
            $customerRevenueByAddress = $firstRevenueBlock['by_address'];
            $customerRevenueByMonth = $firstRevenueBlock['by_month'];
            $customerRevenueByTeam = $firstRevenueBlock['by_team'];
            $customerGroupRevenueTotals = $firstRevenueBlock['group_totals'];
            $countStmt = $pdo->prepare('SELECT COUNT(*) FROM revenue_facts rf WHERE customer_id=:customer_id'.$revenueScopeSql);
            $countStmt->execute([':customer_id'=>$id] + $revenueScope['params']);
            $customerRevenueCount = (int)($countStmt->fetchColumn() ?: 0);
            $externalStmt = $pdo->prepare('SELECT cei.*,ca.label AS address_label,ca.name AS address_name,ca.street AS address_street,ca.zip AS address_zip,ca.city AS address_city FROM customer_external_ids cei LEFT JOIN customer_addresses ca ON ca.id=cei.customer_address_id WHERE cei.customer_id=:customer_id AND cei.is_active=1 ORDER BY cei.source,cei.customer_address_id,COALESCE(cei.external_address_id,""),COALESCE(cei.source_customer_number,"")');
            $externalStmt->execute([':customer_id'=>$id]);
            $customerExternalIds = $externalStmt->fetchAll() ?: [];
            // „Umsätze einlesen“ (Nutzerentscheidung 20.11.2026): Stand des Translogica-Umsatzimports für dieses Unternehmen.
            if (!empty($permissions['revenue.manage']) && \App\Services\TranslogicaRevenueSync::enabled()) {
                $translogicaRevenue = new \App\Services\TranslogicaRevenueSync($pdo);
                if ($translogicaRevenue->ready()) { $customerTranslogicaRead = $translogicaRevenue->customerStatus($id); }
            }
        } catch (Throwable $e) {
            $customerRevenueReady = false;
            error_log('Customer revenue panel failed: '.$e->getMessage());
        }
    }

        return array_intersect_key(get_defined_vars(),array_flip(['customerRevenueReady','customerRevenueCount','customerRevenueTotals','customerRevenueBySource','customerRevenueByAddress','customerRevenueByMonth','customerRevenueByTeam','customerGroupRevenueTotals','customerRevenueBlocks','customerExternalIds','customerRevenueYears','customerRevenueYear','customerRevenueSelection','customerRevenueIsTotal','customerRevenuePeriodLabel','customerRevenuePeriodSentence','customerRevenueRange','customerTranslogicaRead']));
    }
}
