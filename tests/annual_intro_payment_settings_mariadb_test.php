<?php
declare(strict_types=1);
ob_start();require __DIR__.'/setup_intro_http.php';ob_end_clean();
try {
 $settings=new App\Services\OfferPdfTemplateSettings($pdo);$get=fn($id)=>$pdo->query('SELECT * FROM offer_templates WHERE id='.(int)$id)->fetch();
 $pdo->exec("UPDATE offer_templates SET pdf_layout_key='annual',pdf_intro_layout_json='{\"layout\":\"metadata\",\"text_gap_mm\":37}' WHERE id=14");
 $daily=$get(12);$foreign=$get(14);$before=$get(11);
 $migration=file_get_contents(dirname(__DIR__).'/_database/migrations/441_annual_intro_contact_layout.sql');
 $pdo->exec($migration);$row=$get(11);$intro=App\Services\OfferPdfIntroLayout::values($row['pdf_intro_layout_json']);
 check($intro['contact_layout']==='grouped'&&$intro['date_contact_gap_mm']===6.0&&$intro['text_gap_mm']===50.0,'Annual seed');

 $pdo->exec(file_get_contents(dirname(__DIR__).'/_database/migrations/442_annual_intro_title_divider.sql'));
 $migration=file_get_contents(dirname(__DIR__).'/_database/migrations/451_annual_intro_payment_terms.sql');
 $pdo->exec($migration);$row=$get(11);$intro=App\Services\OfferPdfIntroLayout::values($row['pdf_intro_layout_json']);
 check($intro['title_display']==='hide'&&$intro['sales_contact_display']==='hide'&&$intro['text_divider']==='line'&&$intro['text_gap_mm']===50.0,'Revision migration/default gap');
 check($intro['payment_terms_position']==='right','Payment migration');
 check($daily===$get(12)&&$foreign===$get(14),'Daily/foreign template changed');
 $pdo->exec($migration);check($row===$get(11),'Not idempotent');
 rejects(fn()=>$settings->save(2,1,11,'separate',$settings::revision($before),2,null,$intro),'Stale form');
 $intro['contact_layout']='inline';$settings->save(2,1,11,'separate',$settings::revision($get(11)),2,null,$intro);$pdo->exec($migration);
 check(App\Services\OfferPdfIntroLayout::forOffer($pdo,['template_id'=>11])['contact_layout']==='inline','Later choice overwritten');
 $intro['contact_layout']='grouped';$settings->save(1,1,11,'separate',$settings::revision($get(11)),2,null,$intro);
 $old=$intro;unset($old['payment_terms_position'],$old['contact_layout'],$old['contact_link_color'],$old['title_display'],$old['text_divider'],$old['sales_contact_display']);$settings->save(2,1,11,'separate',$settings::revision($get(11)),2,null,$old);
 check(App\Services\OfferPdfIntroLayout::forOffer($pdo,['template_id'=>11])['contact_layout']==='grouped','Old form clears mode');
 check(App\Services\OfferPdfIntroLayout::forOffer($pdo,['template_id'=>11])['payment_terms_position']==='right','Old form resets payment');
 check(App\Services\OfferPdfIntroLayout::forOffer($pdo,['template_id'=>11])['title_display']==='hide'&&App\Services\OfferPdfIntroLayout::forOffer($pdo,['template_id'=>11])['sales_contact_display']==='hide'&&App\Services\OfferPdfIntroLayout::forOffer($pdo,['template_id'=>11])['text_divider']==='line','Old form resets revision');
 foreach(['payment_terms_position'=>'right','title_display'=>'hide','sales_contact_display'=>'hide','text_divider'=>'line'] as $key=>$value)rejects(fn()=>$settings->save(1,1,12,'separate',$settings::revision($get(12)),2,null,[$key=>$value]),'Daily revision setting accepted');
 foreach(['red','#fff','" onclick="x',[],true] as $bad)rejects(fn()=>App\Services\OfferPdfIntroLayout::values(['contact_link_color'=>$bad]),'Invalid link color');
 rejects(fn()=>$settings->save(1,1,12,'separate',$settings::revision($get(12)),2,null,$intro),'Daily grouping accepted');
 rejects(fn()=>$settings->save(2,1,14,'separate',$settings::revision($get(14)),2,null,$intro),'Foreign template accepted');
 rejects(fn()=>$settings->save(3,1,11,'separate',$settings::revision($get(11)),2,null,$intro),'Blocked actor');
 $settings->save(1,1,14,'separate',$settings::revision($get(14)),2,null,$intro);check(App\Services\OfferPdfIntroLayout::forOffer($pdo,['template_id'=>14])['contact_layout']==='grouped','Sysadmin without membership');
 $intro['payment_terms_position']='none';$intro['title_display']='show';$intro['sales_contact_display']='show';$intro['text_divider']='none';$settings->save(2,1,11,'separate',$settings::revision($get(11)),2,null,$intro);$saved=$get(11);$pdo->exec($migration);check($saved===$get(11),'Explicit later choices overwritten');
 $pdo->exec('DELETE FROM user_roles WHERE user_id=1');rejects(fn()=>$settings->save(1,1,11,'separate',$settings::revision($get(11)),2,null,$intro),'Revoked global role');
 $row=$get(11);$intro['contact_layout']='inline';$pdo->exec('RENAME TABLE audit_logs TO hidden_audit');
 try{$settings->save(2,1,11,'separate',$settings::revision($row),2,null,$intro);throw new RuntimeException('Audit failure ignored');}catch(PDOException){}
 check($row===$get(11),'Audit rollback');
 echo "PASS: annual payment Wenzel-only seed, repeat safety, saved choices/reload, old/stale forms, daily/tenant boundaries, Sysadmin, blocked/revoked roles and audit rollback.\n";
}finally{$pdo->exec('DROP DATABASE `'.$db.'`');}
