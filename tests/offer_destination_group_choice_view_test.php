<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
function destinationCheck(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
$render=static function(array $query):string {
 $p=proc_open([PHP_BINARY,__DIR__.'/support/tenant_offer_group_overview_preview.php',json_encode($query)],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
 $out=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
 destinationCheck(proc_close($p)===0&&$error==='', 'Fixture render failed: '.$error);
 return $out;
};
foreach([
 [[],false], [['destinations'=>'1'],true], [['destinations'=>'1','tenant'=>'1'],true],
 [['destinations'=>'1','first_destination'=>'1'],false], [['destinations'=>'1','locked'=>'1'],false],
] as [$query,$expected]) {
 $html=$render($query);
 destinationCheck(str_contains($html,'id="offer-destination-group-choice"')===$expected,'Incorrect prompt visibility');
 destinationCheck(substr_count($html,'wc-page-header__back')===1,'Header back action changed');
 if(!isset($query['locked'])) {
  destinationCheck(str_contains($html,'name="group_id" required><option value="">Bitte auswählen</option>'),'Explicit group is not required');
  destinationCheck(!str_contains($html,'Automatisch, wenn eindeutig'),'Automatic target option returned');
  destinationCheck(str_contains($html,'id="block-target-group-error"'),'Inline group error missing');
  destinationCheck(str_contains($html,'offer-block-group-validation.js?v='.hash_file('sha256',dirname(__DIR__).'/public/assets/admin/offer-block-group-validation.js')),'Group validation asset hash mismatch');
 }

 if($expected) {
  destinationCheck(str_contains($html,'wc-form-grid')&&str_contains($html,'aria-labelledby="destination-choice-title"'),'Missing shared form/accessibility pattern');
  destinationCheck(str_contains($html,'SG1 · Stückgut'),'Group marker differs from overview');
  destinationCheck(str_contains($html,'offer-destination-group-choice.js?v='.hash_file('sha256',dirname(__DIR__).'/public/assets/admin/offer-destination-group-choice.js')),'Asset version does not match content');
 }
 if(getenv('GROUP_OVERVIEW_BASELINE_ROOT')) {
  $baseline=$render($query+['baseline'=>'1']);
  $stripped=preg_replace('~<div id="offer-destination-group-choice".*?<script src="/assets/admin/offer-destination-group-choice\.js[^>]*></script>\s*~s','',$html);
  destinationCheck($stripped===$baseline,'Existing overview markup changed');
 }
}
$session=[];$scope=App\Tenancy\TenantOfferServiceGroupDraft::scope(1,1,9,'test');
$values=['action'=>'load_block','block_id'=>'103','destination_group_choice'=>'new','kind'=>'sea','title'=>'Individuell & <Süd>','group_id'=>'0'];
$token=App\Tenancy\TenantOfferServiceGroupDraft::remember($session,$scope,$values);
destinationCheck(App\Tenancy\TenantOfferServiceGroupDraft::read($session,$scope,$token)===$values,'Failed destination choice loses input');
destinationCheck(App\Tenancy\TenantOfferServiceGroupDraft::read($session,App\Tenancy\TenantOfferServiceGroupDraft::scope(1,2,9,'test'),$token)===[],'Draft crosses tenant');
echo "PASS: prompt visibility, first/disabled edit paths, legacy/tenant view, header return, shared fields, asset hash, draft retention/isolation and optional unchanged-markup comparison.\n";
