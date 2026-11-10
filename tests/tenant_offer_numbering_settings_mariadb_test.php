<?php
declare(strict_types=1);
spl_autoload_register(static function(string $c):void{if(str_starts_with($c,'App\\'))require dirname(__DIR__).'/app/'.str_replace('\\','/',substr($c,4)).'.php';});
function ok(bool $v,string $m):void{if(!$v)throw new RuntimeException($m);}
function denied(callable $f,string $class):void{try{$f();}catch(Throwable $e){ok($e instanceof $class,$e::class.': '.$e->getMessage());return;}throw new RuntimeException('Expected '.$class);}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-numbering-mariadb-'.$uid;
ok(!is_link($runtime)&&fileowner($runtime)===$uid&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Unsafe test instance');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$s=$pdo->query('SELECT @@datadir d,@@skip_networking n,@@event_scheduler e')->fetch();ok(realpath($s['d'])===realpath($runtime.'/data')&&(int)$s['n']===1&&$s['e']==='OFF','Production connection forbidden');
$db='weconnect_numbering_test_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE '.$db);$pdo->exec('USE '.$db);
try{
 require __DIR__.'/support/tenant_numbering_fixture.php';
 ok((int)$pdo->query('SELECT is_active FROM offer_companies WHERE id=3')->fetchColumn()===0,'WeCo still selectable');ok((int)$pdo->query('SELECT COUNT(*) FROM offer_companies')->fetchColumn()===3,'History deleted');
 $pdo->beginTransaction();ok(App\Services\OfferCompanyService::find($pdo,3)!==null && App\Services\OfferCompanyService::find($pdo,3,true)===null,'WeCo history/selection contract changed');$pdo->rollBack();
 $svc=new App\Tenancy\TenantOfferNumberingSettings($pdo);$p=$svc->load(1,1);ok($p['ranges']['offers']['next_value']===607&&$p['ranges']['offers']['prefix']==='WEL','Effective legacy number missing');ok(count($svc->contexts(1))===3,'Sysadmin needs grant');
 $input=static function(array $p):array{$out=$p['defaults'];foreach(['offers'=>'offer','customers'=>'customer','cooperations'=>'cooperation'] as $kind=>$stem){$r=$p['ranges'][$kind];foreach(['prefix'=>$r['prefix'],'format'=>$r['format'],'digits'=>'5','next'=>(string)$r['next_value']] as $k=>$v)$out[$stem.'_number_'.$k]=$v;}return $out;};
 $seen=static function(array $p):array{return array_map(static fn($r)=>(int)$r['next_value'],$p['ranges']);};
 $save=static function(int $actor,int $tenant,array $p,array $i)use($svc,$seen):void{$svc->save($actor,$tenant,$p['version'],$seen($p),$i);};
 foreach([2,3,4] as $actor)denied(fn()=>$svc->load($actor,1),DomainException::class);
 $pdo->exec("INSERT INTO tenant_operation_permissions VALUES(2,2,'numbering',0)");ok(count($svc->contexts(2))===1,'Tenant context leak');denied(fn()=>$save(2,2,$svc->load(2,2),$input($svc->load(2,2))),DomainException::class);
 // A concurrent legacy reservation must not be reset by an unchanged submitted counter.
 $pdo->exec("UPDATE offer_settings SET setting_value='608' WHERE setting_key='offer_number_next'");$save(1,1,$p,$input($p));$p=$svc->load(1,1);ok($p['ranges']['offers']['next_value']===608,'Concurrent increment lost');ok((int)$pdo->query("SELECT next_value FROM tenant_number_ranges WHERE tenant_id=1 AND kind='offers'")->fetchColumn()===608,'Bridge counter not synchronized');
 ok(App\Services\OfferNumberService::reserve($pdo,'WEL')==='WEL'.date('y').'-00608','Legacy consumer diverged');
 $p=$svc->load(1,1);$i=$input($p);$i['offer_number_next']='1';denied(fn()=>$save(1,1,$p,$i),App\Tenancy\PermissionConflict::class);
 $i=$input($p);$i['default_wenzel_contact_id']='2';denied(fn()=>$save(1,1,$p,$i),DomainException::class);
 $i=$input($p);$i['default_wenzel_contact_id']='3';denied(fn()=>$save(1,1,$p,$i),DomainException::class);
 // Independent setup of a disabled tenant, without copying counters or granting access.
 $q=$svc->load(1,2);$i=$input($q);$i['default_validity_days']='30';$i['default_currency']='USD';$i['default_wenzel_contact_id']='2';$save(1,2,$q,$i);
 ok($svc->defaults(2)['default_currency']==='USD'&&$svc->defaults(1)['default_currency']==='EUR','Defaults leak');ok((int)$pdo->query('SELECT access_enabled FROM app_tenants WHERE id=2')->fetchColumn()===0,'Setup activated tenant');
 denied(fn()=>$save(1,2,$q,$i),App\Tenancy\PermissionConflict::class);
 $q=$svc->load(1,2);$i=$input($q);$i['offer_number_prefix']='WEL';denied(fn()=>$save(1,2,$q,$i),InvalidArgumentException::class);ok($svc->load(1,2)['version']===$q['version'],'Partial duplicate-prefix write');
 $pdo->exec("CREATE TRIGGER numbering_audit_fail BEFORE INSERT ON tenant_operation_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic failure'");$i=$input($q);$i['default_currency']='CHF';denied(fn()=>$save(1,2,$q,$i),PDOException::class);ok($svc->defaults(2)['default_currency']==='USD','Audit failure partially saved');$pdo->exec('DROP TRIGGER numbering_audit_fail');
 // Editing Wenzel's prefix affects the actual legacy reservation; existing numbers stay untouched.
 $p=$svc->load(1,1);$i=$input($p);$i['offer_number_prefix']='WZX';$i['default_currency']='CHF';$i['default_validity_days']='28';$save(1,1,$p,$i);
 ok(App\Services\OfferNumberService::reserve($pdo,'WZX')==='WZX'.date('y').'-00609','Edited prefix did not reach legacy allocation');
 ok(App\Services\CustomerNumberService::reserve($pdo)==='K15736','Customer legacy format changed');
 ok(App\Services\CooperationNumberService::format(App\Services\OfferSettingStore::get($pdo,'cooperation_number_format'),3)==='KV'.date('y').'-00003','KV literal prefix lost');
 $pdo->exec('UPDATE app_tenants SET access_enabled=1 WHERE id=2');
 $q=$svc->load(1,2);$reserved=App\Tenancy\TenantNumberService::reserve($pdo,2,'offers');$save(1,2,$q,$input($q));
 ok((int)$svc->load(1,2)['ranges']['offers']['next_value']===2&&str_starts_with($reserved,'GLOBALMIND-AN'),'Tenant allocation reset or escaped tenant');
 // Finding 09.11.2026: FIRST setup of a range whose prefix belongs to another tenant must fail without touching that row
 // (an upsert updated the other tenant's range instead and reported success).
 $wenzelOffers=$pdo->query("SELECT prefix,format,next_value,revision FROM tenant_number_ranges WHERE tenant_id=1 AND kind='offers'")->fetch();
 $t=$svc->load(1,3);$i=$input($t);$i['offer_number_prefix']=$wenzelOffers['prefix'];denied(fn()=>$save(1,3,$t,$i),InvalidArgumentException::class);
 ok($pdo->query("SELECT prefix,format,next_value,revision FROM tenant_number_ranges WHERE tenant_id=1 AND kind='offers'")->fetch()===$wenzelOffers,'Prefix collision wrote another tenant range');
 ok((int)$pdo->query('SELECT COUNT(*) FROM tenant_number_ranges WHERE tenant_id=3')->fetchColumn()===0&&!$pdo->inTransaction(),'Partial setup after collision');
 // User decision 09.11.2026: one customer number range for all tenants, maintained by the legacy owner only.
 $shared=static fn():array=>array_map(static fn($k)=>App\Services\OfferSettingStore::get($pdo,'customer_number_'.$k),['prefix'=>'prefix','format'=>'format','digits'=>'digits','next'=>'next']);
 $t=$svc->load(1,3);$before=$shared();
 ok($t['sharedCustomers']&&$t['sharedOwner']==='Wenzel Logistics GmbH'&&$t['ranges']['customers']['prefix']===$before['prefix']&&(int)$t['ranges']['customers']['next_value']===(int)$before['next'],'Shared customer range not shown: '.json_encode($t['ranges']['customers']));
 ok(!$svc->load(1,1)['sharedCustomers'],'Legacy owner must maintain the shared customer range');
 $i=$input($t);foreach(['prefix','format','digits','next'] as $k)unset($i['customer_number_'.$k]);$save(1,3,$t,$i);
 ok((int)$pdo->query("SELECT COUNT(*) FROM tenant_number_ranges WHERE tenant_id=3 AND kind='customers'")->fetchColumn()===0&&(int)$pdo->query("SELECT COUNT(*) FROM tenant_number_ranges WHERE tenant_id=3 AND kind='offers'")->fetchColumn()===1,'Further tenant wrote a customer range or lost its own ranges');
 $t=$svc->load(1,3);$i=$input($t);$i['customer_number_prefix']='K';$i['customer_number_next']='999999';$save(1,3,$t,$i);
 ok($shared()===$before&&(int)$pdo->query("SELECT COUNT(*) FROM tenant_number_ranges WHERE tenant_id=3 AND kind='customers'")->fetchColumn()===0,'Posted customer values changed the shared range');
 // Runtime default contact uses the offer tenant, never the globally configured contact.
 $pdo->exec("ALTER TABLE offers ADD id INT, ADD tenant_id INT; INSERT INTO offers(offer_number,id,tenant_id) VALUES('historical-other',10,2),('historical-wenzel',11,1); CREATE TABLE offer_contact_assignments(offer_id INT,contact_id INT,assignment_role VARCHAR(30),show_on_pdf INT,show_on_offer INT)");
 (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
 ok((int)(App\Services\OfferContactDefaultService::defaultContact(10)['id']??0)===2,'Runtime contact used another tenant');
 ok((int)(App\Services\OfferContactDefaultService::defaultContact(11)['id']??0)===1,'Runtime contact fallback lost');
 $pdo->exec("INSERT INTO offer_contact_assignments VALUES(10,2,'processor',1,1)");
 ok((int)(App\Services\OfferContactDefaultService::defaultContact(10)['id']??0)===2,'Stored assignment changed');
 // Nutzerauftrag 09.11.2026: "Angebote ohne Ansprechpartner" je Mandant getrennt; Wenzel-Altpfad zusätzlich in offer_settings.
 ok($svc->defaults(2)['offer_contact_optional']==='0'&&!App\Tenancy\TenantOfferNumberingSettings::contactOptional($pdo,2),'Contact-optional default');
 $r=$svc->load(1,2);$i=$input($r);$i['offer_contact_optional']='1';$save(1,2,$r,$i);
 ok($svc->defaults(2)['offer_contact_optional']==='1'&&App\Tenancy\TenantOfferNumberingSettings::contactOptional($pdo,2)&&$svc->defaults(1)['offer_contact_optional']==='0'&&!App\Tenancy\TenantOfferNumberingSettings::contactOptional($pdo,null),'Contact-optional leak');
 $r=$svc->load(1,1);$i=$input($r);$i['offer_contact_optional']='1';$save(1,1,$r,$i);
 ok(App\Services\OfferSettingStore::get($pdo,'offer_contact_optional','0')==='1'&&App\Tenancy\TenantOfferNumberingSettings::contactOptional($pdo,null),'Legacy contact-optional not stored');
 $r=$svc->load(1,2);$i=$input($r);unset($i['offer_contact_optional']);$save(1,2,$r,$i);ok($svc->defaults(2)['offer_contact_optional']==='0','Unchecked box not stored as off');
 $pdo->exec('DELETE FROM user_roles WHERE user_id=1');denied(fn()=>$save(1,2,$q,$input($q)),DomainException::class);ok(!$pdo->inTransaction(),'Revoked role left transaction');
 echo "PASS: effective legacy counters, concurrent increment, own tenant setup/defaults, isolation, roles/revocation, contact scope, prefix collision (also first setup, no foreign write), shared customer range, audit rollback, repeatable migration and WeCo history.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE '.$db);}
