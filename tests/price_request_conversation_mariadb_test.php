<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

use App\Services\PriceRequestConversationService;

function conversationDbAssert(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
// Only the synthetic local socket is allowed; never use application DB credentials.
$uid=posix_geteuid(); $runtime='/private/tmp/weconnect-mariadb-'.$uid;
conversationDbAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime)===$uid,'Local runtime ownership');
conversationDbAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic instance marker');
$dsn='mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4';
$user=posix_getpwuid($uid)['name'];
$options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false];
$pdo=new PDO($dsn,$user,'',$options);
$server=$pdo->query('SELECT @@datadir datadir, @@skip_networking socket_only, @@event_scheduler events')->fetch();
conversationDbAssert(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1 && $server['events']==='OFF','Isolated socket-only server');
$database='weconnect_conversation_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec('CREATE TABLE spot_price_requests (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, status_code VARCHAR(40), data_json LONGTEXT, created_by INT UNSIGNED) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE users (id INT UNSIGNED PRIMARY KEY, name VARCHAR(255)) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO spot_price_requests VALUES (18,'answered','{\"price\":100}',1),(19,'submitted','{}',1)");
    $pdo->exec("INSERT INTO users VALUES (1,'Innendienst Test'),(2,'Disposition Test')");
    $pdo->exec(file_get_contents(__DIR__.'/../_database/migrations/360_spot_price_request_messages.sql'));
    $pdo->exec(file_get_contents(__DIR__.'/../_database/migrations/361_spot_price_request_conversation_completion.sql'));
    PriceRequestConversationService::ensureSchema($pdo);
    PriceRequestConversationService::ensureSchema($pdo);
    // The legacy runtime still repairs this column on each request.
    $pdo->exec('ALTER TABLE spot_price_requests MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT');
    $service=new PriceRequestConversationService();
    $service->add($pdo,18,2,"Rückfrage 📨\nZweite Zeile");
    conversationDbAssert($service->unansweredRequestIds($pdo,[18,19])===[18],'Overview marker uses native prepared query');
    conversationDbAssert($service->statusesForRequests($pdo,[18,19,18,0,-1,999])===[18=>'open',19=>'empty'],'Batch status distinguishes open and empty, scoped to existing selected requests');
    $other=new PDO($dsn.';dbname='.$database,$user,'',$options);
    // Two independently open transactions append without replacing one another.
    $pdo->beginTransaction(); $other->beginTransaction();
    $service->add($pdo,18,1,'Antwort Innendienst');
    $service->add($other,18,2,'Ergänzung Disposition');
    $other->commit(); $pdo->commit();
    $rows=$service->messages($pdo,18);
    conversationDbAssert(count($rows)===3 && $rows[0]['message_text']==="Rückfrage 📨\nZweite Zeile",'Unicode and concurrent messages retained');
    conversationDbAssert(array_column($rows,'user_id')===[2,1,2],'Stable order for equal timestamps');
    conversationDbAssert($service->unansweredRequestIds($pdo,[18,19])===[18],'Overview remains open after another dispatcher message');
    $service->add($pdo,19,1,'Andere Anfrage');
    $service->add($pdo,18,1,'Beantwortet');
    conversationDbAssert($service->unansweredRequestIds($pdo,[18,19])===[18,19],'Replies and office-originated conversations stay open');
    $service->changeStatus($pdo,18,2,(int)$service->state($pdo,18,2)['last_message_id'],'complete');
    $service->add($pdo,18,1,'Danke');
    conversationDbAssert($service->unansweredRequestIds($pdo,[18,19])===[19],'Completion persists after further replies');
    conversationDbAssert($pdo->query('SELECT status_code FROM spot_price_requests WHERE id=18')->fetchColumn()==='answered','Request state unchanged');
    conversationDbAssert($service->statusesForRequests($pdo,[18,19])===[18=>'completed',19=>'open'],'Batch status retains explicit completion after further replies');
    $pdo->exec('DELETE FROM spot_price_requests WHERE id=18');
    conversationDbAssert($service->messages($pdo,18)===[] && count($service->messages($pdo,19))===1,'Foreign key cascade isolates requests');
    try { $service->add($pdo,18,1,'Zu spät'); throw new LogicException('Deleted request accepted'); }
    catch (RuntimeException $e) { conversationDbAssert(!$e instanceof LogicException,'Deleted request accepted'); }
    conversationDbAssert((int)$pdo->query('SELECT COUNT(*) FROM spot_price_request_conversation_completion')->fetchColumn()===0,'Deleting request cascades completion');
    $pdo->exec('DROP TABLE spot_price_request_conversation_completion');
    $pdo->exec('DROP TABLE spot_price_request_messages');
    PriceRequestConversationService::ensureSchema($pdo);
    $pdo->exec(file_get_contents(__DIR__.'/../_database/migrations/360_spot_price_request_messages.sql'));
    $pdo->exec(file_get_contents(__DIR__.'/../_database/migrations/361_spot_price_request_conversation_completion.sql'));
    $service->add($pdo,19,2,'Runtime schema works before migration');
    conversationDbAssert(count($service->messages($pdo,19))===1,'Runtime schema and migration compatible in both orders');
    echo "Price request conversation MariaDB: migration, runtime schema, UTF-8, concurrent inserts and cascade passed.\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if (isset($other) && $other->inTransaction()) $other->rollBack();
    $other=null;
    $pdo->exec('DROP DATABASE `'.$database.'`');
}
