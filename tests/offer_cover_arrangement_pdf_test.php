<?php
declare(strict_types=1);
// Nutzerauftrag 09.11.2026: optional cover arrangement (heading/number at own position, customer logo top left,
// "zwischen"/"und" with the offering company). Cover page only; following pages and unconfigured templates unchanged.
require __DIR__.'/tenant_offer_pdf_intro_parity_test.php';
use App\Services\OfferPdfCoverLayout as Cover;
use App\Services\OfferPdfCoverArrangement as Arrangement;

$words=static function(string $pdf,int $page):array {
    $file=tempnam(sys_get_temp_dir(),'cover-arr');file_put_contents($file,$pdf);
    $pipes=[];$proc=proc_open(['/opt/homebrew/bin/pdftotext','-bbox','-f',(string)$page,'-l',(string)$page,$file,'-'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    fclose($pipes[0]);$xml=stream_get_contents($pipes[1]);fclose($pipes[1]);fclose($pipes[2]);proc_close($proc);unlink($file);
    preg_match_all('~xMin="([\d.]+)" yMin="([\d.]+)" xMax="[\d.]+" yMax="[\d.]+">([^<]*)</word>~',(string)$xml,$m,PREG_SET_ORDER);
    return array_map(static fn($w)=>['x'=>(float)$w[1]*25.4/72,'y'=>(float)$w[2]*25.4/72,'t'=>html_entity_decode($w[3],ENT_QUOTES|ENT_HTML5,'UTF-8')],$m);
};
$find=static function(array $words,string $text):?array { foreach($words as $w) if($w['t']===$text) return $w; return null; };
$pageCount=static function(string $pdf):int { return preg_match_all('~/Type\s*/Page[^s]~',$pdf); };

// --- validation and stored contract ---
$config=['layout'=>'stacked','left_mm'=>20,'top_mm'=>15,'title_gap_mm'=>80,'recipient_gap_mm'=>50,'section_style'=>'labeled','customer_name_weight'=>'bold','heading_case'=>'upper','number_font_size_pt'=>12,'repeat_heading_pages'=>'all_pages','customer_logo_gap_mm'=>15,
    'heading_position'=>'custom','heading_custom_left_mm'=>'128','heading_custom_top_mm'=>'55','customer_logo_position'=>'top_left','parties_layout'=>'customer_and_company','parties_company_left_mm'=>'120','parties_customer_label'=>' zwischen ','parties_company_label'=>'und'];
$values=Cover::values($config);
contactRoleAssert($values['heading_custom_left_mm']===128.0 && $values['parties_customer_label']==='zwischen','Arrangement values normalized');
contactRoleAssert($values['heading_custom_label']==='Angebot:' || !isset($values['heading_custom_label']),'Label default');
foreach([['heading_custom_font_size_pt'=>'4'],['heading_custom_label'=>''],['heading_position'=>'right'],['heading_custom_top_mm'=>'300'],['parties_company_label'=>''],['parties_customer_label'=>"a\nb"],['parties_company_label'=>str_repeat('x',41)],['customer_logo_position'=>['top_left']]] as $invalid){
    try{Cover::values($invalid+$config);contactRoleAssert(false,'Invalid arrangement accepted: '.json_encode($invalid));}catch(InvalidArgumentException){}
}
contactRoleAssert(Arrangement::companyLines(['name'=>'WeCombi GmbH','signature_address'=>'Am Terminal 5A | 8402 Werndorf | Österreich'])===['WeCombi GmbH','Am Terminal 5A','8402 Werndorf','Österreich'],'Company address split at |');
contactRoleAssert(Arrangement::companyLines(['name'=>'X','signature_address'=>null])===['X'] && Arrangement::companyLines(null)===[],'Company without address');
$plain=Cover::values(['layout'=>'stacked','section_style'=>'labeled']);
contactRoleAssert(!Arrangement::customHeading($plain) && !Arrangement::withCompany($plain) && !Arrangement::logoTopLeft($plain),'Absent keys keep previous cover');
contactRoleAssert(!Arrangement::customHeading(Cover::values(['layout'=>'heading_top','heading_position'=>'custom'])),'Only stacked cover uses the own position');
$defaults=Cover::values(['layout'=>'stacked','heading_position'=>'top_left','heading_custom_left_mm'=>128,'heading_custom_top_mm'=>55,'customer_logo_position'=>'below_address','parties_layout'=>'customer','parties_company_left_mm'=>120,'parties_customer_label'=>'zwischen','parties_company_label'=>'und']);
contactRoleAssert(array_intersect_key($defaults,array_flip(Arrangement::KEYS))===[],'Previous-cover choices are not stored');

// --- legacy mPDF path ---
$contactPdo->exec('DROP TABLE IF EXISTS offer_templates');
$contactPdo->exec('CREATE TABLE offer_templates(id INTEGER PRIMARY KEY,pdf_layout_key TEXT,pdf_cover_intro_mode TEXT,pdf_cover_layout_json TEXT)');
$q=$contactPdo->prepare('INSERT INTO offer_templates VALUES(?,?,?,?)');
$q->execute([201,'annual','separate',json_encode($config)]);
$unarranged=array_diff_key($config,array_flip(Arrangement::KEYS));
$q->execute([202,'annual','separate',json_encode($unarranged)]);
$contactPdo->exec('CREATE TABLE IF NOT EXISTS offer_companies(id INTEGER PRIMARY KEY,name TEXT,signature_address TEXT)');
$contactPdo->prepare('INSERT INTO offer_companies(id,name,signature_address) VALUES(?,?,?)')->execute([77,'WeCombi GmbH','Am Terminal 5A | 8402 Werndorf | Österreich']);
$out=getenv('WECONNECT_COVER_OUTPUT');if($out&&!is_dir($out))mkdir($out,0700,true);
$arranged=array_replace($offer,['template_id'=>201,'offer_company_id'=>77,'title'=>'Jahresofferte 2027','project_name'=>'Intermodal']);
$rows=pdfGenerationTestRows('after');
$before=$contactPdo->queryCount;
$legacyPdf=App\Services\OfferPdfGenerationService::render($contactPdo,$arranged,$rows,$settings,null,null);
if($out)file_put_contents($out.'/legacy-arranged.pdf',$legacyPdf);
$p1=$words($legacyPdf,1);$p2=$words($legacyPdf,2);
$number=(string)$offer['offer_number'];
// One line as in the document system: "Angebot: <Nummer>" at 128/55 mm; no large heading on the cover.
$oneLine=static function(array $words,float $x)use($find,$number):bool {
    $label=$find($words,'Angebot:');$num=$find($words,$number);
    return $label!==null && $num!==null && abs($label['x']-$x)<1.5 && $label['y']>54 && $label['y']<58 && abs($num['y']-$label['y'])<0.5 && $num['x']>$label['x'];
};
contactRoleAssert($oneLine($p1,128),'Cover line "Angebot: Nummer" at 128/55 mm');
contactRoleAssert($find($p1,'ANGEBOT')===null,'No large heading or repeated heading on the cover');
$zw=$find($p1,'zwischen');$und=$find($p1,'und');
contactRoleAssert($zw!==null && abs($zw['x']-20)<1.5 && $find($p1,'Kunde')===null,'Customer label replaced by "zwischen"');
contactRoleAssert($und!==null && abs($und['x']-120)<1.5 && abs($und['y']-$zw['y'])<0.5,'"und" at 120 mm on the same height');
$company=$find($p1,'WeCombi');$terminal=$find($p1,'Terminal');
contactRoleAssert($company!==null && abs($company['x']-120)<1.5 && $company['y']>$und['y'] && $terminal!==null && $terminal['y']>$company['y'],'Company column below "und"');
$p2Title=$find($p2,'ANGEBOT');
contactRoleAssert($p2Title!==null && abs($p2Title['x']-20)<1.5 && $p2Title['y']<20,'Following page keeps the repeated heading top left');
// Reference: same template without arrangement; following pages must be identical in text and position.
$plainOffer=array_replace($arranged,['template_id'=>202]);
$plainPdf=App\Services\OfferPdfGenerationService::render($contactPdo,$plainOffer,$rows,$settings,null,null);
if($out)file_put_contents($out.'/legacy-unarranged.pdf',$plainPdf);
contactRoleAssert($pageCount($plainPdf)===$pageCount($legacyPdf),'Page count unchanged');
for($page=2;$page<=$pageCount($plainPdf);$page++) contactRoleAssert($words($plainPdf,$page)===$words($legacyPdf,$page),'Following page '.$page.' changed');
$pp1=$words($plainPdf,1);
contactRoleAssert($find($pp1,'Kunde')!==null && $find($pp1,'zwischen')===null && $find($pp1,'WeCombi')===null,'Unarranged cover unchanged');
$pTitle=$find($pp1,'ANGEBOT');contactRoleAssert($pTitle!==null && abs($pTitle['x']-20)<1.5,'Unarranged cover keeps heading top left');

// --- body html: logo position, escaping, header switch only in the deferred case ---
$logoOffer=$arranged+['customer_logo_path'=>''];
$html=App\Views\OfferPdfDocumentRenderer::bodyHtml($arranged,$rows,$settings+['cover_intro_mode'=>'separate','cover_layout'=>Cover::values($config),'repeat_page_heading'=>true,'page_heading_deferred'=>true,'cover_company_lines'=>['<b>X</b>','Straße']],null);
$first=explode(App\Views\OfferContentRenderer::pageBreakHtml(),$html)[0];
contactRoleAssert(substr_count($first,'<sethtmlpageheader name="wcOfferPageHeading" value="on" />')===1,'Deferred heading switch on the cover');
contactRoleAssert(!str_contains($first,'<b>X</b>') && str_contains($first,'&lt;b&gt;X&lt;/b&gt;'),'Company lines escaped');
$noDefer=App\Views\OfferPdfDocumentRenderer::bodyHtml($arranged,$rows,$settings+['cover_intro_mode'=>'separate','cover_layout'=>Cover::values($config)],null);
contactRoleAssert(!str_contains($noDefer,'sethtmlpageheader'),'No header switch without a defined deferred heading');

// --- captured tenant path with logo ---
$svg='<svg xmlns="http://www.w3.org/2000/svg" width="240" height="60"><rect width="240" height="60" fill="#173456"/><text x="15" y="40" font-size="28" fill="white">MUSTER</text></svg>';
$testStand=$stand;unset($testStand['sha256']);
$testStand['content']['offer']['template_id']=201;$testStand['content']['offer']['title']='Jahresofferte 2027';
$testStand['catalogs']['template'][201]=['id'=>201,'pdf_layout_key'=>'annual','pdf_cover_intro_mode'=>'separate','pdf_cover_layout_json'=>json_encode($config)];
$testStand['parties']['company']=['id'=>77,'name'=>'WeCombi GmbH','signature_address'=>'Am Terminal 5A | 8402 Werndorf | Österreich'];
$testStand['assets']['images']['customer_logo']=['content_base64'=>base64_encode($svg),'size'=>strlen($svg),'sha256'=>hash('sha256',$svg),'mime_type'=>'image/svg+xml'];
$coverHtml=(new App\Tenancy\TenantOfferPdfCover())->render($testStand,'',true,true,true);
contactRoleAssert(substr_count($coverHtml,'alt="Kundenlogo"')===1 && strpos($coverHtml,'cover-positioned-logo')<strpos($coverHtml,'cover-stacked'),'Logo only top left');
contactRoleAssert(str_contains($coverHtml,'>WeCombi GmbH</div>') && str_contains($coverHtml,'>8402 Werndorf</div>'),'Captured company lines');
$testStand['sha256']=hash('sha256',json_encode($testStand,JSON_THROW_ON_ERROR));
$before=$contactPdo->queryCount;
$tenantPdf=(new App\Tenancy\TenantOfferPdfRenderer(sys_get_temp_dir().'/weconnect-cover-arrangement'))->render($testStand);
contactRoleAssert($contactPdo->queryCount===$before,'Captured renderer reads live data');
if($out)file_put_contents($out.'/tenant-arranged.pdf',$tenantPdf);
$t1=$words($tenantPdf,1);$t2=$words($tenantPdf,2);
contactRoleAssert($oneLine($t1,128) && $find($t1,'ANGEBOT')===null,'Tenant cover line right, no repeated heading');
contactRoleAssert(($u=$find($t1,'und'))!==null && abs($u['x']-120)<1.5 && $find($t1,'WeCombi')!==null,'Tenant company column');
contactRoleAssert(($t2t=$find($t2,'ANGEBOT'))!==null && abs($t2t['x']-20)<1.5,'Tenant following page keeps repeated heading');
$historic=(new App\Tenancy\TenantOfferPdfCover())->render($stand,'',true);
contactRoleAssert(!str_contains($historic,'zwischen') && !str_contains($historic,'sethtmlpageheader'),'Frozen old stand unchanged');

// --- native fallback ---
$native=new App\Pdf\SimplePdf();
$heading=App\Services\OfferPdfPageHeading::fromCover($arranged,Cover::values($config),16);
contactRoleAssert(App\Services\OfferPdfPageHeading::skipsFirstPage($heading),'Native heading skips the cover');
$native->setPageHeading($heading);
App\Services\OfferPdfStackedCover::native($native,$arranged,Cover::values($config),15,16,true,['WeCombi GmbH','Am Terminal 5A']);
$native->addPage();$native->paragraph('Folgeseite');
$nativePdf=$native->output();if($out)file_put_contents($out.'/native-arranged.pdf',$nativePdf);
$n1=$words($nativePdf,1);$n2=$words($nativePdf,2);
contactRoleAssert($oneLine($n1,128) && $find($n1,'ANGEBOT')===null,'Native cover line right only');
contactRoleAssert(($nu=$find($n1,'und'))!==null && abs($nu['x']-120)<1.5 && ($nz=$find($n1,'zwischen'))!==null && abs($nu['y']-$nz['y'])<0.5,'Native labels');
contactRoleAssert($find($n2,'ANGEBOT')!==null,'Native following page keeps repeated heading');
$plainHeading=App\Services\OfferPdfPageHeading::fromCover($offer,Cover::values($unarranged),16);
contactRoleAssert(!array_key_exists('skip_first_page',$plainHeading),'Unarranged heading contract unchanged');
echo "PASS: cover arrangement in legacy, captured and native PDFs; following pages identical; unconfigured cover unchanged; validation and escaping.\n";
