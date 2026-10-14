<?php
require __DIR__.'/OfferAutomaticIntroReference.php';
$_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';
$addColumns=static function(string $table,array $columns)use($pdo):void{$known=array_column($pdo->query('SHOW COLUMNS FROM '.$table)->fetchAll(),'Field');foreach($columns as$name=>$definition)if(!in_array($name,$known,true))$pdo->exec('ALTER TABLE '.$table.' ADD '.$name.' '.$definition);};
$addColumns('offer_structure_rules',['created_at'=>'DATETIME','updated_at'=>'DATETIME']);
$pdo->exec('ALTER TABLE offer_structure_rules MODIFY id INT AUTO_INCREMENT, ADD UNIQUE KEY intro_rule_area(area_key)');
$addColumns('offer_blocks',['name'=>'VARCHAR(100)','code'=>'VARCHAR(100)','block_type'=>'VARCHAR(80)','config_json'=>'TEXT','group_code'=>'VARCHAR(100)','structure_area_key'=>'VARCHAR(80)']);
$addColumns('offer_text_templates',['block_id'=>'INT NULL','title'=>'VARCHAR(180)','content'=>'LONGTEXT','text_align'=>'VARCHAR(20)','is_active'=>'INT DEFAULT 1','is_default'=>'INT DEFAULT 0','sort_order'=>'INT DEFAULT 100']);
$addColumns('offer_block_instances',['block_id'=>'INT','block_code'=>'VARCHAR(100)','content'=>'LONGTEXT','edit_status'=>'VARCHAR(20) DEFAULT "open"','updated_by'=>'INT','updated_at'=>'DATETIME','group_code'=>'VARCHAR(100)']);
$pdo->exec("INSERT INTO offers(id,tenant_id,customer_id,offer_number,title,status,approval_status) VALUES(9910,$w,1,'SYNTH-INTRO','Intro','draft','not_requested'),(9911,$g,1,'SYNTH-FOREIGN','Foreign','draft','not_requested')");
$pdo->exec("INSERT INTO tenant_offer_assignments VALUES($w,9910,1),($g,9911,1)");
$pdo->exec("INSERT INTO tenant_user_action_overrides(user_id,tenant_id,scope_code,action_code,is_allowed) VALUES(1,$w,'offers','action.offers.edit',1) ON DUPLICATE KEY UPDATE is_allowed=1");
$pdo->exec("INSERT INTO offer_blocks(id,name,code,block_type,config_json,group_code) VALUES(9910,'Intro','intro.signature','intro_text','{}','intro'),(45,'Tagespreis','freight.spot','freight_spot','{\"editor\":\"freight_spot\"}','freight_spot'),(9912,'Ansprechpartner','wenzel.contact_persons_placeholder','text','{}','contact_persons'),(9913,'Lagerlogistik','warehouse.logistics','warehouse_logistics','{\"editor\":\"warehouse_logistics\"}','warehouse_logistics')");
$pdo->exec("INSERT INTO tenant_offer_resources VALUES('block',9910,$w),('block',45,$w),('block',9912,$w),('block',9913,$w)");
$pdo->exec("INSERT INTO offer_text_templates(id,block_id,title,content,text_align,is_active,is_default,sort_order) VALUES(9910,NULL,'Einleitung * Standard','<p>Standard</p>','left',1,1,10),(9911,NULL,'Einleitung * Tagespreis','<p>Tagespreis</p>','center',1,1,10),(9912,9910,'Einleitung * Standard','FOREIGN WINNER','right',1,1,0)");
$pdo->exec("INSERT INTO tenant_offer_resources VALUES('text_template',9910,$w),('text_template',9911,$w),('text_template',9912,$g)");
// Native reference cases exclude the deliberate foreign candidate, then test exclusion separately.
$pdo->exec('UPDATE offer_text_templates SET is_active=0 WHERE id=9912');
$intro=new App\Tenancy\TenantOfferAutomaticIntro($pdo);
$introCatalogState=static function()use($pdo):string{$all=[];foreach(['offer_blocks','offer_text_templates','offer_structure_rules','tenant_offer_resources','tenant_offer_resource_grants']as$table)$all[$table]=$pdo->query('SELECT * FROM '.$table.' ORDER BY 1,2')->fetchAll(PDO::FETCH_ASSOC);return serialize($all);};
$setupIntro=static function(bool $daily,array $data=[],bool $mixed=false)use($pdo):void{
 $pdo->exec('DELETE FROM offer_block_instances WHERE offer_id=9910');
 $pdo->exec("UPDATE offers SET status='draft',sent_at=NULL,approval_status='not_requested' WHERE id=9910");
 $s=$pdo->prepare('INSERT INTO offer_block_instances(id,offer_id,block_id,block_code,title,content,data_json,sort_order,document_sort_order,is_enabled,edit_status,updated_by,updated_at) VALUES(?,9910,?,?,?,?,?,10,10,1,"open",NULL,NULL)');
 $s->execute([99100,9910,'intro.signature','Einleitung','MANUELL',json_encode($data)]);
 $s->execute([99102,9912,'wenzel.contact_persons_placeholder','Ansprechpartner','Kontakt','{}']);
 if($daily)$s->execute([99101,45,'freight.spot','Tagespreis','PREISE','{}']);
 if($mixed)$s->execute([99103,9913,'warehouse.logistics','Lager','LAGER','{}']);
 // A disabled intro and a foreign offer instance must never be edited.
 $pdo->exec('DELETE FROM offer_block_instances WHERE id IN(99104,99105)');
 $pdo->exec("INSERT INTO offer_block_instances(id,offer_id,block_id,block_code,content,data_json,is_enabled,edit_status) VALUES(99104,9910,9910,'intro.signature','DISABLED','{}',0,'open'),(99105,9911,9910,'intro.signature','FOREIGN','{}',1,'open')");
};
$readIntro=static fn():array=>$pdo->query('SELECT id,offer_id,block_id,block_code,content,data_json,is_enabled,edit_status,updated_by,updated_at FROM offer_block_instances WHERE id BETWEEN 99100 AND 99105 ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
// Frozen operational reference remains unchanged. Retain its status effects only:
// content/data replacement is the explicitly removed behavior in this work package.
$applyIntroStatusReference=static function()use($pdo):int{
 $before=$pdo->query('SELECT id,content,data_json,edit_status,updated_by,updated_at FROM offer_block_instances WHERE offer_id=9910')->fetchAll(PDO::FETCH_ASSOC);
 App\Services\OfferAutomaticIntroReference::applyAutomaticIntro($pdo,9910,1);
 foreach($before as$row){
  $s=$pdo->prepare('SELECT edit_status FROM offer_block_instances WHERE id=?');$s->execute([$row['id']]);
  $same=$s->fetchColumn()===$row['edit_status'];
  $sql='UPDATE offer_block_instances SET content=?,data_json=?'.($same?',updated_by=?,updated_at=?':'').' WHERE id=?';
  $values=[$row['content'],$row['data_json']];if($same){$values[]=$row['updated_by'];$values[]=$row['updated_at'];}$values[]=$row['id'];
  $pdo->prepare($sql)->execute($values);
 }
 return 0;
};
$pdo->exec('SET timestamp=1791378000');$comparisons=0;
foreach([[false,[],false],[true,[],false],[true,[],true],[false,['auto_intro_template_profile'=>'standard','auto_intro_template_manually_edited'=>true],false],[true,['auto_daily_price_intro_template_applied'=>true],false],[true,['auto_intro_template_profile'=>'standard','other'=>'keep'],false],[false,['auto_intro_template_profile'=>'daily_price'],false]]as[$daily,$data,$mixed]){
 $setupIntro($daily,$data,$mixed);repairAssert(App\Services\OfferContactRoleService::isPureDailyPriceOffer($pdo,9910)===($daily&&!$mixed),"Fixture profile differs from intended business case");$count=$applyIntroStatusReference();$reference=$readIntro();
 $setupIntro($daily,$data,$mixed);$catalogBefore=$introCatalogState();$actual=$intro->apply(1,$w,9910);repairAssert($introCatalogState()===$catalogBefore,"Automatic intro modified shared catalog/rules or grants");repairAssert($count===$actual&&$reference===$readIntro(),'Automatic intro reference mismatch case '.$comparisons);$comparisons++;
 $before=$readIntro();repairAssert($intro->apply(1,$w,9910)===0&&$before===$readIntro(),'Same-profile repetition overwrote manually retained content/status');
}
$setupIntro(false);$pdo->exec('UPDATE offer_text_templates SET is_active=1 WHERE id=9912');$intro->apply(1,$w,9910);repairAssert($pdo->query('SELECT content FROM offer_block_instances WHERE id=99100')->fetchColumn()==='MANUELL','Foreign template replaced retained content');
$setupIntro(false);$pdo->exec("INSERT INTO tenant_offer_resource_grants VALUES('text_template',9912,$w,1,NOW())");$intro->apply(1,$w,9910);repairAssert($pdo->query('SELECT content FROM offer_block_instances WHERE id=99100')->fetchColumn()==='MANUELL','Granted template replaced retained content');
$pdo->exec("DELETE FROM tenant_offer_resource_grants WHERE resource_kind='text_template' AND resource_id=9912 AND tenant_id=$w");$setupIntro(false);$intro->apply(1,$w,9910);repairAssert($pdo->query('SELECT content FROM offer_block_instances WHERE id=99100')->fetchColumn()==='MANUELL','Revoked template replaced retained content');
$setupIntro(true);$pdo->exec('UPDATE offer_text_templates SET is_active=0 WHERE id=9911');$intro->apply(1,$w,9910);$state=$readIntro();repairAssert($state[0]['content']==='MANUELL'&&$state[0]['edit_status']==='complete','Missing daily template changed legacy status/text rule');$pdo->exec('UPDATE offer_text_templates SET is_active=1 WHERE id=9911');
$setupIntro(false);$before=$readIntro();foreach([fn()=>$intro->apply(1,$g,9910),fn()=>$intro->apply(1,$w,9911)]as$call)$fails($call);repairAssert($before===$readIntro(),'Foreign context wrote blocks');
$pdo->exec("UPDATE users SET status='locked' WHERE id=1");$fails(fn()=>$intro->apply(1,$w,9910));$pdo->exec("UPDATE users SET status='active' WHERE id=1");
$pdo->exec("UPDATE tenant_user_action_overrides SET is_allowed=0 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.edit'");$fails(fn()=>$intro->apply(1,$w,9910));
$setupIntro(true);$pdo->exec('INSERT IGNORE INTO user_roles VALUES(1,90)');$pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");
try{repairAssert($intro->apply(1,$w,9910)===0,'Sysadmin blocked by missing membership or explicit deny');repairAssert($readIntro()[0]['edit_status']==='complete'&&$readIntro()[0]['content']==='MANUELL','Sysadmin did not preserve text during daily status maintenance');$setupIntro(false);$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90');$fails(fn()=>$intro->apply(1,$w,9910));}finally{$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90');$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");$pdo->exec("UPDATE tenant_user_action_overrides SET is_allowed=1 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.edit'");}
$setupIntro(true);$before=$readIntro();$pdo->exec("CREATE TRIGGER intro_failure BEFORE UPDATE ON offer_block_instances FOR EACH ROW BEGIN IF NEW.id=99102 AND NEW.edit_status<>OLD.edit_status THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic intro failure'; END IF; END");
try{try{$intro->apply(1,$w,9910);throw new RuntimeException('Failure not raised');}catch(PDOException){}}finally{$pdo->exec('DROP TRIGGER intro_failure');}
repairAssert($before===$readIntro(),'Failure left partial completion/text changes');
foreach(['sent','accepted','review']as$status){$setupIntro(false);$pdo->prepare('UPDATE offers SET status=? WHERE id=9910')->execute([$status]);$before=$readIntro();$locked=App\Services\OfferEditLockService::isLocked($pdo->query('SELECT * FROM offers WHERE id=9910')->fetch());$updated=$intro->apply(1,$w,9910);repairAssert($locked?($updated===0&&$before===$readIntro()):$updated===0,'Existing edit-lock rule changed: '.$status);}
$setupIntro(true);$pdo->exec('RENAME TABLE offer_text_templates TO intro_templates_temporarily_absent');
try{repairAssert($intro->apply(1,$w,9910)===0,'Absent template table invented content');$state=$readIntro();repairAssert($state[0]['content']==='MANUELL'&&$state[0]['edit_status']==='complete','Absent template table changed daily completion');}finally{$pdo->exec('RENAME TABLE intro_templates_temporarily_absent TO offer_text_templates');}
$setupIntro(false);$before=$readIntro();$pdo->exec("UPDATE tenant_offer_resources SET owner_tenant_id=$g WHERE resource_kind='block' AND resource_id=9910");
try{repairAssert($intro->apply(1,$w,9910)===0,'Global intro block hidden by legacy owner');}finally{$pdo->exec("UPDATE tenant_offer_resources SET owner_tenant_id=$w WHERE resource_kind='block' AND resource_id=9910");}
$pdo->beginTransaction();try{try{$intro->apply(1,$w,9910);throw new RuntimeException('Caller transaction accepted');}catch(LogicException){}}finally{$pdo->rollBack();}
$_ENV['APP_ENV']='production';$fails(fn()=>$intro->apply(1,$w,9910));$_ENV['APP_ENV']='local';
$pdo->exec('SET timestamp=DEFAULT');
echo "Automatic intro: $comparisons native status-reference cases with content/metadata preservation, profile/manual retention, ignored own/explicit/revoked templates, no foreign/disabled writes, locked offers, account/action/Sysadmin/role boundaries and atomic rollback passed.\n";
