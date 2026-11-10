<?php
declare(strict_types=1);
/*
 * Seit 05.11.2026 (Nutzerentscheidung): Intermodal-PDF ohne Karte/Transportdiagramm, die Pflege der
 * Intermodal-Icons unter Design ist entfernt. Hochgeladene Intermodal-Icons werden nicht mehr verarbeitet;
 * gespeicherte Assets und die mitgelieferten Standardsymbole bleiben unverändert erhalten.
 * Der Test legt nur eine temporäre Datei an und löscht ausschließlich diese.
 */
namespace App\Http\Controller {
    function is_uploaded_file(string $path): bool { return isset($GLOBALS['iconUploads'][$path]); }
    function move_uploaded_file(string $source,string $target): bool { return copy($source,$target); }
}
namespace {
require __DIR__.'/../app/bootstrap.php';
use App\Services\IntermodalDiagramAssetService as Icons;
function iconCheck(bool $value,string $message): void { if (!$value) { throw new RuntimeException($message); } }
$root=dirname(__DIR__);
$bundled=[];foreach (['truck','train'] as $mode) { $bundled[$mode]=hash_file('sha256',Icons::defaultPath($mode)); }
$pdo=new \Pdo\Sqlite('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE branding_assets(asset_key TEXT PRIMARY KEY,asset_type TEXT,name TEXT,file_path TEXT,mime_type TEXT,is_svg INTEGER,is_active INTEGER,created_at TEXT,updated_at TEXT)');
$controller=new App\Http\Controller\DesignSettingsController();
$save=new ReflectionMethod($controller,'savePdfIcons');
$fixture=tempnam(sys_get_temp_dir(),'intermodal-icon-');$GLOBALS['iconUploads']=[$fixture=>true];
try {
    file_put_contents($fixture,'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><rect width="10" height="10"/></svg>');
    $_FILES=[];
    foreach (Icons::DEFINITIONS as $definition) { $_FILES[$definition['file']]=['error'=>UPLOAD_ERR_OK,'name'=>'Symbol.svg','tmp_name'=>$fixture,'size'=>100]; }
    $errors=[];$save->invokeArgs($controller,[$pdo,&$errors]);
    iconCheck($errors===[],'Keine Fehlermeldung für nicht mehr gepflegte Intermodal-Icons');
    iconCheck((int)$pdo->query("SELECT COUNT(*) FROM branding_assets WHERE asset_key LIKE 'pdf_intermodal_%'")->fetchColumn()===0,'Intermodal-Icon-Uploads werden nicht mehr gespeichert');
    foreach (['truck','train'] as $mode) {
        iconCheck(Icons::icons($pdo)[$mode]['path']===Icons::defaultPath($mode),'Standardsymbol bleibt maßgeblich: '.$mode);
        iconCheck(hash_file('sha256',Icons::defaultPath($mode))===$bundled[$mode],'Mitgeliefertes Standardsymbol unverändert: '.$mode);
    }
    $design=(string)file_get_contents($root.'/app/Views/settings/design.php');
    iconCheck(!str_contains($design,'intermodal-icons') && !is_file($root.'/app/Views/settings/intermodal-icons.php'),'Design-Einstellungen ohne Intermodal-Icons');
    $intermodal=(string)file_get_contents($root.'/app/Views/settings/intermodal.php');
    iconCheck(!str_contains($intermodal,'#intermodal-icons') && !str_contains($intermodal,'PDF-Symbole verwalten'),'Kein Verweis auf entfernte Icon-Pflege');
    echo "intermodal diagram icon settings removal tests passed\n";
} finally { if (is_file($fixture)) { unlink($fixture); } $_FILES=[]; }
}
