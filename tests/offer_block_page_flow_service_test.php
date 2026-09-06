<?php
declare(strict_types=1);
require __DIR__.'/support/offer_pdf_generation_bootstrap.php';

use App\Services\OfferBlockPageFlowService as Flow;

orderingAssertSame(['none','before','after','before_after'],array_keys(Flow::options()),'Editor lost a page-flow option.');
foreach ([null,'','auto','AUTO','invalid'] as $raw) {
    orderingAssertSame('none',Flow::normalizeMode($raw),'Unknown or old automatic mode must remain manual-only.');
}
orderingAssertSame('before',Flow::normalizeMode(' before '),'Saved mode was not trimmed.');
foreach (['none'=>[false,false],'before'=>[true,false],'after'=>[false,true],'before_after'=>[true,true]] as $mode=>[$before,$after]) {
    $row=['data_json'=>json_encode(['page_break_mode'=>$mode]),'page_break_before'=>1,'page_break_after'=>1];
    orderingAssertSame($mode,Flow::mode($row),'Explicit mode lost precedence over legacy columns.');
    orderingAssertSame($before,Flow::breakBefore($row),'Leading page boundary changed.');
    orderingAssertSame($after,Flow::breakAfter($row),'Trailing page boundary changed.');
}
foreach ([[0,0,'none'],[1,0,'before'],[0,1,'after'],[1,1,'before_after']] as [$before,$after,$expected]) {
    orderingAssertSame($expected,Flow::mode(['page_break_before'=>$before,'page_break_after'=>$after]),'Legacy checkbox mapping changed.');
}
orderingAssertSame('after',Flow::mode(['page_break_before'=>0],['page_break_before'=>true,'page_break_after'=>true]),'Legacy column must override the matching JSON flag.');
orderingAssertSame('before',Flow::mode(['data_json'=>'invalid','page_break_before'=>1]),'Invalid JSON disabled a saved legacy checkbox.');
orderingAssertSame('none',Flow::mode(['page_break_before'=>1],['page_break_mode'=>'auto']),'Explicit old auto mode must not activate a legacy checkbox.');
orderingAssertSame('after',Flow::mode(['data_json'=>'{"page_break_mode":"before"}'],['page_break_mode'=>'after']),'Explicit data argument lost precedence.');

foreach (['free_text'=>false,'scale'=>true,'table'=>true,'destination'=>true,'service_options'=>true,'intermodal_route'=>true,'warehouse_logistics'=>false,'sea_freight'=>false,'freight_spot'=>false,'logistics_group'=>true] as $kind=>$expected) {
    $block=pdfDocumentTestBlock('custom.'.$kind,'Test',$kind);
    orderingAssertSame($expected,Flow::defaultKeepTogether($block),'Wrong default for '.$kind);
    orderingAssertSame(false,Flow::keepTogether($block,['keep_together'=>false]),'Explicit false was overwritten for '.$kind);
    orderingAssertSame(true,Flow::keepTogether($block,['keep_together'=>true]),'Explicit true was overwritten for '.$kind);
    orderingAssertSame(false,Flow::keepTogether(['data_json'=>'{"keep_together":false}']+$block),'Persisted false disappeared.');
    orderingAssertSame(false,Flow::shouldAutoPageBreak($block,[],0),'Automatic breaks were reintroduced.');
}
orderingAssertSame(true,Flow::defaultKeepTogether(pdfDocumentTestBlock('intro.signature','Einleitung')),'Introduction lost its default.');
orderingAssertSame(false,Flow::defaultKeepTogether(pdfDocumentTestBlock('freight.matrix','Matrix')),'Freight matrix became indivisible.');
orderingAssertSame(0.0,Flow::textHeightEstimateMm(''),'Empty text consumed height.');
orderingAssertSame(6.6,Flow::textHeightEstimateMm(str_repeat('ä',92)),'Height counted UTF-8 bytes instead of characters.');
orderingAssertSame(11.2,Flow::textHeightEstimateMm(str_repeat('ä',93)),'Text-height boundary changed.');
orderingAssertSame(287.0,Flow::estimatedBlockHeightMm(pdfDocumentTestBlock('custom.table','Tabelle','table'),['table_rows'=>array_fill(0,100,[])]),'Large-table height cap changed.');
orderingAssertSame(18.0,Flow::remainingAfterBlock(20,2),'Exact remaining-height boundary changed.');
orderingAssertSame(247.0,Flow::remainingAfterBlock(20,3),'Small remaining space lost its historical reset.');
orderingAssertSame(227.0,Flow::remainingAfterBlock(20,247),'Full-page block fallback changed.');
echo "offer block page flow service test passed\n";
