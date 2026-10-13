<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
spl_autoload_register(static function(string $class):void {
 if(str_starts_with($class,'App\\')){ $path=dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php'; if(is_file($path))require $path; }
},true,true);
$assert=static function(bool $ok,string $message):void { if(!$ok)throw new RuntimeException($message); };
$targets=['surcharge.fuel','surcharge.length','surcharge.svs','custom.text.lade_entladebedingungen'];
$cases=[
 ['surcharge.fuel','Treibstoffzuschläge',['Dieselpreise von','bis','Aufschlag'],[['€ 1,000','€ 1,081','0 %'],['je weitere € 0,035 ein weiteres % Zuschlag','','']]],
 ['surcharge.length','Längenzuschläge',['von','bis','Tarif'],[['2,40 m','3,00 m','€ 25,00'],['3,01 m','4,00 m','auf Anfrage']]],
 ['surcharge.svs','SVS-Versicherung',['Warenwert','Tarif'],[['bis € 2.500,00','€ 2,30'],['über € 5.000,00','auf Anfrage']]],
 ['custom.text.lade_entladebedingungen','Lade- & Entladebedingungen',['Leistung','Tarif'],[['Beladung seitlich','inklusive'],['Entladung mit Hebebühne und vorheriger Terminvereinbarung','auf Anfrage']]],
];
$out=getenv('FLUSH_PDF_DIR');$baseline=getenv('FLUSH_BASELINE')==='1';
if($out){
 @mkdir($out,0700,true);
 $css=(new App\Views\ViewRenderer())->render('offers/pdf/styles',['settings'=>[],'marginLeft'=>15,'marginRight'=>15,'fontFamily'=>'dejavusans','fontSizeBase'=>10,'signatureTextFontSize'=>10,'freightMatrixRowPadding'=>2]);
 $pdf=new Mpdf\Mpdf(['tempDir'=>$out.'/mpdf','default_font'=>'dejavusans','margin_left'=>15,'margin_right'=>15]);$pdf->simpleTables=true;
 $pdf->WriteHTML($css,Mpdf\HTMLParserMode::HEADER_CSS);
}
foreach(array_merge($cases,[['custom.scale','Andere Staffel',['Bezeichnung','Tarif'],[['A & B','€ 0,00']]],['custom.text.lvs_versicherung','LVS',['Warenwert','Tarif'],[['€ 100,00','€ 1,00']]],['surcharge.additional_costs','Mehrkosten',['Art','Tarif'],[['Wartezeit','€ 10,00']]]]) as [$code,$title,$headers,$rows]){
 foreach(['scale','table'] as $kind){
  foreach(['block_code','code'] as $key){
   $block=[$key=>$code,'title'=>'Umbenannter Baustein','config_json'=>json_encode(['editor'=>$kind])];
   if(App\Services\OfferBlockEditorRegistry::kind($block)!==$kind)continue;
   $data=[$kind.'_headers'=>$headers,$kind.'_rows'=>$rows];
   $adapter=$kind==='scale'?new App\Tenancy\TenantOfferPdfScale():new App\Tenancy\TenantOfferPdfTable();
   $html=$adapter->render($block,$data);
   $assert($html===App\Views\OfferBlockRenderer::structuredHtml($block,$data),'Output paths differ: '.$code);
   $dom=new DOMDocument();$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NOERROR|LIBXML_NOWARNING);$xp=new DOMXPath($dom);
   if(!$baseline){
    $flush=in_array($code,$targets,true)||$code==='surcharge.additional_costs';
    foreach($xp->query('//tr/*[1][not(@colspan)]') as $cell)$assert(str_contains($cell->getAttribute('class'),'data-cell-flush-left')===$flush,'Left edge scope: '.$code);
    $assert($xp->query('//tr/*[position()>1][contains(@class,"data-cell-flush-left")]')->length===0,'Other column changed');
   }
   foreach($rows as $row)foreach($row as $value)if($value!==''){
    $assert(str_contains($html,htmlspecialchars($value)),'Lost or unescaped value');
    $assert(str_contains(App\Views\OfferBlockRenderer::structuredPlain($block,$data),$value),'Plain fallback lost value');
   }
   if($kind==='scale')$assert($adapter->render($block,[$kind.'_headers'=>$headers,$kind.'_rows'=>[]])==='', 'Empty scale adds output');
  }
 }
 if($out&&in_array($code,$targets,true)){
  $kind=in_array($code,['surcharge.fuel','surcharge.svs'],true)?'scale':'table';
  $block=['block_code'=>$code,'config_json'=>json_encode(['editor'=>$kind])];
  $pdf->WriteHTML('<h2>'.htmlspecialchars($title).'</h2>'.App\Views\OfferBlockRenderer::structuredHtml($block,[$kind.'_headers'=>$headers,$kind.'_rows'=>$rows]));
 }
}
if($out){
 $pdf->AddPage();
 $rows=array_fill(0,90,['über € 300.000,00','auf Anfrage – individuelle Vereinbarung für diese Versicherungssumme']);
 $pdf->WriteHTML('<h2>SVS-Versicherung</h2>'.App\Views\OfferBlockRenderer::structuredHtml(['block_code'=>'surcharge.svs'],['scale_headers'=>['Warenwert','Tarif'],'scale_rows'=>$rows]));
 $pdf->Output($out.'/'.($baseline?'before':'after').'.pdf','F');
}
echo "PASS: both PDF paths, four blocks, renamed codes, other columns, unrelated scales, values, escapes, empty data and plain fallback.\n";
