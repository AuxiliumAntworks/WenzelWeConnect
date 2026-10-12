<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/Core/Audit.php';
$runtime='/private/tmp/weconnect-mariadb-'.posix_geteuid().'-compactlogs';
if(is_link($runtime) || fileowner($runtime)!==posix_geteuid() || trim(file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1') { throw new RuntimeException('Synthetic instance required'); }
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid(posix_geteuid())['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$server=$pdo->query('SELECT @@datadir,@@skip_networking')->fetch(PDO::FETCH_NUM);
if(realpath($server[0])!==realpath($runtime.'/data') || (int)$server[1]!==1) { throw new RuntimeException('Wrong server'); }
$pdo->exec('CREATE DATABASE IF NOT EXISTS weconnect_compact_log_ui');
$pdo->exec('USE weconnect_compact_log_ui');
App\Core\Audit::ensureChangeLogStorage($pdo);
$pdo->exec('CREATE TABLE IF NOT EXISTS users(id INT PRIMARY KEY,name VARCHAR(200),email VARCHAR(200))');
$pdo->exec('DELETE FROM change_logs'); $pdo->exec('DELETE FROM users');
$pdo->exec("INSERT INTO users VALUES(1,'Synthetischer Benutzer mit einem besonders langen Familiennamen','synthetischer.benutzer@example.test')");
$insert=$pdo->prepare('INSERT INTO change_logs(user_id,event_type,entity_type,entity_id,table_name,record_id,created_at,changed_fields,before_data,url) VALUES(1,:event,:entity,:id,:table_name,:record,NOW(),:fields,:before,:url)');
for($i=1;$i<=32;$i++) {
 $insert->execute([':event'=>$i===31?'db.insert':'db.update',':entity'=>$i===31?'customer':'offer',':id'=>(string)$i,':table_name'=>$i===31?'customers':'offers',':record'=>(string)$i,':fields'=>$i===32?'["title","status","internal_note","description"]':($i===31?'[]':'{"title":{"before":"PRIVATE_OLD","after":"PRIVATE_NEW"}}'),':before'=>$i<31?'PRIVATE_SNAPSHOT':null,':url'=>$i===31?'/legacy?token=PRIVATE_URL':null]);
}
echo "Synthetic logging UI fixture ready.\n";
