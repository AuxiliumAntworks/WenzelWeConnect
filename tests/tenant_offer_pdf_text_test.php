<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
function textAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$values=App\Tenancy\TenantDesignCatalog::defaults();$values['color_primary']='#123456';
$stand=['tenant_id'=>1,'offer_id'=>7,'design'=>['tenant_id'=>1,'values'=>$values],
 'parties'=>['recipient'=>['id'=>9,'name'=>'Muster <img src="file:///secret"> & Partner']],
 'content'=>['offer'=>['id'=>7,'tenant_id'=>1,'customer_id'=>9,'offer_number'=>'TEST-007','offer_date'=>'2026-09-22']]];
$guard=new class extends PDO {public int $calls=0;public function __construct(){}
 public function prepare(string $query,array $options=[]):PDOStatement|false{$this->calls++;throw new LogicException('Live query');}
 public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false{$this->calls++;throw new LogicException('Live query');}};
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$guard);
$service=new App\Tenancy\TenantOfferPdfText();
$plain=$service->render('Angebot {{offer_number}} für {customer.name}',$stand);
textAssert(str_contains($plain,'TEST-007')&&!str_contains($plain,'<img'),'Plain variables injected markup');
$editor=json_encode(['blocks'=>[
 ['type'=>'header','data'=>['text'=>'Angebot {{offer.number}}','level'=>2]],
 ['type'=>'paragraph','data'=>['text'=>'<b>Guten Tag</b> {customer.name}']],
 ['type'=>'list','data'=>['style'=>'unordered','items'=>['Erster Punkt',['content'=>'Zweiter Punkt','items'=>['Unterpunkt']]]]],
 ['type'=>'paragraph','data'=>['text'=>'Vorher {seitenumbruch} Nachher']]]]);
$html=$service->render($editor,$stand);
foreach(['<b>Guten Tag</b>','TEST-007','Unterpunkt','color:#123456','WENZEL_PDF_PAGEBREAK','Vorher','Nachher'] as $expected)textAssert(str_contains($html,$expected),'Missing rendered text: '.$expected);
$dom=new DOMDocument();$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NOERROR|LIBXML_NOWARNING);
textAssert((new DOMXPath($dom))->query('//img|//*[@src]')->length===0,'External image emitted');
$spoof=$stand;$spoof['parties']['recipient']['name']='{"blocks":[{"type":"paragraph","data":{"text":"<b>not markup</b>"}}]}';
textAssert(!str_contains($service->render('{customer.name}',$spoof),'<b>'),'Replacement reinterpreted as Editor.js');
$badInputs=['{user.email}','{wenzel.signature}','{"blocks":broken}'];
$badInputs[]=json_encode(['blocks'=>[['type'=>'image','data'=>['file'=>['url'=>'file:///secret']]]]]);
$badInputs[]=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'<img src="https://example.invalid/a.png">']]]]);
// 27.11.2026 (Wenzel-Umschaltung): Unbekannte Platzhalter bleiben wie im bisherigen Weg als Text stehen; erfasste globale
// Textvariablen werden eingesetzt, ein fremder Erfassungsstand wird abgelehnt.
textAssert(str_contains($service->render('Firma {company.name} {{company.name}}',$stand),'{company.name} {{company.name}}'),'Unknown placeholder not kept as text');
$global=$stand;$global['global_text_variables']=['tenant_id'=>1,'values'=>['company.name'=>'Muster & Co']];
$globalHtml=$service->render(json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Firma {company.name}']]]]),$global);
textAssert(str_contains($globalHtml,'Muster &amp; Co')&&!str_contains($globalHtml,'{company.name}'),'Global text variable not replaced');
$foreignGlobal=$global;$foreignGlobal['global_text_variables']['tenant_id']=2;
try{$service->render('{company.name}',$foreignGlobal);throw new RuntimeException('Foreign global variables accepted');}catch(DomainException){}
foreach($badInputs as $bad){
 try{$service->render($bad,$stand);throw new RuntimeException('Unsupported content accepted');}catch(DomainException){}
}
$blockStand=$stand;$blockStand['structure_rules']=App\Services\OfferStructureService::defaultRules();
$blockStand['content']['offer_block_instances']=[['id'=>11,'offer_id'=>7,'is_enabled'=>1,'title'=>'Hinweise','block_code'=>'custom.notes','content'=>'Hinweis zu {offer.number}']];
textAssert(str_contains($service->renderBlock($blockStand,11),'TEST-007'),'Text block not connected to captured structure');
$blockStand['content']['offer_block_instances'][0]['is_enabled']=0;
try{$service->renderBlock($blockStand,11);throw new RuntimeException('Disabled text block rendered');}catch(DomainException){}
textAssert($guard->calls===0,'Text rendering used global settings');
if($path=getenv('TENANT_TEXT_TEST_PDF')){
 $layout=(new App\Tenancy\TenantOfferPdfLayout())->build($stand);
 $pdf=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-text-mpdf']);
 $pdf->WriteHTML($layout['css'],Mpdf\HTMLParserMode::HEADER_CSS);
 App\Services\OfferPdfGenerationService::writeHtmlSegmented($pdf,$html);
 $pdf->Output($path,'F');
}
echo "Captured PDF text: scalar variables, escaped values, lists, page breaks, explicit design, unsupported content and zero database reads passed.\n";
