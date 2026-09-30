<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\OfferLoadingImportAiService;
use App\Services\OfferLoadingUnitRecognitionService as Recognition;
function ldmCheck(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$text="7 ldm // 4 to\u{00a0}\nDie ldm müssen durchgehend sein";
$catalog=['EUR'=>'Europalette','LM_CUSTOM'=>'Lademeter'];
$row=['quantity'=>7,'length_cm'=>null,'width_cm'=>null,'height_cm'=>null,'weight_kg'=>4000,'loading_unit_code'=>'EUR','description'=>'Die ldm müssen durchgehend sein','source'=>'','warning'=>''];
$stop=['name'=>'','street'=>'','country'=>'','zip'=>'','city'=>'','customer_address_index'=>null];
foreach (['','EUR','LDM','ldm','Lademeter'] as $wrongCode) {
    $bad=array_replace($row,['loading_unit_code'=>$wrongCode]);
    $service=new OfferLoadingImportAiService(static fn()=>['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode(['rows'=>[$bad],'sender'=>$stop,'recipient'=>$stop,'warning'=>''])]]]]],['enabled'=>true,'model'=>'test','api_key'=>'synthetic'], new App\Services\AiRequestLogService(static function(array $row): void {}));
    $result=$service->extract($text,$catalog,[]);
    ldmCheck($result['rows'][0]['loading_unit_code']==='LM_CUSTOM','Empty/wrong code was not corrected: '.$wrongCode);
    ldmCheck($result['rows'][0]['quantity']==='7' && $result['rows'][0]['weight_kg']==='4000','Quantity or weight changed');
    ldmCheck($result['rows'][0]['description']==='Die ldm müssen durchgehend sein','Constraint lost');
    ldmCheck($result['rows'][0]['length_cm']==='' && $result['rows'][0]['height_cm']==='','Dimensions invented');
}
foreach (["7 LDM // 4 to",'7ldm // 4 to',"7,5\u{202f}Lademeter // 4 to",'7.5 ldm. // 4 to'] as $variant) {
    ldmCheck(Recognition::assign($row,$variant,$catalog,true)['loading_unit_code']==='LM_CUSTOM','Variant not recognized: '.$variant);
}
$missing=Recognition::assign($row,$text,['EUR'=>'Europalette'],true);
ldmCheck($missing['loading_unit_code']==='' && str_contains($missing['warning'],'keine aktive'),'Missing catalog should be explicit');
$missing=Recognition::assign(array_replace($row,['description'=>'durchgehend']),$text,[],true);
ldmCheck($missing['description']==='durchgehend 7 Lademeter','Unit lost without catalog');
$ambiguous=Recognition::assign($row,$text,['ONE'=>'Lademeter','TWO'=>'Lademeter (Spezial)'],true);
ldmCheck($ambiguous['loading_unit_code']==='' && str_contains($ambiguous['warning'],'mehrere'),'Ambiguous catalog auto-selected');
foreach (['7 ldm oder 8 ldm','Nicht 7 ldm','max. 7 ldm','2 Paletten, insgesamt 7 ldm','2x 120x80 cm, 7 ldm','Keine 7 ldm','7 ldm statt Paletten'] as $unclear) {
    ldmCheck(Recognition::assign($row,$unclear,$catalog,true)===$row,'Ambiguous statement changed: '.$unclear);
}
// Mixed mails: only the source-backed loading-meter row is corrected, never the pallet row.
$mixed="7 ldm // 4 to\n2 Paletten 120x80x100 cm";
$ldm=array_replace($row,['source'=>'7 ldm // 4 to']);
$pallet=array_replace($row,['source'=>'2 Paletten 120x80x100 cm']);
ldmCheck(Recognition::assign($ldm,$mixed,$catalog,false)['loading_unit_code']==='LM_CUSTOM','LDM row not corrected');
ldmCheck(Recognition::assign($pallet,$mixed,$catalog,false)===$pallet,'Pallet row changed');
ldmCheck(Recognition::assign($ldm,'2 Paletten',$catalog,false)===$ldm,'Invented source accepted');
ldmCheck(Recognition::assign($row,'2 Paletten, 120x80 cm',$catalog,true)===$row,'Unrelated row changed');
$negated=array_replace($row,['source'=>'7 ldm']);
ldmCheck(Recognition::assign($negated,'Nicht 7 ldm, sondern Paletten',$catalog,true)===$negated,'Short source removed negation');
echo "LDM recognition: actual text, missing/wrong AI codes, catalog aliases, constraints and mixed/ambiguous sources passed.\n";
