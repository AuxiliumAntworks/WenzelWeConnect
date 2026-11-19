<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{OfferReadMode,TenantLeadWriter,PermissionFormContext,PermissionConflict};
use DomainException;
use InvalidArgumentException;

final class TenantLeadFormController extends AbstractController
{
    public function create(): string { return $this->form(false); }
    public function edit(): string { return $this->form(true); }

    private function workspace(): array
    {
        Auth::requireLogin();Auth::requirePermission('customers.edit');
        header('Cache-Control: no-store');
        if(Auth::isViewAsActive()||Auth::isImpersonating())throw new DomainException('Bearbeitung ist im Ansichtswechsel gesperrt.');
        $context=\App\Tenancy\TenantCustomerRelation::context(Database::pdo());
        return [$context['actor'],$context['tenant'],$context['workspace']];
    }

    public function customers(): string
    {
        header('Content-Type: application/json; charset=utf-8');
        if(!OfferReadMode::enabled()){http_response_code(404);return '{"items":[]}';}
        try {
            [$actor,$tenant]=$this->workspace();
            $query=$_GET['q']??'';
            if(!is_string($query))throw new InvalidArgumentException('Ungültige Suche.');
            return json_encode(['items'=>(new TenantLeadWriter(Database::pdo()))->customers($actor,$tenant,$query)],JSON_THROW_ON_ERROR);
        }catch(DomainException){http_response_code(403);return '{"items":[]}';}
        catch(\RuntimeException $error){if($error->getCode()!==403)throw $error;http_response_code(403);return '{"items":[]}';}
        catch(InvalidArgumentException){http_response_code(422);return '{"items":[]}';}
    }

    public function people(): string
    {
        header('Content-Type: application/json; charset=utf-8');
        if(!OfferReadMode::enabled()){http_response_code(404);return '{"items":[]}';}
        try {
            [$actor,$tenant]=$this->workspace();
            $kind=$_GET['kind']??'';$query=$_GET['q']??'';
            $customer=filter_var($_GET['customer_id']??0,FILTER_VALIDATE_INT);
            if(!is_string($kind)||!is_string($query)||$customer===false)throw new InvalidArgumentException('Ungültige Suche.');
            return json_encode(['items'=>(new \App\Tenancy\TenantLeadPeople(Database::pdo()))->search($actor,$tenant,$kind,$customer,$query)],JSON_THROW_ON_ERROR);
        }catch(DomainException){http_response_code(403);return '{"items":[]}';}
        catch(\RuntimeException $error){if($error->getCode()!==403)throw $error;http_response_code(403);return '{"items":[]}';}
        catch(InvalidArgumentException){http_response_code(422);return '{"items":[]}';}
    }

