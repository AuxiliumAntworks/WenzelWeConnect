<?php
declare(strict_types=1);
// Nutzerauftrag 12.11.2026: Jahresofferte-Deckblatt – Kunden-Ansprechpartner rechts in eigener Spalte „Ansprechpartner“
// (Position wie WeCombi-Spalte „und“, eine durchgehende Linie, nur Name fett). Links bleiben Firma und Anschrift unter „Kunde“.
// Nur Deckblatt; Folgeseiten und Vorlagen ohne diese Wahl unverändert.
require __DIR__.'/tenant_offer_pdf_intro_parity_test.php';
use App\Services\OfferPdfCoverLayout as Cover;
use App\Services\OfferPdfCoverArrangement as Arrangement;

$words=static function(string $pdf,int $page):array {
    $file=tempnam(sys_get_temp_dir(),'cover-cc');file_put_contents($file,$pdf);
    $pipes=[];$proc=proc_open(['/opt/homebrew/bin/pdftotext','-bbox','-f',(string)$page,'-l',(string)$page,$file,'-'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    fclose($pipes[0]);$xml=stream_get_contents($pipes[1]);fclose($pipes[1]);fclose($pipes[2]);proc_close($proc);unlink($file);
    preg_match_all('~xMin="([\d.]+)" yMin="([\d.]+)" xMax="[\d.]+" yMax="[\d.]+">([^<]*)</word>~',(string)$xml,$m,PREG_SET_ORDER);
    return array_map(static fn($w)=>['x'=>(float)$w[1]*25.4/72,'y'=>(float)$w[2]*25.4/72,'t'=>html_entity_decode($w[3],ENT_QUOTES|ENT_HTML5,'UTF-8')],$m);
};
$find=static function(array $words,string $text):?array { foreach($words as $w) if($w['t']===$text) return $w; return null; };
$pageCount=static function(string $pdf):int { return preg_match_all('~/Type\s*/Page[^s]~',$pdf); };

// Production values of the Wenzel/GlobalMind Jahresofferte (templates 2 and 9) plus the new choice.
$base=['layout'=>'stacked','left_mm'=>20,'top_mm'=>15,'title_gap_mm'=>80,'recipient_gap_mm'=>50,'customer_name_weight'=>'bold','heading_case'=>'upper','number_font_size_pt'=>12,'repeat_heading_pages'=>'all_pages','section_style'=>'labeled','customer_logo_gap_mm'=>15,'block_line_style'=>'02'];
$config=$base+['parties_layout'=>'customer_and_contacts','parties_company_left_mm'=>'120','parties_contacts_label'=>' Ansprechpartner ','parties_customer_label'=>'zwischen','parties_company_label'=>'und'];

// --- validation and stored contract ---
$values=Cover::values($config);
contactRoleAssert($values['parties_layout']==='customer_and_contacts' && $values['parties_company_left_mm']===120.0 && $values['parties_contacts_label']==='Ansprechpartner','Contacts arrangement normalized');
contactRoleAssert(!isset($values['parties_customer_label']) && !isset($values['parties_company_label']),'Company labels not stored for the contacts column');
contactRoleAssert(Arrangement::label($values,'parties_contacts_customer_label')==='Kunde','Left label defaults to „Kunde“');
contactRoleAssert(Arrangement::withContacts($values) && !Arrangement::withCompany($values) && !Arrangement::customHeading($values),'Only the contacts column is active');
contactRoleAssert(Arrangement::label(Cover::values(array_diff_key($config,['parties_contacts_label'=>1])),'parties_contacts_label')==='Ansprechpartner','Default label „Ansprechpartner“');
foreach([['parties_contacts_customer_label'=>''],['parties_contacts_label'=>''],['parties_contacts_label'=>"a\nb"],['parties_contacts_label'=>str_repeat('x',41)],['parties_layout'=>'contacts']] as $invalid){
    try{Cover::values($invalid+$config);contactRoleAssert(false,'Invalid contacts arrangement accepted: '.json_encode($invalid));}catch(InvalidArgumentException){}
}
contactRoleAssert(!Arrangement::withContacts(Cover::values(['layout'=>'stacked','section_style'=>'legacy','parties_layout'=>'customer_and_contacts'])),'Contacts column requires „Beschriftungen und Linien“');
$company=Cover::values($base+['parties_layout'=>'customer_and_company','parties_contacts_label'=>'Ansprechpartner','parties_contacts_customer_label'=>'Kunde']);
contactRoleAssert(!isset($company['parties_contacts_label']) && !isset($company['parties_contacts_customer_label']) && Arrangement::withCompany($company),'Company arrangement (WeCombi) unchanged, no contacts label stored');
$back=Cover::values($base+['parties_layout'=>'customer','parties_company_left_mm'=>120,'parties_contacts_label'=>'Ansprechpartner']);
contactRoleAssert(array_intersect_key($back,array_flip(Arrangement::KEYS))===[],'Previous choice stores nothing');
contactRoleAssert(Arrangement::splitCustomerLines(['A','B','C'],1)===[['A'],['B','C']] && Arrangement::splitCustomerLines(['A'],5)===[['A'],[]],'Split of customer lines');

$assertCover=static function(array $p1,string $path)use($find):void {
    $kunde=$find($p1,'Kunde');$ap=$find($p1,'Ansprechpartner');
    contactRoleAssert($kunde!==null && abs($kunde['x']-20)<1.5,$path.': left label „Kunde“ unchanged');
    contactRoleAssert($ap!==null && abs($ap['x']-120)<1.5 && abs($ap['y']-$kunde['y'])<0.5,$path.': „Ansprechpartner“ at 120 mm on the same height');
    $ada=$find($p1,'Ada');$ben=$find($p1,'Ben');$gamma=$find($p1,'Gamma');
    contactRoleAssert($ada!==null && $ada['x']>=119 && $ada['y']>$ap['y'] && $ben!==null && $ben['x']>=119 && $ben['y']>$ada['y'] && $gamma!==null && $gamma['y']>$ben['y'],$path.': contacts listed below the label in the right column');
    $mueller=$find($p1,'Müller');
    contactRoleAssert($mueller!==null && abs($mueller['x']-20)<1.5 && abs($mueller['y']-$ada['y'])<0.5,$path.': customer and first contact start on the same line');
    foreach($p1 as $w) if(in_array($w['t'],['Ada','Ben','Alex','Alpha','Beta'],true)) contactRoleAssert($w['x']>=119,$path.': contact left of the column: '.$w['t']);
    contactRoleAssert($find($p1,'zwischen')===null && $find($p1,'und')===null,$path.': no company labels');
};

// --- legacy mPDF path ---
$contactPdo->exec('DROP TABLE IF EXISTS offer_templates');
$contactPdo->exec('CREATE TABLE offer_templates(id INTEGER PRIMARY KEY,pdf_layout_key TEXT,pdf_cover_intro_mode TEXT,pdf_cover_layout_json TEXT)');
$q=$contactPdo->prepare('INSERT INTO offer_templates VALUES(?,?,?,?)');
$q->execute([211,'annual','separate',json_encode($config)]);
$q->execute([212,'annual','separate',json_encode($base)]);
$out=getenv('WECONNECT_COVER_OUTPUT');if($out&&!is_dir($out))mkdir($out,0700,true);
$arranged=array_replace($offer,['template_id'=>211,'title'=>'Jahresofferte 2027','project_name'=>'Projekt Süd']);
$rows=pdfGenerationTestRows('after');
$legacyPdf=App\Services\OfferPdfGenerationService::render($contactPdo,$arranged,$rows,$settings,null,null);
if($out)file_put_contents($out.'/legacy-contacts.pdf',$legacyPdf);
$assertCover($words($legacyPdf,1),'Legacy');
$plainPdf=App\Services\OfferPdfGenerationService::render($contactPdo,array_replace($arranged,['template_id'=>212]),$rows,$settings,null,null);
if($out)file_put_contents($out.'/legacy-plain.pdf',$plainPdf);
contactRoleAssert($pageCount($plainPdf)===$pageCount($legacyPdf),'Page count unchanged');
for($page=2;$page<=$pageCount($plainPdf);$page++) contactRoleAssert($words($plainPdf,$page)===$words($legacyPdf,$page),'Following page '.$page.' changed');
$pp1=$words($plainPdf,1);
contactRoleAssert($find($pp1,'Ansprechpartner')===null && ($pa=$find($pp1,'Ben'))!==null && abs($pa['x']-20)<1.5,'Unconfigured cover keeps contacts below the customer');
// Heading and title above the customer labels are identical; the label line itself differs only by „Ansprechpartner“.
$kundeY=$find($pp1,'Kunde')['y'];
$top=static fn(array $w)=>array_values(array_filter($w,static fn($x)=>$x['y']<$kundeY-0.5));
contactRoleAssert($top($pp1)!==[] && $top($pp1)===$top($words($legacyPdf,1)),'Cover above the customer section unchanged');
contactRoleAssert(abs($find($words($legacyPdf,1),'Kunde')['y']-$kundeY)<0.01,'Customer label keeps its position');

// --- body html: bold names and escaping ---
$html=App\Views\OfferPdfDocumentRenderer::bodyHtml($arranged,$rows,$settings+['cover_intro_mode'=>'separate','cover_layout'=>Cover::values($config)],null);
$first=explode(App\Views\OfferContentRenderer::pageBreakHtml(),$html)[0];
contactRoleAssert(str_contains($first,'font-weight:bold;">Dr. Ada Alpha</div>') && str_contains($first,'font-weight:bold;">Ben Beta</div>'),'Contact names bold');
contactRoleAssert(substr_count($first,'cover-divider')>=2 && str_contains($first,'cover-parties-labels'),'One labels row with divider');
$escaped=App\Views\ViewRenderer::class;
$escHtml=(new App\Views\ViewRenderer())->render('offers/pdf/cover-stacked',['coverLayout'=>Cover::values($config),'customerLines'=>['Firma','<b>X</b>'],'customerNameLineCount'=>1,'customerName'=>'Firma','addressParts'=>[],'offer'=>['offer_number'=>'A-1','title'=>'','project_name'=>''],'documentLabel'=>'Angebot','documentNumber'=>'A-1','introSeparate'=>true,'introContentHtml'=>'','afterCoverHtml'=>'']);
contactRoleAssert(!str_contains($escHtml,'<b>X</b>') && str_contains($escHtml,'&lt;b&gt;X&lt;/b&gt;'),'Contact names escaped');

// --- captured tenant path ---
$testStand=$stand;unset($testStand['sha256']);
$testStand['content']['offer']['template_id']=211;$testStand['content']['offer']['title']='Jahresofferte 2027';
$testStand['catalogs']['template'][211]=['id'=>211,'pdf_layout_key'=>'annual','pdf_cover_intro_mode'=>'separate','pdf_cover_layout_json'=>json_encode($config)];
$coverHtml=(new App\Tenancy\TenantOfferPdfCover())->render($testStand,'',true,true,true);
contactRoleAssert(str_contains($coverHtml,'font-weight:bold;">Ada Alpha</div>') || str_contains($coverHtml,'font-weight:bold;">Dr. Ada Alpha</div>'),'Captured contacts bold in the right column');
$testStand['sha256']=hash('sha256',json_encode($testStand,JSON_THROW_ON_ERROR));
$before=$contactPdo->queryCount;
$tenantPdf=(new App\Tenancy\TenantOfferPdfRenderer(sys_get_temp_dir().'/weconnect-cover-contacts'))->render($testStand);
contactRoleAssert($contactPdo->queryCount===$before,'Captured renderer reads no live data');
if($out)file_put_contents($out.'/tenant-contacts.pdf',$tenantPdf);
$assertCover($words($tenantPdf,1),'Tenant');
$historic=(new App\Tenancy\TenantOfferPdfCover())->render($stand,'',true);
contactRoleAssert(!str_contains($historic,'Ansprechpartner</td>'),'Frozen old stand unchanged');

// --- native fallback ---
$native=new App\Pdf\SimplePdf();
App\Services\OfferPdfStackedCover::native($native,$arranged,Cover::values($config),15,16,true);
$native->addPage();$native->paragraph('Folgeseite');
$nativePdf=$native->output();if($out)file_put_contents($out.'/native-contacts.pdf',$nativePdf);
$assertCover($words($nativePdf,1),'Native');
echo "PASS: contacts column „Ansprechpartner“ in legacy, captured and native PDFs; following pages identical; unconfigured cover unchanged; validation and escaping.\n";
