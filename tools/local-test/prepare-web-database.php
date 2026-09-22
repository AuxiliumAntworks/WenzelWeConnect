<?php
declare(strict_types=1);
require __DIR__.'/SchemaFixture.php';
require dirname(__DIR__,2).'/app/Database/MigrationRunner.php';
$source=dirname(__DIR__,2);
$uid=posix_geteuid();
$runtime='/private/tmp/weconnect-web-'.$uid;
$dbRuntime='/private/tmp/weconnect-mariadb-'.$uid;
if (is_link($runtime) || !is_dir($runtime) || fileowner($runtime)!==$uid || trim((string)file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-web-synthetic-only-v1' || is_file($runtime.'/ready.json')) { throw new RuntimeException('Fresh local source copy required'); }
$schema=json_decode((string)file_get_contents($source.'/_docs/mandantenfaehigkeit/schema-metadaten-2026-09-17.json'),true,512,JSON_THROW_ON_ERROR);
$extras=json_decode((string)file_get_contents($source.'/_docs/mandantenfaehigkeit/schema-ergaenzungen-2026-09-17.json'),true,512,JSON_THROW_ON_ERROR);
$sql=LocalSchemaFixture::statements($schema,$extras);
$pdo=new PDO('mysql:unix_socket='.$dbRuntime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
if (realpath($server['datadir'])!==realpath($dbRuntime.'/data') || (int)$server['socket_only']!==1 || $server['events']!=='OFF') { throw new RuntimeException('Wrong database instance'); }
$suffix=bin2hex(random_bytes(6));
$db='weconnect_web_'.$suffix;
$dbUser='wc_web_'.$suffix;
$dbPassword=bin2hex(random_bytes(24));
$password=bin2hex(random_bytes(12));
$createdUser=false;
$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
try {
    $pdo->exec('USE `'.$db.'`');
    foreach ($sql as $statement) { $pdo->exec($statement); }
    // These three additive repairs were separately tested. Do not baseline historical files.
    foreach (['085_offer_downloaded_at.sql','289_newsletter_feedback_customer.sql','303_offer_shippingnet_order_number.sql'] as $name) {
        foreach (\App\Database\MigrationRunner::splitStatements((string)file_get_contents($source.'/_database/migrations/'.$name)) as $statement) { $pdo->exec($statement); }
    }
    $now=date('Y-m-d H:i:s');
    $insert=static function(string $table,array $values) use ($pdo): void {
        $q=LocalSchemaFixture::identifier(...);
        $stmt=$pdo->prepare('INSERT INTO '.$q($table).' ('.implode(',',array_map($q,array_keys($values))).') VALUES ('.implode(',',array_fill(0,count($values),'?')).')');
        $stmt->execute(array_values($values));
    };
    $insert('users',['id'=>1,'username'=>'local-admin','email'=>'local-admin@example.invalid','name'=>'Lokaler Testadministrator','password_hash'=>password_hash($password,PASSWORD_DEFAULT),'status'=>'active','two_factor_enabled'=>0,'force_password_change'=>0,'force_two_factor_setup'=>0,'device_pairing_required'=>0,'created_at'=>$now,'updated_at'=>$now]);
    $insert('roles',['id'=>1,'name'=>'sysadmin','code'=>'sysadmin','description'=>'Nur synthetischer lokaler Test','is_system'=>1,'created_at'=>$now,'updated_at'=>$now]);
    $insert('user_roles',['user_id'=>1,'role_id'=>1]);
    $insert('trusted_networks',['name'=>'Lokaler Test','ip_address'=>'127.0.0.1','is_active'=>1,'created_at'=>$now,'updated_at'=>$now]);
    foreach (['admin_brand_title'=>'WeConnect · LOKALER TEST','admin_brand_subtitle'=>'Synthetische Testdaten','login_brand_subtitle'=>'Nur lokale Testinstallation'] as $key=>$value) {
        $insert('design_settings',['setting_key'=>$key,'setting_value'=>$value,'setting_type'=>'text','label'=>$key,'is_active'=>1,'created_at'=>$now,'updated_at'=>$now]);
    }
    foreach ([1=>'Testkunde Alpha',2=>'Testkunde Beta'] as $id=>$name) {
        $insert('customers',['id'=>$id,'main_customer_number'=>'LOCAL-00'.$id,'name'=>$name.' – synthetisch','status'=>'active','country_code'=>'AT','email'=>'kunde'.$id.'@example.invalid','created_at'=>$now,'updated_at'=>$now]);
    }
    $insert('offers',['id'=>1,'offer_number'=>'LOCAL-TEST-001','customer_id'=>1,'title'=>'Lokales Beispielangebot – synthetisch','created_by'=>1,'updated_by'=>1,'created_at'=>$now,'updated_at'=>$now]);
    $pdo->exec('CREATE USER '.$pdo->quote($dbUser)."@'localhost' IDENTIFIED BY ".$pdo->quote($dbPassword));
    $createdUser=true;
    $pdo->exec('GRANT ALL PRIVILEGES ON `'.$db.'`.* TO '.$pdo->quote($dbUser)."@'localhost'");
    $env="APP_ENV=local\nAPP_DEBUG=0\nAPP_URL=http://127.0.0.1:8088\nAPP_TIMEZONE=Europe/Vienna\nAPP_KEY=".bin2hex(random_bytes(32))."\nDB_HOST=localhost\nDB_PORT=3306\nDB_DATABASE=$db\nDB_USERNAME=$dbUser\nDB_PASSWORD=$dbPassword\n";
    file_put_contents($runtime.'/site/.env',$env); chmod($runtime.'/site/.env',0600);
    file_put_contents($runtime.'/ACCESS.txt',"Nur lokale synthetische Testumgebung\nURL: http://127.0.0.1:8088/system/customers\nBenutzer: local-admin\nPasswort: $password\n"); chmod($runtime.'/ACCESS.txt',0600);
    $manifest=['database'=>$db,'db_user'=>$dbUser,'created_at'=>gmdate('c'),'tables'=>(int)$pdo->query('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')->fetchColumn(),'synthetic_only'=>true,'source_snapshot_sha256'=>hash_file('sha256',$source.'/_docs/mandantenfaehigkeit/schema-metadaten-2026-09-17.json'),'supplement_sha256'=>hash_file('sha256',$source.'/_docs/mandantenfaehigkeit/schema-ergaenzungen-2026-09-17.json'),'limits'=>['No triggers, routines or events copied','No production records or settings values','No historical migration baseline recorded']];
    file_put_contents($runtime.'/ready.json',json_encode($manifest,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n");
    echo json_encode($manifest,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
} catch (Throwable $error) {
    $pdo->exec('DROP DATABASE `'.$db.'`');
    if ($createdUser) { $pdo->exec('DROP USER '.$pdo->quote($dbUser)."@'localhost'"); }
    throw $error;
}
