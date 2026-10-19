<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class):void{
    if(str_starts_with($class,'App\\'))require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';
});
use App\Tenancy\{PermissionFormContext,PermissionConflict,TenantOfferCustomerDocumentActionCatalog as Catalog,TenantOfferCustomerDocumentForm as Form};
$checks=[];$secret=str_repeat('k',32);$expected=hash('sha256','synthetic document version');$workspace=str_repeat('a',32);
$assert=static function(bool $value,string $message):void{if(!$value)throw new RuntimeException($message);};
$deny=static function(string $name,callable $call)use(&$checks):void{try{$call();}catch(DomainException|InvalidArgumentException $e){$checks[]=$name;return;}throw new RuntimeException('Accepted invalid form: '.$name);};
$verify=static fn(array $input,int $actor=1,int $tenant=2,int $offer=3,int $document=4,string $ws='')=>Form::request($actor,$tenant,$offer,$document,$ws?:$workspace,$secret,$input);
foreach(Catalog::FORM_ACTIONS as $action=>$rights){
    $signed=Form::sign(1,2,3,4,$action,$workspace,$expected,$secret);$input=$signed+['id'=>'4','document_action'=>$action];$data=$verify($input);
    $assert($data['expected']===$expected&&$data['action']===$action&&strlen($data['request'])===32,'Valid action failed');$checks[]='valid '.$action;
}
$signed=Form::sign(1,2,3,4,'approve',$workspace,$expected,$secret);$input=$signed+['id'=>'4','document_action'=>'approve'];
foreach(['context','signature','id','document_action'] as $field){$bad=$input;unset($bad[$field]);$deny('missing '.$field,fn()=>$verify($bad));$bad=$input;$bad[$field]=[];$deny('array '.$field,fn()=>$verify($bad));}
foreach([['id','5'],['document_action','reject'],['context',$signed['context'].'A'],['signature',str_repeat('0',64)]] as [$field,$value]){$bad=$input;$bad[$field]=$value;$deny('tampered '.$field,fn()=>$verify($bad));}
$deny('other session secret',fn()=>Form::request(1,2,3,4,$workspace,str_repeat('z',32),$input));
$deny('different actor',fn()=>$verify($input,actor:5));$deny('different tenant',fn()=>$verify($input,tenant:5));$deny('different offer',fn()=>$verify($input,offer:5));$deny('different document',fn()=>$verify($input,document:5));
try{$verify($input,ws:'other');throw new RuntimeException('Workspace not checked');}catch(PermissionConflict){$checks[]='workspace conflict';}
$context=json_decode(base64_decode($signed['context']),true,512,JSON_THROW_ON_ERROR);
foreach([['type','offer_composed_pdf_mail'],['expected','bad'],['request','bad'],['expected',[]],['expires',time()-10],['action','send_internal']] as [$field,$value]){
    $bad=$context;$bad[$field]=$value;$forged=PermissionFormContext::sign($bad,$secret)+['id'=>'4','document_action'=>'approve'];$deny('valid signature wrong '.$field,fn()=>$verify($forged));
}
$deny('oversized payload',fn()=>$verify(['context'=>str_repeat('a',2049),'signature'=>'bad','id'=>'4','document_action'=>'approve']));
$deny('unknown action',fn()=>Form::sign(1,2,3,4,'anything',$workspace,$expected,$secret));
$deny('empty secret',fn()=>Form::sign(1,2,3,4,'approve',$workspace,$expected,''));
$deny('invalid version',fn()=>Form::sign(1,2,3,4,'approve',$workspace,'bad',$secret));
$deny('missing id',fn()=>Form::sign(1,2,3,0,'approve',$workspace,$expected,$secret));
$a=$verify($input);$b=Form::sign(1,2,3,4,'approve',$workspace,$expected,$secret);$assert($a['request']!==$verify($b+['id'=>'4','document_action'=>'approve'])['request'],'Fresh request IDs collide');$checks[]='new forms have distinct request IDs';
// Verification is intentionally not a durable replay store or a permission grant.
$assert($a===$verify($input),'Verifier silently consumes state');$checks[]='verification has no replay-storage side effects';
echo json_encode(['passed'=>$checks,'count'=>count($checks),'permission_or_replay_grant'=>false],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
