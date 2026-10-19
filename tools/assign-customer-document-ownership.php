<?php
declare(strict_types=1);
use App\Core\Database;
use App\Core\Env;
use App\Tenancy\TenantCustomerDocumentOwnership;
if (PHP_SAPI!=='cli') {http_response_code(403);exit("Nur per CLI verfügbar.\n");}
if (in_array('--help',$argv,true)) {
    echo "Prüfen: php tools/assign-customer-document-ownership.php --plan=DATEI --actor=SYSADMIN_ID\n";
    echo "Zuordnen: zusätzlich --apply --confirm=ASSIGN_REVIEWED_DOCUMENT_OWNERSHIP_V1\n";
    echo "Nur explizite IDs/Prüfsummen, maximal 100 Dokumente; keine Migration, Aktivierung oder Nachrichten.\n";exit(0);
}
try {
    $path='';$actor=0;$apply=false;$confirm='';$seen=[];
    foreach (array_slice($argv,1) as $arg) {
        $key=explode('=',$arg,2)[0];if (isset($seen[$key])) throw new InvalidArgumentException('Doppeltes Argument.');$seen[$key]=true;
        if ($arg==='--apply') $apply=true;
        elseif (str_starts_with($arg,'--plan=')) $path=substr($arg,7);
        elseif (preg_match('/^--actor=([1-9][0-9]*)$/D',$arg,$m)) $actor=(int)$m[1];
        elseif (str_starts_with($arg,'--confirm=')) $confirm=substr($arg,10);
        else throw new InvalidArgumentException('Ungültiges Argument. --help zeigt den Aufruf.');
    }
    if ($actor<1 || $path==='' || ($apply && $confirm!=='ASSIGN_REVIEWED_DOCUMENT_OWNERSHIP_V1') || (!$apply && $confirm!=='')) throw new InvalidArgumentException('Plan, handelnde Sysadmin-ID und gegebenenfalls passende Bestätigung erforderlich.');
    if (!is_file($path) || filesize($path)>100000) throw new InvalidArgumentException('Plan fehlt oder ist zu groß.');
    $plan=json_decode(file_get_contents($path),true,32,JSON_THROW_ON_ERROR);
    if (!is_array($plan)) throw new InvalidArgumentException('Ungültiger Plan.');
    $root=dirname(__DIR__);require $root.'/app/bootstrap.php';Env::load($root.'/.env');$pdo=Database::pdo();
    $pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES,false);$pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES,false);
    $pdo->exec('SET SESSION innodb_lock_wait_timeout=5');
    echo json_encode((new TenantCustomerDocumentOwnership($pdo))->execute($actor,$plan,$apply),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR,($e instanceof PDOException?'Dokumentzuordnung: Datenbankprüfung fehlgeschlagen; keine Teilzuordnung.':(($e instanceof DomainException || $e instanceof InvalidArgumentException || $e instanceof LogicException)?$e->getMessage():'Dokumentzuordnung fehlgeschlagen.')).PHP_EOL);exit(1);
}
