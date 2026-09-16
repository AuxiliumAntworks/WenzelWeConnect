<?php
declare(strict_types=1);
namespace App\Http\Controller {
    function is_uploaded_file(string $path): bool { return isset($GLOBALS['iconUploads'][$path]); }
    function move_uploaded_file(string $source,string $target): bool { return copy($source,$target); }
}
namespace {
require __DIR__.'/../app/bootstrap.php';
use App\Services\IntermodalDiagramAssetService as Icons;
function iconCheck(bool $value,string $message): void { if (!$value) { throw new RuntimeException($message); } }
final class DiagramIconPdo extends \Pdo\Sqlite {
 public function __construct(){parent::__construct('sqlite::memory:');$this->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$this->createFunction('NOW',fn()=>'2026-09-11 12:00:00');}
 public function prepare(string $query,array $options=[]): PDOStatement|false {
  if (str_contains($query,'ON DUPLICATE KEY UPDATE')) { $query=str_replace('INSERT INTO','INSERT OR REPLACE INTO',explode(' ON DUPLICATE KEY UPDATE',$query)[0]); }
  return parent::prepare($query,$options);
 }
}
$pdo=new DiagramIconPdo();$pdo->exec('CREATE TABLE branding_assets(asset_key TEXT PRIMARY KEY,asset_type TEXT,name TEXT,file_path TEXT,mime_type TEXT,is_svg INTEGER,is_active INTEGER,created_at TEXT,updated_at TEXT)');
$controller=new App\Http\Controller\DesignSettingsController();
$save=new ReflectionMethod($controller,'savePdfIcons');
$load=new ReflectionMethod($controller,'loadAssets');
$fixture=tempnam(sys_get_temp_dir(),'intermodal-icon-');$GLOBALS['iconUploads']=[$fixture=>true];$created=[];
try {
 foreach (Icons::DEFINITIONS as $mode=>$definition) {
  $svg='<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 30" onload="alert(1)"><script>alert(1)</script><rect width="120" height="30" fill="#123456"/></svg>';
  file_put_contents($fixture,$svg);
  $_FILES=[$definition['file']=>['error'=>UPLOAD_ERR_OK,'name'=>'Symbol.svg','tmp_name'=>$fixture,'size'=>strlen($svg)]];
  $errors=[];$save->invokeArgs($controller,[$pdo,&$errors]);iconCheck($errors===[],'Upload accepted');
  $path=Icons::icons($pdo)[$mode]['path'];$created[]=$path;
  iconCheck($path!==Icons::defaultPath($mode),'Uploaded icon replaces bundled default');
  $stored=file_get_contents($path);iconCheck(!str_contains($stored,'<script') && !str_contains($stored,'onload'),'Uploaded SVG sanitized');
  $icon=Icons::icons($pdo)[$mode];iconCheck($icon['width']===7.0 && $icon['height']===1.75,'Wide icons retain aspect ratio');
  iconCheck(isset($load->invoke($controller,$pdo)[$definition['asset']]),'Uploaded icon available to settings preview');
  $_FILES[$definition['file']]['size']=1048577;$errors=[];$save->invokeArgs($controller,[$pdo,&$errors]);
  iconCheck(count($errors)===1 && Icons::icons($pdo)[$mode]['path']===$path,'Oversize upload preserves current icon');
  $_FILES[$definition['file']]['size']=100;$_FILES[$definition['file']]['name']='bad.php';$errors=[];$save->invokeArgs($controller,[$pdo,&$errors]);
  iconCheck(count($errors)===1 && Icons::icons($pdo)[$mode]['path']===$path,'Unsupported extension preserves current icon');
 }
 (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
 $customHtml=App\Views\IntermodalTransportDiagramRenderer::html([[]],App\Services\IntermodalDiagramPresentationService::data($pdo));
 iconCheck(str_contains($customHtml,$created[0]) && str_contains($customHtml,$created[1]),'PDF output uses both saved icons');
 $pdf=new \Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-intermodal-test']);$pdf->showImageErrors=true;
 $pdf->WriteHTML($customHtml);iconCheck(str_starts_with($pdf->Output('','S'),'%PDF-'),'Custom SVG icons render in actual PDF');
 $pdo->exec("UPDATE branding_assets SET is_active=0 WHERE asset_key='pdf_intermodal_truck_icon_asset'");
 iconCheck(Icons::icons($pdo)['truck']['path']===Icons::defaultPath('truck'),'Inactive icon uses default');
 $pdo->exec("UPDATE branding_assets SET is_active=1 WHERE asset_key='pdf_intermodal_truck_icon_asset'");
 file_put_contents($created[0],'not an image');
 iconCheck(Icons::icons($pdo)['truck']['path']===Icons::defaultPath('truck'),'Broken local icon uses default');
 echo "intermodal diagram icon upload tests passed\n";
} finally { foreach ($created as $path) { if (is_file($path)) { unlink($path); } } unlink($fixture);$_FILES=[]; }
}
