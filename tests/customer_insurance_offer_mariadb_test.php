<?php
declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use App\Core\DatabaseSchema;
use App\Database\MigrationRunner;
use App\Services\OfferBlockDataService;
use App\Services\OfferBlockInstanceService;
use App\Services\OfferLvsProhibitedCustomerService as Lvs;
use App\Services\OfferSvsProhibitedCustomerService as Svs;
use App\Tenancy\TenantOfferPdfScale;

function insuranceAssert(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid.'-insurance-20261007';
insuranceAssert(!is_link($runtime) && fileowner($runtime) === $uid
    && trim(file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Isolierte Datenbank erforderlich.');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES=>false,
]);
$server = $pdo->query('SELECT @@datadir AS d, @@skip_networking AS n, @@event_scheduler AS e')->fetch();
insuranceAssert(realpath($server['d']) === realpath($runtime.'/data') && (int)$server['n'] === 1 && $server['e'] === 'OFF', 'Netzwerkfreie Testdatenbank erforderlich.');
$db = 'weconnect_insurance_'.bin2hex(random_bytes(5));
$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$db.'`');
    $pdo->exec('CREATE TABLE customers (id INT PRIMARY KEY, name VARCHAR(100)) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE offers (id INT PRIMARY KEY, customer_id INT NOT NULL) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE offer_block_instances (id INT AUTO_INCREMENT PRIMARY KEY, offer_id INT NOT NULL, block_id INT NOT NULL, block_code VARCHAR(100) NOT NULL, title VARCHAR(255), content TEXT, data_json LONGTEXT, page_hint VARCHAR(80), sort_order INT, is_enabled TINYINT, created_by INT NULL, updated_by INT NULL, created_at DATETIME, updated_at DATETIME) ENGINE=InnoDB');
    $migration = file_get_contents(dirname(__DIR__).'/_database/migrations/397_customer_insurance_prohibition.sql');
    foreach ([1,2] as $_) { foreach (MigrationRunner::splitStatements($migration) as $sql) { $pdo->exec($sql); } }
    insuranceAssert(DatabaseSchema::hasColumn($pdo,'customers','lvs_prohibited_customer') && DatabaseSchema::hasColumn($pdo,'customers','svs_prohibited_customer'), 'Additive Migration fehlt.');
    $pdo->exec("INSERT INTO customers(id,name,lvs_prohibited_customer,svs_prohibited_customer) VALUES (1,'Synthetischer Kunde',1,0)");
    $pdo->exec('INSERT INTO offers(id,customer_id) VALUES (10,1),(11,1)');
    $lvs = ['id'=>36,'code'=>'custom.text.lvs_versicherung','name'=>'LVS-Versicherung','default_title'=>'LVS-Versicherung','default_content'=>'LVS-Einleitung','default_data_json'=>json_encode(['editor'=>'scale','scale_headers'=>['Staffel','Wert'],'scale_rows'=>[['bis 2500','4,60']],'post_content'=>'LVS-Ausleitung'])];
    $svs = ['id'=>14,'code'=>'surcharge.svs','name'=>'SVS-Versicherung','default_title'=>'SVS-Versicherung','default_content'=>'SVS-Einleitung','default_data_json'=>json_encode(['editor'=>'scale','scale_headers'=>['Warenwert','Tarif'],'scale_rows'=>[['bis 2500','2,30']],'post_content'=>'SVS-Ausleitung'])];
    $lvs['config_json'] = json_encode(['editor'=>'scale']);
    $svs['config_json'] = json_encode(['editor'=>'scale']);
    OfferBlockInstanceService::create($pdo,$lvs,10,10,1);
    OfferBlockInstanceService::create($pdo,$svs,10,20,1);
    $rows = $pdo->query('SELECT * FROM offer_block_instances ORDER BY id')->fetchAll();
    $lvsData = json_decode($rows[0]['data_json'],true);
    $svsData = json_decode($rows[1]['data_json'],true);
    insuranceAssert($rows[0]['content'] === Lvs::TEXT && !empty($lvsData['lvs_prohibited_customer']) && $lvsData['scale_rows'] === [] && $lvsData['lvs_standard']['content'] === 'LVS-Einleitung', 'LVS-Kundenwert wurde nicht als erhaltender Baustein-Snapshot übernommen.');
    insuranceAssert($rows[1]['content'] === 'SVS-Einleitung' && empty($svsData['svs_prohibited_customer']) && $svsData['scale_rows'] !== [], 'LVS-Kundenwert wirkt auf SVS.');
    [$editorBlock,$editorData] = Lvs::editorValues($rows[0],OfferBlockDataService::instanceData($rows[0]));
    insuranceAssert($editorBlock['content'] === 'LVS-Einleitung' && $editorData['scale_rows'] === [['bis 2500','4,60']], 'LVS-Standard kann nicht wieder angezeigt werden.');
    $pdfBlock = $rows[0] + ['config_json'=>$lvs['config_json'],'library_default_data_json'=>$lvs['default_data_json']];
    insuranceAssert((new TenantOfferPdfScale())->render($pdfBlock,(new TenantOfferPdfScale())->prepare($pdfBlock,$lvsData)) === '', 'LVS-Staffel gelangt trotz Verbotsstatus ins PDF.');
    [$restored,$after] = Lvs::forSave($rows[0],$lvsData,$editorData,['lvs_prohibited_customer_present'=>'1','content'=>$editorBlock['content']]);
    insuranceAssert($restored === 'LVS-Einleitung' && $after['scale_rows'] === [['bis 2500','4,60']] && $after['post_content'] === 'LVS-Ausleitung', 'LVS-Umschalten stellt Standard nicht wieder her.');
    $pdo->exec('UPDATE customers SET lvs_prohibited_customer=0,svs_prohibited_customer=1 WHERE id=1');
    OfferBlockInstanceService::create($pdo,$lvs,11,10,1);
    OfferBlockInstanceService::create($pdo,$svs,11,20,1);
    $new = $pdo->query('SELECT * FROM offer_block_instances WHERE offer_id=11 ORDER BY id')->fetchAll();
    insuranceAssert($new[0]['content'] === 'LVS-Einleitung' && $new[1]['content'] === Svs::TEXT, 'Neue Angebote übernehmen LVS/SVS nicht unabhängig.');
    insuranceAssert($pdo->query('SELECT content FROM offer_block_instances WHERE offer_id=10 ORDER BY id LIMIT 1')->fetchColumn() === Lvs::TEXT, 'Kundenänderung schreibt altes Angebot um.');
    echo "PASS: Kundenstatus getrennt, Angebotskopie, LVS-Wiederherstellung, PDF und historische Unveränderlichkeit.\n";
} finally {
    $pdo->exec('DROP DATABASE `'.$db.'`');
}
