<?php
declare(strict_types=1);

use App\Core\Database;
use App\Core\Env;
use App\Tenancy\TenantOfferRoleStandardInstaller;

if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Nur per CLI verfügbar.'); }
try {
    $options=[]; $apply=false;
    foreach (array_slice($argv,1) as $arg) {
        if ($arg==='--apply' && !$apply) { $apply=true; continue; }
        if ($arg==='--json' && !isset($options['json'])) { $options['json']=true; continue; }
        if (!preg_match('/^--(external-scope|actor|expected-snapshot|evidence-parent|project-root)=(.+)$/D',$arg,$m) || isset($options[$m[1]])) {
            throw new InvalidArgumentException('Unbekanntes oder doppeltes Argument. --external-scope=all_read --json für Vorschau; Schreiben zusätzlich nur mit --apply --actor=ID --expected-snapshot=SHA256 --evidence-parent=PFAD.');
        }
        $options[$m[1]]=$m[2];
    }
    $mode=$options['external-scope']??'';
    if (!in_array($mode,['own','all_read','all_write'],true)) throw new InvalidArgumentException('Bestätigten Kundenbetreuer-Startwert ausdrücklich angeben.');
    if ($apply && (!preg_match('/^[1-9][0-9]*$/D',$options['actor']??'') || !preg_match('/^[a-f0-9]{64}$/D',$options['expected-snapshot']??'') || !isset($options['evidence-parent']))) {
        throw new InvalidArgumentException('Schreibmodus benötigt aktiven Sysadmin-Akteur, geprüften Vorschau-Hash und privates Nachweisverzeichnis.');
    }
    if (!$apply && (isset($options['actor']) || isset($options['expected-snapshot']))) throw new InvalidArgumentException('Akteur und Übernahme-Hash nur zusammen mit --apply.');
    $root=realpath($options['project-root']??dirname(__DIR__));
    if ($root===false || !is_file($root.'/app/bootstrap.php')) throw new InvalidArgumentException('Projektverzeichnis nicht gefunden.');
    // A reviewed private package may run outside the FTP tree against an explicit existing project.
    require_once dirname(__DIR__).'/app/Tenancy/TenantOfferRoleStandardPreview.php';
    require_once dirname(__DIR__).'/app/Tenancy/TenantOfferRoleStandardInstaller.php';
    require $root.'/app/bootstrap.php';
    Env::load($root.'/.env');
    $installer=new TenantOfferRoleStandardInstaller(Database::pdo(),$options['evidence-parent']??dirname($root).'/private',$root);
    $result=$apply ? $installer->apply((int)$options['actor'],$mode,$options['expected-snapshot']) : $installer->inspect($mode);
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
    exit(($result['inactive_preparation_possible']??true)?0:2);
} catch (Throwable $e) {
    fwrite(STDERR,'Angebots-Rollenübernahme abgebrochen: '.$e->getMessage().PHP_EOL);
    exit(1);
}
