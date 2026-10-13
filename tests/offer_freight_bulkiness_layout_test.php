<?php
declare(strict_types=1);

require __DIR__.'/offer_freight_bulkiness_pdf_test.php';

use App\Pdf\SimplePdf;
use App\Views\OfferFreightBulkinessRenderer as Renderer;

$normal = [['kg'=>'200','unit'=>'cbm'],['kg'=>'1750','unit'=>'ldm']];
$long = [];
for ($i=1; $i<=100; $i++) $long[] = ['kg'=>(string)(1000000+$i),'unit'=>$i%2 ? 'cbm' : 'ldm'];
$cases = ['normal'=>$normal, 'single'=>[$normal[0]], 'empty'=>[], 'boundary'=>$normal, 'long'=>$long];
$following = 'Bei Paletten mit Übermaß bis maximal 1,25 x 0,85 m werden + 25% auf die Frachtkosten verrechnet. Bei Maßüberschreitung vom mehr als 5 cm in der Länge oder Breite oder Gewichtsüberschreitung wird die Verrechnungsmenge auf den nächsten vollen Stellplatz gerundet.';

function bulkinessWords(string $file): array {
    $output=[];
    exec('pdftotext -bbox '.escapeshellarg($file).' -', $output, $status);
    contactRoleAssert($status===0, 'Cannot inspect PDF geometry');
    $xml=new DOMDocument();
    $xml->loadXML(implode("\n",$output));
    $pages=[];
    foreach($xml->getElementsByTagName('page') as $page) {
        $words=[];
        foreach($page->getElementsByTagName('word') as $word) $words[]=['text'=>$word->textContent,'x'=>(float)$word->getAttribute('xMin'),'y'=>(float)$word->getAttribute('yMin'),'bottom'=>(float)$word->getAttribute('yMax')];
        $pages[]=$words;
    }
    return $pages;
}

foreach ($cases as $name=>$rules) {
    $json=json_encode($rules,JSON_THROW_ON_ERROR);
    $matrixRows=freightPdfGrid(5,21);
    foreach($matrixRows as &$row) $row['bulkiness_rules_json']=null;
    unset($row);
    $matrix=App\Views\OfferFreightPdfRenderer::html(App\Services\OfferFreightPdfDataService::prepare($matrixRows,120));
    $prefix=$name==='normal' ? $matrix.'<p style="font-size:8.4pt;color:#666;margin:2px 0 6px;">Legende: EUP = Europalette</p>' : '<p>Matrixende</p>';
    if($name==='boundary') $prefix='<div style="height:250mm;">Matrixende</div>';
    $html=$prefix.Renderer::html($json).'<div class="freight-free-text freight-free-text-after"><p>'.$following.'</p></div>';
    $mpdf=new Mpdf\Mpdf(['tempDir'=>$out.'/mpdf','margin_left'=>15,'margin_right'=>15,'margin_top'=>20,'margin_bottom'=>20,'default_font'=>'dejavusans','default_font_size'=>10]);
    $mpdf->WriteHTML('<style>'.$css.'</style>'.$html);
    $mpdf->Output($out.'/layout-'.$name.'-mpdf.pdf','F');
    $native=new SimplePdf();
    $native->paragraph('Matrixende',10);
    if($name==='boundary') $native->setYFromTop($native->mmToPt(270));
    Renderer::simplePdf($native,$json);
    $native->paragraph($following,10,13);
    file_put_contents($out.'/layout-'.$name.'-native.pdf',$native->output());
    foreach(['mpdf','native'] as $engine) {
        $pages=bulkinessWords($out.'/layout-'.$name.'-'.$engine.'.pdf');
        $all=[];$labels=0;
        foreach($pages as $words) {
            foreach($words as $word) {
                $all[]=$word['text'];
                contactRoleAssert($word['bottom']<790, $name.' '.$engine.': text crossed bottom margin');
                if(in_array($word['text'],['Sperrigkeit','Sperrigkeit:'],true)) {
                    $labels++;
                    $sameLine=array_filter($words,static fn(array $candidate):bool=>$candidate['x']>$word['x']+90 && abs($candidate['y']-$word['y'])<2);
                    contactRoleAssert(count($sameLine)>=4,$name.' '.$engine.': label separated from first value');
                }
            }
        }
        $text=implode(' ',$all);
        contactRoleAssert($labels===(int)ceil(count($rules)/10),$name.' '.$engine.': unexpected labels');
        foreach(App\Services\OfferFreightBulkinessService::lines($json) as $line) contactRoleAssert(substr_count($text,$line)===1,$name.' '.$engine.': lost or duplicated value '.$line);
        contactRoleAssert(str_contains($text,'Stellplatz gerundet.'),$name.' '.$engine.': following paragraph missing');
        if($name==='boundary') {
            contactRoleAssert(count($pages)===2,$engine.': boundary fixture must exercise page break');
            contactRoleAssert(!in_array('Sperrigkeit:',array_column($pages[0],'text'),true) && in_array('Sperrigkeit:',array_column($pages[1],'text'),true),$engine.': rules must move together onto next page');
        }
    }
}
echo "Bulkiness layout: both engines, aligned label/value, empty/single/two/100 rows, page boundary and following text passed\n";
