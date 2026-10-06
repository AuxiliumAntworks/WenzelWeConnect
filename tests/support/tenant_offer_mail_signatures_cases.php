<?php
use App\Core\DatabaseSchema;
use App\Services\{OfferContactAssignmentService, OfferCompanySignatureService, OfferSignatureService, UserSignatureService, UserSignatureSchemaService};
use App\Tenancy\TenantOfferMailSignatures;

// Make real author/assignment branches available; all names/emails are synthetic.
$pdo->exec('CREATE TABLE audit_logs(id INT AUTO_INCREMENT PRIMARY KEY,user_id INT,event_type VARCHAR(100),entity_type VARCHAR(80),entity_id VARCHAR(80),ip_address VARCHAR(80),user_agent TEXT,message TEXT,new_data LONGTEXT,created_at DATETIME)');
foreach (['wenzel_contact_id'=>'INT','signature_text'=>'TEXT'] as $key=>$type) {
    if (!DatabaseSchema::hasColumn($pdo,'users',$key)) { $pdo->exec("ALTER TABLE users ADD $key $type"); }
}
foreach (['created_by'=>'INT'] as $key=>$type) {
    if (!DatabaseSchema::hasColumn($pdo,'offers',$key)) { $pdo->exec("ALTER TABLE offers ADD $key $type"); }
}
foreach (['department_id'=>'INT','sort_order'=>'INT DEFAULT 0','signature_text'=>'TEXT','is_processor'=>'TINYINT DEFAULT 1'] as $key=>$type) {
    if (!DatabaseSchema::hasColumn($pdo,'wenzel_contacts',$key)) { $pdo->exec("ALTER TABLE wenzel_contacts ADD $key $type"); }
}
if (!DatabaseSchema::hasColumn($pdo,'wenzel_contact_roles','code')) { $pdo->exec('ALTER TABLE wenzel_contact_roles ADD code VARCHAR(40)'); }
$pdo->exec('CREATE TABLE IF NOT EXISTS wenzel_contact_departments(id INT PRIMARY KEY,name VARCHAR(100))');
$pdo->exec('CREATE TABLE IF NOT EXISTS offer_contact_assignments(id INT AUTO_INCREMENT PRIMARY KEY,offer_id INT,contact_id INT,assignment_role VARCHAR(40),show_on_pdf TINYINT DEFAULT 1,show_on_offer TINYINT DEFAULT 1,sort_order INT DEFAULT 0,created_at DATETIME,UNIQUE KEY(offer_id,contact_id,assignment_role))');
foreach (['users','offers','wenzel_contacts','offer_contact_assignments','wenzel_contact_departments'] as $table) { DatabaseSchema::cachedColumns($pdo,$table,true); }
$pdo->exec("UPDATE users SET wenzel_contact_id=11,signature_text='Mit freundlichen Grüßen\nPersönliche Signatur' WHERE id=1");
$pdo->exec("UPDATE wenzel_contacts SET signature_text='Kontaktsignatur',department_id=NULL,sort_order=0,is_processor=1 WHERE id=11");
$pdo->exec('UPDATE offers SET created_by=1 WHERE id=1');
$pdo->exec('DELETE FROM offer_contact_assignments WHERE offer_id=1');
$signatures=new TenantOfferMailSignatures($pdo);
$readSignatures=static fn(int $actor=1,int $tenant=0,int $offerId=1):array=>$signatures->capture($actor,$tenant?:$w,$offerId,'pdf.send');
$before=$databaseState();
$captured=$readSignatures();
repairAssert($databaseState()===$before,'Missing signature table/schema or author assignment written by capture');
repairAssert((int)$captured['processor']['id']===11&&$captured['sales']===$captured['processor'],'Author/sales fallback lost');
repairAssert($captured['linked_signatures'][11]===OfferSignatureService::userPlain(['signature_text'=>"Mit freundlichen Grüßen\nPersönliche Signatur"]),'Linked signature text changed');
repairAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_contact_assignments WHERE offer_id=1')->fetchColumn()===0,'Author was assigned by capture');
// Exercise the real legacy assignment, then remove only this synthetic reference row.
$referenceOffer=$pdo->query('SELECT * FROM offers WHERE id=1')->fetch();$referenceOffer['id']=777;$referenceOffer['offer_number']='SIGNATURE-REFERENCE';
$pdo->prepare('INSERT INTO offers (`'.implode('`,`',array_keys($referenceOffer)).'`) VALUES ('.implode(',',array_fill(0,count($referenceOffer),'?')).')')->execute(array_values($referenceOffer));
repairAssert(App\Services\OfferContactRoleService::isValid($pdo,11,'processor'),'Fixture processor role missing');
$legacyProcessor=OfferSignatureService::contactForRole(777,'processor',1);
repairAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_contact_assignments WHERE offer_id=777')->fetchColumn()===1,'Legacy author assignment branch not exercised');
repairAssert((int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE event_type='offer.processor.auto_assigned' AND entity_id='777'")->fetchColumn()===1,'Legacy author audit not exercised');
foreach(['name','role_title','email','phone','mobile','signature_text'] as $field)repairAssert(($legacyProcessor[$field]??'')===($captured['processor'][$field]??''),'Author fallback field differs: '.$field);
$pdo->exec('DELETE FROM offer_contact_assignments WHERE offer_id=1');
repairAssert($captured['processor_signature']===App\Views\OfferSignatureRenderer::plainForRole(777,'processor',false,1),'Author fallback signature output differs');
$pdo->exec('DELETE FROM offer_contact_assignments WHERE offer_id=777');$pdo->exec('DELETE FROM offers WHERE id=777');
// Legacy reference deliberately writes only in this disposable database: show the eliminated side effects.
UserSignatureSchemaService::ensure($pdo);
repairAssert(DatabaseSchema::tableExists($pdo,'user_signature_values'),'Legacy schema setup not exercised');
$pdo->prepare('INSERT INTO user_signature_values(user_id,field_key,value_text,updated_at,created_at) VALUES(1,?,?,NOW(),NOW())')->execute(['position','Synthetische Funktion']);
$pdo->prepare('INSERT INTO user_signature_values(user_id,field_key,value_text,updated_at,created_at) VALUES(1,?,?,NOW(),NOW())')->execute(['name','']);
$pdo->prepare('INSERT INTO user_signature_values(user_id,field_key,value_text,updated_at,created_at) VALUES(2,?,?,NOW(),NOW())')->execute(['position','FREMDER BENUTZER']);
$offerNow=$pdo->query('SELECT * FROM offers WHERE id=1')->fetch();
$referenceValues=App\Services\TenantMailTemplateStore::within($pdo,$w,fn()=>OfferCompanySignatureService::values($pdo,$offerNow,UserSignatureService::effectiveValues($pdo,1),$_SERVER));
$referenceValues=array_intersect_key($referenceValues,array_flip(['name','position','company','phone','mobile','email','website','office','extra']));
$before=$databaseState();$captured=$readSignatures();
repairAssert($captured['user_values']===$referenceValues,'Personal signature defaults/overrides differ from legacy');
repairAssert($captured['user_signature']===App\Views\UserSignatureRenderer::plain($referenceValues),'Personal signature text differs');
repairAssert($databaseState()===$before,'Signature capture changed existing values/schema');
// Explicit contacts and fresh reads retain precedence; no request cache hides updates.
$pdo->exec("INSERT INTO offer_contact_assignments(offer_id,contact_id,assignment_role,show_on_pdf,show_on_offer) VALUES(1,11,'processor',0,0)");
repairAssert($readSignatures()['processor']===OfferContactAssignmentService::contactByRole(1,'processor',$pdo),'Hidden explicit signature contact lost');
repairAssert($readSignatures()['linked_signatures'][11]===OfferSignatureService::linkedUserPlain(['id'=>11]),'Existing linked-user precedence changed');
$pdo->exec("UPDATE users SET signature_text='Geänderte Signatur' WHERE id=1");
repairAssert($readSignatures()['linked_signatures'][11]==='Geänderte Signatur','Signature cache hid current value');
$pdo->exec("UPDATE user_signature_values SET value_text='Neue Funktion' WHERE user_id=1 AND field_key='position'");
repairAssert($readSignatures()['user_values']['position']==='Neue Funktion','Personal field change hidden');
// Linked fallback remains byte-identical to the existing role signature lookup.

$pdo->exec("DELETE FROM tenant_internal_contacts WHERE tenant_id=$w AND contact_id=11");$fails(fn()=>$readSignatures());
$pdo->exec("INSERT INTO tenant_internal_contacts VALUES($w,11)");
$deny('pdf.send');$fails(fn()=>$readSignatures());$restore('pdf.send');
$fails(fn()=>$readSignatures(1,$g,1));
// Compare real plain role output for virtual authors without a stored contact.
$pdo->exec('DELETE FROM offer_contact_assignments WHERE offer_id=1');
$pdo->exec("UPDATE users SET wenzel_contact_id=NULL,email='virtual-author@example.invalid' WHERE id=1");
$formatCases=['', "Mit freundlichen Grüßen\n\nTestperson & Team\nInnendienst · Koordination", '<p>Mit freundlichen Grüßen<br>Änderung &amp; Süd<br><br>office@example.invalid</p>', json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Mit freundlichen Grüßen']],['type'=>'paragraph','data'=>['text'=>'Langer Name<br>Vertrieb']]]])];
foreach($formatCases as $index=>$text){
    $pdo->prepare('UPDATE users SET signature_text=? WHERE id=1')->execute([$text]);
    $referenceOffer=$pdo->query('SELECT * FROM offers WHERE id=1')->fetch();$referenceOffer['id']=800+$index;$referenceOffer['offer_number']='SIGNATURE-FORMAT-'.$index;
    $pdo->prepare('INSERT INTO offers (`'.implode('`,`',array_keys($referenceOffer)).'`) VALUES ('.implode(',',array_fill(0,count($referenceOffer),'?')).')')->execute(array_values($referenceOffer));
    $beforeFormat=$databaseState();$formatted=$readSignatures();
    repairAssert((int)$formatted['processor']['id']===0,'Virtual author unexpectedly assigned');
    repairAssert($formatted['processor_signature']===App\Views\OfferSignatureRenderer::plainForRole(800+$index,'processor',false,1),'Plain signature format differs: '.$index);
    repairAssert($formatted['sales_signature']===$formatted['processor_signature']&&$databaseState()===$beforeFormat,'Fallback output or read-only state changed');
    $pdo->prepare('DELETE FROM offers WHERE id=?')->execute([800+$index]);
}
$pdo->exec("UPDATE users SET wenzel_contact_id=11,email='synthetic@example.invalid',signature_text='Geänderte Signatur' WHERE id=1");
$pdo->exec("INSERT INTO offer_contact_assignments(offer_id,contact_id,assignment_role,show_on_pdf,show_on_offer) VALUES(1,11,'processor',0,0)");
// No ambient global PDO, no cached browser actor or recipient authority.
$guard=new class extends PDO { public int $calls=0; public function __construct(){} public function prepare(string $q,array $o=[]):PDOStatement|false{$this->calls++;throw new LogicException('Global PDO used');} public function query(string $q,?int $mode=null,mixed ...$args):PDOStatement|false{$this->calls++;throw new LogicException('Global PDO used');} };
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$guard);
try{repairAssert($readSignatures()['actor_id']===1&&$guard->calls===0,'Global PDO/browser actor used');}finally{(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);}
// Read the old personal-value schema without silently adding ad_error_text.
$pdo->exec('ALTER TABLE user_signature_values DROP COLUMN ad_error_text');
DatabaseSchema::cachedColumns($pdo,'user_signature_values',true);
$beforeOldSchema=$databaseState();
repairAssert($readSignatures()['user_values']['position']==='Neue Funktion'&&$databaseState()===$beforeOldSchema,'Old signature metadata schema repaired on read');
$pdo->exec("UPDATE users SET status='locked' WHERE id=1");$fails(fn()=>$readSignatures());$pdo->exec("UPDATE users SET status='active' WHERE id=1");
$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(3,90)');repairAssert($readSignatures(3)['actor_id']===3,'Sysadmin without membership blocked');
// A second tenant must not receive Wenzel fallback company data.
$fails(fn()=>$readSignatures(3,$g,4)); // No tenant company schema yet.
$pdo->exec('CREATE TABLE tenant_company_contacts(tenant_id INT PRIMARY KEY,central_json LONGTEXT,branches_json LONGTEXT,pdf_title VARCHAR(190),page_break_mode VARCHAR(20),revision INT)');
$pdo->exec('CREATE TABLE tenant_company_signatures(tenant_id INT,company_id INT,values_json LONGTEXT,PRIMARY KEY(tenant_id,company_id))');
$pdo->exec('CREATE TABLE tenant_company_contact_audit(id INT PRIMARY KEY)');
if(!DatabaseSchema::hasColumn($pdo,'offer_companies','is_active'))$pdo->exec('ALTER TABLE offer_companies ADD is_active TINYINT DEFAULT 1');
$pdo->prepare('INSERT INTO tenant_company_contacts VALUES(?,?,?, ?,?,1)')->execute([$g,json_encode(['company_name'=>'Foreign signature company','website'=>'https://foreign.example.invalid']),'[]','Firmenkontakt','none']);
$foreignBefore=$databaseState();$foreignCapture=$readSignatures(3,$g,4);
repairAssert($foreignCapture['user_values']['company']==='Foreign signature company'&&$foreignCapture['user_values']['website']==='foreign.example.invalid','Foreign company signature leaked global defaults');
repairAssert($databaseState()===$foreignBefore,'Foreign signature preparation wrote');
$pdo->exec('DELETE FROM user_roles WHERE user_id=3');$fails(fn()=>$readSignatures(3));
$pdo->beginTransaction();try{$readSignatures();throw new RuntimeException('Old transaction accepted');}catch(LogicException){}finally{$pdo->rollBack();}
$_ENV['APP_ENV']='production';$fails(fn()=>$readSignatures());$_ENV['APP_ENV']='local';
echo "Mail signature capture: personal value parity, explicit/author/sales fallback, linked signature freshness, no schema/assignment writes, tenant/actor/contact/action boundaries and Sysadmin passed.\n";
