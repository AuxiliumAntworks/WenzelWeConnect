<?php
require __DIR__.'/../app/bootstrap.php';
use App\Views\TenderGuide;
function gateAssert($ok,$message){if(!$ok)throw new RuntimeException($message);}
foreach([true,false] as $required) foreach([true,false] as $readable) foreach([true,false] as $final) foreach([true,false] as $approved){
 $detail=['canDocuments'=>$readable,'documents'=>$final?[['document_group'=>'final']]:[]];
 $guide=TenderGuide::build($detail,['round_status'=>$approved?'approved':'pending'],$required);
 foreach([3,4,5] as $step)gateAssert(empty($guide['steps'][$step]['disabled'])===(!$required&&$readable),'Original exemption controls steps 3-5');
 gateAssert(empty($guide['steps'][6]['disabled'])===(!$required&&$readable&&$final),'Final files still required');
 gateAssert(empty($guide['steps'][7]['disabled'])===(!$required&&$readable&&$final&&$approved),'Approval still required');
}
$guide=TenderGuide::build(['canDocuments'=>true,'documents'=>[['document_group'=>'final']]],['round_status'=>'approved','document_content'=>['blockers'=>['Duplicate content']]],false);
gateAssert(!empty($guide['steps'][6]['disabled'])&&!empty($guide['steps'][7]['disabled']),'Content checks retained');
echo "Tender original policy navigation tests passed\n";
