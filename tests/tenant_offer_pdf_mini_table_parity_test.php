<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_settings_parity_test.php';
use App\Views\OfferContentRenderer;
use App\Tenancy\TenantOfferPdfText;
use App\Tenancy\TenantOfferPdfRichText;
$miniCase=$argv[2]??'paragraphs';
$paragraphs=static fn(array $texts):string=>json_encode(['blocks'=>array_map(static fn($text)=>['type'=>'paragraph','data'=>['text'=>$text]],$texts)],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
$cases=[
 'paragraphs'=>$paragraphs(['Vorwort','Fracht | 100 €','Zoll | 0','Nachwort']),
 'plain'=>"Vorwort\nFracht | 100 €\nZoll | 0\nNachwort",
 'linebreaks'=>$paragraphs(['Vorwort<br>Fracht | 100 €<br>Zoll | 0<br>Nachwort']),
 'formatted'=>$paragraphs(['<b>A | B</b><br><em>C | D</em>','<u>E | F</u>']),
 'ragged'=>$paragraphs(['A | B','C | | 0 |','D | E | F']),
 'entities'=>$paragraphs(['&lt;img src=x onerror=alert(1)&gt; | &amp; Ende','Straße | Österreich &amp; Schweiz']),
 'pagebreak'=>"A | B\n{pdf_pagebreak}\nC | D",
 'prose'=>$paragraphs(['Abholung | Graz','Zustellung | Wien','oder','Abholung | Linz','Zustellung | Salzburg']),
 'header'=>json_encode(['blocks'=>[['type'=>'header','data'=>['text'=>'A | B','level'=>3]],['type'=>'paragraph','data'=>['text'=>'Normaler Text.']]]]),
 'variables'=>$paragraphs(['Angebot | {offer_number}','Kunde | {customer_name}']),
];
$long=[];for($i=1;$i<=90;$i++)$long[]='Position '.sprintf('%03d',$i).' | Synthetischer längerer Tabelleninhalt zur unveränderten Prüfung von Spaltenbreiten und Seitenumbrüchen.';
$cases['long']=$paragraphs($long);
contactRoleAssert(isset($cases[$miniCase]),'Unknown mini-table case');$input=$cases[$miniCase];
$expected=OfferContentRenderer::htmlForPdf($input,$offer,10,null,null,null);
$before=$contactPdo->queryCount;
$direct=(new TenantOfferPdfText())->render($input,$stand);$rich=(new TenantOfferPdfRichText())->render($input,$stand);
contactRoleAssert($contactPdo->queryCount===$before,'Mini-table rendering queried live data');
contactRoleAssert($direct===$expected,'Direct mini-table content differs: '.$miniCase);
contactRoleAssert($rich===$expected,'Rich-text paragraph batching differs: '.$miniCase);
// The ordinary document path must use the same table for main text and post-content.
$rows=['blocks'=>[pdfDocumentTestBlock('custom.text','Leistungen','free_text',['post_content'=>$input],['id'=>2,'offer_id'=>10,'display_number'=>'1','content'=>$input])],'freight'=>[]];
$test=$stand;unset($test['sha256']);$test['content']['offer_block_instances']=$rows['blocks'];$test['content']['offer_block_instances'][0]['config_json']=json_encode($rows['blocks'][0]['config_json']);$test['content']['offer_block_instances'][0]['sort_order']=1;
$legacy=OfferContentRenderer::normalizePageBreakHtml(App\Views\OfferPdfDocumentRenderer::bodyHtml($offer,$rows,$settings,null));
$before=$contactPdo->queryCount;$body=(new App\Tenancy\TenantOfferPdfDocument())->compose($test)['body_html'];
contactRoleAssert($contactPdo->queryCount===$before,'Document mini-table composition queried live data');
contactRoleAssert($body===$legacy,'Full main/post mini-table document differs: '.$miniCase);
if($miniCase==='entities')contactRoleAssert(!str_contains($body,'<img')&&!str_contains($body,'<script'),'Encoded cell content became active HTML');
if($miniCase==='ragged')contactRoleAssert(substr_count($rich,'width="25.0000%"')===12,'Adjacent paragraphs did not share four-column geometry');
if($miniCase==='header')contactRoleAssert(!str_contains($rich,'w-mini-table'),'Heading unexpectedly converted to table');
if($output){
 $test['sha256']=hash('sha256',json_encode($test,JSON_THROW_ON_ERROR));
 $reference=App\Services\OfferPdfGenerationService::render($contactPdo,$offer,$rows,$settings,null,null);
 $before=$contactPdo->queryCount;$candidate=(new App\Tenancy\TenantOfferPdfRenderer(sys_get_temp_dir().'/weconnect-mini-table-parity'))->render($test);
 contactRoleAssert($contactPdo->queryCount===$before,'PDF mini-table output queried live data');
 foreach(['legacy'=>$reference,'tenant'=>$candidate] as $name=>$bytes)file_put_contents($output.'/mini-'.$miniCase.'-'.$name.'.pdf',$bytes);
}
// Reject active or malformed editor content before it can reach the shared table renderer.
foreach(['<img src="https://example.test/x"> | Cell','<script>alert(1)</script> | Cell'] as $text){
 try{(new TenantOfferPdfRichText())->render($paragraphs([$text]),$stand);throw new RuntimeException('Unsafe table paragraph accepted');}catch(DomainException){}
}
try{(new TenantOfferPdfRichText())->render('{"blocks":[null]}',$stand);throw new RuntimeException('Malformed block accepted');}catch(DomainException){}
echo 'PASS mini tables '.$miniCase.': existing direct/rich/full main-post HTML, no live reads, safe captured values.'.PHP_EOL;
