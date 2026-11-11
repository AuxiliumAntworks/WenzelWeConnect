<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use App\Services\OfferServiceGroupService as Groups;
use App\Services\OfferServiceGroupPolicy as Policy;
use App\Services\OfferServiceGroupLayout as Layout;
use App\Services\OfferStructureLayout;
use App\Services\OfferStructureService;
use App\Core\Database;
use App\Database\MigrationRunner;
function sgAssert(bool $condition,string $message): void {if(!$condition)throw new RuntimeException($message);}
function sgReject(callable $action,string $message): void {try{$action();}catch(DomainException){return;}throw new RuntimeException($message);}
$dragUi=in_array('--drag-ui',$argv,true);
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid.($dragUi?'-groupdrag':(defined('DESTINATION_FREIGHT_ORDER_TEST')?'-destinationorder':'-servicegroups'));
sgAssert(!is_link($runtime)&&fileowner($runtime)===$uid&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Isolierte Datenbank erforderlich.');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir d,@@skip_networking n,@@event_scheduler e')->fetch();
sgAssert(realpath($server['d'])===realpath($runtime.'/data')&&(int)$server['n']===1&&$server['e']==='OFF','Keine Produktivdatenbank.');
$db='weconnect_servicegroups_'.bin2hex(random_bytes(5));$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$_ENV['OFFER_SERVICE_GROUPS']='1';$_ENV['TENANT_OFFER_READS']='0';
(new ReflectionProperty(Database::class,'pdo'))->setValue(null,$pdo);
try{
 $pdo->exec('USE `'.$db.'`');
 $schema=[
 'CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(20))',
 'CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(40),name VARCHAR(40))',
 'CREATE TABLE user_roles(user_id INT,role_id INT,PRIMARY KEY(user_id,role_id))',
 'CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(80))',
 'CREATE TABLE role_permissions(role_id INT,permission_id INT)',
 'CREATE TABLE offer_companies(id INT PRIMARY KEY,service_scope VARCHAR(40))',
 'CREATE TABLE offers(id INT PRIMARY KEY,offer_company_id INT,status VARCHAR(40),hidden_at DATETIME NULL,customer_id INT NULL)',
 'CREATE TABLE offer_blocks(id INT PRIMARY KEY,code VARCHAR(100),name VARCHAR(100),default_title VARCHAR(100),default_content TEXT,default_data_json TEXT,config_json TEXT,group_code VARCHAR(100),is_active INT,block_type VARCHAR(40))',
 'CREATE TABLE offer_block_template_sets(id INT PRIMARY KEY,name VARCHAR(100),is_active INT)',
 'CREATE TABLE offer_block_instances(id INT AUTO_INCREMENT PRIMARY KEY,offer_id INT,block_id INT,block_code VARCHAR(100),title VARCHAR(190),content LONGTEXT,data_json LONGTEXT,page_hint VARCHAR(100),sort_order INT,document_sort_order INT,group_code VARCHAR(100),structure_area VARCHAR(100),structure_parent_id INT NULL,display_number VARCHAR(30),is_enabled INT,created_by INT,updated_by INT,created_at DATETIME,updated_at DATETIME,edit_status VARCHAR(40))',
 ];foreach($schema as $sql)$pdo->exec($sql.' ENGINE=InnoDB');
 foreach([1,2] as $_)foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/398_offer_service_groups.sql')) as $sql)$pdo->exec($sql);
 $pdo->exec("INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'active'),(4,'inactive'); INSERT INTO roles VALUES(1,'sysadmin','sysadmin'),(2,'editor','editor'); INSERT INTO user_roles VALUES(1,1),(2,2),(4,1); INSERT INTO permissions VALUES(1,'offers.edit'); INSERT INTO role_permissions VALUES(2,1); INSERT INTO offer_companies VALUES(1,'all'); INSERT INTO offers VALUES(10,1,'draft',NULL,NULL),(11,1,'draft',NULL,NULL),(12,1,'approved',NULL,NULL)");
 $libraries=[
 [1,'logistics.services','Logistik-Leistungen','logistics_container'],[2,'warehouse.logistics','Lagerlogistik','warehouse'],[3,'custom.text.lvs_versicherung','LVS','charges'],[4,'freight.table','Stückgut','freight'],[5,'surcharge.fuel','Treibstoff','charges'],[6,'terms.conditions','Offert- und Übernahmebedingungen','terms'],[7,'intro.signature','Einleitung','front'],[8,'cover.customer','Deckblatt','front'],[9,'custom.text.universal','Zusatzleistung','charges'],
 ];$s=$pdo->prepare('INSERT INTO offer_blocks(id,code,name,default_title,default_content,default_data_json,config_json,group_code,is_active,block_type) VALUES(?,?,?,?,?,?,?,?,1,?)');
 foreach($libraries as [$id,$code,$name,$area])$s->execute([$id,$code,$name,$name,'Inhalt '.$name,'{}','{}',$area,'text']);
 $s=$pdo->prepare('INSERT INTO offer_block_instances(offer_id,block_id,block_code,title,content,data_json,sort_order,document_sort_order,group_code,structure_area,is_enabled,edit_status) VALUES(10,?,?,?,?,?,?,?,?,?,1,?)');
 foreach([7,8,3,5] as $id){[$bid,$code,$name,$area]=$libraries[$id-1];$s->execute([$bid,$code,'Individuell '.$name,'Gespeicherter Inhalt '.$name,json_encode(['customer_price'=>'47.91','custom'=>'Beibehalten']),$id*10,$id*10,$area,$area,'complete']);}
 $legacy=['id'=>12,'content'=>'Unverändert'];sgAssert(Policy::snapshotRow($legacy+['service_group_kind'=>null,'service_group_id'=>null,'service_group_order'=>0,'service_group_terms'=>0,'service_group_deleted_token'=>null])===$legacy,'Migration verändert historische Inhaltsfingerprints.');
 $svc=new Groups($pdo);$before=$svc->rows(10);$revision=Groups::revision($before);
 $run=function(string $action,array $input=[],int $actor=1,int $offer=10)use($svc){return $svc->mutate($actor,$offer,Groups::revision($svc->rows($offer)),$action,$input);};
 $warehouse=$run('create',['kind'=>'warehouse','title'=>'Lagerlogistik'])['group_id'];
 $piece=$run('create',['kind'=>'piece_goods','title'=>'Stückgut'])['group_id'];
 $run('assign',['block_id'=>3,'group_id'=>$warehouse]);
 $run('assign',['block_id'=>4,'group_id'=>$piece],2);
 sgAssert(array_intersect_key($svc->rows(10)[2],array_flip(['content','data_json','title','edit_status']))===array_intersect_key($before[2],array_flip(['content','data_json','title','edit_status'])),'Zuordnung verändert Angebotsdaten.');
 sgReject(fn()=>$run('assign',['block_id'=>3,'group_id'=>$piece]),'LVS wird Stückgut zugeordnet.');
 sgReject(fn()=>$run('assign',['block_id'=>1,'group_id'=>$piece]),'Einleitung landet in Leistungsgruppe.');
 sgReject(fn()=>$svc->mutate(1,10,$revision,'create',['kind'=>'sea']),'Veralteter Stand wird gespeichert.');
 sgReject(fn()=>$run('create',['kind'=>'sea'],3),'Benutzer ohne Recht schreibt.');
 sgReject(fn()=>$run('create',['kind'=>'sea'],4),'Gesperrter Sysadmin schreibt.');
 $pdo->exec('DELETE FROM user_roles WHERE user_id=1');sgReject(fn()=>$run('create',['kind'=>'sea']),'Rollenentzug wird ignoriert.');$pdo->exec('INSERT INTO user_roles VALUES(1,1)');
 sgReject(fn()=>$run('assign',['block_id'=>3,'group_id'=>$warehouse],1,11),'Fremder Angebotsbaustein wird übernommen.');
 $plan=[['kind'=>'warehouse','title'=>'Lagerlogistik Süd','block_ids'=>[2,3,6]],['kind'=>'ftl','title'=>'FTL Europa','block_ids'=>[9,6]]];
 $pdo->prepare('INSERT INTO offer_block_template_sets(id,name,is_active,service_groups_json) VALUES(1,?,1,?)')->execute(['Testvorlage',json_encode($plan)]);
 $beforeTemplate=$svc->rows(10);$loaded=$run('template',['template_id'=>1]);
 sgAssert(array_slice($svc->rows(10),0,count($beforeTemplate))===$beforeTemplate,'Zusätzliche Vorlage verändert bestehende Bausteine.');
 $loadedAgain=$run('template',['template_id'=>1]);sgAssert(count($loadedAgain['group_ids'])===2&&$loadedAgain['group_ids']!==$loaded['group_ids'],'Vorlage wird nicht additiv geladen.');
 $rows=$svc->rows(10);$active=array_values(array_filter($rows,fn($r)=>$r['is_enabled']));
 $units=(new OfferStructureLayout(OfferStructureService::defaultRules()))->units($active);$flat=Layout::flatten($units);
 sgAssert(count($flat)===count($active)&&count(array_unique(array_column($flat,'id')))===count($active),'Doppelte oder fehlende Bausteine.');
 $terms=array_slice($flat,-4);foreach($terms as $r)sgAssert((int)$r['service_group_terms']===1&&$r['_service_group_title']!=='','Bedingungen nicht gesammelt mit Gruppentitel.');
 $deleting=$loaded['group_ids'][0];$prior=$svc->rows(10);$deleted=$run('delete',['group_id'=>$deleting]);
 sgAssert(count($deleted['affected_ids'])===4,'Bedingungen nicht mit Gruppe gelöscht.');
 $after=$svc->rows(10);foreach($after as $index=>$r)if(!in_array($r['id'],$deleted['affected_ids']))sgAssert($r===$prior[$index],'Löschen verändert andere Gruppe.');
 $run('restore',['undo_token'=>$deleted['undo_token']]);
 foreach($svc->rows(10) as $index=>$r){foreach(['updated_at','updated_by'] as $k)unset($r[$k],$prior[$index][$k]);sgAssert($r===$prior[$index],'Wiederherstellung verliert Individualdaten.');}
 sgReject(fn()=>$run('restore',['undo_token'=>$deleted['undo_token']]),'Doppelte Wiederherstellung akzeptiert.');
 $run('move_group',['group_id'=>$piece,'before_id'=>$warehouse]);
 $ordered=Layout::ordered(array_values(array_filter($svc->rows(10),fn($r)=>Policy::isGroup($r))));sgAssert((int)$ordered[0]['id']===$piece,'Gruppenreihenfolge falsch.');
 sgReject(fn()=>$run('create',['kind'=>'sea'],1,12),'Gesperrtes Angebot wird geändert.');
 $beforeFailure=$svc->rows(10);
 $pdo->exec("CREATE TRIGGER service_event_failure BEFORE INSERT ON offer_service_group_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'");
 try{$run('create',['kind'=>'sea']);throw new RuntimeException('Auditfehler nicht erkannt.');}catch(PDOException){}
 $pdo->exec('DROP TRIGGER service_event_failure');sgAssert($svc->rows(10)===$beforeFailure,'Auditfehler hinterlässt Teiländerungen.');
 $pdo->exec("INSERT INTO offers VALUES(13,1,'draft',NULL,NULL)");$map=[];$pdo->beginTransaction();
 foreach($svc->rows(10) as $source){$old=(int)$source['id'];unset($source['id']);$source['offer_id']=13;
   $columns=array_keys($source);$pdo->prepare('INSERT INTO offer_block_instances (`'.implode('`,`',$columns).'`) VALUES('.implode(',',array_fill(0,count($columns),'?')).')')->execute(array_values($source));$map[$old]=(int)$pdo->lastInsertId();}
 Groups::remapClonedGroups($pdo,13,$map);$pdo->commit();
 foreach($svc->rows(13) as $copy)if((int)$copy['service_group_id']>0)sgAssert(in_array((int)$copy['service_group_id'],$map,true)&&(int)$copy['structure_parent_id']===(int)$copy['service_group_id'],'Kopie verweist auf ursprüngliche Gruppe.');
 $newGroups=array_filter($svc->rows(13),fn($r)=>Policy::isGroup($r));$run('delete',['group_id'=>(int)reset($newGroups)['id']],1,13);
 sgAssert($svc->rows(10)===$beforeFailure,'Gruppe in Kopie löschen verändert Original.');
 $_ENV['OFFER_SERVICE_GROUPS']='0';sgReject(fn()=>$run('create',['kind'=>'sea']),'Deaktivierte Funktion schreibt.');$_ENV['OFFER_SERVICE_GROUPS']='1';
 $eventCount=(int)$pdo->query('SELECT COUNT(*) FROM offer_service_group_events')->fetchColumn();sgAssert($eventCount===10,'Aktionen wurden nicht atomar protokolliert: '.$eventCount);
 echo "PASS: wiederholbare Migration; additive Vorlagen; individuelle Inhalte erhalten; Gruppen/Zuordnung/Reihenfolge; LVS-Regel; Bedingungen am Ende; Löschen/Wiederherstellen; stale writes; Rechte/Rollenentzug; Angebotsgrenzen; transaktionales Protokoll.\n";
 // A single eligible warehouse group must no longer be inferred automatically.
 $explicitBefore=$svc->rows(10);
 foreach([[],['group_id'=>0],['group_id'=>''],['group_id'=>-1]] as $missing) {
   sgReject(fn()=>$run('load_block',['block_id'=>2]+$missing),'Missing explicit group accepted with one matching group.');
 }
 sgReject(fn()=>$run('load_block',['block_id'=>5]),'Missing group accepted with multiple candidates.');
 sgAssert($svc->rows(10)===$explicitBefore,'Missing group changes existing blocks.');
 sgAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_service_group_events')->fetchColumn()===$eventCount,'Rejected group selection writes an event.');
 echo "PASS: explicit group required even for one matching group; missing/empty/zero/negative selection rolls back without events.\n";
 $pdo->exec('ALTER TABLE offer_blocks ADD sort_order INT DEFAULT 100');
 $pdo->exec('CREATE TABLE offer_block_categories(id INT PRIMARY KEY,name VARCHAR(100))');
   foreach(['offer_settings','offer_templates','offer_sections','offer_items','offer_documents','offer_locations','offer_surcharge_types','wenzel_contact_departments','wenzel_contacts','offer_contact_assignments'] as $table)$pdo->exec('CREATE TABLE '.$table.'(id INT PRIMARY KEY)');
 \App\Services\OfferBlockInstanceService::ensureDefaults($pdo,11,1);$defaults=$svc->rows(11);\App\Services\OfferBlockInstanceService::ensureDefaults($pdo,11,1);sgAssert(count($defaults)===2&&$defaults===$svc->rows(11),'Allgemeine Bausteine werden nicht einmalig vorbelegt.');
 $pdo->exec('CREATE TABLE offer_block_template_items(id INT AUTO_INCREMENT PRIMARY KEY,template_id INT,block_id INT,sort_order INT)');
 $pdo->exec("INSERT INTO offer_block_template_sets(id,name,is_active) VALUES(2,'Bisherige Lager-Vorlage',1); INSERT INTO offer_block_template_items(template_id,block_id,sort_order) VALUES(2,2,10),(2,3,20),(2,6,30),(2,7,40),(2,8,50)");
 $oldBefore=$svc->rows(11);$run('template',['template_id'=>2],1,11);$fromOld=$svc->rows(11);
 sgAssert(array_slice($fromOld,0,count($oldBefore))===$oldBefore&&count($fromOld)===count($oldBefore)+4,'Bestehende eindeutige Vorlage lädt allgemeine Bausteine doppelt oder verändert Bestand.');
 echo "PASS: additive Übernahme einer vorhandenen Vorlage und einmalige allgemeine Standardbausteine.\n";
 $pdo->exec("INSERT INTO offers VALUES(14,1,'draft',NULL,NULL)");
 $pdo->exec("INSERT INTO offer_block_instances(offer_id,block_id,block_code,title,content,data_json,sort_order,document_sort_order,group_code,structure_area,is_enabled) VALUES(14,1,'logistics.services','Bisherige Gruppe','Eigener Gruppentext','{}',10,10,'logistics_container','logistics_container',1)");
 $legacyParent=(int)$pdo->lastInsertId();
 $pdo->prepare("INSERT INTO offer_block_instances(offer_id,block_id,block_code,title,content,data_json,sort_order,document_sort_order,group_code,structure_area,structure_parent_id,is_enabled) VALUES(14,3,'custom.text.lvs_versicherung','Eigene LVS','Eigenes LVS','{}',20,20,'charges','charges',?,1)")->execute([$legacyParent]);
 $adoptBefore=$svc->rows(14);
 sgReject(fn()=>$run('create',['kind'=>'piece_goods','existing_group_id'=>$legacyParent],1,14),'Unzulässige Altgruppenübernahme akzeptiert.');
 sgAssert($svc->rows(14)===$adoptBefore,'Abgewiesene Altgruppenübernahme hinterlässt Änderungen.');
 $run('create',['kind'=>'warehouse','title'=>'Lagerbestand','existing_group_id'=>$legacyParent],1,14);
 $adoptAfter=$svc->rows(14);
 sgAssert(count($adoptAfter)===2&&(int)$adoptAfter[1]['service_group_id']===$legacyParent&&$adoptAfter[0]['content']===$adoptBefore[0]['content']&&$adoptAfter[1]['content']===$adoptBefore[1]['content'],'Altgruppenübernahme verliert Instanzen oder Inhalte.');
 echo "PASS: explizite Bestandsgruppenübernahme einschließlich atomarer Ablehnung unpassender Kinder.\n";
 // Basis is a catalog sector; Allgemein remains valid inside service groups.
 foreach(['035_offer_block_sectors.sql','036_offer_block_sector_multiselect.sql'] as $migration)
   foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/'.$migration)) as $sql)$pdo->exec($sql);
 $contactCodes=['wenzel.contact_group','wenzel.contact_placeholder','wenzel.contact_persons_placeholder','wenzel.booking_contact_placeholder'];
 foreach($contactCodes as $i=>$code)$pdo->prepare("INSERT INTO offer_blocks(id,code,name,default_title,default_content,default_data_json,config_json,group_code,is_active,block_type,sector_code) VALUES(?,?,?,'Kontakt','','{}','{}','contact',0,'text','general')")->execute([$i+10,$code,'Kontakt '.$i]);
 $instancesBeforeBasis=$pdo->query('SELECT * FROM offer_block_instances ORDER BY id')->fetchAll();
 $serviceCatalogBefore=$pdo->query('SELECT * FROM offer_blocks WHERE id IN (2,3,4,5,6,9) ORDER BY id')->fetchAll();
 foreach([1,2] as $_)foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/399_offer_basis_sector.sql')) as $sql)$pdo->exec($sql);
 sgAssert($instancesBeforeBasis===$pdo->query('SELECT * FROM offer_block_instances ORDER BY id')->fetchAll(),'Basis-Migration verändert bestehende Angebotsinstanzen.');
 sgAssert($serviceCatalogBefore===$pdo->query('SELECT * FROM offer_blocks WHERE id IN (2,3,4,5,6,9) ORDER BY id')->fetchAll(),'Basis-Migration verändert leistungsbezogene Allgemein-Bausteine.');
 sgAssert((int)$pdo->query("SELECT COUNT(*) FROM offer_blocks WHERE sector_code='basis'")->fetchColumn()===6,'Deckblatt/Einleitung/Kontakt nicht als Basis getrennt.');
 sgAssert((int)$pdo->query("SELECT COUNT(*) FROM offer_block_sector_map m JOIN offer_blocks b ON b.id=m.block_id WHERE b.sector_code='basis' AND m.sector_code='general'")->fetchColumn()===0,'Basis bleibt fälschlich Allgemein zugeordnet.');
 sgAssert(\App\Services\OfferBlockSectorService::saveCodes($pdo,9,['general','basis'])==='basis','Basis wird nicht in der primären Spartenzuordnung erhalten.');
 $customBasis=$pdo->query('SELECT * FROM offer_blocks WHERE id=9')->fetch();
 sgAssert(Policy::isBasis($customBasis)&&!Policy::isBasis(['code'=>'surcharge.additional_services','sector_code'=>'general']),'Basis und Allgemein werden verwechselt.');
 $offerBeforeBasisLoad=$svc->rows(11);$basisLoaded=$run('load_block',['block_id'=>9],1,11);$run('load_block',['block_id'=>9],1,11);
 sgAssert(count($svc->rows(11))===count($offerBeforeBasisLoad)+1,'Basis wird mehrfach geladen.');
 $target=(int)array_values(array_filter($svc->rows(11),fn($r)=>Policy::isGroup($r)))[0]['id'];
 sgReject(fn()=>$run('assign',['block_id'=>$basisLoaded['block_id'],'group_id'=>$target],1,11),'Basis darf einer Leistung zugeordnet werden.');
 $proposal=\App\Services\OfferServiceTemplateService::proposal($pdo->query('SELECT * FROM offer_blocks WHERE id IN(2,5,6,9) ORDER BY id')->fetchAll());
 sgAssert($proposal[0]['block_ids']===[2,5,6],'Basis-Vorlagenfilter entfernt leistungsbezogene Allgemein-Bausteine.');
 $run('load_block',['block_id'=>5,'group_id'=>$target],1,11);
 // Restore universal library classification for the independent UI template fixture.
 \App\Services\OfferBlockSectorService::saveCodes($pdo,9,['general']);
 echo "PASS: Sparte Basis getrennt von Allgemein; sechs Systembausteine klassifiziert; Katalog/Angebotsbestand erhalten; Mehrfachauswahl; einmalige Basis-Ladung; Allgemein in Leistungsvorlagen.\n";
 require __DIR__.'/support/offer_legacy_group_drag_cases.php';
 if(!$dragUi&&!in_array('--ui',$argv,true)&&!defined('DESTINATION_FREIGHT_ORDER_TEST'))require __DIR__.'/support/offer_customs_group_cases.php';
 if(!$dragUi&&!in_array('--ui',$argv,true)&&!defined('DESTINATION_FREIGHT_ORDER_TEST'))require __DIR__.'/support/offer_template_into_group_cases.php';
 if(defined('DESTINATION_FREIGHT_ORDER_TEST'))require __DIR__.'/support/offer_destination_freight_order_cases.php';
 if(defined('OFFER_ARROW_ORDER_TEST'))require __DIR__.'/support/offer_arrow_order_cases.php';
 if(defined('OFFER_DROP_ORDER_TEST'))require __DIR__.'/support/offer_drop_order_cases.php';
 if(defined('OFFER_ACCEPTANCE_INSERTION_TEST'))require __DIR__.'/support/offer_acceptance_insertion_cases.php';
 if(defined('DESTINATION_GROUP_CHOICE_TEST'))require __DIR__.'/support/offer_destination_group_choice_cases.php';
 if($dragUi||in_array('--ui',$argv,true)){
   $pdo->exec('CREATE TABLE offer_block_groups(code VARCHAR(100) PRIMARY KEY,name VARCHAR(100),default_number_prefix VARCHAR(30),sort_order INT)');
   $pdo->exec('ALTER TABLE offer_blocks ADD category_id INT NULL,ADD IF NOT EXISTS default_display_number VARCHAR(40) NULL,ADD description TEXT NULL,ADD is_repeatable INT DEFAULT 1,ADD IF NOT EXISTS default_text_align VARCHAR(20),ADD updated_by INT NULL,ADD updated_at DATETIME NULL');
   $pdo->exec('ALTER TABLE offer_block_template_sets MODIFY id INT AUTO_INCREMENT,ADD code VARCHAR(100),ADD description TEXT,ADD sort_order INT DEFAULT 100,ADD updated_by INT NULL,ADD created_by INT NULL,ADD created_at DATETIME NULL,ADD updated_at DATETIME NULL');
   $pdo->exec("UPDATE offer_block_template_sets SET code='test',description='Synthetische Vorlage'; INSERT INTO offer_block_template_items(template_id,block_id,sort_order) VALUES (1,2,10),(1,3,20),(1,6,30),(1,9,40)");
   file_put_contents($runtime.'/ui-database', $db);
 }
}finally{if(!$dragUi&&!in_array('--ui',$argv,true))$pdo->exec('DROP DATABASE `'.$db.'`');}
