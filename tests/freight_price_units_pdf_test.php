<?php
declare(strict_types=1);
namespace App\Services {
    final class OfferPdfDataService { public static function rows(...$args): array { return $GLOBALS['unitNativeRows']; } public static function coverContacts(...$args):array{return [[],[]];} public static function coverData(...$args):array{return ['customerLogoPath'=>'','customerLines'=>['Synthetischer Kunde'],'coverAddress'=>'','processorContact'=>[],'salesContact'=>[]];} }
}
namespace {
require __DIR__.'/support/offer_freight_pdf_bootstrap.php';
use App\Services\OfferFreightPriceUnit as Unit;
use App\Views\OfferFreightPdfRenderer as Renderer;
$pdo=$contactPdo;$offer=pdfGenerationTestOffer(['template_id'=>1]);$id=10;
$pdo->exec('CREATE TABLE IF NOT EXISTS offer_templates (id INTEGER PRIMARY KEY,pdf_layout_key TEXT,pdf_cover_intro_mode TEXT)');
$cols=App\Core\DatabaseSchema::columns($pdo,'offer_templates');
if(!isset($cols['pdf_layout_key']))$pdo->exec('ALTER TABLE offer_templates ADD pdf_layout_key TEXT');
$pdo->exec("INSERT OR IGNORE INTO offer_templates(id) VALUES (1)");
$marginLeft=$marginRight=15;$marginTop=$marginBottom=20;
$pdfFontFamily='Helvetica';$pdfFontSizeBase=10;$pdfFontSizeHeading=16;
$data=[Unit::DATA=>['code'=>'kg_shipment','label'=>'je kg je Sendung']];
$block=freightPdfBlock(120,10,$data);$lines=freightPdfGrid(3,6);
$rows=['blocks'=>[$block],'freight'=>$lines];$GLOBALS['unitNativeRows']=$rows;
$source=file_get_contents(__DIR__.'/../app/Services/OfferPdfService.php');
$start=strpos($source,'$renderNativePdf = static function()');$end=strpos($source,'        // Wichtig: Die ursprüngliche Angebotsformatierung',$start);
eval('namespace App\\Services; use App\\Pdf\\SimplePdf; '.substr($source,$start,$end-$start));
$prepared=App\Services\OfferFreightPdfDataService::prepare($lines,120,$data);
$base=$prepared;$base['block_data']=[];
// Nutzerentscheidung 09.11.2026: annual and daily show the unit; unknown layouts stay unchanged.
contactRoleAssert(str_contains(Renderer::html($prepared,'daily'),'Preis der Matrix: je kg je Sendung'),'Daily unit missing.');
orderingAssertSame(Renderer::html($base,'daily'),Renderer::html(['block_data'=>[]]+$base,'daily'),'Old daily matrix changed.');
orderingAssertSame(Renderer::html($base),Renderer::html($prepared),'Unknown template changed.');
orderingAssertSame(Renderer::html($base,'annual'),Renderer::html($base),'Old annual matrix changed.');
foreach(App\Services\FreightPriceUnitCatalog::options(App\Services\FreightPriceUnitCatalog::defaults()) as $code=>$label){
    $copy=$prepared;$copy['block_data'][Unit::DATA]=compact('code','label');
    foreach(['annual','daily'] as $kind) contactRoleAssert(str_contains(Renderer::html($copy,$kind),'Preis der Matrix: '.$label),'Missing default unit '.$code.'/'.$kind);
}
$original=$prepared;
$out=getenv('PRICE_UNITS_PDF_DIR')?:sys_get_temp_dir().'/weconnect-price-units-pdf';if(!is_dir($out))mkdir($out,0700,true);
foreach(['annual','daily'] as $kind){
    $pdo->prepare('UPDATE offer_templates SET pdf_layout_key=? WHERE id=1')->execute([$kind]);
    $html=App\Views\OfferPdfDocumentRenderer::bodyHtml($offer,$rows,['pdf_template_kind'=>$kind],104);
    contactRoleAssert(str_contains($html,'Preis der Matrix: je kg je Sendung'),'Standalone template gate failed '.$kind);
    $grouped=App\Views\OfferLogisticsPdfRenderer::childPdfHtml($block,$data,$offer,$rows,104,['pdf_template_kind'=>$kind]);
    contactRoleAssert(str_contains($grouped,'Preis der Matrix: je kg je Sendung'),'Grouped template gate failed '.$kind);
    file_put_contents($out.'/'.$kind.'-native.pdf',$renderNativePdf());
    require_once dirname(__DIR__).'/vendor/autoload.php';
    $mpdf=new Mpdf\Mpdf(['tempDir'=>$out.'/mpdf','margin_left'=>15,'margin_right'=>15,'margin_top'=>20,'margin_bottom'=>20,'default_font'=>'dejavusans','default_font_size'=>10]);
    $css=App\Views\OfferPdfDocumentRenderer::styles(['font_family'=>'dejavusans','font_size_base'=>10,'font_size_heading'=>16]);
    $mpdf->WriteHTML('<style>'.$css.'</style>'.Renderer::html($prepared,$kind));$mpdf->Output($out.'/'.$kind.'-mpdf.pdf','F');
    foreach(['native','mpdf'] as $engine){$text=[];exec('pdftotext '.escapeshellarg($out.'/'.$kind.'-'.$engine.'.pdf').' -',$text,$rc);$text=implode("\n",$text);
        contactRoleAssert($rc===0&&str_contains($text,'Preis der Matrix: je kg je Sendung'),'PDF unit missing '.$kind.'/'.$engine);
        contactRoleAssert(str_contains($text,'1.457,65'),'Price changed '.$kind.'/'.$engine);
    }
}
orderingAssertSame($original,$prepared,'Renderer mutated prices or snapshot.');
// Captured tenant renderer must use the saved unit, with no live settings read.
$stand=['tenant_id'=>1,'offer_id'=>10,'design'=>['tenant_id'=>1,'values'=>App\Tenancy\TenantDesignCatalog::defaults()],
 'parties'=>['recipient'=>['id'=>10,'name'=>'Synthetischer Kunde']],'catalogs'=>['template'=>[1=>['pdf_layout_key'=>'annual']]],'content'=>['offer'=>$offer+['tenant_id'=>1],
 'offer_block_instances'=>[$block],
 'offer_freight_matrices'=>[['id'=>1,'tenant_id'=>1,'offer_id'=>10,'block_instance_id'=>120,'price_basis'=>'KG','currency'=>'EUR']],
 'offer_freight_matrix_rows'=>[['id'=>1,'offer_matrix_id'=>1,'row_label'=>'bis 10 kg','sort_order'=>1]],
 'offer_freight_matrix_cells'=>[['offer_matrix_id'=>1,'offer_matrix_row_id'=>1,'zone_no'=>1,'zone_label'=>'Zone 1','price'=>1457.65,'currency'=>'EUR']]]];
$guard=new class extends PDO{public int $calls=0;public function __construct(){}public function prepare(string $q,array $o=[]):PDOStatement|false{$this->calls++;throw new LogicException('Live read');}public function query(string $q,?int $mode=null,mixed ...$a):PDOStatement|false{$this->calls++;throw new LogicException('Live read');}};
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$guard);
foreach(['annual','daily'] as $kind){$stand['catalogs']['template'][1]['pdf_layout_key']=$kind;$html=(new App\Tenancy\TenantOfferPdfMatrices())->render($stand)[1]['html'];contactRoleAssert(str_contains($html,'Preis der Matrix: je kg je Sendung'),'Captured template gate failed '.$kind);}
$stand['catalogs']['template'][1]['pdf_layout_key']='legacy_other';contactRoleAssert(!str_contains((new App\Tenancy\TenantOfferPdfMatrices())->render($stand)[1]['html'],'Preis der Matrix:'),'Unknown captured layout changed.');
contactRoleAssert($guard->calls===0,'Captured PDF queried live catalog.');
echo "PASS price units PDF: six defaults, annual+daily HTML/native/mPDF, unknown layouts unchanged, grouped and captured paths, historical unchanged, zero captured live reads, unchanged prices.\n";
}
