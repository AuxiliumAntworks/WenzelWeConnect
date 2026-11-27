<?php
// Server reference from 2026-10-06; only the class name differs. No production data.
require __DIR__.'/offer_mail_template_data_reference.php';
use App\Tenancy\TenantOfferMailPreparation;
use App\Tenancy\TenantOfferMailPortalContext as PortalContext;
use App\Services\TenantMailTemplateStore;
use App\Services\OfferMailTemplateDataReference;
$pdo->exec("ALTER TABLE customer_contacts ADD salutation VARCHAR(40),ADD title VARCHAR(80)");
if(!App\Core\DatabaseSchema::hasColumn($pdo,'customers','email'))$pdo->exec('ALTER TABLE customers ADD email VARCHAR(254)');
$pdo->exec("UPDATE customers SET email='company@example.invalid' WHERE id=1");
$pdo->exec("UPDATE users SET signature_text='Mit freundlichen Grüßen\nPersönliche Signatur' WHERE id=1");
$pdo->prepare('INSERT INTO tenant_company_contacts VALUES(?,?,?,?,?,1)')->execute([$w,json_encode(['company_name'=>'Wenzel Test','street'=>'Teststraße 1','zip'=>'1000','city'=>'Teststadt','country'=>'Österreich','website'=>'https://wenzel.example.invalid']),'[]','Firmenkontakt','none']);
$pdo->exec("UPDATE customer_contacts SET salutation='Herr',title='DI',first_name='Max',last_name='Muster' WHERE id=21");
$pdo->exec("INSERT INTO customer_contacts VALUES(31,1,'Anna','Beispiel','anna@example.invalid','active','Frau','Dr.')");
$pdo->exec('UPDATE offers SET customer_contact_id=21 WHERE id=1');
$pdo->exec('INSERT INTO offer_customer_contacts VALUES(901,1,21,1,1,10),(902,1,31,0,1,20),(903,1,22,0,1,5)');
$pdo->exec("INSERT INTO user_signature_values(user_id,field_key,value_text,created_at,updated_at) VALUES(1,'phone','+43 316 111',NOW(),NOW()),(1,'mobile','+43 664 222',NOW(),NOW()),(2,'mobile','+49 170 999',NOW(),NOW())");
$preparation=new TenantOfferMailPreparation($pdo);
$readPreparation=static fn(string $mode='pdf',int $actor=1,int $tenant=0,int $id=1):array=>$preparation->data($actor,$tenant?:$w,$id,$mode);
$enrich=static function()use($pdo):array{
 $o=$pdo->query('SELECT * FROM offers WHERE id=1')->fetch();
 $o+=$pdo->query('SELECT c.name AS customer_name,c.email AS customer_email,cc.email AS contact_email,cc.salutation AS contact_salutation,cc.title AS contact_title,cc.first_name AS contact_first_name,cc.last_name AS contact_last_name,cc.first_name,cc.last_name FROM customers c JOIN customer_contacts cc ON cc.id=21 AND cc.customer_id=c.id WHERE c.id=1')->fetch();return $o;
};
$beforePreparation=$databaseState();
$plain=static fn(string $t,array $v):string=>strtr(App\Services\MailEditorService::signatureLinebreaks(App\Services\MailEditorService::plain($t),"\n"),$v);
foreach(['pdf','link','internal'] as $mode){
 $beforeRead=$databaseState();$prepared=$readPreparation($mode);repairAssert($databaseState()===$beforeRead,'Preparation wrote data/schema: '.$mode);$o=$enrich();$u=$pdo->query('SELECT * FROM users WHERE id=1')->fetch();
 $legacy=TenantMailTemplateStore::within($pdo,$w,fn()=>PortalContext::within($pdo,1,$w,1,$mode==='pdf'?'pdf.send':($mode==='link'?'link.send':'internal.send'),fn()=>OfferMailTemplateDataReference::values($o,$u)));
 $shared=TenantMailTemplateStore::within($pdo,$w,fn()=>PortalContext::within($pdo,1,$w,1,$mode==='pdf'?'pdf.send':($mode==='link'?'link.send':'internal.send'),fn()=>App\Services\OfferMailTemplateDataService::values($o,$u)));
 $phoneValues=App\Services\UserPhoneVariableService::forUser($pdo,$u);
 foreach($phoneValues as $key=>$value)repairAssert(($shared[$key]??null)===$value && ($prepared['values'][$key]??null)===$value,'Phone variable mismatch: '.$key);
 $legacy=$phoneValues+$legacy;
 repairAssert($shared===$legacy,'Shared legacy variable map differs: '.$mode);
 // Link mail (25.11.2026): the form shows the placeholder; the secure customer link is created when sending.
 if($mode==='link')foreach(array_keys($legacy)as$key)if(preg_match('/^\{\{?offer[._](?:portal_url|url)\}\}?$/D',$key))$legacy[$key]=App\Tenancy\TenantOfferMailMode::PLACEHOLDER;
 repairAssert($prepared['subjectDefault']===$plain($prepared['subjectTemplate'],$legacy),'Subject output changed: '.$mode);
 repairAssert($prepared['bodyDefault']===$plain($prepared['bodyTemplate'],$legacy),'Body output changed: '.$mode);
 if(!$prepared['portalVariablesRequired'])foreach(array_keys($legacy)as$key)if(preg_match('/^\{\{?offer[._](?:portal_url|url)\}\}?$/D',$key))unset($legacy[$key]);
 if($prepared['values']!==$legacy){$different=[];foreach($legacy as$k=>$v)if(($prepared['values'][$k]??null)!==$v)$different[$k]=[$v,$prepared['values'][$k]??null];throw new RuntimeException('Variable parity differs: '.json_encode($different,JSON_UNESCAPED_UNICODE));}
}
// The original resolver may perform schema setup: assert only the new reader is write-free.
$referenceChanges=array_keys(array_filter($databaseState(),static fn($state,$table):bool=>$state!==($beforePreparation[$table]??null),ARRAY_FILTER_USE_BOTH));
echo 'Original reference side effects: '.implode(', ',$referenceChanges)."\n";
repairAssert(!str_contains($prepared['bodyDefault'],'Foreign Recipient'),'Foreign customer contact entered salutation');
$deny('customer_link.open');repairAssert($readPreparation()['portalUrl']===null,'PDF without portal needs disclosure');repairAssert($readPreparation('link')['portalUrl']===App\Tenancy\TenantOfferMailMode::PLACEHOLDER,'Link mail must not need existing link disclosure');
foreach(['offer.portal_url','offer_portal_url','offer.url','offer_url']as$a)foreach(['{'.$a.'}','{{'.$a.'}}']as$v){$t=$activeTemplates;$t['offer_mail_default_body']=$v;$saveTemplates($w,$t);$fails(fn()=>$readPreparation());}
$saveTemplates($w,$activeTemplates);$restore('customer_link.open');
foreach(['pdf'=>'pdf.send','link'=>'link.send','internal'=>'internal.send']as$mode=>$action){$deny($action);$fails(fn()=>$readPreparation($mode));$restore($action);}
$fails(fn()=>$readPreparation('pdf',1,$g,1));
$pdo->exec('UPDATE offers SET customer_contact_id=22 WHERE id=1');$fails(fn()=>$readPreparation());$pdo->exec('UPDATE offers SET customer_contact_id=21 WHERE id=1');
$pdo->exec("UPDATE users SET status='locked' WHERE id=1");$fails(fn()=>$readPreparation());$pdo->exec("UPDATE users SET status='active' WHERE id=1");
$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(3,90)');$admin=$readPreparation('pdf',3);repairAssert(isset($admin['subjectDefault']),'Sysadmin without membership denied');
$foreign=$readPreparation('pdf',3,$g,4);repairAssert(!str_contains(json_encode($foreign),'Wenzel Test'),'Foreign preparation inherited Wenzel company');
$pdo->exec('DELETE FROM user_roles WHERE user_id=3');$fails(fn()=>$readPreparation('pdf',3));
$pdo->beginTransaction();try{$readPreparation();throw new RuntimeException('Old transaction accepted');}catch(LogicException){}finally{$pdo->rollBack();}
$pdo->beginTransaction();
try {
 foreach([fn()=>(new App\Tenancy\TenantOfferMailTemplates($pdo))->inSnapshot(1,$w,1,'pdf'),fn()=>PortalContext::inSnapshot($pdo,1,$w,1,'pdf.send')]as$unowned){
  try{$unowned();throw new RuntimeException('Unowned snapshot accepted');}catch(LogicException){}
 }
}finally{$pdo->rollBack();}
App\Tenancy\TenantOfferMailReadSnapshot::run($pdo,1,$w,1,'pdf.send',function()use($pdo,$w){
 foreach([[2,$w,1,'pdf.send'],[1,$w,2,'pdf.send'],[1,$w,1,'link.send']]as$args){
  try{App\Tenancy\TenantOfferMailReadSnapshot::assertCurrent($pdo,...$args);throw new RuntimeException('Mismatched snapshot accepted');}catch(LogicException){}
 }
});
$stateBeforeFailure=$databaseState();
try{(new App\Tenancy\TenantOfferMailSignatures($pdo))->within(1,$w,1,'pdf.send',function()use($pdo){$pdo->exec("UPDATE offers SET title='unexpected' WHERE id=1");});throw new RuntimeException('Snapshot allowed write');}catch(PDOException){}
repairAssert(!$pdo->inTransaction()&&$databaseState()===$stateBeforeFailure,'Write guard/rollback failed');
$pdo->exec('RENAME TABLE offer_customer_contacts TO saved_offer_customer_contacts');try{$readPreparation();throw new RuntimeException('Missing required contact table accepted');}catch(PDOException){}finally{$pdo->exec('RENAME TABLE saved_offer_customer_contacts TO offer_customer_contacts');}
repairAssert(!$pdo->inTransaction()&&TenantMailTemplateStore::explicitTenant($pdo)===null,'Failed preparation leaked snapshot/context');
$_ENV['APP_ENV']='production';$fails(fn()=>$readPreparation());$_ENV['APP_ENV']='local';
echo "Complete mail preparation: full variable/subject/body parity in all three modes, customer salutation, same-snapshot read-only capture, all portal aliases, tenant/action/account/Sysadmin boundaries and rollback passed.\n";

// New modifier uses the authorized sender's captured values in every mail mode.
$pdo->exec("UPDATE user_signature_values SET value_text='' WHERE user_id=1 AND field_key='mobile'");
$clTemplates=$activeTemplates;
foreach($clTemplates as $key=>&$value)if(str_ends_with($key,'_body'))$value="Vorher\nTelefon: {user.phone.cl}\nMobil: {user.mobile.cl}\nNachher";
unset($value);$saveTemplates($w,$clTemplates);
foreach(['pdf','link','internal'] as $mode){
 $beforeRead=$databaseState();$cl=$readPreparation($mode);
 repairAssert($databaseState()===$beforeRead,'Clear-line preparation wrote data');
 repairAssert(str_contains($cl['bodyDefault'],'Telefon: +43 316 111') && !str_contains($cl['bodyDefault'],'Mobil:') && !str_contains($cl['bodyDefault'],'.cl}') && str_contains($cl['bodyDefault'],'Nachher'),'Clear-line sender output failed: '.$mode);
}
$saveTemplates($w,$activeTemplates);
$pdo->exec("UPDATE user_signature_values SET value_text='+43 664 222' WHERE user_id=1 AND field_key='mobile'");
echo "Clear-line sender capture in PDF/link/internal mail: passed\n";
