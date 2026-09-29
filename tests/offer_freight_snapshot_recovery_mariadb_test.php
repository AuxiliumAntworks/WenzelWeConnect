<?php
declare(strict_types=1);

spl_autoload_register(static function(string $class):void{
    if(str_starts_with($class,'App\\')){
        $path=dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';
        if(is_file($path))require_once $path;
    }
});

function snapshotRecoveryAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}

$uid=posix_geteuid();
$runtime='/private/tmp/weconnect-mariadb-'.$uid;
snapshotRecoveryAssert(!is_link($runtime)&&is_dir($runtime)&&fileowner($runtime)===$uid,'Local runtime ownership mismatch');
snapshotRecoveryAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Local instance marker missing');
$user=posix_getpwuid($uid)['name'];
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',$user,'',[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES=>false,
]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
snapshotRecoveryAssert(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1&&$server['events']==='OFF','Wrong database instance');
$database='weconnect_freight_recovery_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try{
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec('CREATE TABLE offers(id INT UNSIGNED PRIMARY KEY) ENGINE=InnoDB');
    $pdo->exec("CREATE TABLE offer_blocks(
        id INT UNSIGNED PRIMARY KEY,code VARCHAR(100) NOT NULL,config_json JSON NULL
    ) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE offer_block_instances(
        id INT UNSIGNED PRIMARY KEY,offer_id INT UNSIGNED NOT NULL,block_id INT UNSIGNED NULL,block_code VARCHAR(80),block_type VARCHAR(80),group_code VARCHAR(80),
        title VARCHAR(220),is_enabled TINYINT NOT NULL DEFAULT 1,sort_order INT NOT NULL DEFAULT 100,document_sort_order INT NULL,data_json TEXT
    ) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE offer_freight_tariff_lines(
        id INT UNSIGNED PRIMARY KEY,offer_id INT UNSIGNED NOT NULL,block_instance_id INT UNSIGNED NULL,tariff_set_id INT UNSIGNED NULL,
        zone_id INT UNSIGNED NULL,price_row_id INT UNSIGNED NULL,pallet_count INT UNSIGNED NULL,route_label VARCHAR(220),from_text VARCHAR(220),to_text VARCHAR(220),
        net_price DECIMAL(12,2),quantity DECIMAL(12,3),net_total DECIMAL(12,2),note TEXT,sort_order INT UNSIGNED
    ) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE offer_freight_matrices(
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id INT UNSIGNED NULL,offer_id INT UNSIGNED NOT NULL,block_instance_id INT UNSIGNED NULL,
        source_tariff_set_id INT UNSIGNED NULL,name VARCHAR(255) NOT NULL,currency VARCHAR(10) NOT NULL DEFAULT 'EUR',
        created_at DATETIME NOT NULL,updated_at DATETIME NULL
    ) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE offer_freight_matrix_rows(
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,offer_matrix_id INT UNSIGNED NOT NULL,source_price_row_id INT UNSIGNED NULL,
        row_label VARCHAR(255) NOT NULL,pallet_count INT NULL,sort_order INT NOT NULL DEFAULT 100,created_at DATETIME NOT NULL,updated_at DATETIME NULL
    ) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE offer_freight_matrix_cells(
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,offer_matrix_id INT UNSIGNED NOT NULL,offer_matrix_row_id INT UNSIGNED NOT NULL,
        source_zone_id INT UNSIGNED NULL,source_offer_line_id INT UNSIGNED NULL,zone_no INT NOT NULL,zone_label VARCHAR(120),
        price DECIMAL(12,2) NOT NULL,currency VARCHAR(10) NOT NULL,created_at DATETIME NOT NULL,updated_at DATETIME NULL
    ) ENGINE=InnoDB");

    $service=new App\Services\OfferFreightSnapshotRecoveryService($pdo);
    try {
        $service->run(false,1);
        throw new RuntimeException('Missing offer ownership schema was accepted');
    } catch (RuntimeException $error) {
        snapshotRecoveryAssert(str_contains($error->getMessage(),'355_offer_tenant_ownership.sql'),'Missing ownership schema has no actionable error');
        snapshotRecoveryAssert(!$pdo->inTransaction(),'Schema preflight started a transaction');
    }
    $pdo->exec('ALTER TABLE offers ADD tenant_id INT UNSIGNED NULL');

    $pdo->exec("INSERT INTO offers VALUES(1,7)");
    $pdo->exec("INSERT INTO offer_blocks VALUES
        (140,'freight.tl','{\"editor\":\"freight_spot\",\"manual_offer_matrix\":true}')");
    $pdo->exec("INSERT INTO offer_block_instances VALUES
        (10,1,NULL,'freight.table',NULL,NULL,'Aktive Matrix',1,10,10,'{\"freight_tariff_set_id\":50}'),
        (11,1,NULL,'freight.table',NULL,NULL,'Deaktivierte Matrix',0,20,20,'{\"freight_tariff_set_id\":50}'),
        (12,1,NULL,'freight.table',NULL,NULL,'Matrix ohne Stand',1,30,30,'{\"freight_tariff_set_id\":51}'),
        (13,1,NULL,'free_text',NULL,NULL,'Kein Matrixbaustein',1,40,40,'{}'),
        (14,1,140,'freight.tl',NULL,NULL,'Frachtkosten LTL/FTL',1,50,50,'{\"editor\":\"freight_spot\"}')");
    $pdo->exec("INSERT INTO offer_freight_matrices(id,tenant_id,offer_id,block_instance_id,source_tariff_set_id,name,currency,created_at,updated_at) VALUES
        (99,NULL,1,10,50,'Alter Stand','EUR','2026-01-01 00:00:00','2026-01-01 00:00:00'),
        (100,NULL,1,10,50,'Gespeicherter Stand','EUR','2026-02-01 00:00:00','2026-02-01 00:00:00')");
    $pdo->exec("INSERT INTO offer_freight_matrix_rows(id,offer_matrix_id,source_price_row_id,row_label,pallet_count,sort_order,created_at) VALUES
        (200,100,501,'1 PAL',1,10,NOW()),(201,100,502,'2 PAL',2,20,NOW()),(202,100,505,'5 PAL',5,50,NOW()),(190,99,501,'Alt',1,10,NOW())");
    $pdo->exec("INSERT INTO offer_freight_matrix_cells(id,offer_matrix_id,offer_matrix_row_id,source_zone_id,source_offer_line_id,zone_no,zone_label,price,currency,created_at) VALUES
        (300,100,200,601,NULL,1,'Zone 1',12.34,'EUR',NOW()),
        (301,100,201,601,0,1,'Zone 1',18.50,'EUR',NOW()),
        (302,100,200,604,1008,4,'Zone 4',40.00,'EUR',NOW()),
        (303,100,202,601,1009,1,'Zone 1',50.00,'EUR',NOW()),
        (304,100,200,605,1010,5,'Zone 5',18.50,'EUR',NOW()),
        (305,100,200,606,1011,6,'Zone 6',19.00,'EUR',NOW()),
        (306,100,201,606,NULL,6,'Zone 6',19.00,'EUR',NOW()),
        (390,99,190,601,NULL,1,'Zone 1',99.99,'EUR',NOW())");
    $pdo->exec("INSERT INTO offer_freight_tariff_lines VALUES
        (1001,1,10,50,601,501,1,'Zeile 1','1 PAL','Zone 1',12.34,1,12.34,NULL,10),
        (1002,1,10,50,601,502,2,'Zeile 2','2 PAL','Zone 1',18.50,1,18.50,NULL,20),
        (1003,1,10,50,601,503,3,'Zeile 3','3 PAL','Zone 1',22.00,1,22.00,NULL,30),
        (1004,1,10,50,602,501,1,'Unbekannte Zone','1 PAL','Zone 2',30.00,1,30.00,NULL,40),
        (1005,1,11,50,601,501,1,'Deaktiviert','1 PAL','Zone 1',12.34,1,12.34,NULL,50),
        (1006,1,NULL,50,601,501,1,'Ohne Baustein','1 PAL','Zone 1',12.34,1,12.34,NULL,60),
        (1007,1,13,50,601,501,1,'Falscher Baustein','1 PAL','Zone 1',12.34,1,12.34,NULL,70),
        (1008,1,10,50,604,504,4,'Widersprüchlicher Link','4 PAL','Zone 4',40.00,1,40.00,NULL,80),
        (1009,1,10,50,601,999,5,'Historischer Tarifzeilen-Verweis','5 PAL','Zone 1',50.00,1,50.00,NULL,90),
        (1010,1,10,50,605,502,2,'Falsch verknüpfte Matrixzeile','2 PAL','Zone 5',18.50,1,18.50,NULL,100),
        (1011,1,10,50,606,502,2,'Belegte Zielzelle','2 PAL','Zone 6',19.00,1,19.00,NULL,110)");

    $check=$service->run(false,1);
    snapshotRecoveryAssert($check['lines_complete']===1&&$check['lines_with_stale_source_row_reference']===1&&$check['lines_repairable']===4&&$check['lines_review_required']===5&&$check['lines_inactive']===1,'Check classified historical lines incorrectly');
    snapshotRecoveryAssert($check['active_freight_blocks']===2,'Manual LTL/FTL block was incorrectly counted as a tariff matrix');
    snapshotRecoveryAssert(!array_filter($check['issues'],static fn(array $issue):bool=>(int)($issue['block_instance_id']??0)===14),'Manual LTL/FTL block incorrectly requires a matrix snapshot');
    snapshotRecoveryAssert($check['matrix_tenant_assignments_pending']===2&&$check['matrix_tenant_assignments_applied']===0,'Check changed or missed tenant assignments');
    snapshotRecoveryAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_freight_matrix_cells WHERE source_offer_line_id>0')->fetchColumn()===4,'Read-only check changed cells');
    snapshotRecoveryAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_freight_matrix_rows')->fetchColumn()===4,'Read-only check changed rows');
    foreach(['missing_matrix_snapshot','missing_saved_zone','missing_block_assignment','line_on_non_matrix_block','conflicting_line_link'] as $code){
        snapshotRecoveryAssert(isset($check['issue_counts'][$code]),'Missing issue classification: '.$code);
    }
    $conflictingIssue=array_values(array_filter($check['issues'],static fn(array $issue):bool=>(int)($issue['line_id']??0)===1008))[0]??[];
    snapshotRecoveryAssert(($conflictingIssue['details']??[])===['matrix_row_link','row_label','pallet_count'],'Conflicting line does not identify the saved row-value differences');
    $occupiedTargetIssue=array_values(array_filter($check['issues'],static fn(array $issue):bool=>(int)($issue['line_id']??0)===1011))[0]??[];
    snapshotRecoveryAssert(($occupiedTargetIssue['code']??'')==='duplicate_row_zone_cell','Occupied target cell was incorrectly treated as an exact relink');
    snapshotRecoveryAssert($check['affected_offers']===1&&count($check['review_groups'])===1,'Review findings were not grouped by offer');
    $reviewGroup=$check['review_groups'][0];
    snapshotRecoveryAssert($reviewGroup['offer_id']===1&&$reviewGroup['affected_line_count']===5&&$reviewGroup['object_issue_count']===1,'Offer review summary counts are incorrect');
    $reviewCodes=array_column($reviewGroup['codes'],null,'code');
    snapshotRecoveryAssert(($reviewCodes['missing_saved_zone']['affected_line_count']??0)===1,'Review findings were not grouped by type');
    snapshotRecoveryAssert(($reviewCodes['missing_matrix_snapshot']['object_issue_count']??0)===1,'Object-level review findings were not separated');

    $apply=$service->run(true,1);
    snapshotRecoveryAssert($apply['lines_repaired']===4&&$apply['cells_linked']===2&&$apply['cell_rows_relinked']===1&&$apply['cells_created']===1&&$apply['rows_created']===1,'Exact repairs were not applied');
    snapshotRecoveryAssert($apply['matrix_tenant_assignments_applied']===2,'Matrix tenants were not assigned from their offer');
    snapshotRecoveryAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_freight_matrix_cells WHERE offer_matrix_id=100 AND source_offer_line_id IN(1001,1002,1003)')->fetchColumn()===3,'Recovered lines are not linked to the selected matrix');
    snapshotRecoveryAssert((int)$pdo->query('SELECT offer_matrix_row_id FROM offer_freight_matrix_cells WHERE source_offer_line_id=1010')->fetchColumn()===201,'Exact matrix-row relink was not applied');
    snapshotRecoveryAssert((string)$pdo->query('SELECT price FROM offer_freight_matrix_cells WHERE source_offer_line_id=1003')->fetchColumn()==='22.00','Saved offer price changed during recovery');
    snapshotRecoveryAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_freight_matrix_cells WHERE offer_matrix_id=99 AND source_offer_line_id IS NOT NULL')->fetchColumn()===0,'Older snapshot was changed');
    snapshotRecoveryAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_freight_matrices WHERE tenant_id=7')->fetchColumn()===2,'Tenant assignment did not follow the offer');

    $again=$service->run(true,1);
    snapshotRecoveryAssert($again['lines_complete']===5&&$again['lines_with_stale_source_row_reference']===1&&$again['lines_repairable']===0&&$again['lines_repaired']===0&&$again['lines_review_required']===5,'Recovery is not idempotent');
    snapshotRecoveryAssert($again['matrix_tenant_assignments_pending']===0,'Repeated recovery found stale tenant work');
    snapshotRecoveryAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_freight_matrix_rows')->fetchColumn()===5&&(int)$pdo->query('SELECT COUNT(*) FROM offer_freight_matrix_cells')->fetchColumn()===9,'Repeated recovery duplicated snapshot rows');
    echo "Offer freight snapshot recovery: check, exact saved-value repair, tenant assignment, review cases and idempotence passed.\n";
}finally{
    if($pdo->inTransaction())$pdo->rollBack();
    $pdo->exec('DROP DATABASE `'.$database.'`');
}
