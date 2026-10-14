<?php
use App\Services\OfferCreationTemplateCatalog as Presets;
use App\Services\OfferFormSaveService as PresetForm;
use App\Database\MigrationRunner;
function current_user_is_superadmin():bool{return false;}
$_ENV['OFFER_CREATION_TEMPLATES']='1';
$addGroupColumns('offer_block_template_sets',['code'=>'VARCHAR(190) UNIQUE','description'=>'TEXT','sort_order'=>'INT','created_at'=>'DATETIME','updated_at'=>'DATETIME']);
$pdo->exec('ALTER TABLE offer_block_template_sets MODIFY id INT UNSIGNED AUTO_INCREMENT');
foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/413_offer_creation_templates.sql')) as $sql)$pdo->exec($sql);
$addGroupColumns('offer_templates',['name'=>'VARCHAR(190)', 'description'=>'TEXT', 'template_type'=>"VARCHAR(30) DEFAULT 'standard'", 'intro_text'=>'TEXT', 'footer_text'=>'TEXT', 'terms_text'=>'TEXT', 'is_default'=>'INT DEFAULT 0','is_active'=>'INT DEFAULT 1','created_at'=>'DATETIME','updated_at'=>'DATETIME']);
$pdo->exec('ALTER TABLE offer_templates MODIFY id INT UNSIGNED AUTO_INCREMENT');
$pdo->exec("UPDATE offer_templates SET name='Standardangebot',is_default=1 WHERE id=1");
$pdo->beginTransaction();$catalogs=new \App\Tenancy\TenantOfferPdfCatalogs($pdo);$oldPdfCatalog=$catalogs->capture($w,['offer'=>['tenant_id'=>$w,'template_id'=>1]]);$pdo->commit();
foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/414_offer_pdf_templates.sql')) as $sql)$pdo->exec($sql);
$pdo->beginTransaction();repairAssert($catalogs->capture($w,['offer'=>['tenant_id'=>$w,'template_id'=>1]])===$oldPdfCatalog,'Migration changed historical PDF catalogs');$pdo->commit();
$addGroupColumns('offer_companies',['is_active'=>'INT DEFAULT 1']);
$addGroupColumns('offers',['template_id'=>'INT','created_by'=>'INT']);
$pdo->exec('ALTER TABLE offers MODIFY id INT UNSIGNED AUTO_INCREMENT');
$pdo->exec('CREATE TABLE IF NOT EXISTS customer_contacts(id INT PRIMARY KEY,customer_id INT)');
$addGroupColumns('customer_contacts',['customer_id'=>'INT']);
$pdo->exec('INSERT INTO customer_contacts(id,customer_id) VALUES(19000,1)');
$pdo->exec("CREATE TABLE IF NOT EXISTS tenant_number_ranges(tenant_id INT,kind VARCHAR(30),prefix VARCHAR(24),format VARCHAR(100),next_value BIGINT,PRIMARY KEY(tenant_id,kind)); CREATE TABLE IF NOT EXISTS tenant_number_reservations(tenant_id INT,kind VARCHAR(30),number VARCHAR(100) UNIQUE)");
$pdo->exec("INSERT INTO tenant_number_ranges VALUES($w,'offers','TEST','{prefix}-{number:5}',1)");
$ids=array_column(Presets::choices($pdo),'id','pdf_layout_key');$annual=(int)$ids['annual'];$daily=(int)$ids['daily'];
$setupGroups();$setGroupRight(1);
$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w; UPDATE users SET status='active' WHERE id=1");
if(defined('OFFER_TEST_VALID_FROM'))$addGroupColumns('offers',['valid_from'=>'DATE']);
$input=['offer_company_id'=>1,'customer_id'=>1,'customer_contact_id'=>19000,'title'=>'Synthetic preset','status'=>'draft','template_id'=>$annual];
if(defined('OFFER_TEST_VALID_FROM'))$input['valid_from']='2027-01-01';
$savePreset=static function(int $id,array $post,int $actor=1,?int $tenant=null)use($pdo,$w):array {
 $pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$pdo->beginTransaction();GroupMutationTestPdo::$forbidDdl=true;
 try{$result=(new PresetForm())->saveWithCreationTemplate($pdo,$id,[],$post,$actor,$tenant??$w);repairAssert($pdo->inTransaction(),'Template primitive committed tenant transaction');$pdo->commit();return $result;}
 catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
 finally{GroupMutationTestPdo::$forbidDdl=false;}
};
$original=$groupState()['rows'];$savePreset(17000,$input);$savePreset(17000,array_replace($input,['template_id'=>$daily,'pdf_template_previous'=>$annual]));
repairAssert($groupState()['rows']===$original,'Tenant assignment switch mutated content');
if(defined('OFFER_TEST_VALID_FROM')) {
 repairAssert($pdo->query('SELECT valid_from FROM offers WHERE id=17000')->fetchColumn()==='2027-01-01','Tenant date save');
 $oldInput=$input;unset($oldInput['valid_from']);$savePreset(17000,$oldInput);
 repairAssert($pdo->query('SELECT valid_from FROM offers WHERE id=17000')->fetchColumn()==='2027-01-01','Tenant old form erased start');
}
$rejectPreset=static function(callable $fn)use($pdo,$groupState):void {
 $before=serialize([$pdo->query('SELECT * FROM offers ORDER BY id')->fetchAll(),$groupState()]);$failed=false;
 try{$fn();}catch(DomainException|RuntimeException|PDOException $e){$failed=true;}
 repairAssert($failed&&$before===serialize([$pdo->query('SELECT * FROM offers ORDER BY id')->fetchAll(),$groupState()]),'Rejected tenant preset leaves writes');
};
foreach([[$g,17000],[$w,17001],[$w,17002],[$w,17003]] as [$tenant,$oid])$rejectPreset(fn()=>$savePreset($oid,$input,1,$tenant));
$setGroupRight(0);$rejectPreset(fn()=>$savePreset(17000,$input));
$pdo->exec("INSERT IGNORE INTO user_roles VALUES(1,90); UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");
$savePreset(17000,$input); // live global sysadmin, no membership or individual grant
$pdo->exec("UPDATE users SET status='locked' WHERE id=1");$rejectPreset(fn()=>$savePreset(17000,$input));
$pdo->exec("UPDATE users SET status='active' WHERE id=1; DELETE FROM user_roles WHERE user_id=1 AND role_id=90");$rejectPreset(fn()=>$savePreset(17000,$input));
$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w; INSERT IGNORE INTO user_roles VALUES(1,90)");$setGroupRight(1);
$new=$savePreset(0,$input);$newId=(int)$new['id'];
repairAssert((int)$pdo->query('SELECT tenant_id FROM offers WHERE id='.$newId)->fetchColumn()===$w,'Wrong tenant on created offer');
repairAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_block_instances WHERE offer_id='.$newId)->fetchColumn()===0,'PDF template unexpectedly materialized blocks');
$rejectPreset(fn()=>$savePreset(0,array_replace($input,['template_id'=>2]))); // Foreign existing PDF template.
$pdo->exec("DELETE FROM user_roles WHERE user_id=1 AND role_id=90");
echo "PASS: tenant creation and assignment-only edit; transaction ownership/no DDL; foreign tenant/object/PDF template; historical PDF catalog fingerprints; sysadmin without membership; denied/locked/revoked actors; failure rollback.\n";
