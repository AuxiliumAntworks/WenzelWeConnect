<?php
declare(strict_types=1);
use App\Core\Database;
use App\Core\Env;
use App\Tenancy\TenantAddressMapOwnership;

if (PHP_SAPI!=='cli') { http_response_code(403); exit("Nur per CLI verfügbar.\n"); }
if (in_array('--help',$argv,true)) {
    echo "Plan lesen: --inspect=ID,ID --tenant=MANDANTENCODE --actor=SYSADMIN_ID\n";
    echo "Plan prüfen: --plan=DATEI --actor=SYSADMIN_ID\n";
    echo "Zuordnen: zusätzlich --apply --confirm=ASSIGN_REVIEWED_MAP_OWNERSHIP_V1 --backup-dir=PRIVATES_VERZEICHNIS\n";
    echo "Maximal 100 ausdrückliche IDs. Standard ist lesend. Keine Migration, Aktivierung oder Nachricht.\n"; exit(0);
}
try {
    $options=[];
    foreach (array_slice($argv,1) as $arg) {
        if (!preg_match('/^--(inspect|tenant|actor|plan|confirm|backup-dir)=(.+)$/D',$arg,$m)) {
            if ($arg!=='--apply') throw new InvalidArgumentException('Ungültiges Argument. --help zeigt den Aufruf.');
            $m=[null,'apply',true];
        }
        if (isset($options[$m[1]])) throw new InvalidArgumentException('Doppeltes Argument.');
        $options[$m[1]]=$m[2];
    }
    if (!preg_match('/^[1-9][0-9]*$/D',(string)($options['actor']??''))) throw new InvalidArgumentException('Tatsächlich handelnde globale Sysadmin-ID erforderlich.');
    $actor=(int)$options['actor'];$apply=isset($options['apply']);$inspect=isset($options['inspect']);
    if ($inspect === isset($options['plan']) || ($inspect && (!isset($options['tenant']) || $apply || isset($options['confirm']) || isset($options['backup-dir'])))) throw new InvalidArgumentException('Genau einen Prüfmodus wählen.');
    if (!$inspect && isset($options['tenant'])) throw new InvalidArgumentException('Der Zielmandant steht im geprüften Plan.');
    if ($apply && (($options['confirm']??'')!=='ASSIGN_REVIEWED_MAP_OWNERSHIP_V1' || !isset($options['backup-dir']))) throw new InvalidArgumentException('Bestätigung und privates Sicherungsverzeichnis erforderlich.');
    if (!$apply && (isset($options['confirm']) || isset($options['backup-dir']))) throw new InvalidArgumentException('Sicherungs-/Bestätigungsargumente nur beim Zuordnen verwenden.');
    $root=dirname(__DIR__);$plan=null;$backup=null;
    if ($inspect) {
        if (!preg_match('/^[1-9][0-9]*(,[1-9][0-9]*){0,99}$/D',$options['inspect'])) throw new InvalidArgumentException('1 bis 100 ausdrückliche Karten-IDs erforderlich.');
        $ids=array_map('intval',explode(',',$options['inspect']));
    } else {
        $path=$options['plan'];
        if (!is_file($path) || is_link($path) || filesize($path)>100000) throw new InvalidArgumentException('Plan fehlt, ist verknüpft oder zu groß.');
        $plan=json_decode((string)file_get_contents($path),true,16,JSON_THROW_ON_ERROR);
        if (!is_array($plan)) throw new InvalidArgumentException('Ungültiger Plan.');
    }
    if ($apply) {
        $base=realpath($options['backup-dir']);$project=realpath($root);
        if (!$base || !is_dir($base) || !is_writable($base) || is_link($options['backup-dir'])
            || $base===$project || str_starts_with($base,$project.DIRECTORY_SEPARATOR)
            || (fileperms($base)&0077)!==0 || (function_exists('posix_geteuid') && fileowner($base)!==posix_geteuid())) {
            throw new InvalidArgumentException('Sicherung benötigt ein eigenes beschreibbares Verzeichnis mit Modus 0700 außerhalb des Projekts.');
        }
        $backup=static function(array $before) use ($base):void {
            $dir=$base.'/address-map-ownership-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(8));
            if (!mkdir($dir,0700)) throw new RuntimeException('Sicherungsverzeichnis konnte nicht angelegt werden.');
            $handle=fopen($dir.'/before.json','xb');
            if (!$handle) throw new RuntimeException('Sicherung konnte nicht angelegt werden.');
            try {
                if (!chmod($dir.'/before.json',0600)) throw new RuntimeException('Sicherungsrechte konnten nicht gesetzt werden.');
                $json=json_encode($before,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)."\n";
                $offset=0;
                while ($offset<strlen($json)) {
                    $written=fwrite($handle,substr($json,$offset,65536));
                    if ($written===false || $written===0) throw new RuntimeException('Sicherung konnte nicht vollständig geschrieben werden.');
                    $offset+=$written;
                }
                if (!fflush($handle) || (function_exists('fsync') && !fsync($handle))) throw new RuntimeException('Sicherung konnte nicht dauerhaft geschrieben werden.');
            } finally { fclose($handle); }
            fwrite(STDERR,'Vorherstand gesichert: '.$dir.'/before.json'.PHP_EOL);
        };
    }
    require $root.'/app/bootstrap.php';Env::load($root.'/.env');$pdo=Database::pdo();
    $pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES,false);$pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES,false);
    $pdo->exec('SET SESSION innodb_lock_wait_timeout=5');
    $service=new TenantAddressMapOwnership($pdo,$root);
    $result=$inspect?$service->inspect($actor,$options['tenant'],$ids):$service->execute($actor,$plan,$apply,$backup);
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $e) {
    $message=$e instanceof PDOException?'Kartenprüfung fehlgeschlagen; Sicherung erhalten und Datenbankzustand prüfen.'
        :(($e instanceof DomainException || $e instanceof InvalidArgumentException || $e instanceof LogicException || get_class($e)===RuntimeException::class)?$e->getMessage():'Kartenzuordnung fehlgeschlagen; keine automatische Wiederholung.');
    fwrite(STDERR,$message.PHP_EOL);exit(1);
}
