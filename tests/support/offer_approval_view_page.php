<?php
declare(strict_types=1);

// Synthetic render fixture: no database, session, network or business actions.
spl_autoload_register(static function(string $class):void {
    if(str_starts_with($class,'App\\'))require dirname(__DIR__,2).'/app/'.str_replace('\\','/',substr($class,4)).'.php';
});
function e(mixed $value):string {return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
function selected(mixed $a,mixed $b):string {return (string)$a===(string)$b?' selected':'';}
function checked(bool $value):string {return $value?' checked':'';}
function csrf_field():string {return '<input type="hidden" name="csrf_token" value="synthetic">';}
function alert_saved():void {}
function page_start(string $title,string $subtitle=''):void {
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><script src="/vendor/uikit/uikit.min.js" defer></script><script src="/vendor/uikit/uikit-icons.min.js" defer></script>'.(!empty($_GET['preview'])?'<script src="/assets/admin/editor-variables.js" defer></script><script src="/vendor/editorjs/editorjs.umd.js" defer></script><script src="/vendor/editorjs/header.umd.js" defer></script><script src="/vendor/editorjs/list.umd.js" defer></script><script src="/assets/admin/editorjs-init.js" defer></script>':'').'</head><body class="wc-design-system"><main class="uk-container w-container"><h1>'.e($title).'</h1><p>'.e($subtitle).'</p>';
}
function page_end():void {echo '</main></body></html>';}
parse_str($argv[1]??'',$_GET);
$status=$_GET['state']??'requested';
$id=42;
$offer=['id'=>$id,'offer_number'=>'AN-TEST-00042','title'=>'Transportangebot mit langem Projektnamen für synthetische Prüfung','customer_name'=>'Musterunternehmen Logistik und internationale Transporte GmbH','approval_status'=>$status,'approval_requested_at'=>'2026-10-01 10:30:00','approval_decided_at'=>'','approval_note'=>"Bestehender Hinweis\n<Unverändert>"];
$approvalStatus=$status;$approvalMeta=App\Services\OfferApprovalService::statusMeta($status);
$approvalContacts=[['id'=>10,'name'=>'Anna Muster','email'=>'anna@example.invalid','area_name'=>'Vertrieb','role_name'=>'Innendienst'],['id'=>20,'name'=>'Maximilian Beispiel mit langem Namen','email'=>'maximilian.beispiel@example.invalid','area_name'=>'Internationale Landverkehre','role_name'=>'Bereichsleitung']];
$approvalRows=$status==='not_requested'?[]:[['id'=>1,'approver_contact_id'=>10,'approver_name'=>'Anna Muster','approver_email'=>'anna@example.invalid','status'=>$status==='requested'?'pending':$status,'comment'=>'Historischer Kommentar','decided_at'=>$status==='requested'?null:'2026-10-01 11:15:00','decided_by_name'=>'Anna Muster']];
$approvalCounts=['total'=>count($approvalRows),'pending'=>$status==='requested'?1:0,'approved'=>$status==='approved'?1:0,'rejected'=>$status==='rejected'?1:0,'not_required'=>0];
$approvalMode=$_GET['mode']??'all';$selectedApproverIds=$approvalRows?[10]:[];
$currentApproval=empty($_GET['unassigned'])?($approvalRows[0]??null):null;
$currentUserIsSuperadmin=!empty($_GET['superadmin']);
$currentUserCanDecide=$status==='requested' && ($currentApproval!==null||$currentUserIsSuperadmin);
$fmtDateTime=static fn(mixed $date):string=>$date?date('d.m.Y H:i',strtotime((string)$date)):'—';
$logs=empty($_GET['empty'])?[['created_at'=>'2026-10-01 10:30:00','action'=>'requested','user_name'=>'Anforderer Beispiel','responsible_name'=>'Anna Muster','note'=>'Historische Rückmeldung <script>kein Script</script>']]:[];
$mailLogs=empty($_GET['empty'])?[['created_at'=>'2026-10-01 10:30:00','status'=>'sent','to_email'=>'anna@example.invalid','cc_email'=>'intern@example.invalid','subject'=>'Freigabe des Angebots','error_message'=>'']]:[];
if(!empty($_GET['empty']))$approvalContacts=[];
if(!empty($_GET['tenant'])) {
    $tenantApprovalPage=true;$currentUserIsSuperadmin=false;$currentUserIsSysadmin=!empty($_GET['sysadmin']);
    $canRequestApproval=empty($_GET['readonly']);
    $canApprove=$status==='requested' && empty($_GET['readonly']) && empty($_GET['reject_only']) && ($currentApproval!==null||$currentUserIsSysadmin);
    $canReject=$status==='requested' && empty($_GET['readonly']) && ($currentApproval!==null||$currentUserIsSysadmin);
    $canViewApprovalPdf=empty($_GET['readonly']);$canSendApprovalInternally=empty($_GET['readonly']);
    $currentUserCanDecide=$canApprove||$canReject;
    $approvalUrls=['show'=>'/system/offers/show?id=42&tenant=7','pdf'=>'/system/offers/pdf?id=42&tenant=7','internal'=>'/system/offers/send-internal-mail?id=42&tenant=7'];
    $approvalForms=[];
    foreach(['request'=>$canRequestApproval,'approve'=>$canApprove,'reject'=>$canReject] as $action=>$allowed){
        $approvalUrls[$action]='/system/offers/approval/'.$action.'?id=42&tenant=7';
        if($allowed)$approvalForms['approval.'.$action]=App\Tenancy\PermissionFormContext::sign(['actor'=>11,'tenant'=>7,'subject'=>42,'type'=>'offer_operation','action'=>'approval.'.$action,'workspace'=>'fixture','request'=>str_repeat('a',32),'expected'=>str_repeat('b',64)],'synthetic');
    }
}
require dirname(__DIR__,2).'/app/Views/offers/approval.php';
