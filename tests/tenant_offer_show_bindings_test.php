<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class):void {if(str_starts_with($class,'App\\'))require dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';});
use App\Views\TenantOfferShowBindings as Bindings;
use App\Views\OfferBlockRemovalLinks as Links;
use App\Views\OfferServiceGroupForms as Forms;
use App\Tenancy\TenantOfferBlockRemovalLink as RemovalLink;
use App\Tenancy\TenantOfferServiceGroupFormContext as GroupContext;
function bindingAssert(bool $condition,string $message):void{if(!$condition)throw new RuntimeException($message);}
function bindingReject(Closure $check):void{try{$check();}catch(DomainException){return;}throw new RuntimeException('Mismatched overview accepted');}
$revision=str_repeat('a',64);
$overview=['o'=>['id'=>9,'tenant_id'=>2],'serviceGroupUi'=>['canEdit'=>true,'revision'=>$revision],
 'blockRemovalUi'=>['revision'=>$revision,'instance_ids'=>[3,4]]];
$workspace=['actor'=>1,'tenant'=>2,'workspace'=>'workspace-2'];$session=[];
$bound=Bindings::fromOverview($overview,$workspace,$session);
$key=$session['tenant_permission_form_key'];bindingAssert(strlen($key)===64,'Fresh session key missing');
$fields=Forms::fields($bound['serviceGroupForms'],9,$revision);
preg_match('/name="tenant_context" value="([^"]+)"/',$fields,$m);preg_match('/name="tenant_signature" value="([^"]+)"/',$fields,$n);
bindingAssert(isset($m[1],$n[1]),'Group form missing');
$claims=GroupContext::verify(['tenant_context'=>$m[1],'tenant_signature'=>$n[1],'offer_id'=>'9','revision'=>$revision,'action'=>'create'],$key,1);
bindingAssert($claims['workspace']==='workspace-2'&&$claims['tenant']===2,'Group context wrong');
foreach([3,4] as $id){
 parse_str(parse_url(html_entity_decode(Links::href($bound['blockRemovalLinks'],9,$id)),PHP_URL_QUERY),$input);
 $claim=RemovalLink::verify($input,$key,1);
 bindingAssert($claim['block']===$id&&$claim['expected']===$revision&&$claim['workspace']==='workspace-2','Removal context wrong');
}
$scope=App\Tenancy\TenantOfferServiceGroupDraft::scope(1,2,9,'workspace-2');
$token=App\Tenancy\TenantOfferServiceGroupDraft::remember($session,$scope,['action'=>'create','title'=>'Ungespeicherte Gruppe']);
$restored=Bindings::fromOverview($overview,$workspace,$session,$token);
bindingAssert($restored['serviceGroupForms']->value('create','title')==='Ungespeicherte Gruppe','Open group draft not retained');
$otherWorkspace=['actor'=>1,'tenant'=>2,'workspace'=>'workspace-changed'];
$other=Bindings::fromOverview($overview,$otherWorkspace,$session,$token);
bindingAssert($other['serviceGroupForms']->value('create','title')===null,'Draft leaked into another workspace');
$second=Bindings::fromOverview($overview,$workspace,$session);bindingAssert($session['tenant_permission_form_key']===$key,'Session key rotated unexpectedly');
$readOnly=$overview;$readOnly['serviceGroupUi']['canEdit']=false;$session=[];$bound=Bindings::fromOverview($readOnly,$workspace,$session);
bindingAssert($bound['serviceGroupForms']===null&&$bound['blockRemovalLinks']!==null,'Read-only form state wrong');
$disabled=$overview;$disabled['serviceGroupUi']=[];$session=[];$bound=Bindings::fromOverview($disabled,$workspace,$session);
bindingAssert($bound['serviceGroupForms']===null&&$bound['blockRemovalLinks']!==null,'Feature-off link binding wrong');
foreach([['o'=>['id'=>9,'tenant_id'=>7]],['serviceGroupUi'=>['canEdit'=>true,'revision'=>str_repeat('b',64)]],['blockRemovalUi'=>['revision'=>'bad','instance_ids'=>[3]]],['blockRemovalUi'=>['revision'=>$revision,'instance_ids'=>'3']]] as $override){
 $bad=array_replace($overview,$override);$untouched=[];bindingReject(fn()=>Bindings::fromOverview($bad,$workspace,$untouched));
 bindingAssert($untouched===[],'Invalid snapshot changed session');
}
foreach([['actor'=>0],['tenant'=>7],['workspace'=>'']] as $override){$bad=array_replace($workspace,$override);$untouched=[];bindingReject(fn()=>Bindings::fromOverview($overview,$bad,$untouched));}
$expiredSession=['tenant_permission_form_key'=>'short'];Bindings::fromOverview($overview,$workspace,$expiredSession);
bindingAssert(strlen($expiredSession['tenant_permission_form_key'])===64,'Invalid session key reused');
echo "Shared offer bindings: both signed action contexts from one revision, read-only/feature-off states, invalid snapshot/workspace rejection and session-key lifecycle passed.\n";
