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
    $service=new App\Services\OfferServiceParameterSettings($pdo);
    $class=App\Services\OfferServiceParameterTexts::class;
    $defaults=$class::defaults();
    if (!isset($defaults['percent_goods_value'])) {
        if ($class::validate($defaults) !== $defaults) throw new RuntimeException('Staged text deployment changes old modes');
        $service->save(1,null,$defaults,$class::revision($defaults));
        try { $service->save(1,null,$defaults,'stale'); throw new RuntimeException('Stale staged form accepted'); } catch (DomainException) {}
        echo "staged upload with old options passed without warnings\n";
        return;
    }
    $values=$defaults;$values['per_aviso']['text']='€ {betrag} je Avisierung';
    $legacy = $defaults; unset($legacy['percent_goods_value']);
    $pdo->prepare('INSERT INTO offer_settings (setting_key,setting_value,is_active) VALUES (?,?,1)')->execute([$class::KEY,json_encode($legacy)]);
    $legacyEdited = $legacy; $legacyEdited['per_aviso']['text']='€ {betrag} historisches Aviso';
    $service->save(1,null,$legacyEdited,$class::revision($legacy));
    if ($class::current($pdo) !== $class::validate($legacyEdited)) throw new RuntimeException('Open old form failed');
    $smsEdited = $class::current($pdo); $smsEdited['percent_goods_value']['text']='{betrag} % des Warenwerts';
    $service->save(1,null,$smsEdited,$class::revision($class::current($pdo)));
    try {$service->save(1,null,$legacy,$class::revision($legacyEdited));throw new RuntimeException('Legacy form overwrote goods value texts');} catch(DomainException) {}
    $service->save(1,null,$defaults,$class::revision($smsEdited));
    $pdo->exec('DELETE FROM audit_logs');
    $service->save(1,null,$values,$class::revision($defaults));
    if($class::current($pdo)!==$values)throw new RuntimeException('Actual MySQL save/reload');
    $service->save(2,null,$defaults,$class::revision($values));
    foreach([3,4] as $actor){try{$service->save($actor,null,$values,$class::revision($defaults));throw new RuntimeException('Unauthorized write');}catch(DomainException){}}
    $pdo->exec('DELETE FROM user_roles WHERE user_id=1');
    try{$service->save(1,null,$values,$class::revision($defaults));throw new RuntimeException('Revoked sysadmin write');}catch(DomainException){}
    try{$service->save(2,99,$values,$class::revision($defaults));throw new RuntimeException('Role view bypass');}catch(DomainException){}
    try{$service->save(2,null,$values,$class::revision($values));throw new RuntimeException('Stale overwrite');}catch(DomainException){}
    if((int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn()!==2)throw new RuntimeException('Audit mismatch');
    $pdo->exec('DROP TABLE audit_logs');
    try{$service->save(2,null,$values,$class::revision($defaults));throw new RuntimeException('Audit failure ignored');}catch(PDOException){}
    if($class::current($pdo)!==$defaults)throw new RuntimeException('Audit failure did not roll back');
    echo "offer service goods value text settings MariaDB test passed (authorization, revision, atomic audit)\n";
} finally { $pdo->exec('DROP DATABASE `'.$db.'`'); }