    private function form(bool $edit): string
    {
        if(\App\Tenancy\LeadTenantMode::enabled() || !OfferReadMode::enabled()) {
            $legacy=new LeadController();
            if($edit)$legacy->edit();else $legacy->create();
            return '';
        }
        try {
            [$actor,$tenant,$revision]=$this->workspace();
            $writer=new TenantLeadWriter(Database::pdo());
            if(!$writer->allowed($actor,$tenant))throw new DomainException('Kein Schreibrecht für Leads.');
            $id=$edit?(filter_var($_GET['id']??null,FILTER_VALIDATE_INT)?:0):0;
            if($edit&&$id<1)throw new InvalidArgumentException('Lead-ID fehlt.');
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
                \csrf_check();
                if(array_diff(array_keys($_POST),['_csrf','context','signature','subject','description','entry_text','customer_id',\App\Services\LeadContactService::MARKER,\App\Services\LeadContactService::FIELD,...\App\Tenancy\TenantLeadWorkflow::FIELDS]))throw new InvalidArgumentException('Nicht unterstützte Formularfelder.');
                foreach(['context','signature','subject','description','entry_text'] as $key)if(!is_string($_POST[$key]??null))throw new InvalidArgumentException('Ungültiges Formular.');
                $context=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$_SESSION['tenant_permission_form_key']??'',$actor);
                if(($context['type']??null)!=='lead_write'||($context['tenant']??null)!==$tenant||($context['subject']??null)!==$id
                    ||!is_int($context['offer']??null)||!is_int($context['customer']??null)||!is_string($context['expected']??null)||!is_string($context['request']??null))throw new DomainException('Falscher Formularbezug.');
                if(($context['workspace']??null)!==$revision)throw new PermissionConflict('Arbeitsmandant wurde gewechselt. Bitte neu laden.');
                $customer=filter_var($_POST['customer_id']??null,FILTER_VALIDATE_INT)?:0;
                if($edit&&$customer!==$context['customer'])throw new DomainException('Kundenzuordnung darf nicht geändert werden.');
                $additionalContacts=null;
                if(\App\Services\LeadContactService::posted($_POST)&&\App\Services\LeadContactService::enabled(Database::pdo())){
                    $postedContacts=$_POST[\App\Services\LeadContactService::FIELD]??[];
                    if(!is_array($postedContacts))throw new InvalidArgumentException('Ungültige Ansprechpartner.');
                    foreach($postedContacts as $postedContact)if(!is_string($postedContact)||!ctype_digit($postedContact))throw new InvalidArgumentException('Ungültige Ansprechpartner.');
                    $additionalContacts=array_map('intval',$postedContacts);
                }
                $saved=$writer->save($actor,$tenant,$id,$customer,$context['offer'],$context['expected'],$context['request'],$_POST['subject'],$_POST['description'],array_intersect_key($_POST,array_flip(\App\Tenancy\TenantLeadWorkflow::FIELDS)),$_POST['entry_text'],$additionalContacts);
                $this->redirect('/system/leads/show?'.http_build_query(['id'=>$saved,'tenant'=>$tenant,'saved'=>1]),303);
            }
            $lead=['subject'=>'','description'=>'','customer_id'=>0,'offer_id'=>0];$expected='';$customer=null;
            if($edit) {
                $current=$writer->context($actor,$tenant,$id);
                if(!$current)throw new DomainException('Diese Lead-Bearbeitung ist noch nicht freigegeben.');
                $lead=$current['lead'];$expected=$current['expected'];
            } else {
                $lead['customer_id']=filter_var($_GET['customer_id']??0,FILTER_VALIDATE_INT)?:0;
                $lead['offer_id']=filter_var($_GET['offer_id']??0,FILTER_VALIDATE_INT)?:0;
            }
            if($lead['customer_id'])$customer=$writer->customer($actor,$tenant,(int)$lead['customer_id']);
            $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));
            $fields=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'type'=>'lead_write','subject'=>$id,
                'customer'=>(int)$lead['customer_id'],'offer'=>(int)$lead['offer_id'],'expected'=>$expected,
                'request'=>bin2hex(random_bytes(16)),'workspace'=>$revision],$_SESSION['tenant_permission_form_key']);
            $people=new \App\Tenancy\TenantLeadPeople(Database::pdo());
            $responsible=$people->search($actor,$tenant,'responsible',0,'',(int)($lead['responsible_user_id']??$actor))[0]??null;
            $responsible??=['id'=>(int)($lead['responsible_user_id']??$actor),'name'=>'Bisherige Zuständigkeit – bitte neu auswählen'];
            $contact=empty($lead['customer_contact_id'])?null:($people->search($actor,$tenant,'contact',(int)$lead['customer_id'],'',(int)$lead['customer_contact_id'])[0]??null);
            if(!$contact&&!empty($lead['customer_contact_id']))$contact=['id'=>(int)$lead['customer_contact_id'],'name'=>'Bisheriger Ansprechpartner – bitte neu auswählen oder entfernen'];
            $contactsEnabled=\App\Services\LeadContactService::enabled(Database::pdo());
            $additionalContacts=[];
            if($contactsEnabled&&$edit){
                foreach(\App\Services\LeadContactService::additionalContacts(Database::pdo(),$id,(int)$lead['customer_id']) as $row){
                    $additionalContacts[]=['id'=>(int)$row['id'],'name'=>trim((string)$row['first_name'].' '.(string)$row['last_name']),'subline'=>implode(' · ',array_filter([(string)($row['email']??''),(string)($row['phone']??''),(string)($row['mobile']??'')]))];
                }
            }
            $types=\App\Services\LeadCatalogService::types();
            $statuses=\App\Services\LeadCatalogService::statuses(Database::pdo());
            return $this->render('tenancy/lead-form',compact('edit','id','tenant','lead','customer','fields','types','statuses','responsible','contact','contactsEnabled','additionalContacts'));
        }catch(PermissionConflict $error){http_response_code(409);return \e($error->getMessage());}
        catch(DomainException $error){http_response_code(403);return \e($error->getMessage());}
        catch(\RuntimeException $error){if($error->getCode()!==403)throw $error;http_response_code(403);return \e($error->getMessage());}
        catch(InvalidArgumentException $error){http_response_code(422);return \e($error->getMessage());}
    }
}
