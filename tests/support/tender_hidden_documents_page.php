<?php
declare(strict_types=1);
if(PHP_SAPI==='cli')parse_str($argv[1]??'',$_GET);
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\')){$file=dirname(__DIR__,2).'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($file))require $file;}});
require dirname(__DIR__,2).'/app/Helpers/helpers.php';
function page_back_action(mixed ...$a):void{} function page_start(mixed ...$a):void{} function page_end():void{}
$tenant=1;$id=1;$guideStep=5;$selectedGroup='final';$groups=['final'=>'Ergebnisdokumente'];$uploadGroups=$groups;
$fields=$batchFields=['context'=>'synthetic','signature'=>'synthetic'];$versionSelection=null;$canUpload=!isset($_GET['locked']);$row=['title'=>'Synthetische Ausschreibung'];$removalForms=[];$versionable=[];
$document=['id'=>145,'document_group'=>'final','original_name'=>'Einladung_Druck_158x224_Klampfe.pdf','version_no'=>1,'created_at'=>'2026-10-01 16:56:00','size_bytes'=>1219297,'note'=>'','previous_id'=>null,'successor_id'=>null];
$documents=isset($_GET['empty'])?[]:[$document];
if(isset($_GET['long'])&&$documents)$documents[0]['original_name']=str_repeat('Langer_Ergebnisdokumentname_',8).'.pdf';
if(isset($_GET['removed'])){$documents=[];if(isset($_GET['sysadmin']))$documents=[$document+['is_hidden'=>1]];}
elseif($canUpload&&$documents)$removalForms[145]=$fields;
if(isset($_GET['mixed']))$documents[]=['id'=>146,'original_name'=>'Aktuelles_Ergebnis.pdf']+$document;
?>
<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<?php foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $asset): ?><link rel="stylesheet" href="/<?= $asset ?>"><?php endforeach; ?>
<script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></head>
<body class="wc-design-system"><main class="uk-container w-container"><header class="wc-page-header"><div class="wc-page-header__content"><h1 class="wc-page-header__title">Ausschreibung – Ergebnisse</h1></div></header>
<?php require dirname(__DIR__,2).'/app/Views/tenancy/'.(isset($_GET['standalone'])?'tender-documents.php':'tender-documents-guide.php'); ?>
</main><script src="/assets/admin/file-picker.js"></script></body></html>
