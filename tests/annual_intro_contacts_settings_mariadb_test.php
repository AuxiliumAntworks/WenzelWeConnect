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
 check($daily===$get(12)&&$foreign===$get(14),'Daily/foreign template changed');
 $pdo->exec($migration);check($row===$get(11),'Not idempotent');
 rejects(fn()=>$settings->save(2,1,11,'separate',$settings::revision($before),2,null,$intro),'Stale form');
 $intro['contact_layout']='inline';$settings->save(2,1,11,'separate',$settings::revision($get(11)),2,null,$intro);$pdo->exec($migration);
 check(App\Services\OfferPdfIntroLayout::forOffer($pdo,['template_id'=>11])['contact_layout']==='inline','Later choice overwritten');
 $intro['contact_layout']='grouped';$settings->save(1,1,11,'separate',$settings::revision($get(11)),2,null,$intro);
 $old=$intro;unset($old['contact_layout'],$old['contact_link_color']);$settings->save(2,1,11,'separate',$settings::revision($get(11)),2,null,$old);
 check(App\Services\OfferPdfIntroLayout::forOffer($pdo,['template_id'=>11])['contact_layout']==='grouped','Old form clears mode');
 foreach(['red','#fff','" onclick="x',[],true] as $bad)rejects(fn()=>App\Services\OfferPdfIntroLayout::values(['contact_link_color'=>$bad]),'Invalid link color');
 rejects(fn()=>$settings->save(1,1,12,'separate',$settings::revision($get(12)),2,null,$intro),'Daily grouping accepted');
 rejects(fn()=>$settings->save(2,1,14,'separate',$settings::revision($get(14)),2,null,$intro),'Foreign template accepted');
 rejects(fn()=>$settings->save(3,1,11,'separate',$settings::revision($get(11)),2,null,$intro),'Blocked actor');
 $settings->save(1,1,14,'separate',$settings::revision($get(14)),2,null,$intro);check(App\Services\OfferPdfIntroLayout::forOffer($pdo,['template_id'=>14])['contact_layout']==='grouped','Sysadmin without membership');
 $pdo->exec('DELETE FROM user_roles WHERE user_id=1');rejects(fn()=>$settings->save(1,1,11,'separate',$settings::revision($get(11)),2,null,$intro),'Revoked global role');
 $row=$get(11);$intro['contact_layout']='inline';$pdo->exec('RENAME TABLE audit_logs TO hidden_audit');
 try{$settings->save(2,1,11,'separate',$settings::revision($row),2,null,$intro);throw new RuntimeException('Audit failure ignored');}catch(PDOException){}
 check($row===$get(11),'Audit rollback');
 echo "PASS: annual Wenzel-only seed, repeat safety, saved choices/reload, old/stale forms, daily/tenant boundaries, Sysadmin, blocked/revoked roles and audit rollback.\n";
}finally{$pdo->exec('DROP DATABASE `'.$db.'`');}
