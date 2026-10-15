<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_intro_parity_test.php';
use App\Services\OfferPdfIntroLayout as Intro;
use App\Services\OfferPdfCoverLayout as Cover;
$output=getenv('WECONNECT_INTRO_OUTPUT')?:sys_get_temp_dir().'/weconnect-intro-output';if(!is_dir($output))mkdir($output,0700,true);
$cover=Cover::values(['layout'=>'stacked']);$intro=Intro::values(['layout'=>'metadata']);
$contactPdo->exec('CREATE TABLE offer_templates(id INTEGER PRIMARY KEY,pdf_layout_key TEXT,pdf_cover_intro_mode TEXT,pdf_cover_layout_json TEXT,pdf_intro_layout_json TEXT)');
$q=$contactPdo->prepare('INSERT INTO offer_templates VALUES(?,?,?,?,?)');
$q->execute([101,'annual','separate',json_encode($cover),json_encode($intro)]);$q->execute([102,'daily','separate',null,null]);$q->execute([103,'daily','separate',json_encode($cover),json_encode($intro)]);
$offer['template_id']=101;$offer['valid_from']='2027-01-01';$offer['valid_until']='2027-12-31';$offer['title']='Jahresofferte <Nord & Süd>';
$rows=pdfGenerationTestRows();$baseStand=$stand;
foreach(['annual','empty','long','missing-date','daily','daily-missing-date','custom-position'] as $case){
 $o=$offer;$r=$rows;$c=$cover;
 if($case==='empty')$r['blocks'][0]['content']='';
 if($case==='long')$r['blocks'][0]['content']=pdfGenerationTestText(str_repeat('Vollständiger langer Einleitungstext. ',300).' ENDE EINLEITUNG');
 if($case==='missing-date')unset($o['valid_from']);
 if($case==='daily')$o['template_id']=102;
 if($case==='daily-missing-date'){$o['template_id']=103;$o['title']='Tagespreisofferte';unset($o['valid_from']);}
 if($case==='custom-position'){$c['left_mm']=27;$c['top_mm']=23;$c['heading_case']='upper';$c['number_font_size_pt']=14;$contactPdo->prepare('UPDATE offer_templates SET pdf_cover_layout_json=? WHERE id=101')->execute([json_encode($c)]);}
 $pdf=App\Services\OfferPdfGenerationService::render($contactPdo,$o,$r,$settings,null,null);file_put_contents($output.'/'.$case.'-legacy.pdf',$pdf);
 $s=$baseStand;$s['content']['offer']=$o+['tenant_id'=>1];$b=$r['blocks'];foreach($b as &$v){$v['config_json']=json_encode($v['config_json']);$v['sort_order']=$v['id'];}unset($v);$s['content']['offer_block_instances']=$b;
 $s['catalogs']['template'][$o['template_id']]=['id'=>$o['template_id'],'pdf_layout_key'=>in_array($case,['daily','daily-missing-date'],true)?'daily':'annual','pdf_cover_intro_mode'=>'separate','pdf_cover_layout_json'=>$case==='daily'?null:json_encode($c),'pdf_intro_layout_json'=>$case==='daily'?null:json_encode($intro)];
 unset($s['sha256']);$s['sha256']=hash('sha256',json_encode($s,JSON_THROW_ON_ERROR));$before=$contactPdo->queryCount;
 $pdf=(new App\Tenancy\TenantOfferPdfRenderer(sys_get_temp_dir().'/weconnect-intro-layout'))->render($s);file_put_contents($output.'/'.$case.'-tenant.pdf',$pdf);
 contactRoleAssert($contactPdo->queryCount===$before,'Tenant live reads');
 $html=(new App\Tenancy\TenantOfferPdfDocument())->compose($s)['body_html'];
 contactRoleAssert(substr_count($html,'Gültig von:')===(in_array($case,['daily','daily-missing-date','empty'],true)?0:1),'Metadata occurrence');
 if($case==='annual')contactRoleAssert(str_contains($html,'01.01.2027</td>')&&str_contains($html,'Jahresofferte &lt;Nord &amp; Süd&gt;')&&str_contains($html,'Kontaktperson:</td><td')&&str_contains($html,'Processor &lt;One&gt;'),'Date, contact or escaping');
 if($case==='missing-date')contactRoleAssert(str_contains($html,'<td style="padding:0;border:0;vertical-align:top;">-</td>'),'Missing date invented');
 if($case==='daily-missing-date')contactRoleAssert(str_contains($html,'Gültig bis:</td><td')&&str_contains($html,'31.12.2027</td>')&&!str_contains($html,'Gültig von:')&&!str_contains($html,'>-</td>'),'Daily introduction still prints missing start');
}
foreach([['layout'=>'invalid'],['text_gap_mm'=>-1],['text_gap_mm'=>81],['text_gap_mm'=>[]],['title_date_gap_mm'=>-1],['date_contact_gap_mm'=>81],['extra'=>1]] as $bad){try{Intro::values($bad);throw new RuntimeException('Invalid intro accepted');}catch(InvalidArgumentException){}}
contactRoleAssert(\App\Services\OfferPdfIntroduction::dateRows(['valid_from'=>null,'valid_until'=>'2027-12-31'],'daily')===[['Gültig bis:','31.12.2027']],'Daily missing start row');
contactRoleAssert(\App\Services\OfferPdfIntroduction::dateRows(['valid_from'=>null,'valid_until'=>'2027-12-31'],'annual')===[['Gültig von:','-'],['Gültig bis:','31.12.2027']],'Annual missing start changed');
foreach(['daily','annual'] as $kind){
 $pdf=new \App\Pdf\SimplePdf();
 \App\Services\OfferPdfIntroduction::native($pdf,['offer_number'=>'TEST-1','title'=>'Tagespreisofferte','valid_from'=>null,'valid_until'=>'2027-12-31'],$intro,$cover,15,16,[],'Einleitung',false,null,$kind);
 file_put_contents($output.'/native-missing-date-'.$kind.'.pdf',$pdf->output());
}
contactRoleAssert(Intro::values(null)['layout']==='legacy','Historical layout changed');
contactRoleAssert(Intro::values(['layout'=>'metadata'])['title_date_gap_mm']===10.0 && Intro::values(['layout'=>'metadata'])['date_contact_gap_mm']===10.0,'Default group gaps');
echo "PASS: annual/daily/empty/long/missing date/custom position in both real renderers, escaped metadata, one introduction and zero tenant live reads.\n";
