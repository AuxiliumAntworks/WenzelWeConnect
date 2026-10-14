<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\')){$p=dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($p))require $p;}});
use App\Views\OfferServiceGroupForms as Forms;
use App\Tenancy\TenantOfferServiceGroupFormContext as Context;
function groupOverviewAssert(bool $b,string $m):void{if(!$b)throw new RuntimeException($m);}
function groupOverviewReject(callable $fn):void{try{$fn();}catch(DomainException){return;}throw new RuntimeException('Expected rejection');}
$workspace=['actor'=>1,'tenant'=>1,'workspace'=>'synthetic-workspace'];$overview=['o'=>['id'=>9,'tenant_id'=>1],'serviceGroupUi'=>['canEdit'=>true,'revision'=>str_repeat('a',64)]];$secret=str_repeat('k',64);
$context=Forms::fromOverview($overview,$workspace,$secret);
groupOverviewAssert(Forms::fields(null,9,'')===''&&Forms::url(null,9,'assign',30)==='/system/offers/service-groups?offer_id=9&action=assign&block_id=30','Legacy binding changed');
groupOverviewAssert(Forms::url($context,9,'delete',20)==='/system/offers/service-groups?offer_id=9&action=delete&group_id=20&tenant=1','Tenant link mismatch');
groupOverviewReject(fn()=>Forms::fields($context,10,str_repeat('a',64)));groupOverviewReject(fn()=>Forms::fields($context,9,str_repeat('b',64)));groupOverviewReject(fn()=>Forms::url($context,10));groupOverviewReject(fn()=>Forms::url($context,9,'arbitrary'));
foreach([['tenant'=>2],['actor'=>0],['workspace'=>'']] as $override)groupOverviewReject(fn()=>Forms::fromOverview($overview,array_replace($workspace,$override),$secret));
groupOverviewReject(fn()=>Forms::fromOverview($overview,$workspace,''));
$reader=$overview;$reader['serviceGroupUi']['canEdit']=false;groupOverviewAssert(Forms::fromOverview($reader,$workspace,$secret)===null,'Read-only context signed');
$disabled=$overview;$disabled['serviceGroupUi']=[];groupOverviewAssert(Forms::fromOverview($disabled,$workspace,$secret)===null,'Disabled groups signed');
$render=static function(array $query):string{
 $p=proc_open([PHP_BINARY,__DIR__.'/support/tenant_offer_group_overview_preview.php',json_encode($query,JSON_THROW_ON_ERROR)],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);$exit=proc_close($p);if($exit!==0||$err!=='')throw new RuntimeException($err.' '.$out);return $out;
};
$total=0;
foreach([[],['long'=>'1'],['empty'=>'1'],['locked'=>'1']] as $state){
 $before=$render($state+['baseline'=>'1']);$legacy=$render($state);
 groupOverviewAssert($before===$legacy,'Legacy rendering changed: '.json_encode($state));
 $html=$render($state+['tenant'=>'1']);$dom=new DOMDocument();libxml_use_internal_errors(true);$dom->loadHTML($html);$xp=new DOMXPath($dom);
 $forms=$xp->query('//form[@action="/system/offers/service-groups"]');
 groupOverviewAssert($forms->length===(isset($state['locked'])?0:(isset($state['empty'])?3:16)),'Missing or extra group action forms');
 foreach($forms as $form){
  $input=[];foreach($xp->query('.//input[@name]',$form) as $node)$input[$node->getAttribute('name')]=$node->getAttribute('value');
  if($input['action']==='')$input['action']='assign';
  $verified=Context::verify($input,$secret,1);groupOverviewAssert($verified['tenant']===1&&$verified['subject']===9&&$verified['workspace']==='synthetic-workspace','Wrong scope');
  groupOverviewAssert(count($xp->query('.//input[@name="tenant_context"]',$form))===1,'Duplicate signature');
  $bad=$input;$bad['offer_id']='10';groupOverviewReject(fn()=>Context::verify($bad,$secret,1));
  $bad=$input;$bad['revision']=str_repeat('f',64);groupOverviewReject(fn()=>Context::verify($bad,$secret,1));
  groupOverviewReject(fn()=>Context::verify($input,$secret,2));groupOverviewReject(fn()=>Context::verify($input,str_repeat('z',64),1));$total++;
 }
 foreach($xp->query('//@href | //@data-assign-url') as $attribute){$url=$attribute->nodeValue;if(str_starts_with($url,'/system/offers/service-groups?')){parse_str(parse_url($url,PHP_URL_QUERY),$query);groupOverviewAssert(($query['tenant']??'')==='1'&&$query['offer_id']==='9','Unbound dialog or keyboard link');}}
}
echo "Group overview: $total rendered POST forms verified; four byte-identical legacy states; all dialog/keyboard links scoped; offer/version/session/actor tampering, read-only and disabled contexts rejected.\n";
