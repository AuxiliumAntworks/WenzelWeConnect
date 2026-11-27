<?php

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\CustomerFormService;
use App\Services\CustomerShowService;
use App\Services\CustomerActionService;
use App\Services\CustomerLookupService;
use App\Services\CustomerLogoService;
use App\Services\CustomerOfferAnalysisService;
use App\Services\LoadSecuringService;

final class CustomerController extends AbstractController
{
    public function show(): string
    {
        if($m=\App\Tenancy\CustomerTenantGuard::denied('action.customers.view')){http_response_code(403);return \e($m);}
        \require_login();
        Auth::requirePermission('customers.view');

        $pdo = Database::pdo();
        $id = (int)($_GET['id'] ?? 0);
        try { $offerContext=\App\Tenancy\TenantCustomerRelation::context($pdo); }
        catch (\RuntimeException $error) { if($error->getCode()!==403)throw $error;http_response_code(403);return \e($error->getMessage()); }
        $permissions = [];
        foreach (['customers.edit', 'newsletters.manage', 'tenders.view', 'revenue.view', 'revenue.manage'] as $permission) { $permissions[$permission] = Auth::can($permission); }
        try {
            $paymentContext=(new \App\Tenancy\CustomerPaymentRequest($pdo))->resolve((int)\current_user_id(),$id,$_GET,[],$_SESSION,'GET',false,$offerContext);
            $data = (new CustomerShowService())->pageData($pdo, $id, $_GET, $_SESSION, $permissions, \App\Services\SalesAssignmentPolicy::canManage(),$offerContext,$paymentContext); }
        catch (\RuntimeException $error) { if (in_array($error->getCode(),[403,404,409],true)) { http_response_code($error->getCode()); return $error->getMessage(); } throw $error; }
        // Routen vor der Darstellung über die Kunden-ID laden.
        ob_start();
        try { \App\Views\RouteDistanceRenderer::customerSection(\App\Services\RouteDistanceService::routesForCustomer($pdo, $id, 100), $id, Auth::can('customers.edit')); $data['customerRoutesHtml'] = (string)ob_get_clean(); }
        catch (\Throwable $error) { ob_end_clean(); throw $error; }
        $data['canCreateTenantLead'] = $offerContext !== null && Auth::can('customers.edit') && (new \App\Tenancy\TenantLeadWriter($pdo))->allowed($offerContext['actor'], $offerContext['tenant']);
        $originalCount=0;
        $data['customerTenderOriginalsPanel'] = (new CustomerTenderOriginalController())->panel($id,$originalCount);
        $data['customerGeneralDocumentCount']=$data['customerDocumentCount'];
        $data['customerDocumentCount']+=$originalCount;
        $data['customerTransportPricesUrl'] = CustomerTransportPriceController::url($id,$offerContext);
        return $this->render('customers/show', $data);
    }

    public function offerAnalysis(): string
    {
        \require_login();
        Auth::requirePermission('customers.view');
        Auth::requirePermission('offers.analytics');

        return (new CustomerOfferAnalysisService())->handle();
    }

    public function edit(): string
    {
        if($m=\App\Tenancy\CustomerTenantGuard::denied('action.customers.edit')){http_response_code(403);return \e($m);}
        \require_login();
        Auth::requirePermission('customers.edit');

        return $this->form();
    }

    public function create(): string
    {
        if($m=\App\Tenancy\CustomerTenantGuard::denied('action.customers.create')){http_response_code(403);return \e($m);}
        \require_login();
        Auth::requirePermission('customers.edit');

        return $this->form();
    }

