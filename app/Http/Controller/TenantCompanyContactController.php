<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{TenantAdministrationAvailability,TenantCompanyContacts,TenantCompanyFieldError,TenantCompanyGraphics,PermissionFormContext,PermissionConflict};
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
            $newCompany=['name'=>'','prefix'=>'','scope'=>'all'];$newCompanyError=null;$submitted=null;
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
                \csrf_check();
                foreach(['context','signature'] as $key)if(!is_string($_POST[$key]??null))throw new InvalidArgumentException('Ungültiges Formular.');
                $context=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$secret,$actor);
                if(($context['type']??null)!=='tenant_company_contact'||($context['tenant']??null)!==$tenant||!is_int($context['expected']??null))throw new DomainException('Falscher Formularmandant.');
                if(array_diff(array_keys($_POST),['_csrf','context','signature','central','branches','pdf_title','page_break_mode','company_signature','company_validity','graphics','new_company']))throw new InvalidArgumentException('Unbekannte Formularfelder.');
                if(array_diff(array_keys($_FILES),['graphic_files']))throw new InvalidArgumentException('Unbekannte Formularfelder.');
                try {
                    $service->save($actor,$tenant,$context['expected'],$_POST,TenantCompanyGraphics::uploads($_FILES['graphic_files']??null));
                    $this->redirect('/system/settings/tenant-company-contact?tenant='.$tenant.'&saved=1',303);
                } catch(TenantCompanyFieldError $e) {
                    // Nutzerauftrag 16.11.2026: Fehler am Feld des neuen Unternehmens, auf der Seite bleiben, Eingaben erhalten.
                    http_response_code(422);$newCompanyError=['field'=>$e->field,'message'=>$e->getMessage()];$submitted=$_POST;
                    foreach(TenantCompanyContacts::NEW_COMPANY as $key){$v=$_POST['new_company'][$key]??'';$newCompany[$key]=is_string($v)?$v:'';}
                }
            }
            $profile=$service->load($tenant);$central=$profile['central'];$branches=$profile['branches'];
            $pdfSettings=['title'=>$profile['pdf_title'],'page_break_mode'=>$profile['page_break_mode']];
            $offerCompanies=$service->companies($tenant);
            if(is_array($submitted))[$central,$branches,$pdfSettings,$offerCompanies]=self::resubmitted($submitted,$central,$branches,$pdfSettings,$offerCompanies);
            while(count($branches)<4)$branches[]=array_fill_keys(TenantCompanyContacts::BRANCH,'');
            $branches[]=array_fill_keys(TenantCompanyContacts::BRANCH,'');
            $graphicService=new TenantCompanyGraphics($pdo);$graphicsReady=$graphicService->ready();$graphics=$graphicService->list($tenant);
            $countryOptions=CountryCatalogService::options($pdo,false);$validityRevocationReady=\App\Services\OfferValidityRevocation::companyReady($pdo);
            $fields=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'type'=>'tenant_company_contact','expected'=>$profile['revision']],$secret);
            $companyPrefixes=$service->prefixes();$companyScopes=TenantCompanyContacts::COMPANY_SCOPES;
            return $this->render('settings/company-contact',compact('tenant','tenants','profile','central','branches','pdfSettings','offerCompanies','countryOptions','fields','validityRevocationReady','graphicsReady','graphics','newCompany','newCompanyError','companyPrefixes','companyScopes'));
        }catch(PermissionConflict $e){http_response_code(409);return \e($e->getMessage());}
        catch(DomainException $e){http_response_code(403);return \e($e->getMessage());}
        catch(InvalidArgumentException $e){http_response_code(422);return \e($e->getMessage());}
    }

    /** Nicht gespeicherte Texteingaben nach einem Feldfehler wieder anzeigen (nur Zeichenketten, bekannte Schlüssel). */
    private static function resubmitted(array $post,array $central,array $branches,array $pdf,array $companies): array
    {
        $text=static fn(mixed $v): ?string => is_string($v)&&mb_check_encoding($v,'UTF-8')?$v:null;
        foreach(TenantCompanyContacts::CENTRAL as $key)if(($v=$text($post['central'][$key]??null))!==null)$central[$key]=$v;
        if(is_array($post['branches']??null)){
            $branches=[];
            foreach(array_slice($post['branches'],0,100) as $row){if(!is_array($row))continue;$clean=[];foreach(TenantCompanyContacts::BRANCH as $key)$clean[$key]=$text($row[$key]??'')??'';$branches[]=$clean;}
        }
        if(($v=$text($post['pdf_title']??null))!==null)$pdf['title']=$v;
        if(($v=$text($post['page_break_mode']??null))!==null)$pdf['page_break_mode']=$v;
        foreach($companies as &$company){
            $values=$post['company_signature'][(int)$company['id']]??null;
            if(is_array($values))foreach(TenantCompanyContacts::SIGNATURE as $key)if(($v=$text($values[$key]??null))!==null)$company['signature_'.$key]=$v;
        }
        unset($company);
        return [$central,$branches,$pdf,$companies];
    }
}
