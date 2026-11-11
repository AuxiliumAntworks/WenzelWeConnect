<?php
// Nutzerauftrag 10.11.2026: Dialog „Vorlage einfügen“ – vorhandene oder neue Leistungsgruppe.
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
function templateChoiceCheck(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
$render=static function(array $query):string {
 $p=proc_open([PHP_BINARY,__DIR__.'/support/tenant_offer_group_overview_preview.php',json_encode($query)],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
 $out=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
 templateChoiceCheck(proc_close($p)===0&&$error==='','Fixture render failed: '.$error);
 return $out;
};
foreach([[[],true],[['tenant'=>'1'],true],[['empty'=>'1'],false],[['locked'=>'1'],false]] as [$query,$expected]) {
 $html=$render($query);
 templateChoiceCheck(str_contains($html,'id="offer-template-group-choice"')===$expected,'Dialog visibility wrong: '.json_encode($query));
 templateChoiceCheck(substr_count($html,'wc-page-header__back')===1,'Header back action changed');
 if(!isset($query['locked']))templateChoiceCheck(str_contains($html,'<form id="offerTemplateLoadForm" method="post"')&&str_contains($html,'Vorlage einfügen</button>'),'Template form missing');
 if($expected){
  templateChoiceCheck(str_contains($html,'aria-labelledby="template-choice-title"')&&str_contains($html,'wc-form-grid'),'Shared dialog pattern missing');
  templateChoiceCheck(str_contains($html,'value="existing" required checked> In vorhandene Leistungsgruppe einfügen')&&str_contains($html,'value="new" required> Mit neuer Leistungsgruppe einfügen'),'Choice labels missing');
  templateChoiceCheck(preg_match('~id="template-existing-group" name="group_id" required>\s*<option value="">Bitte auswählen</option>~',$html)===1,'Target group not required');
  templateChoiceCheck(str_contains($html,'LL1 · Lager Nord')&&str_contains($html,'LL2 · Lager Süd'),'Group markers missing');
  templateChoiceCheck(str_contains($html,'id="template-existing-group-error"'),'Inline field error missing');
  templateChoiceCheck(str_contains($html,'offer-template-group-choice.js?v='.hash_file('sha256',dirname(__DIR__).'/public/assets/admin/offer-template-group-choice.js')),'Asset version does not match content');
 }
 if(getenv('GROUP_OVERVIEW_BASELINE_ROOT')){
  $baseline=$render($query+['baseline'=>'1']);
  $stripped=preg_replace('~<div id="offer-template-group-choice".*?<script src="/assets/admin/offer-template-group-choice\.js[^>]*></script>\s*~s','',$html);
  $stripped=str_replace('<form id="offerTemplateLoadForm" method="post"','<form method="post"',$stripped);
  $normalize=fn(string $h):string=>preg_replace('~offer-block-group-validation\.js\?v=[a-f0-9]{64}~','offer-block-group-validation.js?v=X',$h);
  templateChoiceCheck($normalize($stripped)===$normalize($baseline),'Existing overview markup changed: '.json_encode($query));
 }
}
$session=[];$scope=App\Tenancy\TenantOfferServiceGroupDraft::scope(1,1,9,'test');
$values=['action'=>'template','template_id'=>'201','template_group_choice'=>'existing','group_id'=>'21'];
$token=App\Tenancy\TenantOfferServiceGroupDraft::remember($session,$scope,$values);
templateChoiceCheck(App\Tenancy\TenantOfferServiceGroupDraft::read($session,$scope,$token)===$values,'Failed template choice loses input');
echo "PASS: Vorlagendialog nur bei vorhandenen Leistungsgruppen und Bearbeitbarkeit (Wenzel/Mandant); Pflicht-Zielgruppe; Kennzeichen; Feldfehler; Asset-Hash; Kopf-Rücksprung; Entwurf erhalten; optional unveränderter übriger Markup.\n";
