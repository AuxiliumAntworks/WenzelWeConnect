<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use Throwable;
use DateTimeImmutable;
use DateTimeZone;

final class CustomerShowService
{
    public function pageData(PDO $pdo, int $id, array $query, array &$state, array $permissions, bool $salesAllowed, ?array $offerContext=null, ?array $paymentContext=null): array
    {
    $sections=new CustomerDetailSections($pdo,$offerContext);
    try { \App\Services\OfferContactSchemaService::ensureCustomerDefaults($pdo); } catch (Throwable $e) { error_log('Customer default offer contacts show init failed: '.$e->getMessage()); }
    try { \App\Services\CustomerPaymentTermsService::ensureSchema($pdo); } catch (Throwable $e) { error_log('Customer payment terms show init failed: '.$e->getMessage()); }
    try { \App\Services\CustomerHierarchySchemaService::ensure($pdo); } catch (Throwable $e) { error_log('Customer company hierarchy show init failed: '.$e->getMessage()); }
    try { \App\Services\CustomerAddressSchemaService::ensure($pdo); } catch (Throwable $e) { error_log('Customer addresses show init failed: '.$e->getMessage()); }
    try { \App\Services\CustomerAccessSchemaService::ensure($pdo); } catch (Throwable $e) { error_log('Customer request access show init failed: '.$e->getMessage()); }
    try { $loadSecuringProfile = LoadSecuringService::customerProfile($pdo, $id); } catch (Throwable $e) { $loadSecuringProfile=['text'=>'','images'=>[]]; error_log('Customer load securing show failed: '.$e->getMessage()); }
    $stmt=$pdo->prepare('SELECT * FROM customers WHERE id=:id'); $stmt->execute([':id'=>$id]); $c=$stmt->fetch(); if(!$c){throw new \RuntimeException('Kunde nicht gefunden.', 404);}
    if($offerContext!==null)$c=(new \App\Tenancy\TenantCustomerRelation($pdo))->overlay($c,$offerContext['tenant']);
    $customerTypeLabel = CustomerTypeService::label($c['customer_type_code'] ?? null, $pdo);
    $customerTags=[];
    if (\App\Core\DatabaseSchema::tableExists($pdo, 'customer_tags') && \App\Core\DatabaseSchema::tableExists($pdo, 'customer_tag_assignments')) {
        $stmt=$pdo->prepare('SELECT t.id,t.name,t.color,t.description,t.is_active FROM customer_tags t JOIN customer_tag_assignments a ON a.tag_id=t.id WHERE a.customer_id=:id ORDER BY t.is_active DESC,t.sort_order,t.name');
        $stmt->execute([':id'=>$id]);
        $customerTags=$stmt->fetchAll() ?: [];
    }
    $companyHierarchy = \App\Services\CustomerHierarchyService::hierarchy($pdo, $id);
    $customerRequestAccess = $offerContext!==null?null:\App\Services\CustomerAccessService::find($pdo, $id);
    $paymentDiscountTiers = $paymentContext!==null?[]:($offerContext!==null?(new \App\Tenancy\TenantCustomerRelation($pdo))->tiers($offerContext['tenant'],$id):\App\Services\CustomerPaymentTermsService::discountTiers($pdo, $id));
    if ($paymentContext!==null) {
        $paymentProfile=(new \App\Tenancy\TenantCustomerPaymentTerms($pdo))->read($paymentContext['tenant'],$id);
        $c['payment_terms_days']=$paymentProfile['payment_terms_days'];
        $c['invoice_cycle']=$paymentProfile['invoice_cycle'];
        $paymentDiscountTiers=$paymentProfile['tiers'];
    }
    $numbers=[]; $contacts=[]; $addresses=[];
    if (\App\Core\DatabaseSchema::tableExists($pdo, 'customer_system_numbers')) { $stmt=$pdo->prepare("SELECT * FROM customer_system_numbers WHERE customer_id=:id AND system_code<>'SN' ORDER BY system_code"); $stmt->execute([':id'=>$id]); $numbers=$stmt->fetchAll(); }
    if (\App\Core\DatabaseSchema::tableExists($pdo, 'customer_contacts')) { $contactArchiveWhere=\App\Core\DatabaseSchema::hasColumn($pdo, 'customer_contacts','status')?" AND COALESCE(cc.status,'active')<>'archived'":''; $contactAddressJoin=\App\Core\DatabaseSchema::hasColumn($pdo, 'customer_contacts','customer_address_id')?' LEFT JOIN customer_addresses ca ON ca.id=cc.customer_address_id AND ca.customer_id=cc.customer_id AND ca.address_type="branch"':''; $contactAddressSelect=$contactAddressJoin!==''?',ca.label AS branch_label,ca.name AS branch_name,ca.city AS branch_city':',NULL AS branch_label,NULL AS branch_name,NULL AS branch_city'; $stmt=$pdo->prepare('SELECT cc.*'.$contactAddressSelect.' FROM customer_contacts cc'.$contactAddressJoin.' WHERE cc.customer_id=:id'.$contactArchiveWhere.' ORDER BY cc.is_primary DESC,cc.last_name,cc.first_name'); $stmt->execute([':id'=>$id]); $contacts=$stmt->fetchAll(); }
    if (\App\Core\DatabaseSchema::tableExists($pdo, 'customer_addresses')) { $stmt=$pdo->prepare("SELECT ca.*,cei.source_customer_number AS shippingnet_customer_number,cei.external_address_id AS shippingnet_address_number FROM customer_addresses ca LEFT JOIN customer_external_ids cei ON cei.id=(SELECT MAX(cei2.id) FROM customer_external_ids cei2 WHERE cei2.customer_address_id=ca.id AND cei2.source='shippingnet' AND cei2.is_active=1) WHERE ca.customer_id=:id ORDER BY ca.is_default DESC,ca.address_type,ca.city"); $stmt->execute([':id'=>$id]); $addresses=$stmt->fetchAll(); }
    \App\Services\VatCheckSchemaService::ensure($pdo);
    $vatChecks = [];
    if (\App\Core\DatabaseSchema::tableExists($pdo, 'customer_vat_checks')) { $stmt=$pdo->prepare('SELECT * FROM customer_vat_checks WHERE customer_id=:id ORDER BY checked_at DESC, id DESC LIMIT 50'); $stmt->execute([':id'=>$id]); $vatChecks=$stmt->fetchAll(); }

    extract($sections->leads($id,$query,$permissions));
    $customerPresentationTemplates=[];
    $customerPresentationFields='';
    $customerPresentationTemplateUrl='/system/newsletters/templates/create?category=presentation';
    if (($offerContext===null || \App\Tenancy\LeadTenantMode::enabled()) && !empty($permissions['customers.edit']) && !empty($permissions['newsletters.manage']) && \App\Core\DatabaseSchema::tableExists($pdo,'newsletter_campaign_templates')) {
        try {
            $presentations=NewsletterService::forRequest($pdo);
            $presentationAccess=$presentations->requestContext();
            $customerPresentationTemplates=$presentations->campaignTemplates('presentation');
            $customerPresentationFields=\App\Views\NewsletterViewState::fields($presentations->tenantScope()?->formFields()??[]).($presentationAccess?\App\Tenancy\LeadRequestContext::fieldsFor($presentationAccess):'');
            $customerPresentationTemplateUrl=LeadNewsletterNavigation::url($customerPresentationTemplateUrl,$presentationAccess);
        }
        catch (Throwable $e) { error_log('Customer presentation templates load failed: '.$e->getMessage()); }
    }

    extract($sections->offers($id,$query,$permissions));
    extract($sections->tenders($id,$query,$permissions));
    $customerCommercialCount = $customerOfferCount + $customerTenderCount;

    extract($sections->documents($id,$query,$permissions));
    $companyRelationshipCount = max(0, count((array)($companyHierarchy['group'] ?? [])) - 1);
    $customerRouteCount = 0;
    try {
        RouteDistanceService::ensureSchema($pdo);
        $routeCountStmt = $pdo->prepare('SELECT COUNT(*) FROM customer_routes WHERE customer_id=:customer_id');
        $routeCountStmt->execute([':customer_id'=>$id]);
        $customerRouteCount = (int)($routeCountStmt->fetchColumn() ?: 0);
    } catch (Throwable) {}

    extract($sections->revenue($id,$query,$permissions,$state));
    $customerOfferStatusLabels = \App\Services\OfferStatusService::options($pdo);
    $customerOffers = \App\Views\OfferStatusRenderer::rows($customerOffers, $customerOfferStatusLabels, \App\Services\OfferStatusColorService::load($pdo));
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
    $customerTenantSalesContacts = CustomerTenantSalesContactsService::forCustomer($pdo, $id);
    $customerRegionName = \App\Services\CountryRegionService::name($pdo, (int)($c['region_id'] ?? 0));
    foreach ($addresses as &$address) { $address['region_name'] = \App\Services\CountryRegionService::name($pdo, (int)($address['region_id'] ?? 0)); }
    unset($address);
    // TL-Kundennummer je Mandant für die Systemnummern-Übersicht (Nutzerentscheidung 19.11.2026, Migration 527).
    $tlTenantNumbersOverview = [];
    $tlTenantNumberService = new TranslogicaTenantNumbers($pdo);
    if ($tlTenantNumberService->enabled()) {
        $tlTenantNames = $tlTenantNumberService->tenants();
        foreach ($tlTenantNumberService->load($id, null) as $tlTenantId => $tlRow) {
            if ($tlRow['source_customer_number'] !== '') $tlTenantNumbersOverview[$tlTenantNames[$tlTenantId] ?? ('Mandant '.$tlTenantId)] = $tlRow['source_customer_number'];
        }
    }
    $data = get_defined_vars();
    unset($data['pdo'], $data['state']);
    return $data;
    }
}
