<?php
declare(strict_types=1);
// Explicit, narrowly scoped installation; default is a read-only preview.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root=dirname(__DIR__);
require $root.'/app/bootstrap.php';
use App\Core\Database;
use App\Core\DatabaseSchema;
use App\Core\Env;
use App\Database\MigrationRunner;
$options=array_slice($argv,1);
if (array_diff($options,['--apply','--help'])) { fwrite(STDERR,"Verwendung: php tools/device-registration-requests.php [--apply]\n"); exit(2); }
if (in_array('--help',$options,true)) { echo "Ohne --apply: Vorschau. Mit --apply: ausschließlich Migration 403 ausführen und protokollieren.\n"; exit; }
try {
    Env::load($root.'/.env');
    $pdo=Database::pdo();
    foreach (['user_id','credential_id','public_key','sign_count','name','device_type','aaguid','authenticator_attachment','transports','user_agent','registered_ip','created_at','updated_at'] as $column) {
        if (!DatabaseSchema::hasColumn($pdo,'user_webauthn_credentials',$column)) { throw new RuntimeException('Voraussetzung fehlt: user_webauthn_credentials.'.$column.'. Bestehenden Geräteschema-Stand zuerst prüfen.'); }
    }
    $apply=in_array('--apply',$options,true);
    $runner=new MigrationRunner($pdo,$root.'/_database/migrations');
    $result=$runner->migrateSelected(['403_device_registration_requests.sql'],!$apply);
    foreach($result as $migration)echo ($apply?'AUSGEFÜHRT ':'VORSCHAU ').$migration['migration']."\n";
    echo !$result?"Migration 403 bereits protokolliert; keine Änderung.\n":($apply?"Geräteanträge sind eingerichtet. Bestehende Geräte bleiben unverändert.\n":"Keine Änderung. Zur Einrichtung denselben Aufruf mit --apply ausführen.\n");
} catch(Throwable $error) { fwrite(STDERR,'Abgebrochen: '.$error->getMessage()."\n"); exit(1); }
