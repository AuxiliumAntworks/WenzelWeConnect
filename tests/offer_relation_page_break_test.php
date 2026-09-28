<?php
declare(strict_types=1);
require __DIR__.'/support/offer_freight_spot_bootstrap.php';
use App\Services\OfferFreightSpotService as Spot;
use App\Views\OfferFreightSpotRenderer as Renderer;
use App\Views\OfferContentRenderer as Content;
$assert = static function(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); };
foreach (['ltl','piecegut','ftl'] as $type) {
    foreach (['none'=>0,'before'=>1,'after'=>1,'both'=>2] as $mode=>$breaks) {
        $relation = ['spot_type'=>$type,'sender_zip'=>'8401','recipient_zip'=>'80331','relation_page_break'=>$mode,
            'positions'=>[['quantity'=>'1','price'=>'100','description'=>'Position A'],['quantity'=>'2','price'=>'200','description'=>'Position B']]];
        $key = $type === 'ftl' ? 'spot_ftl_relations' : 'spot_ltl_relations';
        $rows = Spot::rowsFromPost([$key=>[$relation]], []);
        // Simulate persisted JSON and subsequent edit/PDF normalization.
        $rows = Spot::normalizeRows(json_decode(json_encode($rows), true));
        $assert(count($rows)===2 && array_column($rows,'relation_page_break')===[$mode,$mode], 'Mode must survive every position and JSON reload');
        $groups = $type==='ftl' ? Spot::ftlGroups($rows) : Spot::ltlGroups($rows);
        $assert(count($groups)===1 && $groups[0]['relation_page_break']===$mode, 'Editor must restore relation mode');
        $html = Renderer::html(['spot_rows'=>$rows, 'spot_show_unit_prices_pdf'=>true]);
        $assert(substr_count($html,trim(Content::pageBreakHtml()))===$breaks, 'Break exactly once per relation edge');
        $pdf = new \Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-relation-page-break-mpdf']);
        \App\Services\OfferPdfGenerationService::writeHtmlSegmented($pdf, '<p>Vorher</p>'.Content::wrapHtmlBlock($html, 'test-relation').'<p>Nachher</p>');
        $assert($pdf->page === 1+$breaks, $type.': real PDF page count for '.$mode);
        $segments = preg_split(Content::pageBreakPattern(),$html);
        $relationSegment = $segments[$mode==='before'||$mode==='both' ? 1 : 0];
        $assert(str_contains($relationSegment,'100,00') && str_contains($relationSegment,'200,00'), 'All positions stay in same manual-break segment');
    }
    $base=['spot_type'=>$type,'sender_zip'=>'8401','recipient_zip'=>'80331','quantity'=>'1','price'=>'100'];
    $a=$base+['relation_uid'=>'a','relation_page_break'=>'after'];
    $b=$base+['relation_uid'=>'b','relation_page_break'=>'before'];
    $html=Renderer::html(['spot_rows'=>[$a,$b]]);
    $assert(substr_count($html,trim(Content::pageBreakHtml()))===1,'Adjacent after/before must share a single break');
    $assert(substr_count($html,'Abgang / Abholung')===2,'Same route needs its header again after a forced break');
    $plain=Renderer::html(['spot_rows'=>[array_replace($a,['relation_page_break'=>'none']),array_replace($b,['relation_page_break'=>'none'])]]);
    $assert(substr_count($plain,'Abgang / Abholung')===1,'Default route-header suppression must remain unchanged');
}
foreach ([null, [], 'invalid', '<script>', 1] as $invalid) $assert(Spot::relationPageBreak($invalid)==='none','Invalid mode must be harmless');
echo "offer relation page break test passed\n";
