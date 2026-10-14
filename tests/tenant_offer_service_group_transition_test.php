<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\'))require dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';});
use App\Tenancy\TenantOfferServiceGroupFormContext as Context;
use App\Tenancy\PermissionFormContext;
use App\Tenancy\TenantOfferServiceGroupDraft as Draft;
use App\Views\OfferServiceGroupForms as Forms;
function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function denied(callable $fn):void{try{$fn();}catch(DomainException $e){return;}throw new RuntimeException('Expected rejection');}
$secret=str_repeat('s',64);$revision=str_repeat('a',64);
$claims=['type'=>'offer_service_groups','actor'=>1,'tenant'=>2,'subject'=>9,'workspace'=>'w','expected'=>$revision,'expires'=>time()-7200];
$signed=PermissionFormContext::sign($claims,$secret);
$input=['offer_id'=>'9','revision'=>$revision,'action'=>'create','tenant_context'=>$signed['context'],'tenant_signature'=>$signed['signature']];
denied(fn()=>Context::verify($input,$secret,1));
$accepted=Context::verifyForSubmission($input,$secret,1);
foreach(['actor','tenant','subject','workspace','expected'] as $key)check($accepted[$key]===$claims[$key],'Renewal altered '.$key);
foreach(['actor'=>2,'tenant'=>'2','subject'=>'9','workspace'=>'','expected'=>'bad','type'=>'other','expires'=>'1'] as $key=>$value){
 $bad=PermissionFormContext::sign(array_replace($claims,[$key=>$value]),$secret);
 denied(fn()=>Context::verifyForSubmission(array_replace($input,['tenant_context'=>$bad['context'],'tenant_signature'=>$bad['signature']]),$secret,1));
}
foreach([['tenant_context'=>null],['tenant_signature'=>''],['tenant_context'=>str_repeat('x',2049)],['offer_id'=>'10'],['revision'=>str_repeat('b',64)]] as $bad)denied(fn()=>Context::verifyForSubmission(array_replace($input,$bad),$secret,1));
$unsigned=array_diff_key($input,array_flip(['tenant_context','tenant_signature']));
check(Context::verifyForSubmission($unsigned,'',1)===['subject'=>9,'expected'=>$revision],'Legacy form not bound to original version');
foreach([['offer_id'=>'09'],['offer_id'=>'-1'],['offer_id'=>'9x'],['offer_id'=>'9223372036854775808'],['revision'=>''],['action'=>[]],['tenant_signature'=>''],['tenant_context'=>'']] as $bad)denied(fn()=>Context::verifyForSubmission(array_replace($unsigned,$bad),'',1));
$scope=Draft::scope(1,2,9,'w');$session=[];
$draftInput=$unsigned+['kind'=>'sea','title'=>'Eigene <Bezeichnung>','csrf'=>'do-not-store','tenant_signature'=>'do-not-store'];
$token=Draft::remember($session,$scope,$draftInput);
check(Draft::remember($session,$scope,$draftInput)===$token&&count($session['tenant_offer_group_drafts'])===1,'Duplicate draft');
$stored=Draft::read($session,$scope,$token);check($stored['title']===$draftInput['title']&&!isset($stored['csrf'],$stored['tenant_signature']),'Draft lost input or stored secrets');
foreach([Draft::scope(2,2,9,'w'),Draft::scope(1,3,9,'w'),Draft::scope(1,2,10,'w'),Draft::scope(1,2,9,'other')] as $wrong){check(Draft::read($session,$wrong,$token)===[],'Cross-context draft');Draft::forget($session,$wrong,$token);}
check(Draft::read($session,$scope,$token)!==[],'Foreign context deleted draft');
$overview=['o'=>['id'=>9,'tenant_id'=>2],'serviceGroupUi'=>['canEdit'=>true,'revision'=>$revision]];$workspace=['actor'=>1,'tenant'=>2,'workspace'=>'w'];
$form=Forms::fromOverview($overview,$workspace,$secret)->withDraft($session,$token);
check($form->value('create','title')===$stored['title']&&$form->value('template','title')===null,'Recovery crossed action');
check(str_contains(Forms::url($form,9),'group_draft='.$token)&&!str_contains(Forms::url($form,9,'assign',10),'group_draft='),'Dialog recovery URL crossed action');
check(str_contains(Forms::fields($form,9,$revision),'name="group_draft"'),'Recovery not passed through forms');
$foreign=Forms::fromOverview($overview,array_replace($workspace,['actor'=>2]),$secret)->withDraft($session,$token);check($foreign->value('create','title')===null,'Foreign actor saw input');
Draft::forget($session,$scope,$token);check(Draft::read($session,$scope,$token)===[],'Saved draft retained');
echo "Group transition: strict expiry unchanged, authentic renewal, malformed/partial signature denial, canonical legacy snapshot, session draft scope/secret exclusion/action isolation/cleanup passed.\n";
