<?php declare(strict_types=1);
// Nutzerauftrag 10.11.2026: „Schriftliche Angebotsannahme“ ist optional und nicht Teil der Angebotsprüfung.
// Exakte Migrationen 476 + 496 gegen eine Wegwerf-Datenbank der lokalen synthetischen MariaDB.
require dirname(__DIR__).'/vendor/autoload.php';
use App\Database\MigrationRunner;
use App\Services\OfferValidationService;
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;
if (is_link($runtime) || !is_dir($runtime) || fileowner($runtime)!==$uid || trim((string)file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1') throw new RuntimeException('Synthetic local instance required');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
if(realpath($server['datadir'])!==realpath($runtime.'/data') || (int)$server['socket_only']!==1 || $server['events']!=='OFF') throw new RuntimeException('Wrong local server');
$db='test_acceptance_optional_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$db.'`');
$run=static function(string $file) use ($pdo): void {
    foreach(MigrationRunner::splitStatements((string)file_get_contents(dirname(__DIR__).'/_database/migrations/'.$file)) as $sql) $pdo->exec($sql);
};
$codes=static function() use ($pdo): array {
    \App\Core\DatabaseSchema::forget($pdo);
    return array_column(OfferValidationService::requiredGroups($pdo),'code');
};
try {
    $pdo->exec('USE `'.$db.'`');
    $pdo->exec('CREATE TABLE offer_structure_rules(id INT AUTO_INCREMENT PRIMARY KEY,area_key VARCHAR(80),label VARCHAR(190),parent_key VARCHAR(80),sort_order INT,numbering_enabled TINYINT,is_superblock TINYINT,is_active TINYINT,created_at DATETIME,updated_at DATETIME)');
    $pdo->exec('CREATE TABLE offer_block_groups(id INT AUTO_INCREMENT PRIMARY KEY,code VARCHAR(80) UNIQUE,name VARCHAR(190),description TEXT,default_number_prefix VARCHAR(20),sort_order INT,is_active TINYINT NOT NULL DEFAULT 1,is_required_offer TINYINT(1) NOT NULL DEFAULT 0,is_required_pdf TINYINT(1) NOT NULL DEFAULT 0,is_validation_relevant TINYINT(1) NOT NULL DEFAULT 1,created_at DATETIME,updated_at DATETIME)');
    $pdo->exec('CREATE TABLE offer_block_categories(id INT PRIMARY KEY,code VARCHAR(80))');
    $pdo->exec('CREATE TABLE offer_blocks(id INT AUTO_INCREMENT PRIMARY KEY,code VARCHAR(190),structure_area_key VARCHAR(80),group_code VARCHAR(80),category_id INT,config_json TEXT,updated_at DATETIME)');
    $pdo->exec("INSERT INTO offer_block_groups(code,name,sort_order,is_active,is_required_offer,is_required_pdf,is_validation_relevant) VALUES('terms','Allgemeine Bedingungen',900,1,0,0,1),('freight','Fracht',100,1,1,1,1)");
    $run('476_offer_acceptance_contact.sql');
    if(!in_array('acceptance_signature',$codes(),true)) throw new RuntimeException('Ausgangsfehler nicht reproduziert: 476 sollte die Kategorie prüfrelevant anlegen.');
    $before=$pdo->query("SELECT code,is_required_offer,is_required_pdf,is_validation_relevant FROM offer_block_groups WHERE code<>'acceptance_signature' ORDER BY code")->fetchAll();
    $run('496_acceptance_signature_not_validation_relevant.sql');
    $run('496_acceptance_signature_not_validation_relevant.sql');
    $row=$pdo->query("SELECT is_active,is_required_offer,is_required_pdf,is_validation_relevant FROM offer_block_groups WHERE code='acceptance_signature'")->fetch();
    if($row!==['is_active'=>1,'is_required_offer'=>0,'is_required_pdf'=>0,'is_validation_relevant'=>0]) throw new RuntimeException('Kategorie nicht optional: '.json_encode($row));
    if(in_array('acceptance_signature',$codes(),true)) throw new RuntimeException('Schriftliche Angebotsannahme erscheint weiterhin in der Angebotsprüfung.');
    $after=$pdo->query("SELECT code,is_required_offer,is_required_pdf,is_validation_relevant FROM offer_block_groups WHERE code<>'acceptance_signature' ORDER BY code")->fetchAll();
    if($before!==$after) throw new RuntimeException('Andere Kategorien wurden verändert.');
    if($codes()!==['freight','terms']) throw new RuntimeException('Übrige Prüfkategorien verändert: '.json_encode($codes()));
    echo "MariaDB: 476 reproduziert prüfrelevante Annahme-Kategorie; 496 (zweifach) macht sie optional, übrige Kategorien unverändert\n";
} finally {
    $pdo->exec('DROP DATABASE `'.$db.'`');
}
