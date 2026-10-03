<?php
declare(strict_types=1);
require __DIR__.'/../../vendor/autoload.php';
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\')){ $file=dirname(__DIR__,2).'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($file))require $file; }}, true, true);
function e(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function csrf_field():string{return '<input type="hidden" name="_csrf" value="fixture-csrf">';}
function page_back_action(string $href,string $label):void{$GLOBALS['approvalBack']=App\Admin\Ui::button($label,$href,'secondary','arrow-left',['class'=>'wc-page-header__back']);}
function page_start(string $title,string $subtitle=''):void{
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><link rel="stylesheet" href="/assets/admin/company-picker.css"><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script><script src="/assets/admin/company-picker.js" defer></script></head><body class="wc-design-system"><main class="uk-container w-container"><header class="w-page-hero wc-page-header"><div class="wc-page-header__content"><div class="wc-page-header__kicker">Ausschreibungen</div><h1 class="wc-page-header__title">'.e($title).'</h1><p class="wc-page-header__subtitle">'.e($subtitle).'</p></div><div class="wc-page-header__actions">'.($GLOBALS['approvalBack']??'').'</div></header>';
}
function page_end():void{echo '</main><script>document.addEventListener("submit",event=>{if(event.defaultPrevented)return;event.preventDefault();const output=document.createElement("output");output.dataset.fixtureSubmit="1";output.textContent=JSON.stringify(Array.from(new FormData(event.target)));document.body.append(output);});</script></body></html>';}
parse_str($argv[1]??($_SERVER['QUERY_STRING']??''),$options);
$roundReasonOptions=array_column(App\Services\TenderRoundReasonService::defaults(),'name','code');
$tenant=1;$id=125;$canWrite=true;
$row=['title'=>'Teilladungen_Muster_Dispo_GESAMT – Testausschreibung'];
$customer=['name'=>'Beispielunternehmen Logistik GmbH'];
$people=[['id'=>11,'name'=>'Anna Muster','subline'=>'anna@example.invalid'],['id'=>12,'name'=>'Max Beispiel','subline'=>'max@example.invalid'],['id'=>13,'name'=>'Eva Test','subline'=>'eva@example.invalid']];
if(isset($options['long'])){$row['title']=str_repeat('Lange_Ausschreibung_mit_Transportrelation_',6);$customer['name']=str_repeat('Langes Beispielunternehmen ',7);$people[0]['name']=str_repeat('LangerAnsprechpartner',9);$people[0]['subline']=str_repeat('lange.email.',12).'@example.invalid';}
$fields=['context'=>'fixture-context','signature'=>'fixture-signature'];
$forms=['request'=>$fields];$round=$submission=$resultRecord=null;$archives=[];$correctionHistory=['results'=>[],'submissions'=>[]];
$history=['count'=>0,'rows'=>[],'page'=>1,'page_size'=>10];
$state=$options['state']??'request';
if(in_array($state,['pending','approved','rejected','submit','result','archive','reopen','withdrawn'],true)){
    $status=in_array($state,['submit','result','archive','reopen','withdrawn'],true)?'approved':$state;
    $round=['id'=>8,'status'=>$status,'mode'=>'all','created_at'=>'2026-09-30 10:00:00','completed_at'=>$status==='pending'?null:'2026-09-30 11:00:00','requested_by_name'=>'Eva Test','decisions'=>[['user_id'=>11,'name'=>$people[0]['name'],'status'=>$status,'note'=>$status==='rejected'?'Bitte Preise und Laufzeiten prüfen.':'','decided_at'=>null]]];
    $forms=$status==='pending'?['approved'=>$fields,'rejected'=>$fields]:($status==='rejected'?['request'=>$fields]:[]);
    if($state==='submit')$forms['submit']=$fields;
    if(in_array($state,['result','archive'],true)){$submission=['id'=>4,'channel'=>'portal','destination'=>'Beispielportal','external_reference'=>'Beleg-123','submitted_at'=>'2026-09-30 12:00:00','submitted_by_name'=>'Eva Test','note'=>'Einreichung bestätigt'];$forms['withdraw_submission']=$fields;}
    if($state==='result')$forms['result']=$fields;
    if($state==='archive'){$resultRecord=['outcome'=>'won','external_reference'=>'Zuschlag-123','decided_at'=>'2026-09-30 13:00:00','recorded_by_name'=>'Eva Test','reason'=>'','note'=>''];$forms=['archive'=>$fields,'withdraw_result'=>$fields];}
    if($state==='reopen')$forms['reopen']=$fields;
    if($state==='withdrawn'){$round['status']='withdrawn';$round['reopened']=['reason'=>'Erneute Bearbeitung der synthetischen Ausschreibung.','actor_name'=>'Eva Test','occurred_at'=>'2026-10-01 10:00:00'];$forms=['request'=>$fields];}
    $history['rows']=[$round];$history['count']=1;
}
if($state==='empty')$people=[];
if($state==='reader')$forms=[];
$canEdit=in_array($state,['request','empty','rejected','withdrawn'],true);
$workflow=['status'=>$round?'Zur Freigabe gesendet':'Entwurf','approval'=>$round?(['pending'=>'Freigabe ausstehend','approved'=>'Intern freigegeben','rejected'=>'Abgelehnt','withdrawn'=>'Zur Bearbeitung geöffnet'][$round['status']]):'Keine Freigaberunde vorhanden','legacy'=>false,'legacy_sent'=>null,'submission'=>$submission?'Abgabe dokumentiert':'Keine Abgabe dokumentiert','series'=>['root_id'=>$id,'latest_id'=>$id,'rows'=>[['id'=>$id,'number'=>1,'title'=>$row['title'],'status_code'=>'draft','submission_deadline'=>null,'reason'=>'']]]];
if($state==='legacy_status'){$forms=['reopen'=>$fields];$workflow['legacy']=true;$workflow['status']='Altstatus: Zur Freigabe gesendet';}
if($state==='pending_reopen'){$round=['id'=>8,'status'=>'pending','mode'=>'all','created_at'=>'2026-09-30 10:00:00','decisions'=>[]];$forms=['reopen'=>$fields];$workflow['approval']='Freigabe ausstehend';}
if($state==='new_round'){$forms=['new_round'=>$fields];$workflow['series']['rows']=[['id'=>124,'number'=>1,'title'=>$row['title'],'status_code'=>'submitted','submission_deadline'=>'2026-10-01 18:00:00','reason'=>''],['id'=>$id,'number'=>2,'title'=>$row['title'],'status_code'=>'draft','submission_deadline'=>'2026-11-01 18:00:00','reason'=>'Kunde bittet um eine neue Preisrunde']];}
$portalUrl='https://example.invalid/tender';
$approvalRequired=$state==='required';
$workflowDocuments=[];
foreach(['original','working','final'] as $group)$workflowDocuments[]=['id'=>20+count($workflowDocuments),'document_group'=>$group,'original_name'=>$group.'-Unterlagen.pdf','version_no'=>1,'successor_id'=>null,'created_at'=>'2026-10-01 12:00:00'];
if($state==='no_documents')$workflowDocuments=[];
if($state==='working_only')$workflowDocuments=array_values(array_filter($workflowDocuments,fn($d)=>$d['document_group']!=='final'));
$hasReviewDocuments=(bool)array_filter($workflowDocuments,fn($d)=>in_array($d['document_group'],['working','final'],true));
if($hasReviewDocuments&&isset($forms['request'])&&(!$round||$round['status']==='withdrawn'))$forms['confirm_no_approval']=$fields;
if($state==='confirmed'){$round=['id'=>9,'status'=>'prepared','mode'=>'none','created_at'=>'2026-10-01 12:00:00','decisions'=>[]];$forms=['submit'=>$fields];}
if(isset($options['without_metadata'])){if($submission){$submission['destination']='';$submission['external_reference']='';}if($resultRecord)$resultRecord['external_reference']='';}
if(isset($options['corrections'])){
    $correctionHistory['results'][]=['outcome'=>'lost','withdrawn_at'=>'2026-10-01 14:00:00','withdrawal_reason'=>'Synthetische Ergebniskorrektur','withdrawn_by_name'=>'Eva Test'];
    $correctionHistory['submissions'][]=['submitted_at'=>'2026-09-30 12:00:00','external_reference'=>'Korrekturbeleg','withdrawn_at'=>'2026-10-01 13:00:00','withdrawal_reason'=>'Synthetische Abgabekorrektur','withdrawn_by_name'=>'Eva Test'];
}
if(isset($options['step'])){$embedded=true;$guideStep=(int)$options['step'];page_start('Ausschreibung',(string)$row['title']);}
if(isset($options['submission_tabs'])){
    $embedded=true;$guideStep=7;
    $selectedPortal=isset($options['no_portal'])?null:['name'=>isset($options['long'])?str_repeat('Langes Kundenportal ',8):'Gewähltes Testportal','url'=>'https://portal.example.invalid'];
    if(isset($options['no_portal']))$portalUrl='';
    if(isset($options['unsafe_portal']))$portalUrl='javascript:alert(1)';
    $portalData=['tender_link'=>$portalUrl,'portal_username'=>isset($options['long'])?str_repeat('langer.benutzername.',12):'muster-benutzer','has_password'=>!isset($options['no_portal'])];
    if($state!=='reader')$forms['save_portal']=$fields;
    $approvalForms=$forms;
    $recipients=isset($options['empty_recipients'])?[]:$people;
    $forms=in_array($state,['submit','confirmed','approved'],true)?['send'=>$fields]:[];
    $deliveries=[];
    $deliveryDocuments=[['id'=>22,'original_name'=>isset($options['long'])?str_repeat('Langer_Dateiname_',12).'.pdf':'Ergebnisunterlagen.pdf','version_no'=>2],['id'=>23,'original_name'=>'Preisliste.xlsx','version_no'=>1]];
    if(isset($options['revoked'])&&$state==='result')$forms['send']=$fields;
    ob_start();require __DIR__.'/../../app/Views/tenancy/tender-delivery.php';$submissionContent['delivery']=ob_get_clean();
    $forms=in_array($state,['submit','confirmed','approved'],true)?['create'=>$fields]:[];
    $links=[];$createdUrl=isset($options['created'])?'https://example.invalid/tender/synthetic-only-link':null;
    ob_start();require __DIR__.'/../../app/Views/tenancy/tender-public-links.php';$submissionContent['links']=ob_get_clean();
    $forms=$approvalForms;
}
if(isset($options['legacy'])){
    $t=$row+['customer_name'=>$customer['name']];
    $recipients=array_map(static fn(array $person):array=>['email'=>$person['subline'],'label'=>$person['name'],'source'=>'Benutzer','default'=>false],$people);
    App\Views\TenderRenderer::renderApprovalForm(compact('t','id','recipients'));
}else require __DIR__.'/../../app/Views/tenancy/tender-approval.php';

if(!empty($embedded))page_end();
