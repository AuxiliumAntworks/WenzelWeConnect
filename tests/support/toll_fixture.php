<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class,'App\\')) {
        $file=dirname(__DIR__,2).'/app/'.str_replace('\\','/',substr($class,4)).'.php';
        if (is_file($file)) require $file;
    }
});
function tollTestConnection(?string $database=null): PDO {
    $uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid.'-toll20261027';
    if(is_link($runtime)||!is_dir($runtime)||fileowner($runtime)!==$uid||trim(file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1')throw new RuntimeException('Unsafe local runtime');
    if($database!==null&&!preg_match('/^weconnect_toll_[a-f0-9]{12}$/D',$database))throw new RuntimeException('Unsafe fixture database');
    $pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;'.($database!==null?'dbname='.$database.';':'').'charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
    $info=$pdo->query('SELECT @@datadir d,@@skip_networking n,@@event_scheduler e')->fetch();
    if(realpath($info['d'])!==realpath($runtime.'/data')||(int)$info['n']!==1||$info['e']!=='OFF')throw new RuntimeException('Not isolated');
    return $pdo;
}
function tollTestMigration(PDO $pdo): void {
    $sql=file_get_contents(dirname(__DIR__,2).'/_database/migrations/472_tenant_toll_settings.sql');
    foreach(App\Database\MigrationRunner::splitStatements($sql) as $statement)$pdo->exec($statement);
}
function tollTestFixture(PDO $pdo): string {
    $db='weconnect_toll_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'`');$pdo->exec('USE `'.$db.'`');
    $pdo->exec('CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20))');
    $pdo->exec('CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(30),name VARCHAR(30))');
    $pdo->exec('CREATE TABLE user_roles(user_id INT,role_id INT,PRIMARY KEY(user_id,role_id))');
    $pdo->exec('CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(80))');
    $pdo->exec('CREATE TABLE role_permissions(role_id INT,permission_id INT,PRIMARY KEY(role_id,permission_id))');
    $pdo->exec('CREATE TABLE app_tenants(id INT UNSIGNED PRIMARY KEY,code VARCHAR(30),name VARCHAR(180),access_enabled INT)');
    $pdo->exec('CREATE TABLE user_tenant_memberships(user_id INT,tenant_id INT,status VARCHAR(20),PRIMARY KEY(user_id,tenant_id))');
    $pdo->exec("INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'active'),(4,'blocked'),(5,'active'),(6,'active'),(7,'active')");
    $pdo->exec("INSERT INTO roles VALUES(1,'editor','Editor'),(2,'reader','Reader'),(3,'sysadmin','SYSADMIN'),(4,'superadmin','Superadmin')");
    $pdo->exec('INSERT INTO user_roles VALUES(1,1),(2,1),(3,3),(4,3),(5,2),(6,4),(7,1)');
    $pdo->exec("INSERT INTO permissions VALUES(1,'settings.view'),(2,'settings.edit')");
    $pdo->exec('INSERT INTO role_permissions VALUES(1,1),(1,2),(2,1)');
    $pdo->exec("INSERT INTO app_tenants VALUES(1,'one','Wenzel Testmandant',1),(2,'two','Anderer Mandant mit einem sehr langen Unternehmensnamen für die mobile Layoutprüfung',1),(3,'closed','Inaktiver Testmandant',0)");
    $pdo->exec("INSERT INTO user_tenant_memberships VALUES(1,1,'active'),(2,2,'active'),(5,1,'active'),(6,1,'active')");
    tollTestMigration($pdo);return $db;
}
