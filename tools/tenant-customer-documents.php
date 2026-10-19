<?php
declare(strict_types=1);

use App\Core\Database;
use App\Core\Env;
use App\Tenancy\TenantCustomerDocumentRollout;

if (PHP_SAPI!=='cli') {http_response_code(403);exit("Nur per CLI verfügbar.\n");}
if (in_array('--help',$argv,true)) {
    echo "Status: php tools/tenant-customer-documents.php [--json]\n";
    echo "Vorbereiten: --prepare --actor=ID --legacy-tenant=ID --confirm=PREPARE_DOCUMENT_COMPATIBILITY_V1\n";
    echo "Aktivieren: --activate --actor=ID --legacy-tenant=ID --confirm=DOCUMENT_PACKAGE_COMPATIBILITY_ACCEPTED_V1\n";
    echo "Abschalten: --suspend --actor=ID --confirm=SUSPEND_TENANT_DOCUMENTS_V1\n";
    echo "Aktivieren setzt vollständiges geprüftes Dateipaket, geklärte Altformulare und ausgelaufene PHP-Anfragen aus der Zeit vor dem Deployment voraus. Kein Upload oder Schema-/Daten-Reparatur durch dieses Werkzeug.\n";
    exit(0);
}
$root=dirname(__DIR__);require $root.'/app/bootstrap.php';Env::load($root.'/.env');
try {
    $operation='inspect';$chosen=false;$actor=0;$tenant=0;$confirmation='';$json=false;
    foreach (array_slice($argv,1) as $argument) {
        if (in_array($argument,['--prepare','--activate','--suspend'],true)) {
            if ($chosen) throw new InvalidArgumentException('Genau einen Schreibvorgang wählen.');
            $operation=substr($argument,2);$chosen=true;
        } elseif ($argument==='--json') $json=true;
        elseif (preg_match('/^--actor=([1-9][0-9]*)$/D',$argument,$match)) $actor=(int)$match[1];
        elseif (preg_match('/^--legacy-tenant=([1-9][0-9]*)$/D',$argument,$match)) $tenant=(int)$match[1];
        elseif (str_starts_with($argument,'--confirm=')) $confirmation=substr($argument,10);
        else throw new InvalidArgumentException('Unbekanntes oder ungültiges Argument. --help zeigt den Aufruf.');
    }
    $required=['prepare'=>'PREPARE_DOCUMENT_COMPATIBILITY_V1','activate'=>'DOCUMENT_PACKAGE_COMPATIBILITY_ACCEPTED_V1','suspend'=>'SUSPEND_TENANT_DOCUMENTS_V1'];
    if ($chosen && ($actor<1 || $confirmation!==$required[$operation] || ($operation!=='suspend' && $tenant<1))) throw new InvalidArgumentException('Schreibvorgang benötigt aktive Sysadmin-ID, passende Bestätigung und gegebenenfalls den ausdrücklich gebundenen Legacy-Mandanten.');
    $rollout=new TenantCustomerDocumentRollout(Database::pdo());
    $change=null;
    if ($operation==='prepare') $change=$rollout->prepare($actor,$tenant);
    elseif ($operation==='activate') $rollout->activate($actor,$tenant);
    elseif ($operation==='suspend') $rollout->suspend($actor);
    $status=$rollout->inspect();
    $result=['operation'=>$operation,'change'=>$change,'status'=>$status,'operational_acceptance_verified'=>false];
    if ($json) echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL;
    else {
        echo 'Vorgang: '.$operation.'; Dokumente: '.$status['documents'].PHP_EOL;
        echo 'Ungültige Bezüge: '.array_sum($status['violations']).'; fehlende Baselines: '.$status['missing_baselines'].PHP_EOL;
        echo 'Dateipaket, Altformular-Kompatibilität und produktive Abnahme werden durch diese Datenbankprüfung nicht bestätigt.'.PHP_EOL;
    }
    exit($status['relations_valid']?0:2);
} catch (Throwable $error) {
    // No DSN, SQL, filesystem path or recipient data in an operator error response.
    fwrite(STDERR,($error instanceof PDOException?'Dokumentumschaltung: Datenbankprüfung fehlgeschlagen.':'Dokumentumschaltung: '.$error->getMessage()).PHP_EOL);
    exit(1);
}
