<?php
declare(strict_types=1);
ob_start();require __DIR__.'/setup_daily_title_http.php';ob_end_clean();
try {
 $settings=new App\Services\OfferPdfTemplateSettings($pdo);$get=fn($id)=>$pdo->query('SELECT * FROM offer_templates WHERE id='.(int)$id)->fetch();
 $pdo->exec("UPDATE offer_templates SET pdf_layout_key='daily' WHERE id=14");
 $annual=$get(11);$foreign=$get(14);$before=$get(12);
 $migration=file_get_contents(dirname(__DIR__).'/_database/migrations/434_daily_offer_validity_range.sql');
 $pdo->exec($migration);$row=$get(12);$cover=App\Services\OfferPdfCoverLayout::values($row['pdf_cover_layout_json']);
 check($cover['validity_display']==='range','Missing range seed');
 $json=json_decode($row['pdf_cover_layout_json'],true);unset($json['validity_display']);check($json===json_decode($before['pdf_cover_layout_json'],true),'Other cover settings changed');
 check($annual===$get(11)&&$foreign===$get(14),'Annual or foreign tenant changed');
 $pdo->exec($migration);check($row===$get(12),'Migration not repeat safe');
 rejects(fn()=>$settings->save(2,1,12,'combined',$settings::revision($before),1,$cover),'Stale form accepted');
 $cover['validity_display']='legacy';$settings->save(2,1,12,'combined',$settings::revision($get(12)),1,$cover);$pdo->exec($migration);
 check(App\Services\OfferPdfCoverLayout::forOffer($pdo,['template_id'=>12])['validity_display']==='legacy','Explicit legacy overwritten');
 $cover['validity_display']='range';$settings->save(1,1,12,'combined',$settings::revision($get(12)),1,$cover);
 $oldForm=$cover;unset($oldForm['validity_display']);$settings->save(2,1,12,'combined',$settings::revision($get(12)),1,$oldForm);
 check(App\Services\OfferPdfCoverLayout::forOffer($pdo,['template_id'=>12])['validity_display']==='range','Older form erases setting');
 rejects(fn()=>$settings->save(1,1,11,'combined',$settings::revision($get(11)),1,$cover),'Annual range enabled');
 rejects(fn()=>$settings->save(2,1,14,'combined',$settings::revision($get(14)),1,$cover),'Foreign template accepted');
 rejects(fn()=>$settings->save(3,1,12,'combined',$settings::revision($get(12)),1,$cover),'Blocked actor accepted');
 foreach(['invalid',[],true] as $bad)rejects(fn()=>App\Services\OfferPdfCoverLayout::values(['validity_display'=>$bad]),'Invalid setting accepted');
 $pdo->exec('DELETE FROM user_roles WHERE user_id=1');rejects(fn()=>$settings->save(1,1,12,'combined',$settings::revision($get(12)),1,$cover),'Revoked sysadmin accepted');
 $pdo->exec('DELETE FROM role_permissions');rejects(fn()=>$settings->save(2,1,12,'combined',$settings::revision($get(12)),1,$cover),'Revoked normal role accepted');$pdo->exec('INSERT INTO role_permissions VALUES(2,1)');
 $row=$get(12);$cover['validity_display']='legacy';$pdo->exec('RENAME TABLE audit_logs TO hidden_audit');
 try{$settings->save(2,1,12,'combined',$settings::revision($row),1,$cover);throw new RuntimeException('Audit failure ignored');}catch(PDOException){}
 check($row===$get(12),'Audit failure failed rollback');
 echo "PASS: daily-only migration, repeat safety, saved choice/reload, older and conflicting forms, tenant boundaries, sysadmin, blocked/revoked roles, invalid inputs and audit rollback.\n";
}finally{$pdo->exec('DROP DATABASE `'.$db.'`');}