    private function form(): string
    {
        $method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if ($method === 'POST') { \csrf_check(); }
        $pdo = Database::pdo();
        $paymentContext=null; $paymentProfiles=[];
        try {
          $result=(new \App\Tenancy\TenantCustomerPaymentTerms($pdo))->locked(function() use($pdo,$method,&$tenantContext,&$tenantFormVersion,&$paymentContext,&$paymentProfiles) {
            $tenantContext=\App\Tenancy\TenantCustomerRelation::context($pdo);
            if($tenantContext!==null){
                if(($_SESSION['customer_form_tenant']??null)!==$tenantContext['tenant'])unset($_SESSION['customer_form_recovery'],$_SESSION['customer_form_newsletter_delivery_id'],$_SESSION['customer_upload_error'],$_SESSION['customer_duplicate_uid'],$_SESSION['customer_address_duplicates']);
                $_SESSION['customer_form_tenant']=$tenantContext['tenant'];
                if($method==='POST'){
                    if(!is_string($_POST['tenant_context']??null)||!is_string($_POST['tenant_signature']??null))throw new \RuntimeException('Bitte das Kundenformular neu öffnen.',403);
                    try{$signed=\App\Tenancy\PermissionFormContext::verify($_POST['tenant_context'],$_POST['tenant_signature'],$_SESSION['tenant_permission_form_key']??'',$tenantContext['actor']);}catch(\DomainException $e){throw new \RuntimeException($e->getMessage(),403);}
                    if(($signed['type']??null)!=='customer_relation'||($signed['tenant']??null)!==$tenantContext['tenant']||($signed['customer']??null)!==(int)($_GET['id']??0)||($signed['workspace']??null)!==$tenantContext['workspace']||!is_string($signed['expected']??null))throw new \RuntimeException('Arbeitsmandant oder Formularbezug hat sich geändert. Bitte neu öffnen.',409);
                    $tenantContext['expected']=$signed['expected'];
                }
            }
            $tenantFormVersion=$tenantContext!==null?($tenantContext['expected']??(new \App\Tenancy\TenantCustomerRelation($pdo))->version($tenantContext['tenant'],(int)($_GET['id']??0))):'';
            $paymentContext=(new \App\Tenancy\CustomerPaymentRequest($pdo))->resolve((int)\current_user_id(),(int)($_GET['id']??0),$_GET,$_POST,$_SESSION,$method,true,$tenantContext);
            if ($paymentContext!==null && $method==='POST') $_SESSION['customer_payment_recovery_tenant']=$paymentContext['tenant'];
            $paymentProfiles=$paymentContext!==null?(new \App\Tenancy\CustomerPaymentRequest($pdo))->profiles($paymentContext,(int)($_GET['id']??0),$_SESSION['customer_payment_form_key']):[];
            return (new CustomerFormService())->process($pdo, (int)($_GET['id'] ?? 0), $_GET, $_POST, $_FILES, $_SESSION, $method, \current_user_id(), \App\Services\SalesAssignmentPolicy::canManage(), Auth::can('newsletters.manage'), $_SERVER, $tenantContext, $paymentContext);
          });
        } catch (\RuntimeException $error) {
            if (in_array($error->getCode(),[403,404,409],true)) { http_response_code($error->getCode()); return $error->getMessage(); }
            throw $error;
        }
        if (isset($result['redirect'])) { $this->redirect($paymentContext!==null?\App\Tenancy\CustomerPaymentRequest::redirect($result['redirect'],$paymentContext['tenant']):$result['redirect']); }
        $data = $result['data'];
        $customer = $data['customer'];
        $data['paymentContext']=$paymentContext;
        $data['paymentProfiles']=$paymentProfiles;
        $data['tenantFormFields']=[];
        if($tenantContext!==null){
            $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));
            $fields=\App\Tenancy\PermissionFormContext::sign(['type'=>'customer_relation','actor'=>$tenantContext['actor'],'tenant'=>$tenantContext['tenant'],'customer'=>(int)($_GET['id']??0),'workspace'=>$tenantContext['workspace'],'expected'=>$tenantFormVersion],$_SESSION['tenant_permission_form_key']);
            $data['tenantFormFields']=['tenant_context'=>$fields['context'],'tenant_signature'=>$fields['signature']];
        }
        // Translogica-Sperre (Nutzerentscheidung 20.11.2026): Land bei verknüpften Unternehmen deaktiviert.
        $tlCountryLocked = !empty($data['tlLock']['linked']);
        $data['countrySelectHtml'] = \App\Views\CountrySelectRenderer::select(\App\Services\CountryCatalogService::options($pdo), 'country_code', (string)($customer['country_code'] ?? 'AT'), true, false, 'Alle Länder', $tlCountryLocked ? 'disabled aria-describedby="customerTlLockHint_country_code"' : '');
        $data['regionSelectHtml'] = \App\Views\CountryRegionRenderer::select(\App\Services\CountryRegionService::options($pdo), 'region_id', (string)($customer['country_code'] ?? 'AT'), (int)($customer['region_id'] ?? 0));
        return $this->render('customers/form', $data);
    }

    public function checkVat(): void
    {
        \App\Tenancy\CustomerTenantGuard::require('action.customers.edit');
        \App\Auth\Auth::requireLogin();
        \App\Auth\Auth::requirePermission('customers.edit');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { \App\Http\VatJsonResponse::send(['ok'=>false, 'valid'=>false, 'message'=>'Ungültige Anfrage.']); }
        \csrf_check();
        \App\Http\VatJsonResponse::send(\App\Services\CustomerVatCheckService::check(\App\Core\Database::pdo(), $_POST, \current_user_id()));
    }

    public function addressDuplicates(): void
    {
        \App\Tenancy\CustomerTenantGuard::require('action.customers.edit');
        \require_login();
        Auth::requirePermission('customers.edit');
        \csrf_check();
        $input = [];
        foreach (['name','legal_name','name_addition','street','street_addition','zip','city','country_code'] as $field) {
            $input[$field] = is_string($_POST[$field] ?? null) ? mb_substr($_POST[$field], 0, 255, 'UTF-8') : '';
        }
        header('Cache-Control: private, no-store');
        $matches = \App\Services\CustomerAddressDuplicateService::search(Database::pdo(), $input);
        \App\Http\VatJsonResponse::send(['ok'=>true,'matches'=>$matches,'blocked'=>\App\Services\CustomerAddressDuplicateService::hasExact($matches)]);
    }

    public function saveDefaultOfferContacts(): void
    {
        \require_login(); Auth::requirePermission('customers.edit'); \csrf_check();
        $id=(int)($_POST['customer_id']??0);
        // Decision Z1 (26.11.2026): in the tenant path the tenant's own responsibility values are saved directly.
        $tenantContext=\App\Tenancy\TenantCustomerRelation::context(Database::pdo());
        if($tenantContext!==null){
            $tenantSuffix='&tenant='.(int)$tenantContext['tenant'];
            try {
                if(\App\Auth\Auth::isViewAsActive()||\App\Auth\Auth::isImpersonating())throw new \RuntimeException('Bearbeitung ist im Ansichtswechsel gesperrt.',403);
                (new \App\Tenancy\TenantCustomerOfferContacts(Database::pdo()))->save($tenantContext,$id,$_POST,\App\Services\SalesAssignmentPolicy::canManage());
            } catch (\Throwable $error) {
                error_log('Tenant customer offer contacts save failed: '.$error->getMessage());
                $_SESSION['customer_offer_contacts_error']=in_array((int)$error->getCode(),[403,404,422],true)?$error->getMessage():'Die Zuständigkeit konnte nicht gespeichert werden. Bitte die aktiven Ansprechpartner prüfen.';
                $this->redirect('/system/customers/show?id='.$id.$tenantSuffix.'#customer-offer-contact-defaults');
            }
            $this->redirect('/system/customers/show?id='.$id.$tenantSuffix.'&saved=1#customer-offer-contact-defaults');
        }
        if(\App\Tenancy\LegacyOfferAccess::denyHttp())return;
        try {
            \App\Services\CustomerOfferContactService::save(Database::pdo(),$id,$_POST,\App\Services\SalesAssignmentPolicy::canManage(),\current_user_id());
        } catch (\Throwable $error) {
            error_log('Customer offer contacts save failed: '.$error->getMessage());
            $_SESSION['customer_offer_contacts_error']='Die Zuständigkeit konnte nicht gespeichert werden. Bitte die aktiven Ansprechpartner prüfen.';
            $this->redirect('/system/customers/show?id='.$id.'#customer-offer-contact-defaults');
        }
        $this->redirect('/system/customers/show?id='.$id.'&saved=1#customer-offer-contact-defaults');
    }

    public function generateRequestAccess(): void
    {
    require_login(); Auth::requirePermission('customers.edit'); csrf_check();
    $customerId=(int)($_POST['customer_id'] ?? 0);
    $accessAnchor=($_POST['access_type'] ?? '')==='order'?'customer-order-access':'customer-request-access';
    try {
        \App\Services\CustomerAccessConfigurationService::generate(Database::pdo(), $customerId, $_POST, \current_user_id());
        redirect('/system/customers/edit?id='.$customerId.'&access_generated=1#'.$accessAnchor);
    } catch (\Throwable $e) {
        if ($e->getCode() === 404) { http_response_code(404); exit('Kunde nicht gefunden.'); }
        $ref='REQUEST-ACCESS-'.date('Ymd-His').'-'.substr(bin2hex(random_bytes(4)),0,8);
        error_log($ref.' generate failed: '.$e->getMessage().' in '.$e->getFile().':'.$e->getLine()."\n".$e->getTraceAsString());
        redirect('/system/customers/edit?id='.$customerId.'&access_error=generate&ref='.rawurlencode($ref).'#'.$accessAnchor);
    }
    }

    public function updateRequestAccess(): void
    {
    require_login(); Auth::requirePermission('customers.edit'); csrf_check();
    $customerId=(int)($_POST['customer_id'] ?? 0);
    $accessAnchor=($_POST['access_type'] ?? '')==='order'?'customer-order-access':'customer-request-access';
    try {
        \App\Services\CustomerAccessConfigurationService::update(Database::pdo(), $customerId, $_POST, \current_user_id());
        redirect('/system/customers/edit?id='.$customerId.'&access_saved=1#'.$accessAnchor);
    } catch (\Throwable $e) {
        if ($e->getCode() === 404) { http_response_code(404); exit('Kunde nicht gefunden.'); }
        $ref='REQUEST-ACCESS-'.date('Ymd-His').'-'.substr(bin2hex(random_bytes(4)),0,8);
        error_log($ref.' update failed: '.$e->getMessage().' in '.$e->getFile().':'.$e->getLine()."\n".$e->getTraceAsString());
        redirect('/system/customers/edit?id='.$customerId.'&access_error=update&ref='.rawurlencode($ref).'#'.$accessAnchor);
    }
    }

    public function generatePriceList(): void
    {
        (new CustomerActionService())->generatePriceList();
    }

    public function activatePriceList(): void
    {
        (new CustomerActionService())->activatePriceList();
    }

    public function configureFormPriceList(): void
    {
        (new CustomerActionService())->configureFormPriceList();
    }

    public function openByPhone(): string
    {
        if($m=\App\Tenancy\CustomerTenantGuard::denied('action.customers.view')){http_response_code(403);return \e($m);}
        return (new CustomerLookupService())->openByPhone();
    }

    public function search(): string
    {
        if($m=\App\Tenancy\CustomerTenantGuard::denied('action.customers.view')){http_response_code(403);return \e($m);}
        return (new CustomerLookupService())->search();
    }

    public function logo(): never
    {
        \App\Tenancy\CustomerTenantGuard::require('action.customers.view');
        (new CustomerLogoService())->stream();
    }

    public function loadSecuringImage(): never
    {
        \App\Tenancy\CustomerTenantGuard::require('action.customers.view');
        \require_login();
        $image = LoadSecuringService::image(Database::pdo(), (int)($_GET['id'] ?? 0));
        if (!$image) {
            http_response_code(404);
            exit;
        }
        header('Content-Type: '.(string)$image['mime_type']);
        header('Content-Length: '.(string)filesize((string)$image['absolute_path']));
        header('Content-Disposition: inline; filename="'.rawurlencode((string)$image['original_name']).'"');
        readfile((string)$image['absolute_path']);
        exit;
    }

    public function index(): string
    {
        if($m=\App\Tenancy\CustomerTenantGuard::denied('action.customers.view')){http_response_code(403);return \e($m);}
        Auth::requireLogin();
        Auth::requirePermission('customers.view');
        try { $data = \App\Services\CustomerListService::data(Database::pdo(), $_GET); }
        catch (\InvalidArgumentException $error) { http_response_code(400); return \e($error->getMessage()); }
        catch (\RuntimeException $error) { if($error->getCode()!==403)throw $error; http_response_code(403); return \e($error->getMessage()); }
        return $this->render('customers/index', $data + ['canViewCreationLog'=>\current_user_is_superadmin()]);
    }

    public function export(): void
    {
        \App\Tenancy\CustomerTenantGuard::require('action.customers.export');
        Auth::requireLogin();
        Auth::requirePermission('customers.view');
        try {
            $data = \App\Services\CustomerListService::data(Database::pdo(), $_GET, true);
            $path = \App\Services\CustomerListExportService::create($data);
        } catch (\InvalidArgumentException $error) { http_response_code(400); echo \e($error->getMessage()); return; }
        catch (\RuntimeException $error) { if($error->getCode()!==403)throw $error; http_response_code(403); echo \e($error->getMessage()); return; }
        try {
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="unternehmen-'.date('Y-m-d').'.xlsx"');
            header('Content-Length: '.filesize($path));
            header('Cache-Control: private, no-store');
            header('X-Content-Type-Options: nosniff');
            readfile($path);
        } finally { unlink($path); }
    }
}
