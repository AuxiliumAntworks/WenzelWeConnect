<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\TenantAdministrationAvailability;
use App\Tenancy\{OfferActionAdministration,PermissionFormContext,PermissionConflict};
use App\Tenancy\{TenantOfferCustomerDocumentAdministration,TenantOfferCustomerDocumentRightsForm};
use App\Tenancy\{TenantOfferPriceRequestAdministration,TenantOfferPriceRequestRightsForm,TenantOfferSalesPotentialAdministration,TenantOfferSalesPotentialRightsForm};
use DomainException;
use InvalidArgumentException;
final class TenantActionController extends AbstractController
{
    public function index(): string
    {
        if(!TenantAdministrationAvailability::enabled()){http_response_code(404);return 'Nicht gefunden.';}
        Auth::requireLogin();header('Cache-Control: no-store');
        if(Auth::isViewAsActive()||Auth::isImpersonating()){http_response_code(403);return 'Rechteverwaltung ist im Ansichtswechsel gesperrt.';}
        $actor=(int)Auth::user()['id'];$_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));$secret=$_SESSION['tenant_permission_form_key'];
        $service=new OfferActionAdministration(Database::pdo());$error='';
        $documents=new TenantOfferCustomerDocumentAdministration(Database::pdo());
        $documentPanel=null;$documentFields=null;$documentError='';$documentPost=false;
        // Decision W6 (05.11.2026): price request rights in their own section and audit.
        $priceRequests=new TenantOfferPriceRequestAdministration(Database::pdo());
        $priceRequestPanel=null;$priceRequestFields=null;$priceRequestError='';$priceRequestPost=false;
        // Decision A2 (26.11.2026): sales potential rights in their own section and audit.
        $salesPotential=new TenantOfferSalesPotentialAdministration(Database::pdo());
        $salesPotentialPanel=null;$salesPotentialFields=null;$salesPotentialError='';$salesPotentialPost=false;
        $tenant=filter_var($_GET['tenant']??0,FILTER_VALIDATE_INT)?:0;$subject=filter_var($_GET['subject']??0,FILTER_VALIDATE_INT)?:0;$type=is_string($_GET['type']??null)?$_GET['type']:'';
        try {
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
                \csrf_check();
                if (isset($_POST['document_rights'])) {
                    if ($_POST['document_rights']!=='1') throw new InvalidArgumentException('Ungültiges Dokumentrechteformular.');
                    $documentPost=true;
                    $c=TenantOfferCustomerDocumentRightsForm::request($actor,$secret,$_POST);
                    $tenant=$c['tenant'];$subject=$c['subject'];$type=$c['type'];
                    if (!$documents->available()) {http_response_code(503);return 'Dokumentrechte sind derzeit nicht verfügbar.';}
                    $documents->save($actor,$tenant,$type,$subject,$c['expected'],$c['decisions']);
                    $this->redirect('/system/tenant-actions?'.http_build_query(compact('tenant','subject','type')+['document_saved'=>1]).'#document-rights',303);
                }
                if (isset($_POST['price_request_rights'])) {
                    if ($_POST['price_request_rights']!=='1') throw new InvalidArgumentException('Ungültiges Preisanfragerechteformular.');
                    $priceRequestPost=true;
                    $c=TenantOfferPriceRequestRightsForm::request($actor,$secret,$_POST);
                    $tenant=$c['tenant'];$subject=$c['subject'];$type=$c['type'];
                    if (!$priceRequests->available()) {http_response_code(503);return 'Preisanfragerechte sind derzeit nicht verfügbar.';}
                    $priceRequests->save($actor,$tenant,$type,$subject,$c['expected'],$c['decisions']);
                    $this->redirect('/system/tenant-actions?'.http_build_query(compact('tenant','subject','type')+['price_request_saved'=>1]).'#price-request-rights',303);
                }
                if (isset($_POST['sales_potential_rights'])) {
                    if ($_POST['sales_potential_rights']!=='1') throw new InvalidArgumentException('Ungültiges Umsatzpotenzialrechteformular.');
                    $salesPotentialPost=true;
                    $c=TenantOfferSalesPotentialRightsForm::request($actor,$secret,$_POST);
                    $tenant=$c['tenant'];$subject=$c['subject'];$type=$c['type'];
                    if (!$salesPotential->available()) {http_response_code(503);return 'Umsatzpotenzialrechte sind derzeit nicht verfügbar.';}
                    $salesPotential->save($actor,$tenant,$type,$subject,$c['expected'],$c['decisions']);
                    $this->redirect('/system/tenant-actions?'.http_build_query(compact('tenant','subject','type')+['sales_potential_saved'=>1]).'#sales-potential-rights',303);
                }
                if(!is_string($_POST['context']??null)||!is_string($_POST['signature']??null)||!is_array($_POST['decisions']??null))throw new InvalidArgumentException('Ungültiges Formular.');
                $c=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$secret,$actor);
                if(!in_array($c['type']??null,['effective_role','effective_user'],true)||($c['scope']??null)!=='offers')throw new DomainException('Falscher Formularbezug.');
                $tenant=$c['tenant'];$subject=$c['subject'];$type=substr($c['type'],10);
                $service->save($actor,$tenant,$type,$subject,$c['expected'],$_POST['decisions']);
                $this->redirect('/system/tenant-actions?'.http_build_query(compact('tenant','subject','type')+['saved'=>1]),303);
            }
            $panel=$service->load($actor,$tenant,$type,$subject);
        } catch(PermissionConflict $e){
            http_response_code(409);
            if ($documentPost) $documentError=$e->getMessage(); elseif ($priceRequestPost) $priceRequestError=$e->getMessage(); elseif ($salesPotentialPost) $salesPotentialError=$e->getMessage(); else $error=$e->getMessage();
            $panel=$service->load($actor,$tenant,$type,$subject);
        }
        catch(DomainException $e){http_response_code(403);return \e($e->getMessage());}
        catch(InvalidArgumentException $e){http_response_code(422);return \e($e->getMessage());}
        $fields=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'scope'=>'offers','type'=>'effective_'.$type,'subject'=>$subject,'expected'=>$panel['version']],$secret);
        if ($documents->available()) {
            try {$documentPanel=$documents->load($actor,$tenant,$type,$subject);}
            catch(DomainException $e){http_response_code(403);return \e($e->getMessage());}
            $documentFields=TenantOfferCustomerDocumentRightsForm::sign($actor,$tenant,$type,$subject,$documentPanel['version'],$secret);
        }
        if ($priceRequests->available()) {
            try {$priceRequestPanel=$priceRequests->load($actor,$tenant,$type,$subject);}
            catch(DomainException $e){http_response_code(403);return \e($e->getMessage());}
            $priceRequestFields=TenantOfferPriceRequestRightsForm::sign($actor,$tenant,$type,$subject,$priceRequestPanel['version'],$secret);
        }
        if ($salesPotential->available()) {
            try {$salesPotentialPanel=$salesPotential->load($actor,$tenant,$type,$subject);}
            catch(DomainException $e){http_response_code(403);return \e($e->getMessage());}
            $salesPotentialFields=TenantOfferSalesPotentialRightsForm::sign($actor,$tenant,$type,$subject,$salesPotentialPanel['version'],$secret);
        }
        return $this->render('tenancy/actions',compact('panel','tenant','subject','type','fields','error','documentPanel','documentFields','documentError','priceRequestPanel','priceRequestFields','priceRequestError','salesPotentialPanel','salesPotentialFields','salesPotentialError'));
    }
}
