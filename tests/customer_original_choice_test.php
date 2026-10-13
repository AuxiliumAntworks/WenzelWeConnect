<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/Services/CustomerOriginalChoice.php';
require dirname(__DIR__).'/app/Tenancy/PermissionFormContext.php';
require dirname(__DIR__).'/app/Tenancy/PermissionConflict.php';
require dirname(__DIR__).'/app/Http/Controller/AbstractController.php';
require dirname(__DIR__).'/app/Http/Controller/CustomerTenderOriginalController.php';
use App\Services\CustomerOriginalChoice as Choice;
use App\Http\Controller\CustomerTenderOriginalController as Controller;
function assertChoice(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function refuseChoice(callable $fn):void{try{$fn();}catch(DomainException|InvalidArgumentException|App\Tenancy\PermissionConflict){return;}throw new RuntimeException('Expected invalid form');}
$secret=bin2hex(random_bytes(32));$request=bin2hex(random_bytes(16));
$value=Choice::value(1,2,$request,$secret);assertChoice(Choice::verify([$value],$request,$secret)===[1=>2],'Bound choice');
foreach([[],['bad'],[str_replace('1:2:','1:3:',$value)],[Choice::value(1,2,'another',$secret)],[$value,[]],array_fill(0,21,$value)] as $values)refuseChoice(fn()=>Choice::verify($values,$request,$secret));
$_SESSION=[];$context=['actor'=>1,'tenant'=>2,'workspace'=>'synthetic-revision'];
$fields=Controller::fields($context,['type'=>'customer_original_years','customer'=>3,'document'=>4,'expected'=>2]);
assertChoice(Controller::verify($context,'customer_original_years',$fields)['document']===4,'Signed document revision');
refuseChoice(fn()=>Controller::verify(['actor'=>2]+$context,'customer_original_years',$fields));
refuseChoice(fn()=>Controller::verify(['tenant'=>1]+$context,'customer_original_years',$fields));
refuseChoice(fn()=>Controller::verify(['workspace'=>'changed']+$context,'customer_original_years',$fields));
refuseChoice(fn()=>Controller::verify($context,'customer_original_upload',$fields));
refuseChoice(fn()=>Controller::verify($context,'customer_original_years',['context'=>$fields['context'].'x','signature'=>$fields['signature']]));
echo "PASS: choice revision/request binding, malformed/count checks, signed actor/tenant/workspace/action\n";
