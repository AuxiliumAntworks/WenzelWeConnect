<?php
declare(strict_types=1);
require __DIR__.'/../../vendor/autoload.php';
function e(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function csrf_field():string{return '<input type="hidden" name="_csrf" value="fixture-csrf">';}
function page_back_action(string $href,string $label):void{$GLOBALS['approvalBack']=App\Admin\Ui::button($label,$href,'secondary','arrow-left',['class'=>'wc-page-header__back']);}
function page_start(string $title,string $subtitle=''):void{
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><link rel="stylesheet" href="/assets/admin/company-picker.css"><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script><script src="/assets/admin/company-picker.js" defer></script></head><body class="wc-design-system"><main class="uk-container w-container"><header class="w-page-hero wc-page-header"><div class="wc-page-header__content"><div class="wc-page-header__kicker">Ausschreibungen</div><h1 class="wc-page-header__title">'.e($title).'</h1><p class="wc-page-header__subtitle">'.e($subtitle).'</p></div><div class="wc-page-header__actions">'.($GLOBALS['approvalBack']??'').'</div></header>';
}
function page_end():void{echo '</main><script>document.addEventListener("submit",event=>{if(event.defaultPrevented)return;event.preventDefault();const output=document.createElement("output");output.dataset.fixtureSubmit="1";output.textContent=JSON.stringify(Array.from(new FormData(event.target)));document.body.append(output);});</script></body></html>';}
parse_str($argv[1]??($_SERVER['QUERY_STRING']??''),$options);
$tenant=1;$id=125;
$row=['title'=>'Teilladungen_Muster_Dispo_GESAMT – Testausschreibung'];
$customer=['name'=>'Beispielunternehmen Logistik GmbH'];
$people=[['id'=>11,'name'=>'Anna Muster','subline'=>'anna@example.invalid'],['id'=>12,'name'=>'Max Beispiel','subline'=>'max@example.invalid'],['id'=>13,'name'=>'Eva Test','subline'=>'eva@example.invalid']];
if(isset($options['long'])){$row['title']=str_repeat('Lange_Ausschreibung_mit_Transportrelation_',6);$customer['name']=str_repeat('Langes Beispielunternehmen ',7);$people[0]['name']=str_repeat('LangerAnsprechpartner',9);$people[0]['subline']=str_repeat('lange.email.',12).'@example.invalid';}
$fields=['context'=>'fixture-context','signature'=>'fixture-signature'];
$forms=['request'=>$fields];$round=$submission=$resultRecord=null;$archives=[];$correctionHistory=['results'=>[],'submissions'=>[]];
$history=['count'=>0,'rows'=>[],'page'=>1,'page_size'=>10];
$state=$options['state']??'request';
if(in_array($state,['pending','approved','rejected','submit','result','archive'],true)){
    $status=in_array($state,['submit','result','archive'],true)?'approved':$state;
    $round=['id'=>8,'status'=>$status,'mode'=>'all','created_at'=>'2026-09-30 10:00:00','completed_at'=>$status==='pending'?null:'2026-09-30 11:00:00','requested_by_name'=>'Eva Test','decisions'=>[['user_id'=>11,'name'=>$people[0]['name'],'status'=>$status,'note'=>$status==='rejected'?'Bitte Preise und Laufzeiten prüfen.':'','decided_at'=>null]]];
    $forms=$status==='pending'?['approved'=>$fields,'rejected'=>$fields]:($status==='rejected'?['request'=>$fields]:[]);
    if($state==='submit')$forms['submit']=$fields;
    if(in_array($state,['result','archive'],true)){$submission=['id'=>4,'channel'=>'portal','destination'=>'Beispielportal','external_reference'=>'Beleg-123','submitted_at'=>'2026-09-30 12:00:00','submitted_by_name'=>'Eva Test','note'=>'Einreichung bestätigt'];$forms['withdraw_submission']=$fields;}
    if($state==='result')$forms['result']=$fields;
    if($state==='archive'){$resultRecord=['outcome'=>'won','external_reference'=>'Zuschlag-123','decided_at'=>'2026-09-30 13:00:00','recorded_by_name'=>'Eva Test','reason'=>'','note'=>''];$forms=['archive'=>$fields,'withdraw_result'=>$fields];}
    $history['rows']=[$round];$history['count']=1;
}
if($state==='empty')$people=[];
if($state==='reader')$forms=[];
if(isset($options['legacy'])){
    $t=$row+['customer_name'=>$customer['name']];
    $recipients=array_map(static fn(array $person):array=>['email'=>$person['subline'],'label'=>$person['name'],'source'=>'Benutzer','default'=>false],$people);
    App\Views\TenderRenderer::renderApprovalForm(compact('t','id','recipients'));
}else require __DIR__.'/../../app/Views/tenancy/tender-approval.php';
