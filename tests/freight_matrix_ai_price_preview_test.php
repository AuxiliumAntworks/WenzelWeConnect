<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\{FreightMatrixAiValidation as Validation,FreightMatrixAiGrid as Grid,FreightMatrixAiPricePreview as Prices};
function priceCheck(bool $ok,string $message):void{if(!$ok)throw new LogicException($message);}
$fixtures=json_decode(file_get_contents(__DIR__.'/fixtures/freight_matrix_ai.json'),true);
foreach($fixtures as $name=>[$source,$mapping,$basis]){
 $result=(new Validation(new Grid($source)))->validate($mapping,$basis);$before=$result;$v=Prices::build($result,$basis);
 priceCheck($result===$before,'Projection changed import data');
 if(in_array($name,['pallet_fp','pallet_vp','ldm','zone_blocks'],true))priceCheck($v['switchable'],'Missing quantity display switch');
 if($basis==='VP')priceCheck($v['mode']==='shipment','Shipment input opens as unit prices');
}
$example=['mapping'=>['matrix_type'=>'pallet_quantity','tiers'=>[['quantity'=>3,'loading_meter'=>null]]],'preview'=>['zone_numbers'=>[1,2],'rows'=>[['prices'=>[1=>73.01,2=>null]]]]];
$v=Prices::build($example,'VP');priceCheck($v['prices'][0][1]===['unit'=>24.34,'shipment'=>73.01],'Shipment roundtrip loses source cents');
priceCheck($v['prices'][0][2]===['unit'=>null,'shipment'=>null],'Empty price converted to zero');
$v=Prices::build($example,'FP');priceCheck($v['prices'][0][1]===['unit'=>73.01,'shipment'=>219.03],'Explicit unit display is incorrect');
$bound=$example;$bound['mapping']['tiers'][0]['kind']='quantity_up_to';
priceCheck(Prices::build($bound,'VP')['switchable']===false,'Undefined unit conversion for a quantity bound');
[$source,$mapping,$basis]=$fixtures['pallet_vp'];$r=(new Validation(new Grid($source)))->validate($mapping,$basis);
priceCheck($r['preview']['rows'][1]['prices'][1]===78.1&&$r['price_contract_version']===2,'Import silently divides VP');
echo "AI price preview: explicit source FP/VP preserved, display-only alternatives, all layouts, cent roundtrip, empty values and versioned price contract passed\n";
