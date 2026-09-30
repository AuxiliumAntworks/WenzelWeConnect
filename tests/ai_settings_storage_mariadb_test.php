<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\AiSettingsService;
use App\Services\AiSettingsDataException;
function storageCheck(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$uid=posix_geteuid(); $runtime='/private/tmp/weconnect-mariadb-'.$uid;
storageCheck(!is_link($runtime)&&is_dir($runtime)&&fileowner($runtime)===$uid,'Local runtime ownership mismatch');
storageCheck(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic instance marker missing');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
storageCheck(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1&&$server['events']==='OFF','Wrong database instance');
$db='weconnect_ai_storage_test_'.bin2hex(random_bytes(5)); $pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$db.'`');
    $pdo->exec("CREATE TABLE offer_settings (setting_key VARCHAR(190) PRIMARY KEY, setting_value TEXT NULL, setting_type VARCHAR(30), label VARCHAR(200), description TEXT, is_active INT, created_at DATETIME, updated_at DATETIME) ENGINE=InnoDB");
    $pdo->exec("SET SESSION sql_mode=''");
    $_ENV['CONTACT_SIGNATURE_OPENAI_API_KEY']='';
    $service=new AiSettingsService($pdo);
    $input=['revision'=>$service->data()['revision'],'model'=>'gpt-4.1-mini','key_action'=>'keep'];
    $service->save($input);
    $original=$pdo->query('SELECT setting_value FROM offer_settings')->fetchColumn();
    // A legal 20k-character instruction plus immutable snapshots exceeds TEXT in bytes.
    $version=['revision'=>$service->data()['revision'],'instruction_action'=>'create:offer_loading','version_names'=>['offer_loading'=>'Unicode test'],'recognitions'=>['offer_loading'=>['instructions'=>str_repeat('ä',19000),'additional_instructions'=>'']]];
    try { $service->instructionVersion($version); throw new LogicException('Old schema accepted oversized history'); }
    catch (RuntimeException $e) { storageCheck(str_contains($e->getMessage(),'Migration 358'),'Missing actionable capacity error'); }
    storageCheck($pdo->query('SELECT setting_value FROM offer_settings')->fetchColumn()===$original,'Failed save changed original');
    // Reproduce the old failure directly: non-strict TEXT silently cuts valid JSON.
    $oversized=json_encode(['version'=>2,'synthetic'=>str_repeat('x',70000)],JSON_THROW_ON_ERROR);
    $write=$pdo->prepare('UPDATE offer_settings SET setting_value=? WHERE setting_key=?');
    $write->execute([$oversized,AiSettingsService::SETTING]);
    $broken=$pdo->query('SELECT setting_value FROM offer_settings')->fetchColumn();
    storageCheck(strlen($broken)===65535 && json_decode($broken,true)===null,'Expected original truncation not reproduced');
    try { $service->data(); throw new LogicException('Truncated JSON accepted'); }
    catch (AiSettingsDataException $e) { storageCheck(str_contains($e->getMessage(),'abgeschnitten'),'Missing damaged JSON explanation'); }
    try { $service->save($input); throw new LogicException('Damaged settings overwritten'); }
    catch (AiSettingsDataException) {}
    storageCheck($pdo->query('SELECT setting_value FROM offer_settings')->fetchColumn()===$broken,'Damaged data not preserved');
    $migration=file_get_contents(__DIR__.'/../_database/migrations/358_ai_settings_longtext.sql');
    $pdo->exec($migration); $pdo->exec($migration);
    storageCheck($pdo->query('SELECT setting_value FROM offer_settings')->fetchColumn()===$broken,'Migration rewrote original data');
    // Restore only our own synthetic fixture. Migration alone cannot restore lost bytes.
    $write->execute([$original,AiSettingsService::SETTING]);
    $service->instructionVersion($version);
    $saved=$pdo->query('SELECT setting_value FROM offer_settings')->fetchColumn();
    storageCheck(strlen($saved)>65535,'Fixture did not exceed TEXT');
    $data=$service->data();
    storageCheck($data['instruction_versions']['offer_loading'][1]['rules']['instructions']===str_repeat('ä',19000),'Version was truncated');
    $service->instructionVersion(['revision'=>$data['revision'],'instruction_action'=>'activate:offer_loading','selected_versions'=>['offer_loading'=>'2']]);
    storageCheck($service->runtime('offer_loading')['instructions']===str_repeat('ä',19000),'Large saved version could not be activated/read');
    echo "AI settings storage: original non-strict truncation reproduced; byte limit, unchanged failed writes, damaged-data preservation, idempotent migration and large version reload/activation passed.\n";
} finally { $pdo->exec('DROP DATABASE `'.$db.'`'); }
