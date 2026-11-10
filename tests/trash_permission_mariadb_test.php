<?php
declare(strict_types=1);
// Nutzerauftrag 09.11.2026: Lösch-/Papierkorbrechte für Angebote (offers.trash) und Ausschreibungen (tenders.delete).
// Prüft Migration 490+491 (wiederholt) und die Live-Prüfung App\Auth\TrashPermission auf isolierter MariaDB.
require dirname(__DIR__).'/vendor/autoload.php';
use App\Auth\TrashPermission;
use App\Database\MigrationRunner;
function tpAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$runtime=getenv('WECONNECT_TRASH_TEST_RUNTIME')?:'/private/tmp/weconnect-mariadb-'.posix_geteuid();
tpAssert(str_starts_with($runtime,'/private/tmp/weconnect-')&&!is_link($runtime)&&fileowner($runtime)===posix_geteuid(),'Private test runtime required');
tpAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic runtime marker required');
$user=getenv('WECONNECT_TRASH_TEST_USER')?:posix_getpwuid(posix_geteuid())['name'];
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only')->fetch();
tpAssert(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1,'Not an isolated test instance');
$database='weconnect_trash_permission_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try{
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec('CREATE TABLE permissions(id INT AUTO_INCREMENT PRIMARY KEY,code VARCHAR(100) UNIQUE,name VARCHAR(150),description TEXT,category VARCHAR(50),created_at DATETIME,updated_at DATETIME)');
    $pdo->exec('CREATE TABLE roles(id INT AUTO_INCREMENT PRIMARY KEY,name VARCHAR(100),code VARCHAR(100) UNIQUE,description TEXT,is_system TINYINT,created_at DATETIME,updated_at DATETIME)');
    $pdo->exec('CREATE TABLE role_permissions(role_id INT,permission_id INT,PRIMARY KEY(role_id,permission_id))');
    $pdo->exec('CREATE TABLE users(id INT PRIMARY KEY,name VARCHAR(100),status VARCHAR(20))');
    $pdo->exec('CREATE TABLE user_roles(user_id INT,role_id INT,PRIMARY KEY(user_id,role_id))');
    // Produktiver Ausgangsstand: offers.delete existiert und hängt an Grundrollen (u. a. Innendienst).
    $pdo->exec("INSERT INTO permissions(code,name,category) VALUES('offers.view','Angebote ansehen','offers'),('offers.delete','Angebote löschen/stornieren','offers')");
    $pdo->exec("INSERT INTO roles(code,name,is_system) VALUES('sales_internal','Innendienst',1),('superadmin','Superadmin',1),('sysadmin','Sysadmin',1),('sales','Kundenbetreuer',1)");
    $pdo->exec("INSERT INTO role_permissions SELECT r.id,p.id FROM roles r JOIN permissions p ON p.code='offers.delete' WHERE r.code='sales_internal'");
    $run=static function(string $file)use($pdo):void{foreach(MigrationRunner::splitStatements((string)file_get_contents(dirname(__DIR__).'/_database/migrations/'.$file)) as $sql)$pdo->exec($sql);};
    // 490 lief produktiv bereits einzeln; danach 491. Beide wiederholbar.
    $run('490_offer_tender_delete_permissions.sql');
    $run('491_offer_trash_permission.sql');
    $snapshot=$pdo->query('SELECT r.code role_code,p.code perm_code FROM role_permissions rp JOIN roles r ON r.id=rp.role_id JOIN permissions p ON p.id=rp.permission_id ORDER BY 1,2')->fetchAll();
    $run('490_offer_tender_delete_permissions.sql');
    $run('491_offer_trash_permission.sql');
    $again=$pdo->query('SELECT r.code role_code,p.code perm_code FROM role_permissions rp JOIN roles r ON r.id=rp.role_id JOIN permissions p ON p.id=rp.permission_id ORDER BY 1,2')->fetchAll();
    tpAssert($snapshot===$again,'Migrationen nicht wiederholbar (490 hängt offers.delete erneut an, 491 muss das wieder lösen)');
    $links=array_map(static fn(array $r):string=>$r['role_code'].'>'.$r['perm_code'],$again);
    tpAssert($links===['offer_delete>offers.trash','sales_internal>offers.delete','tender_delete>tenders.delete'],'Unerwartete Rollenzuordnung: '.implode(',',$links));
    tpAssert((int)$pdo->query("SELECT COUNT(*) FROM roles WHERE code IN ('offer_delete','tender_delete') AND is_system=0")->fetchColumn()===2,'Zusatzrollen fehlen');
    $roles=$pdo->query('SELECT code,id FROM roles')->fetchAll(PDO::FETCH_KEY_PAIR);
    $users=[1=>'sales_internal',2=>'offer_delete',3=>'tender_delete',4=>'superadmin',5=>'sysadmin',6=>'sales',7=>'offer_delete'];
    foreach($users as $id=>$role){$pdo->prepare('INSERT INTO users VALUES(?,?,?)')->execute([$id,'Synthetic '.$id,$id===7?'blocked':'active']);$pdo->prepare('INSERT INTO user_roles VALUES(?,?)')->execute([$id,$roles[$role]]);}
    $expect=[ // [offers, tenders]
        1=>[false,false], // Innendienst mit altem offers.delete: kein Papierkorbrecht
        2=>[true,false], 3=>[false,true],
        4=>[true,true], 5=>[true,true], // Superadmin automatisch (Nutzerentscheidung), Sysadmin immer
        6=>[false,false], 7=>[false,false], // gesperrtes Konto
        0=>[false,false], 99=>[false,false],
    ];
    foreach($expect as $id=>[$offers,$tenders]){
        foreach([false,true] as $lock){
            if($lock)$pdo->beginTransaction();
            tpAssert(TrashPermission::allows($pdo,$id,TrashPermission::OFFERS,$lock)===$offers,"Angebotsrecht falsch für Benutzer $id");
            tpAssert(TrashPermission::allows($pdo,$id,TrashPermission::TENDERS,$lock)===$tenders,"Ausschreibungsrecht falsch für Benutzer $id");
            if($lock)$pdo->commit();
        }
    }
    $pdo->prepare('DELETE FROM user_roles WHERE user_id=2')->execute();
    tpAssert(!TrashPermission::allows($pdo,2,TrashPermission::OFFERS,true),'Rollenentzug nicht live wirksam');
    $s=$pdo->prepare('SELECT u.id FROM users u WHERE '.TrashPermission::userSql().' ORDER BY u.id');$s->execute([TrashPermission::TENDERS]);
    tpAssert(array_map('intval',$s->fetchAll(PDO::FETCH_COLUMN))===[3,4,5],'SQL-Fragment weicht von allows() ab');
    try{TrashPermission::allows($pdo,1,'offers.delete');throw new LogicException('unbekannter Schlüssel akzeptiert');}catch(InvalidArgumentException){}
    echo "Trash permission MariaDB: migrations 490/491 repeatable, offers.trash/tenders.delete live checks passed.\n";
}finally{$pdo->exec('DROP DATABASE `'.$database.'`');}
