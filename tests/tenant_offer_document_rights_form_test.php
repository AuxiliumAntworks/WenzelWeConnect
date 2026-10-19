<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class):void {
    if (str_starts_with($class,'App\\')) require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';
});
use App\Tenancy\{TenantOfferCustomerDocumentRightsForm as Form,PermissionFormContext};
$checks=[];$secret=str_repeat('s',32);$expected=hash('sha256','synthetic document grant revision');
$decisions=array_fill_keys(array_keys(App\Tenancy\TenantOfferCustomerDocumentActionCatalog::LABELS),'inherit');
$assert=static function(bool $value,string $name)use(&$checks):void {if(!$value)throw new RuntimeException($name);$checks[]=$name;};
$deny=static function(callable $fn,string $name,string $type=DomainException::class)use($assert):void {$caught=false;try{$fn();}catch(Throwable $error){$caught=$error instanceof $type;}$assert($caught,$name);};
foreach(['role','user'] as $type) {
    $input=Form::sign(1,2,$type,3,$expected,$secret)+['decisions'=>$decisions];
    $data=Form::request(1,$secret,$input);
    $assert($data===['tenant'=>2,'type'=>$type,'subject'=>3,'expected'=>$expected,'decisions'=>$decisions],'valid '.$type);
}
$signed=Form::sign(1,2,'role',3,$expected,$secret);$input=$signed+['decisions'=>$decisions];
foreach(['context','signature','decisions'] as $field) {
    $bad=$input;unset($bad[$field]);$deny(fn()=>Form::request(1,$secret,$bad),'missing '.$field);
    $bad=$input;$bad[$field]=$field==='decisions'?'allow':[];$deny(fn()=>Form::request(1,$secret,$bad),'wrong type '.$field);
}
foreach([['context',$input['context'].'A'],['signature',str_repeat('0',64)]] as [$field,$value]) {
    $bad=$input;$bad[$field]=$value;$deny(fn()=>Form::request(1,$secret,$bad),'tampered '.$field);
}
$deny(fn()=>Form::request(9,$secret,$input),'other actor');
$deny(fn()=>Form::request(1,str_repeat('t',32),$input),'other session');
$deny(fn()=>Form::request(1,'',$input),'missing session secret');
$context=json_decode(base64_decode($signed['context']),true,512,JSON_THROW_ON_ERROR);
foreach([['scope','customers'],['type','effective_role'],['type','offer_customer_document_action'],['catalog','old'],['tenant',0],['tenant','2'],['subject',0],['subject',[]],['expected','bad'],['expected',[]],['expires',time()-10],['expires',[]],['expires','9999999999']] as [$field,$value]) {
    $bad=$context;$bad[$field]=$value;
    $forged=PermissionFormContext::sign($bad,$secret)+['decisions'=>$decisions];
    $deny(fn()=>Form::request(1,$secret,$forged),'signed invalid '.$field.' '.gettype($value));
}
$oldDecisions=$decisions;unset($oldDecisions['documents.delivery.reconcile']);
$oldContext=$context;$oldContext['catalog']=hash('sha256',json_encode(array_keys($oldDecisions),JSON_THROW_ON_ERROR));
$oldInput=PermissionFormContext::sign($oldContext,$secret)+['decisions'=>$oldDecisions];
$assert(Form::request(1,$secret,$oldInput)['decisions']===$oldDecisions,'open ten-right form remains valid');
$deny(fn()=>Form::request(1,$secret,array_replace($oldInput,['decisions'=>$decisions])),'old signed catalog cannot inject new right',InvalidArgumentException::class);
$deny(fn()=>Form::request(1,$secret,array_replace($input,['decisions'=>$oldDecisions])),'new signed catalog cannot omit new right',InvalidArgumentException::class);
$bad=$context;$bad['extra']=str_repeat('x',2200);$oversize=PermissionFormContext::sign($bad,$secret)+['decisions'=>$decisions];
$deny(fn()=>Form::request(1,$secret,$oversize),'oversized context');
foreach([[0,2,'role',3,$expected,$secret],[1,0,'role',3,$expected,$secret],[1,2,'role',0,$expected,$secret],[1,2,'unknown',3,$expected,$secret],[1,2,'role',3,'bad',$secret],[1,2,'role',3,$expected,'short']] as $i=>$args) {
    $deny(fn()=>Form::sign(...$args),'invalid signing input '.$i);
}
$data=Form::request(1,$secret,$input+['tenant'=>999,'type'=>'user','subject'=>999,'expected'=>'forged']);
$assert($data['tenant']===2&&$data['type']==='role'&&$data['subject']===3&&$data['expected']===$expected,'unsigned target fields ignored');
$assert(Form::request(1,$secret,$input)===Form::request(1,$secret,$input),'verification is stateless; writer owns current version check');
echo json_encode(['passed'=>$checks,'count'=>count($checks),'permission_or_csrf_grant'=>false],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
