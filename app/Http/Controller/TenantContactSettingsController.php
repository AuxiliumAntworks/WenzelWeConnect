<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\{ContactDepartmentSettingsService,TenantContactCatalogEditor,TenantContactSettingsPageData};
use App\Tenancy\{TenantContactAuthority,TenantContactEditor,TenantContactScope,TenantDepartmentContacts,PermissionFormContext,PermissionConflict};
use DomainException;
use Throwable;

final class TenantContactSettingsController extends AbstractController
{
    public function index(string $contactSection='contacts'): void
    {
        Auth::requireLogin();Auth::requirePermission('offers.blocks');
        \App\Http\OfferModuleAccess::requireReady();\App\Http\OfferBlockPrerequisites::requireBlocks();
        header('Cache-Control: no-store');
        $pdo=Database::pdo();$actor=(int)Auth::user()['id'];$authority=new TenantContactAuthority($pdo);
        $contactTenants=$authority->contexts($actor);$contactTenant=(int)($_GET['tenant']??($contactTenants[0]['id']??0));
        $contactError='';$action=(string)($_POST['action']??'');$id=(int)($_POST['id']??$_POST['contact_id']??0);$expected=(int)($_POST['revision']??0);
        try{
            $authority->require($actor,$contactTenant);
            if(Auth::isViewAsActive()||Auth::isImpersonating())throw new DomainException('Kontaktpflege ist im Ansichtswechsel gesperrt.');
            $_SESSION['tenant_contact_form_key']??=bin2hex(random_bytes(32));$secret=$_SESSION['tenant_contact_form_key'];
            $catalog=new TenantDepartmentContacts($pdo);$editor=new TenantContactEditor($pdo);
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
                \csrf_check();
                $legacyForm=!array_key_exists('context',$_POST)&&!array_key_exists('signature',$_POST);
                if($legacyForm){
                    // Forms opened before rollout always belong to the old Wenzel catalogue.
                    $legacyTenant=TenantContactScope::legacyTenant($pdo);
                    if(isset($_GET['tenant'])&&$contactTenant!==$legacyTenant)throw new DomainException('Altes Formular gehört zum Wenzel-Mandanten.');
                    $contactTenant=$legacyTenant;$authority->require($actor,$contactTenant);
                }else{
                    $context=PermissionFormContext::verify((string)($_POST['context']??''),(string)($_POST['signature']??''),$secret,$actor);
                    if(($context['type']??null)!=='contact_settings'||($context['tenant']??null)!==$contactTenant||($context['section']??null)!==$contactSection)throw new DomainException('Falscher Formularmandant.');
                }
                $action=(string)($_POST['action']??'');$id=(int)($_POST['id']??$_POST['contact_id']??0);
                $expected=$legacyForm?0:(int)($_POST['revision']??-1);
                $input=$_POST;unset($input['_legacy_mailbox']);
                if($legacyForm&&$action==='save_contact'&&$id>0){
                    $owned=TenantContactScope::requireContact($pdo,$contactTenant,$id,false);
                    $linked=$pdo->prepare('SELECT id FROM users WHERE wenzel_contact_id=? LIMIT 1');$linked->execute([$id]);
                    if($linked->fetchColumn())$input['signature_text']=$owned['tenant_signature_text'];
                }
                if($legacyForm&&in_array($action,['save_department','save_department_responsibility'],true)){
                    $department=(int)($_POST['department_id']??$id);
                    if($department>0){
                        $r=$pdo->prepare('SELECT revision FROM tenant_department_contact_settings WHERE tenant_id=? AND department_id=?');$r->execute([$contactTenant,$department]);
                        if((int)$r->fetchColumn()>0)throw new PermissionConflict('Die Zuordnung wurde seit dem Öffnen des alten Formulars geändert. Ihre Eingaben bleiben unten erhalten.');
                        if($action==='save_department_responsibility'){
                            $oldVersion=\App\Services\DepartmentResponsibilityService::version(\App\Services\DepartmentResponsibilityService::assignments($pdo),\App\Services\DepartmentAreaLeadService::configured($pdo),$department);
                            if(!hash_equals($oldVersion,(string)($_POST['version']??'')))throw new PermissionConflict('Die Zuordnung wurde zwischenzeitlich geändert.');
                        }
                        $input['version']=$catalog->version($contactTenant,$department);
                    }
                    if($action==='save_department')$input['_legacy_mailbox']=true;
                }
                match($action){
                    'save_contact'=>$editor->save($actor,$contactTenant,$id,$expected,$input,$_FILES),
                    'save_contact_responsibilities'=>$editor->responsibilities($actor,$contactTenant,$id,$expected,$input),
                    'delete_contact'=>$editor->delete($actor,$contactTenant,$id,$expected),
                    'save_department_responsibility'=>$catalog->saveLeaders($actor,$contactTenant,(int)($_POST['department_id']??0),(int)($_POST['area_id']??0),is_array($_POST['lead_contact_ids']??null)?$_POST['lead_contact_ids']:[],(string)($input['version']??'')),
                    'save_order_mail'=>$catalog->saveMailbox($actor,$contactTenant,$id,(int)($_POST['order_mail_contact_id']??0),(string)($input['version']??'')),
                    'save_department'=>ContactDepartmentSettingsService::save($pdo,$input,$contactSection,$actor,$contactTenant),
                    'save_area'=>TenantContactCatalogEditor::save($pdo,$actor,$contactTenant,'area',$_POST),
                    'save_role'=>TenantContactCatalogEditor::save($pdo,$actor,$contactTenant,'role',$_POST),
                    default=>throw new DomainException('Unbekannte Kontaktaktion.'),
                };
                $this->redirect('/system/settings/'.$contactSection.'?tenant='.$contactTenant.'&saved=1',303);
            }
            $fields=PermissionFormContext::sign(['type'=>'contact_settings','actor'=>$actor,'tenant'=>$contactTenant,'section'=>$contactSection],$secret);
        }catch(Throwable $e){
            if(!($e instanceof DomainException)&&!($e instanceof \InvalidArgumentException))error_log('Tenant contact settings: '.$e::class.' '.$e->getMessage());
            http_response_code($e instanceof PermissionConflict?409:($e instanceof DomainException?403:422));
            $contactError=$e instanceof DomainException||$e instanceof \InvalidArgumentException?$e->getMessage():'Die Kontaktdaten konnten nicht verarbeitet werden.';
            if(!isset($fields)&&isset($secret))$fields=PermissionFormContext::sign(['type'=>'contact_settings','actor'=>$actor,'tenant'=>$contactTenant,'section'=>$contactSection],$secret);
            if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'||!isset($fields)){echo \e($contactError);return;}
        }
        $query=$_GET;
        if($contactError!==''&&isset($action)){
            if($action==='save_contact'){$query['edit']='contact';$query['id']=$id;}
            elseif($action==='save_department_responsibility'){$query['edit']='department_assignment';$query['id']=(int)($_POST['department_id']??0);}
            elseif(in_array($action,['save_area','save_role'],true)){$query['edit']=$action==='save_area'?'area':'role';$query['id']=$id;}
        }
        try{$data=(new TenantContactSettingsPageData())->load($pdo,$contactTenant,$query,$contactSection);}
        catch(DomainException $e){http_response_code(403);echo \e($e->getMessage());return;}
        $contactTenantFields='';foreach($fields as $key=>$value)$contactTenantFields.='<input type="hidden" name="'.\e($key).'" value="'.\e($value).'">';
        if($contactError!==''&&($_POST['action']??'')==='save_contact'){
            foreach(['name','first_name','last_name','salutation','role_title','function_title','email','email_secondary','phone','mobile','signature_text','department_id','area_id','role_id','sort_order','signature_height_mm','signature_offset_y_mm'] as $key)if(is_string($_POST[$key]??null))$data['contactForm'][$key]=$_POST[$key];
            foreach(['is_active','is_processor','is_sales','show_on_pdf_default'] as $key)$data['contactForm'][$key]=isset($_POST[$key])?1:0;
            $data['contactForm']['revision']=$expected??-1;
            $data['contactDepartmentAssignments']=is_array($_POST['contact_departments']??null)?array_map(static fn($v)=>is_array($v)?array_map('intval',$v):[], $_POST['contact_departments']):[];
            $data['contactEditorOpen']=true;
        }
        if($contactError!==''&&($action??'')==='save_department_responsibility'){
            foreach($data['responsibilityMatrix']['hierarchy']['rows'] as &$row)if((int)$row['department']['id']===(int)$query['id']){
                $row['area_id']=(int)($_POST['area_id']??0);
                $allowed=array_column($data['responsibilityMatrix']['hierarchy']['people'],null,'id');$row['leaders']=[];
                foreach((array)($_POST['lead_contact_ids']??[]) as $leader)if(is_scalar($leader)&&isset($allowed[(int)$leader]))$row['leaders'][]=$allowed[(int)$leader]+['contact_id'=>(int)$leader];
                $row['version']=(string)($_POST['version']??'');
            }unset($row);
        }
        $data['contactQuery']=$query;
        $data['contactFailedPost']=$contactError!==''?$_POST:[];
        if($contactError!==''&&in_array($action,['save_area','save_role'],true)){
            $key=$action==='save_area'?'editArea':'editRole';
            $draft=$data[$key]?:['id'=>$id];
            foreach(['name','code','sort_order'] as $field)if(is_string($_POST[$field]??null))$draft[$field]=$_POST[$field];
            $draft['is_active']=isset($_POST['is_active'])?1:0;$data[$key]=$draft;
        }
        echo $this->render('settings/contacts',$data+compact('contactSection','contactTenant','contactTenants','contactTenantFields','contactError'));
    }
}
