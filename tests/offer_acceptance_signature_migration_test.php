<?php
declare(strict_types=1);

// Only the existing socket-only synthetic MariaDB instance is allowed.
$uid=posix_geteuid();
$runtime='/private/tmp/weconnect-mariadb-'.$uid.'-acceptance';
if (is_link($runtime) || !is_dir($runtime) || fileowner($runtime)!==$uid
    || trim((string)file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1') {
    throw new RuntimeException('Synthetic local instance required.');
}
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
if (realpath($server['datadir'])!==realpath($runtime.'/data') || (int)$server['socket_only']!==1 || $server['events']!=='OFF') {
    throw new RuntimeException('Wrong local server.');
}
$database='test_acceptance_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'`');
try {
 $pdo->exec('USE `'.$database.'`');
 $pdo->exec("CREATE TABLE offer_block_categories(id INT PRIMARY KEY,code VARCHAR(80) UNIQUE);INSERT INTO offer_block_categories VALUES(1,'terms'),(2,'contact')");
 $pdo->exec('CREATE TABLE offer_blocks(id INT AUTO_INCREMENT PRIMARY KEY,category_id INT,code VARCHAR(150) UNIQUE,name TEXT,description TEXT,block_type VARCHAR(50),group_code VARCHAR(80),sector_code VARCHAR(80),structure_area_key VARCHAR(80),default_display_number TEXT,default_title TEXT,default_content TEXT,default_data_json LONGTEXT,default_text_align VARCHAR(20),config_json LONGTEXT,is_required INT,is_repeatable INT,sort_order INT,is_active INT,created_at DATETIME,updated_at DATETIME)');
 $pdo->exec('CREATE TABLE offer_block_sector_map(block_id INT,sector_code VARCHAR(80),sort_order INT,created_at DATETIME,updated_at DATETIME,UNIQUE(block_id,sector_code))');
 $pdo->exec("CREATE TABLE offer_block_instances(id INT PRIMARY KEY,content TEXT);INSERT INTO offer_block_instances VALUES(1,'Historischer Angebotsinhalt');CREATE TABLE offer_block_template_items(id INT PRIMARY KEY,block_id INT);INSERT INTO offer_block_template_items VALUES(1,999)");
 $sql=file_get_contents(__DIR__.'/../_database/migrations/475_offer_acceptance_signature.sql');
 $pdo->exec($sql);$pdo->exec($sql);
 $rows=$pdo->query('SELECT * FROM offer_blocks')->fetchAll();
 if(count($rows)!==1 || $rows[0]['is_required']!=0 || json_decode($rows[0]['config_json'],true)!==['editor'=>'acceptance_signature'] || $rows[0]['default_content']!=='')throw new RuntimeException('Incorrect optional catalog block');
 if($pdo->query('SELECT COUNT(*) FROM offer_block_sector_map')->fetchColumn()!=1)throw new RuntimeException('Duplicate/missing sector map');
 $pdo->exec("UPDATE offer_blocks SET name='Individueller Name',is_active=0,sector_code='road';UPDATE offer_block_sector_map SET sector_code='road'");
 $before=$pdo->query('SELECT * FROM offer_blocks')->fetchAll();$map=$pdo->query('SELECT * FROM offer_block_sector_map')->fetchAll();
 $pdo->exec($sql);
 if($before!==$pdo->query('SELECT * FROM offer_blocks')->fetchAll() || $map!==$pdo->query('SELECT * FROM offer_block_sector_map')->fetchAll())throw new RuntimeException('Repeat migration overwrote admin choices');
 if($pdo->query('SELECT content FROM offer_block_instances WHERE id=1')->fetchColumn()!=='Historischer Angebotsinhalt' || $pdo->query('SELECT block_id FROM offer_block_template_items WHERE id=1')->fetchColumn()!=999)throw new RuntimeException('Existing offers/template selection changed');
 $pdo->exec('CREATE TABLE offer_structure_rules(id INT AUTO_INCREMENT PRIMARY KEY,area_key VARCHAR(80) UNIQUE,label TEXT,parent_key VARCHAR(80),sort_order INT,numbering_enabled INT,is_superblock INT,is_active INT,created_at DATETIME,updated_at DATETIME)');
 $pdo->exec("INSERT INTO offer_structure_rules(area_key,parent_key,sort_order) VALUES('contact_company','contact_container',960),('contact_persons','contact_container',970),('contact_booking','contact_container',9500)");
 $pdo->exec('CREATE TABLE offer_block_groups(code VARCHAR(80) PRIMARY KEY,name TEXT,description TEXT,default_number_prefix TEXT,sort_order INT,is_active INT,created_at DATETIME,updated_at DATETIME)');
 $follow=file_get_contents(__DIR__.'/../_database/migrations/476_offer_acceptance_contact.sql');
 $pdo->exec($follow);
 $changed=$pdo->query('SELECT * FROM offer_blocks')->fetchAll();
 if($changed[0]['structure_area_key']!=='contact_acceptance'||$changed[0]['category_id']!=2||$changed[0]['group_code']!=='acceptance_signature')throw new RuntimeException('Acceptance not in contact');
 foreach(['name','is_active','sector_code','config_json','default_content','is_required'] as $key)if($changed[0][$key]!==$before[0][$key])throw new RuntimeException('Existing catalog choice overwritten: '.$key);
 if($pdo->query("SELECT sort_order FROM offer_structure_rules WHERE area_key='contact_acceptance'")->fetchColumn()!=9510)throw new RuntimeException('Acceptance not after custom contact order');
 $pdo->exec($follow);
 if($changed!==$pdo->query('SELECT * FROM offer_blocks')->fetchAll())throw new RuntimeException('Follow-up is not idempotent');
 if($pdo->query('SELECT content FROM offer_block_instances WHERE id=1')->fetchColumn()!=='Historischer Angebotsinhalt')throw new RuntimeException('Follow-up changed offers');
 echo "PASS: native MariaDB optional catalog seed, repeated execution, administrator changes, existing offers/template selections preserved.\n";
} finally { $pdo->exec('DROP DATABASE `'.$database.'`'); }
