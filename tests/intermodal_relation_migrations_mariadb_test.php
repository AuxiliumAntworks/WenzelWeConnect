<?php
declare(strict_types=1);
/* Migrationen 483 (Katalog „Enthaltene Leistungen“) und 484 (Baustein „Stornogebühren Intermodal“)
   auf der isolierten lokalen MariaDB: Produktivstruktur von offer_blocks, je zwei Läufe, Katalogservice
   mit Transaktion. Eigene Zufallsdatenbank, nur Socket, keine .env. */
require __DIR__.'/../app/bootstrap.php';
function imDbCheck(bool $ok,string $message): void { if(!$ok) throw new RuntimeException($message); }
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;
imDbCheck(!is_link($runtime) && is_dir($runtime) && fileowner($runtime)===$uid,'Local runtime ownership');
imDbCheck(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic instance marker');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
imDbCheck(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1 && $server['events']==='OFF','Wrong database instance');
$database='weconnect_intermodal_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
try {
    $pdo->exec('USE `'.$database.'`');
    foreach (App\Database\MigrationRunner::splitStatements((string)file_get_contents(__DIR__.'/support/intermodal_offer_blocks_ddl.sql')) as $sql) { $pdo->exec($sql); }
    $pdo->exec("INSERT INTO offer_block_categories (id,code,name,created_at,updated_at) VALUES (3,'logistics','Logistik',NOW(),NOW())");
    $pdo->exec("INSERT INTO offer_blocks (category_id,code,name,block_type,created_at,updated_at) VALUES (3,'intermodal.delivery','Intermodale Zustellung','custom',NOW(),NOW())");
    foreach ([1,2] as $_) {
        foreach (['483_intermodal_included_services.sql','484_intermodal_cancellation_fees_block.sql'] as $file) {
            foreach (App\Database\MigrationRunner::splitStatements((string)file_get_contents(__DIR__.'/../_database/migrations/'.$file)) as $sql) { $pdo->exec($sql); }
        }
    }
    $rows=$pdo->query("SELECT * FROM offer_blocks WHERE code='intermodal.cancellation_fees'")->fetchAll();
    imDbCheck(count($rows)===1,'Genau ein Stornobaustein nach zwei Läufen');
    $block=$rows[0];
    imDbCheck((int)$block['category_id']===3 && $block['name']==='Stornogebühren Intermodal' && (int)$block['is_active']===1,'Kategorie wie Intermodal-Baustein, aktiv');
    imDbCheck(App\Services\OfferBlockEditorRegistry::kind($block)==='table','Editortyp Tabelle');
    imDbCheck(App\Services\OfferServiceGroupPolicy::kinds($block)===['intermodal'],'Nur Leistungsgruppe Intermodal');
    $defaults=json_decode((string)$block['default_data_json'],true,32,JSON_THROW_ON_ERROR);
    imDbCheck($defaults['table_headers']===['Spalte 1','Spalte 2'] && $defaults['table_rows']===[['','']],'Leere Vorbelegung zur Pflege in den Bausteineinstellungen');
    // Vorhandener (vom Nutzer gepflegter) Baustein wird nicht überschrieben.
    $pdo->exec("UPDATE offer_blocks SET default_content='Gepflegter Text' WHERE code='intermodal.cancellation_fees'");
    foreach (App\Database\MigrationRunner::splitStatements((string)file_get_contents(__DIR__.'/../_database/migrations/484_intermodal_cancellation_fees_block.sql')) as $sql) { $pdo->exec($sql); }
    imDbCheck($pdo->query("SELECT default_content FROM offer_blocks WHERE code='intermodal.cancellation_fees'")->fetchColumn()==='Gepflegter Text','Gepflegte Vorbelegung bleibt erhalten');
    // Katalogservice auf MariaDB inkl. Transaktion und Rückrollen.
    $catalog=App\Services\IntermodalIncludedServiceCatalog::class;
    imDbCheck($catalog::save($pdo,[['label'=>'Kranhub','default_quantity'=>'2','is_default'=>'1'],['label'=>'Schienenfracht']],5)===['inserted'=>2,'updated'=>0,'deactivated'=>0],'Katalog anlegen');
    $saved=$catalog::rows($pdo);
    try { $catalog::save($pdo,[['id'=>$saved[0]['id'],'label'=>'Kranhub neu'],['id'=>999999,'label'=>'Fremd']],5); imDbCheck(false,'Unbekannte ID abgelehnt'); } catch (DomainException) {}
    imDbCheck($catalog::rows($pdo)[0]['label']==='Kranhub','Fehlerfall rollt vollständig zurück');
    imDbCheck($catalog::save($pdo,[['id'=>$saved[1]['id'],'label'=>'Schienenfracht','is_default'=>'1']],5)===['inserted'=>0,'updated'=>1,'deactivated'=>1],'Deaktivieren statt Löschen');
    imDbCheck(count($catalog::rows($pdo))===1 && count($catalog::rows($pdo,false))===2,'Deaktivierter Eintrag bleibt');
    echo "intermodal relation migrations mariadb test passed\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
