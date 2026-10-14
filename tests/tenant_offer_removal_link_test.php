<?php
declare(strict_types=1);
spl_autoload_register(static function(string $c):void{if(str_starts_with($c,'App\\'))require dirname(__DIR__).'/app/'.str_replace('\\','/',substr($c,4)).'.php';});
use App\Tenancy\TenantOfferBlockRemovalLink as Link;
use App\Views\OfferBlockRemovalLinks as Links;
function check(bool $b,string $m):void{if(!$b)throw new RuntimeException($m);}
function reject(callable $f):void{try{$f();}catch(DomainException){return;}throw new RuntimeException('Expected rejection');}
$key=str_repeat('k',64);$rev=str_repeat('a',64);$signed=Link::sign(1,2,3,4,'workspace',$rev,$key);
$input=['offer_id'=>'3','id'=>'4','tenant'=>'2','tenant_context'=>$signed['context'],'tenant_signature'=>$signed['signature']];
check(Link::verify($input,$key,1)['expected']===$rev,'Original revision not preserved');
foreach(['offer_id','id','tenant','tenant_context','tenant_signature'] as $field){$bad=$input;$bad[$field]='wrong';reject(fn()=>Link::verify($bad,$key,1));unset($bad[$field]);reject(fn()=>Link::verify($bad,$key,1));$bad[$field]=[];reject(fn()=>Link::verify($bad,$key,1));}
reject(fn()=>Link::verify($input,str_repeat('z',64),1));reject(fn()=>Link::verify($input,$key,2));reject(fn()=>Link::verify($input,'',1));
$claims=json_decode(base64_decode($signed['context']),true);
foreach(['type'=>'offer_service_groups','actor'=>2,'tenant'=>'2','subject'=>'3','block'=>'4','workspace'=>'','expected'=>''] as $field=>$value){$bad=$claims;$bad[$field]=$value;$b=$input;$b['tenant_context']=base64_encode(json_encode($bad));$b['tenant_signature']=hash_hmac('sha256',$b['tenant_context'],$key);reject(fn()=>Link::verify($b,$key,1));}
$overview=['o'=>['id'=>3,'tenant_id'=>2],'blockRemovalUi'=>['revision'=>$rev,'instance_ids'=>[4,5]]];$workspace=['actor'=>1,'tenant'=>2,'workspace'=>'workspace'];$links=Links::fromOverview($overview,$workspace,$key);
$href=html_entity_decode(Links::href($links,3,4,'&confirm_sent_block_edit=1'));parse_str(parse_url($href,PHP_URL_QUERY),$query);check(Link::verify($query,$key,1)['block']===4&&$query['confirm_sent_block_edit']==='1','Signed href or edit suffix changed');
check(Links::href(null,3,4,'&confirm_sent_block_edit=1')==='/system/offers/remove-block?offer_id=3&id=4&confirm_sent_block_edit=1','Legacy bytes changed');
reject(fn()=>Links::href($links,8,4));reject(fn()=>Links::href($links,3,8));reject(fn()=>Links::href($links,3,4,'&unexpected=1'));
foreach(['actor'=>0,'tenant'=>7,'workspace'=>''] as $field=>$value)reject(fn()=>Links::fromOverview($overview,array_replace($workspace,[$field=>$value]),$key));
$empty=$overview;$empty['blockRemovalUi']['instance_ids']=[];reject(fn()=>Links::fromOverview($empty,$workspace,''));
echo "Removal links: action/actor/session/tenant/offer/block/revision binding, malformed claims/arrays, exact legacy href, escaped signed href and edit suffix passed.\n";
