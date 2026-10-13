<?php
declare(strict_types=1);
require __DIR__.'/offer_freight_bulkiness_layout_test.php';

foreach ([5,9] as $zoneCount) {
    $rows=freightPdfGrid($zoneCount,21);
    $prepared=App\Services\OfferFreightPdfDataService::prepare($rows,120);
    foreach($prepared['groups'] as &$group) {
        foreach($group['zones'] as &$zone) $zone['plz']='80-85';
        unset($zone);
        $group['bulkiness_rules_json']='[{"kg":"200","unit":"cbm"},{"kg":"1750","unit":"ldm"}]';
    }
    unset($group);
    $html=App\Views\OfferFreightPdfRenderer::html($prepared);
    $mpdf=new Mpdf\Mpdf(['tempDir'=>$out.'/mpdf','margin_left'=>15,'margin_right'=>15,'margin_top'=>20,'margin_bottom'=>20,'default_font'=>'dejavusans','default_font_size'=>10]);
    $mpdf->WriteHTML('<style>'.$css.'</style>'.$html);
    $file=$out.'/flush-'.$zoneCount.'.pdf';$mpdf->Output($file,'F');
    $checked=[];
    foreach(bulkinessWords($file) as $words) foreach($words as $word) {
        if(in_array($word['text'],['EU','PLZs','Zeile','Sperrigkeit:'],true)) {
            contactRoleAssert(abs($word['x']-15*72/25.4)<0.25,'Left edge differs: '.$zoneCount.' zones / '.$word['text'].' / '.$word['x']);
            $checked[$word['text']]=true;
        }
    }
    contactRoleAssert(count($checked)===4,'Heading/PLZ/data/bulkiness not all checked');
}
$checked=[];
foreach(bulkinessWords($out.'/native.pdf') as $words) foreach($words as $word) {
    if(in_array($word['text'],['EU','Zeile','Sperrigkeit:'],true)) {
        contactRoleAssert(abs($word['x']-15*72/25.4)<0.25,'Native matrix left edge differs: '.$word['text']);
        $checked[$word['text']]=true;
    }
}
contactRoleAssert(count($checked)===3,'Native matrix and bulkiness alignment not all checked');
foreach([null,'[]','[{"kg":"200","unit":"cbm"}]',json_encode($long)] as $json) {
    $rules=App\Services\OfferFreightBulkinessService::decode($json);
    $html=App\Views\OfferFreightBulkinessRenderer::html($json);
    contactRoleAssert(substr_count($html,'border-top:0.2mm')===($rules ? 2 : 0),'Divider must span two cells in the first group only');
    $pdf=new App\Pdf\SimplePdf();
    App\Views\OfferFreightBulkinessRenderer::simplePdf($pdf,$json);
    contactRoleAssert(substr_count($pdf->output(),'0.604 0.639 0.686 RG')===($rules ? 1 : 0),'Native divider must occur exactly once for nonempty rules');
    if(!$rules) contactRoleAssert($html==='' && abs($pdf->getYFromTop()-20*72/25.4)<0.01,'Empty rules add whitespace');
}
// Opt-in table alignment must preserve unrelated callers.
foreach([false,true] as $flush) {
    $pdf=new App\Pdf\SimplePdf();$pdf->table(['Label','Price'],[['PLZs','80-85']], [120,390],10,12,[1],$flush);
    $file=$out.'/native-opt-in-'.(int)$flush.'.pdf';file_put_contents($file,$pdf->output());
    foreach(bulkinessWords($file) as $words) foreach($words as $word) if(in_array($word['text'],['Label','PLZs'],true)) contactRoleAssert(abs($word['x']-(15*72/25.4+($flush ? 0 : 3)))<0.01,'Native table opt-in changed old caller');
}
echo "PDF alignment: headings, PLZ and rows at left margin, 5/9 zones, both engines; conditional single divider and legacy table defaults passed\n";
