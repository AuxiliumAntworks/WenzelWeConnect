<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_intro_parity_test.php';
use App\Services\OfferPdfIntroLayout as Intro;
use App\Services\OfferPdfCoverLayout as Cover;
$output=getenv('WECONNECT_INTRO_OUTPUT')?:sys_get_temp_dir().'/weconnect-intro-output';if(!is_dir($output))mkdir($output,0700,true);
$cover=Cover::values(['layout'=>'stacked','heading_case'=>'upper','number_font_size_pt'=>12,'customer_name_weight'=>'bold','repeat_heading_pages'=>'all_pages']);$intro=Intro::values(['layout'=>'metadata']);
$contactPdo->exec('CREATE TABLE offer_templates(id INTEGER PRIMARY KEY,pdf_layout_key TEXT,pdf_cover_intro_mode TEXT,pdf_cover_layout_json TEXT,pdf_intro_layout_json TEXT)');
$q=$contactPdo->prepare('INSERT INTO offer_templates VALUES(?,?,?,?,?)');
$q->execute([101,'annual','separate',json_encode($cover),json_encode($intro)]);$q->execute([102,'daily','separate',null,null]);
$offer['offer_number']='w-2026-aBc';$offer['template_id']=101;$offer['valid_from']='2027-01-01';$offer['valid_until']='2027-12-31';$offer['title']='Jahresofferte <Nord & Süd>';
$rows=pdfGenerationTestRows();$baseStand=$stand;
foreach(['annual','empty','long','missing-date','daily','custom-position'] as $case){
 $o=$offer;$r=$rows;$c=$cover;
 if($case==='empty')$r['blocks'][0]['content']='';
 if($case==='long')$r['blocks'][0]['content']=pdfGenerationTestText(str_repeat('Vollständiger langer Einleitungstext. ',300).' ENDE EINLEITUNG');
 if($case==='missing-date')unset($o['valid_from']);
 if($case==='daily')$o['template_id']=102;
 if($case==='custom-position'){$c['left_mm']=27;$c['top_mm']=23;$contactPdo->prepare('UPDATE offer_templates SET pdf_cover_layout_json=? WHERE id=101')->execute([json_encode($c)]);}
 $pdf=App\Services\OfferPdfGenerationService::render($contactPdo,$o,$r,$settings,null,null);file_put_contents($output.'/'.$case.'-legacy.pdf',$pdf);
 $s=$baseStand;$s['content']['offer']=$o+['tenant_id'=>1];$b=$r['blocks'];foreach($b as &$v){$v['config_json']=json_encode($v['config_json']);$v['sort_order']=$v['id'];}unset($v);$s['content']['offer_block_instances']=$b;
 $s['catalogs']['template'][$o['template_id']]=['id'=>$o['template_id'],'pdf_layout_key'=>$case==='daily'?'daily':'annual','pdf_cover_intro_mode'=>'separate','pdf_cover_layout_json'=>$case==='daily'?null:json_encode($c),'pdf_intro_layout_json'=>$case==='daily'?null:json_encode($intro)];
 unset($s['sha256']);$s['sha256']=hash('sha256',json_encode($s,JSON_THROW_ON_ERROR));$before=$contactPdo->queryCount;
 $pdf=(new App\Tenancy\TenantOfferPdfRenderer(sys_get_temp_dir().'/weconnect-intro-layout'))->render($s);file_put_contents($output.'/'.$case.'-tenant.pdf',$pdf);
 contactRoleAssert($contactPdo->queryCount===$before,'Tenant live reads');
 $html=(new App\Tenancy\TenantOfferPdfDocument())->compose($s)['body_html'];
 if($case==='annual'){contactRoleAssert(substr_count($html,'>ANGEBOT</div>')===0,'Annual heading duplicated in body');contactRoleAssert(substr_count($html,'>W-2026-ABC</div>')===0,'Annual number duplicated in body');contactRoleAssert($o['offer_number']==='w-2026-aBc','Stored number changed');}
 if($case==='daily')contactRoleAssert(!str_contains($html,'>ANGEBOT</div>'),'Daily heading changed');
 contactRoleAssert(substr_count($html,'Gültig von:')===($case==='daily'||$case==='empty'?0:1),'Metadata occurrence');
 if($case==='annual')contactRoleAssert(str_contains($html,'01.01.2027')&&str_contains($html,'Jahresofferte &lt;Nord &amp; Süd&gt;'),'Date or escaping');
 if($case==='missing-date')contactRoleAssert(str_contains($html,'Gültig von:')&&str_contains($html,'>-<'),'Missing date invented');
}
foreach([['layout'=>'invalid'],['text_gap_mm'=>-1],['text_gap_mm'=>81],['text_gap_mm'=>[]],['extra'=>1]] as $bad){try{Intro::values($bad);throw new RuntimeException('Invalid intro accepted');}catch(InvalidArgumentException){}}
contactRoleAssert(Intro::values(null)['layout']==='legacy','Historical layout changed');
echo "PASS: annual/daily/empty/long/missing date/custom position in both real renderers, escaped metadata, one introduction and zero tenant live reads.\n";
