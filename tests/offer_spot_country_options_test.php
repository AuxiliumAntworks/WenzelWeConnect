<?php
declare(strict_types=1);
require __DIR__.'/support/offer_freight_spot_bootstrap.php';
use App\Services\{CountryCatalogService,OfferFreightSpotService as Spot};
$assert=static function(bool $condition,string $message):void {if(!$condition){throw new RuntimeException($message);}};
$countryTestPdo->exec("INSERT INTO freight_countries VALUES('FR','Frankreich',100,1),('NL','Niederlande',100,1),('ES','Spanien',100,1)");
$expected=CountryCatalogService::options($countryTestPdo);
$source=(string)file_get_contents($argv[1]??(__DIR__.'/../app/Views/offers/block-edit.php'));
$start=strpos($source,'$spotDispatcherSource =');
$end=strpos($source,'$typeSelectHtml =',$start);
$assert($start!==false&&$end!==false,'Country preparation section exists');
// Execute the actual view preparation with the controller-provided catalog.
$render=static function(array $countryOptions,string $source):array {
    $blockData=[];
    eval($source);
    return [$countryOptions,$countryOptionsJs];
};
[$options,$html]=$render($expected,substr($source,$start,$end-$start));
$assert($options===$expected,'SPOT editor must preserve the controller country catalog');
$dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8"><select>'.$html.'</select>');
$actual=[];$selected=[];
foreach($dom->getElementsByTagName('option') as $option){$actual[$option->getAttribute('value')]=$option->textContent;if($option->hasAttribute('selected')){$selected[]=$option->getAttribute('value');}}
$assert($actual===$expected,'Every configured active country appears with its UTF-8 name');
$assert($selected===['AT'],'New rows retain Austria as the existing default');
foreach(['CH','FR','NL','ES','PL','AX'] as $country){$assert(isset($actual[$country]),'Country missing: '.$country);}
$assert(strpos($source,'offer-spot-options.js')<strpos($source,'window.WenzelSpotOptions.hydrate'),'Option handler loads before inline initialization');
$assert(str_contains($source,'window.WenzelSpotOptions.countryHtml(countryOpts,country||"AT")'),'Added stops use the same complete country catalog');
$post=['spot_ltl_relations'=>[['sender_stops'=>[['country'=>'CH','zip'=>'8000']],'recipient_stops'=>[['country'=>'FR','zip'=>'75001'],['country'=>'NL','zip'=>'1000']],'positions'=>[['quantity'=>'1','loading_unit_code'=>'EUR','price'=>'100']]]]];
$rows=Spot::rowsFromPost($post,['EUR'=>'Europalette']);
$stored=Spot::normalizeRows(json_decode(json_encode($rows),true));
$groups=Spot::ltlGroups($stored);
$assert($groups[0]['sender_stops'][0]['country']==='CH','Sender country retained through save/reload');
$assert(array_column($groups[0]['recipient_stops'],'country')===['FR','NL'],'Recipient countries retained through save/reload');
echo "offer spot country options test passed\n";
