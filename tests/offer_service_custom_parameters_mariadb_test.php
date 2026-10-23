<?php
declare(strict_types=1);
// Run only against the existing socket-only synthetic instance, never application data.
if (($legacyOptions = getenv('GOODS_VALUE_LEGACY_OPTIONS_FILE')) !== false && $legacyOptions !== '') require $legacyOptions;
require dirname(__DIR__).'/vendor/autoload.php';
set_error_handler(static function(int $severity, string $message): never { throw new ErrorException($message, 0, $severity); });

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid.'-goodsvalue';
if (is_link($runtime) || !is_dir($runtime) || fileowner($runtime) !== $uid
    || trim((string)file_get_contents($runtime.'/instance-marker')) !== 'weconnect-local-synthetic-only-v1') {
    throw new RuntimeException('Synthetic local instance required');
}
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$server = $pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
if (realpath($server['datadir']) !== realpath($runtime.'/data') || (int)$server['socket_only'] !== 1 || $server['events'] !== 'OFF') {
    throw new RuntimeException('Wrong local server');
}
$db = 'test_service_parameter_texts_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$db.'`');
try {
    $pdo->exec('USE `'.$db.'`');
    (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
    $pdo->exec("CREATE TABLE users (id INT PRIMARY KEY,status VARCHAR(30)); CREATE TABLE roles (id INT PRIMARY KEY,code VARCHAR(60),name VARCHAR(60)); CREATE TABLE user_roles (user_id INT,role_id INT); CREATE TABLE permissions (id INT PRIMARY KEY,code VARCHAR(60)); CREATE TABLE role_permissions (role_id INT,permission_id INT)");
    $pdo->exec("CREATE TABLE offer_settings (setting_key VARCHAR(190) PRIMARY KEY,setting_value LONGTEXT,setting_type VARCHAR(20),label VARCHAR(190),description TEXT,is_active INT,created_at DATETIME,updated_at DATETIME); CREATE TABLE audit_logs (user_id INT,event_type VARCHAR(190),entity_type VARCHAR(190),entity_id VARCHAR(190),new_data LONGTEXT,created_at DATETIME)");
    $pdo->exec("INSERT INTO users VALUES (1,'active'),(2,'active'),(3,'blocked'),(4,'active'); INSERT INTO roles VALUES (1,'sysadmin','sysadmin'),(2,'editor','editor'); INSERT INTO user_roles VALUES (1,1),(2,2),(3,1); INSERT INTO permissions VALUES (1,'offers.services'); INSERT INTO role_permissions VALUES (2,1)");

    $pdo->exec("CREATE TABLE offer_service_options (id INT PRIMARY KEY,price_mode ENUM('absolute','percent_freight') DEFAULT 'absolute',price_value DECIMAL(12,2))");
    $pdo->exec("INSERT INTO offer_service_options VALUES (1,'absolute',12.50)");
    $migration=App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/460_offer_service_custom_parameters.sql'));
    foreach ($migration as $sql) $pdo->exec($sql);
    foreach ($migration as $sql) $pdo->exec($sql);
    if ($pdo->query('SELECT custom_price_mode FROM offer_service_options')->fetchColumn() !== null || $pdo->query('SELECT price_value FROM offer_service_options')->fetchColumn() !== '12.50') throw new RuntimeException('Migration changed existing values');
    $pdo->beginTransaction();
    App\Services\OfferServiceCustomParameter::assertCurrentForm($pdo,1,false);
    $pdo->exec("UPDATE offer_service_options SET custom_price_mode='custom_eur_aaaaaaaaaaaaaaaaaaaaaaaa' WHERE id=1");
    try { App\Services\OfferServiceCustomParameter::assertCurrentForm($pdo,1,false);throw new RuntimeException('Old catalog form may overwrite custom unit'); } catch (DomainException) {}
    App\Services\OfferServiceCustomParameter::assertCurrentForm($pdo,1,true);
    $pdo->rollBack();
    $service=new App\Services\OfferServiceParameterSettings($pdo);
    $texts=App\Services\OfferServiceParameterTexts::class;
    $initial=$texts::current($pdo);
    foreach (['eur','percent'] as $kind) {
        $before=$texts::current($pdo);
        $service->save(1,null,null,$texts::revision($before),['label'=>'Eigener '.$kind,'unit'=>'je Prüfeinheit','kind'=>$kind]);
        $after=$texts::current($pdo);$key=array_key_last($after);
        if(App\Services\OfferServiceCustomParameter::kind($key)!==$kind || array_diff_key($before,$after)) throw new RuntimeException('Create/reload failed');
    }
    $before=$texts::current($pdo);
    $editedDuringCreate=$before;$editedDuringCreate['per_package']['text']='€ {betrag} je gleichzeitig bearbeitetem Paket';
    $service->save(2,null,$editedDuringCreate,$texts::revision($before),['label'=>'Gemeinsam speichern','unit'=>'je Test','kind'=>'eur']);
    if ($texts::current($pdo)['per_package']['text']!==$editedDuringCreate['per_package']['text']) throw new RuntimeException('Create discarded concurrent form edits');
    $before=$texts::current($pdo);
    foreach ([3,4] as $actor) {
        try {$service->save($actor,null,null,$texts::revision($before),['label'=>'Verboten','unit'=>'je Test','kind'=>'eur']);throw new RuntimeException('Unauthorized create');} catch (DomainException) {}
    }
    try {$service->save(2,null,null,$texts::revision($initial),['label'=>'Veraltet','unit'=>'je Test','kind'=>'eur']);throw new RuntimeException('Stale create');} catch (DomainException) {}
    try {$service->save(2,null,$initial,$texts::revision($before));throw new RuntimeException('Deletion through edit');} catch (DomainException) {}
    try {$service->save(2,null,null,$texts::revision($before),['label'=>'Eigener eur','unit'=>'je Test','kind'=>'eur']);throw new RuntimeException('Duplicate create');} catch (DomainException) {}
    try {$service->save(2,99,null,$texts::revision($before),['label'=>'Rollenansicht','unit'=>'je Test','kind'=>'eur']);throw new RuntimeException('Role view bypass');} catch (DomainException) {}
    $pdo->exec('DELETE FROM user_roles WHERE user_id=1');
    try {$service->save(1,null,null,$texts::revision($before),['label'=>'Entzogen','unit'=>'je Test','kind'=>'eur']);throw new RuntimeException('Revoked role create');} catch (DomainException) {}
    $edited=$before;$key=array_values(array_filter(array_keys($edited),static fn($key)=>str_starts_with($key,'custom_percent_')))[0];$edited[$key]['unit']='vom Prüfwert';
    $service->save(2,null,$edited,$texts::revision($before));
    $after=$texts::current($pdo);
    if($after[$key]['text']!=='{betrag} % vom Prüfwert') throw new RuntimeException('Update/reload');
    $pdo->exec('DROP TABLE audit_logs');
    try {$service->save(2,null,null,$texts::revision($after),['label'=>'Auditrollback','unit'=>'je Test','kind'=>'eur']);throw new RuntimeException('Audit failure ignored');} catch (PDOException) {}
    if($texts::current($pdo)!==$after) throw new RuntimeException('Audit rollback failed');
    echo "custom parameter MariaDB creation/update, authorization, revision, atomic audit and repeated additive migration passed\n";
} finally { $pdo->exec('DROP DATABASE `'.$db.'`'); }
