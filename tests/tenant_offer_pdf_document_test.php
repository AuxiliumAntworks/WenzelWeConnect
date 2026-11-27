<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
function documentAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$design=App\Tenancy\TenantDesignCatalog::defaults();$design['pdf_footer_left_template']='{offer_number} / {customer_name}';
$stand=['tenant_id'=>1,'offer_id'=>7,'design'=>['tenant_id'=>1,'values'=>$design],
 'structure_rules'=>App\Services\OfferStructureService::defaultRules(),
 'parties'=>['recipient'=>['id'=>9,'name'=>'Synthetischer Kunde','street'=>'Teststraße 1','zip'=>'1010','city'=>'Wien'],'customer_contacts'=>[],'internal_contacts'=>[]],
 'assets'=>['letterhead'=>null,'maps'=>[],'images'=>['customer_logo'=>null]],
 'content'=>['offer'=>['id'=>7,'tenant_id'=>1,'customer_id'=>9,'offer_number'=>'TEST-007','title'=>'Synthetisches Testangebot','offer_date'=>'2026-09-22','valid_until'=>'2026-10-22'],
 'offer_block_instances'=>[
 ['id'=>1,'offer_id'=>7,'block_code'=>'intro.signature','title'=>'Einleitung','content'=>'Vielen Dank für Ihre Anfrage zu {offer.number}.','data_json'=>'{"page_break_mode":"after"}','sort_order'=>1],
 ['id'=>2,'offer_id'=>7,'block_code'=>'logistics.services','title'=>'Logistik','sort_order'=>2],
 ['id'=>3,'offer_id'=>7,'block_code'=>'freight.matrix','title'=>'Frachtkosten','structure_parent_id'=>2,'sort_order'=>3,'content'=>'Preise pro Sendung.'],
 ['id'=>4,'offer_id'=>7,'block_code'=>'custom.notes','title'=>'Hinweise','content'=>'Dieses Dokument enthält ausschließlich synthetische Testdaten.','sort_order'=>4]],
 'offer_freight_matrices'=>[['id'=>5,'offer_id'=>7,'block_instance_id'=>3,'name'=>'Österreich','price_basis'=>'PAL','load_unit_code'=>'EUP','currency'=>'EUR']],
 'offer_freight_matrix_rows'=>[['id'=>6,'offer_matrix_id'=>5,'row_label'=>'1 EUP','sort_order'=>1]],
 'offer_freight_matrix_cells'=>[['offer_matrix_id'=>5,'offer_matrix_row_id'=>6,'zone_no'=>1,'zone_label'=>'Nord','price'=>'123.45','currency'=>'EUR']]]];
$sign=static function(array $value):array{unset($value['sha256']);$value['sha256']=hash('sha256',json_encode($value,JSON_THROW_ON_ERROR));return $value;};
$guard=new class extends PDO {public int $calls=0;public function __construct(){}
 public function prepare(string $q,array $options=[]):PDOStatement|false{$this->calls++;throw new LogicException('Live database');}
 public function query(string $q,?int $fetchMode=null,mixed ...$args):PDOStatement|false{$this->calls++;throw new LogicException('Live database');}};
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$guard);
$composer=new App\Tenancy\TenantOfferPdfDocument();$composed=$composer->compose($stand);
foreach(['TEST-007','Vielen Dank','1 Logistik','1.1 Frachtkosten','123,45','Hinweise'] as $text)documentAssert(str_contains($composed['body_html'],$text),'Missing document content: '.$text);
$previous=-1;
foreach(['Vielen Dank','1 Logistik','1.1 Frachtkosten','123,45','Hinweise'] as $text){
 $position=strpos($composed['body_html'],$text);
 documentAssert($position!==false&&$position>$previous,'Document order changed: '.$text);$previous=$position;
}
$renderer=new App\Tenancy\TenantOfferPdfRenderer(sys_get_temp_dir().'/weconnect-document-mpdf');
$pdf=$renderer->render($sign($stand));documentAssert(str_starts_with($pdf,'%PDF-'),'No PDF output');
$reader=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-document-reader']);
$pages=$reader->setSourceFile(setasign\Fpdi\PdfParser\StreamReader::createByString($pdf));documentAssert($pages===3,'Legacy separate cover/intro/content page flow changed');
foreach(['unknown','legacy','maps','tampered','bad_letterhead'] as $case){
 $bad=$stand;
 if($case==='unknown')$bad['content']['offer_block_instances'][3]['content']='{wenzel.unsupported_signature}';
 if($case==='legacy')$bad['content']['offer_freight_tariff_lines']=[['id'=>1]];
 if($case==='maps')$bad['assets']['maps']=[['id'=>1]];
 if($case==='bad_letterhead')$bad['assets']['letterhead']=['mime_type'=>'application/pdf','content_base64'=>base64_encode('bad'),'size'=>3,'sha256'=>'wrong'];
 $bad=$sign($bad);if($case==='tampered')$bad['content']['offer']['title']='tampered';
 try{$renderer->render($bad);throw new RuntimeException('Unsupported document accepted: '.$case);}catch(DomainException){}
}
// A real captured letterhead is parsed from memory, never a current filesystem path.
$paper=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-letterhead-test']);$paper->WriteHTML('<p style="color:#cccccc">SYNTHETISCHES BRIEFPAPIER</p>');$paperBytes=$paper->Output('','S');
$withPaper=$stand;$withPaper['assets']['letterhead']=['mime_type'=>'application/pdf','content_base64'=>base64_encode($paperBytes),'size'=>strlen($paperBytes),'sha256'=>hash('sha256',$paperBytes)];
documentAssert(str_starts_with($renderer->render($sign($withPaper)),'%PDF-'),'Captured letterhead failed');
documentAssert($guard->calls===0,'Document rendering performed live reads');
if($path=getenv('TENANT_DOCUMENT_TEST_PDF'))file_put_contents($path,$pdf);
echo "Captured PDF document: cover/text/matrix order, page breaks, real letterhead import, fingerprint and complete rejection of unsupported content passed.\n";
