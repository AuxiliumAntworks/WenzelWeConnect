<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{TenantAdministrationAvailability,TenantCompanyContacts,PermissionFormContext,PermissionConflict};
use App\Services\CountryCatalogService;
use DomainException;
use InvalidArgumentException;

final class TenantCompanyContactController extends AbstractController
{
    public function index(): string
    {
        if(!TenantAdministrationAvailability::enabled()){http_response_code(404);return 'Nicht gefunden.';}
        Auth::requireLogin();Auth::requirePermission('offers.templates');header('Cache-Control: no-store');
        if(Auth::isViewAsActive()||Auth::isImpersonating()){http_response_code(403);return 'Firmendatenpflege ist im Ansichtswechsel gesperrt.';}
        $actor=(int)Auth::user()['id'];$pdo=Database::pdo();$service=new TenantCompanyContacts($pdo);
        try {
            $service->authorize($actor);
            if(!$service->ready()){http_response_code(503);return $this->render('settings/migration-required',['title'=>'Mandanten · Firmendaten','subtitle'=>'Firmendaten benötigen ein Datenbankupdate.','migration'=>'349_tenant_company_contacts.sql']);}
            $tenants=$service->tenants($actor);
            $tenant=filter_var($_GET['tenant']??($tenants[0]['id']??0),FILTER_VALIDATE_INT);
            if($tenant===false||$tenant<1)throw new InvalidArgumentException('Bitte einen Mandanten auswählen.');
            $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));$secret=$_SESSION['tenant_permission_form_key'];
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
                \csrf_check();
                foreach(['context','signature'] as $key)if(!is_string($_POST[$key]??null))throw new InvalidArgumentException('Ungültiges Formular.');
                $context=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$secret,$actor);
                if(($context['type']??null)!=='tenant_company_contact'||($context['tenant']??null)!==$tenant||!is_int($context['expected']??null))throw new DomainException('Falscher Formularmandant.');
                if(array_diff(array_keys($_POST),['_csrf','context','signature','central','branches','pdf_title','page_break_mode','company_signature','company_validity']))throw new InvalidArgumentException('Unbekannte Formularfelder.');
                $service->save($actor,$tenant,$context['expected'],$_POST);
                $this->redirect('/system/settings/tenant-company-contact?tenant='.$tenant.'&saved=1',303);
            }
            $profile=$service->load($tenant);$central=$profile['central'];$branches=$profile['branches'];
            $pdfSettings=['title'=>$profile['pdf_title'],'page_break_mode'=>$profile['page_break_mode']];
            $offerCompanies=$service->companies($tenant);
            while(count($branches)<4)$branches[]=array_fill_keys(TenantCompanyContacts::BRANCH,'');
            $branches[]=array_fill_keys(TenantCompanyContacts::BRANCH,'');
            $countryOptions=CountryCatalogService::options($pdo,false);$validityRevocationReady=\App\Services\OfferValidityRevocation::companyReady($pdo);
            $fields=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'type'=>'tenant_company_contact','expected'=>$profile['revision']],$secret);
            return $this->render('settings/company-contact',compact('tenant','tenants','profile','central','branches','pdfSettings','offerCompanies','countryOptions','fields','validityRevocationReady'));
        }catch(PermissionConflict $e){http_response_code(409);return \e($e->getMessage());}
        catch(DomainException $e){http_response_code(403);return \e($e->getMessage());}
        catch(InvalidArgumentException $e){http_response_code(422);return \e($e->getMessage());}
    }
}
