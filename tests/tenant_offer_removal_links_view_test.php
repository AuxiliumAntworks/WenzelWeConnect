<?php
declare(strict_types=1);
spl_autoload_register(static function(string $c):void{if(str_starts_with($c,'App\\'))require dirname(__DIR__).'/app/'.str_replace('\\','/',substr($c,4)).'.php';});
$render=static function(array $query):string{$p=proc_open([PHP_BINARY,__DIR__.'/support/tenant_offer_removal_links_preview.php',json_encode($query)],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);$exit=proc_close($p);if($exit||$err!=='')throw new RuntimeException($out.$err);return $out;};
$count=0;
foreach([[],['long'=>'1'],['empty'=>'1'],['locked'=>'1'],['intermodal'=>'1']] as $state){
 $before=$render($state+['baseline'=>'1']);$legacy=$render($state);if($before!==$legacy)throw new RuntimeException('Legacy output changed');
 $html=$render($state+['signed'=>'1']);$dom=new DOMDocument();libxml_use_internal_errors(true);$dom->loadHTML($html);$xp=new DOMXPath($dom);
 foreach($xp->query('//a[starts-with(@href,"/system/offers/remove-block?")]') as $link){parse_str(parse_url($link->getAttribute('href'),PHP_URL_QUERY),$query);$claims=App\Tenancy\TenantOfferBlockRemovalLink::verify($query,str_repeat('k',64),1);if($claims['subject']!==9||$claims['tenant']!==1||$claims['workspace']!=='synthetic-workspace')throw new RuntimeException('Wrong rendered link');$count++;}
}
echo "Five exact legacy view comparisons; $count rendered table/intermodal removal links verified with session/actor/tenant/workspace/instance/revision binding.\n";
