<?php
declare(strict_types=1);
// Nutzerentscheidungen 12.11.2026: „|“ im Sperrigkeit-Freitext trennt Spalten im PDF, letzte Spalte
// rechtsbündig (pdf.table.numeric), kürzere Zeilen von links aufgefüllt; „||“ füllt den Zwischenraum
// an dieser Stelle mit Punkten (Block kompakt). Alle Mandanten und Vorlagen; Zeilen ohne „|“ unverändert.
$root=dirname(__DIR__);
require $root.'/vendor/autoload.php';
require $root.'/app/bootstrap.php';
use App\Views\OfferFreightBulkinessRenderer as Renderer;

function bulkTableAssert(bool $ok,string $message): void { if(!$ok){fwrite(STDERR,"FAIL: $message\n");exit(1);} }
$out=sys_get_temp_dir().'/bulkiness-table-'.getmypid();@mkdir($out.'/mpdf',0700,true);

/** Render with the production mPDF settings (simpleTables) or SimplePdf and return pdftotext words. */
function bulkTableWords(string $json,string $engine,string $out): array
{
    $file=$out.'/'.md5($json).'-'.$engine.'.pdf';
    if($engine==='native'){$pdf=new App\Pdf\SimplePdf();Renderer::simplePdf($pdf,$json);$pdf->paragraph('Folgetext',10,13);file_put_contents($file,$pdf->output());}
    else{$pdf=new Mpdf\Mpdf(['tempDir'=>$out.'/mpdf','default_font'=>$engine,'default_font_size'=>10,'simpleTables'=>true,'packTableData'=>false]);
        $pdf->shrink_tables_to_fit=1;$pdf->use_kwt=false;$pdf->WriteHTML(Renderer::html($json).'<p>Folgetext</p>');$pdf->Output($file,'F');}
    $lines=[];exec('pdftotext -bbox '.escapeshellarg($file).' -',$lines,$code);bulkTableAssert($code===0,'PDF extraction failed');
    $dom=new DOMDocument();$dom->loadXML(implode("\n",$lines));$words=[];
    foreach($dom->getElementsByTagName('word') as $word){
        $entry=['t'=>$word->textContent,'x0'=>(float)$word->getAttribute('xMin'),'x1'=>(float)$word->getAttribute('xMax'),'y'=>round((float)$word->getAttribute('yMin'))];
        bulkTableAssert($entry['x1']<580,'Word crosses right margin: '.$entry['t'].' ('.$engine.')');
        $words[]=$entry;
    }
    return $words;
}
function bulkFind(array $words,string $text): array { return array_values(array_filter($words,static fn(array $w): bool => $w['t']===$text)); }
function bulkSame(array $values): bool { return count($values)>1 && max($values)-min($values)<0.6; }

// Line layout stays in use without „|“; historical numeric rows never become a table.
$plain=json_encode([['kg'=>'1750','unit'=>'ldm'],['text'=>'m³ / 250 kg']],JSON_THROW_ON_ERROR);
bulkTableAssert(!str_contains(Renderer::html($plain),'freight-bulkiness--table') && str_contains(Renderer::html($plain),'1.750 kg je ldm<br>m³ / 250 kg'),'Line layout changed without pipe');

// Two columns: plain „|“ and „||“ rows share the right-aligned last column.
$two=json_encode([['text'=>'m³ || 250 kg'],['text'=>'Europalette| 500 kg'],['text'=>'Gitterboxpalette||1500 kg'],['text'=>'| <b>IBC</b> & Co | 1.000 kg |'],['kg'=>'333.5','unit'=>'cbm']],JSON_THROW_ON_ERROR);
$html=Renderer::html($two);
bulkTableAssert(str_contains($html,'freight-bulkiness--table') && str_contains($html,'class="pdf-table-numeric"') && substr_count($html,'<dottab')===2,'Table layout, numeric column or dots missing');
bulkTableAssert(str_contains($html,'&lt;b&gt;IBC&lt;/b&gt; &amp; Co') && !str_contains($html,'<b>IBC'),'Cell text not escaped');
bulkTableAssert(!preg_match('/>[^<]*\|[^<]*</',$html),'Separator printed in HTML');

// Three columns: rows fill from the left, „||“ inside a row, dots after a wrapped cell.
$three=json_encode([['text'=>'Kiste || 20 kg | je Stück'],['text'=>'IBC | 1.000 kg'],['text'=>'Gitterbox | 500 kg || je Stellplatz'],
    ['text'=>str_repeat('Langer Text ',10).'|| 12.500 kg'],['text'=>'Sonder | '.str_repeat('W',60).' | x']],JSON_THROW_ON_ERROR);

foreach(['dejavusans','helvetica','native'] as $engine){
    $words=bulkTableWords($two,$engine,$out);
    $text=implode(' ',array_column($words,'t'));
    bulkTableAssert(!str_contains($text,'|') && str_contains($text,'333,5 kg je cbm') && str_contains($text,'Folgetext'),'Two-column content wrong ('.$engine.')');
    bulkTableAssert(bulkSame(array_map(static fn(string $t): float => bulkFind($words,$t)[0]['x0'],['m³','Europalette','Gitterboxpalette','<b>IBC</b>'])),'First column not aligned ('.$engine.')');
    $cbm=bulkFind($words,'cbm')[0]['y'];
    $kg=array_values(array_filter(bulkFind($words,'kg'),static fn(array $w): bool => $w['y']!==$cbm));
    bulkTableAssert(count($kg)===4 && bulkSame(array_column($kg,'x1')),'Last column not right-aligned ('.$engine.')');
    // Dots only in the „||“ rows, between the label text and the value.
    $dots=array_values(array_filter($words,static fn(array $w): bool => (bool)preg_match('/^\.{3,}$/',$w['t'])));
    bulkTableAssert(count($dots)===2,'Expected two dot leaders ('.$engine.'): '.count($dots));
    foreach([['m³',$dots[0]],['Gitterboxpalette',$dots[1]]] as [$label,$dot]){
        $left=bulkFind($words,$label)[0];
        bulkTableAssert($dot['y']===$left['y'] && $dot['x0']>$left['x1'] && $dot['x1']<min(array_column($kg,'x0')),'Dots misplaced after '.$label.' ('.$engine.')');
    }

    $words=bulkTableWords($three,$engine,$out);
    bulkTableAssert(abs(bulkFind($words,'1.000')[0]['x0']-bulkFind($words,'20')[0]['x0'])<0.6,'Short row not filled from the left ('.$engine.')');
    bulkTableAssert(bulkSame([bulkFind($words,'Stück')[0]['x1'],bulkFind($words,'Stellplatz')[0]['x1'],bulkFind($words,'x')[0]['x1']]),'Last column not right-aligned in three-column table ('.$engine.')');
    $dots=array_values(array_filter($words,static fn(array $w): bool => (bool)preg_match('/^\.{3,}$/',$w['t'])));
    bulkTableAssert(count($dots)===3,'Expected three dot leaders ('.$engine.'): '.count($dots));
    $lastText=bulkFind($words,'Text');$lastText=$lastText[count($lastText)-1];
    bulkTableAssert(bulkFind($words,'12.500')[0]['y']===$lastText['y'] && $dots[2]['y']===$lastText['y'],'Value after wrapped dotted cell not on the dotted line ('.$engine.')');
    bulkTableAssert(substr_count(implode('',array_column($words,'t')),'W')===60,'Long cell truncated ('.$engine.')');
}
echo "Bulkiness table: pipe columns, left fill, right-aligned last column, || dot leaders, escaping, long cells, line layout (simpleTables mPDF + native) passed\n";
