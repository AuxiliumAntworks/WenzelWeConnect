<?php
declare(strict_types=1);
require __DIR__.'/support/offer_block_instance_bootstrap.php';
use App\Services\{OfferBlockInstanceService,OfferBlockEditorRegistry,OfferPdfGenerationService};
use App\Views\OfferPdfDocumentRenderer;
// Isolated test icon: the PDF renderer expects the configured local branding asset.
$iconRel='storage/branding/framework-test-'.bin2hex(random_bytes(6)).'.svg';
$iconPath=dirname(__DIR__).'/'.$iconRel;
if(!is_dir(dirname($iconPath)))mkdir(dirname($iconPath),0700,true);
file_put_contents($iconPath,'<svg xmlns="http://www.w3.org/2000/svg" width="12" height="12"><circle cx="6" cy="6" r="4" fill="#82bc21"/></svg>');
register_shutdown_function(static fn()=>unlink($iconPath));
$contactPdo->exec('CREATE TABLE IF NOT EXISTS branding_assets(asset_key TEXT PRIMARY KEY,file_path TEXT,is_active INTEGER)');
$contactPdo->prepare("INSERT OR REPLACE INTO branding_assets VALUES('main_icon',?,1)")->execute([$iconRel]);
$pdo=instanceTestPdo();
$template=instanceTestTemplate(['code'=>'custom.text.rahmenvereinbarungen','name'=>'Rahmenvereinbarungen','default_title'=>'Rahmenvereinbarungen','default_content'=>'','default_text_align'=>'left','sector_code'=>'general','group_code'=>'terms','default_page_break_before'=>0,'default_display_number'=>'']);
OfferBlockInstanceService::create($pdo,$template,10,700,104);
$block=instanceTestRows($pdo)[0];
orderingAssertSame('',$block['content'],'New block must be empty');
orderingAssertSame('free_text',OfferBlockEditorRegistry::kind($block),'Text editor');
$block['content']=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Ergänzende Vereinbarung für <b>{customer.name}</b>: Übergabe nach Abstimmung.']],['type'=>'list','data'=>['style'=>'unordered','items'=>['Vereinbarter Ablauf bleibt erhalten.','Österreich – gültig nach Abstimmung.']]]]],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
$offer=pdfGenerationTestOffer();$settings=['font_family'=>'dejavusans','font_size_base'=>10,'font_size_heading'=>16];$rows=['blocks'=>[$block],'freight'=>[]];
$html=OfferPdfDocumentRenderer::bodyHtml($offer,$rows,$settings,104);
foreach(['Rahmenvereinbarungen','Ergänzende Vereinbarung','Müller &amp; Söhne','Vereinbarter Ablauf bleibt erhalten.'] as $expected)contactRoleAssert(str_contains($html,$expected),'PDF missing '.$expected);
contactRoleAssert(!str_contains($html,'{customer.name}')&&!str_contains($html,'"blocks"'),'JSON or variable leaked');
$binary=OfferPdfGenerationService::render($contactPdo,$offer,$rows,$settings,null,104);
contactRoleAssert(str_starts_with($binary,'%PDF-'),'Invalid PDF');
if($output=getenv('FRAMEWORK_PDF_OUTPUT'))file_put_contents($output,$binary);
echo "PASS framework instance creation, variable resolution, Editor.js paragraphs/list and real PDF generation\n";
