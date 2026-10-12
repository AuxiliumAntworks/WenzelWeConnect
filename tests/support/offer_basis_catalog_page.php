<?php
declare(strict_types=1);
// Isolated in-memory catalog fixture. Does not use production DB credentials or offers.
require __DIR__.'/offer_block_catalog_category_bootstrap.php';
require __DIR__.'/offer_block_sector_bootstrap.php';
use App\Services\OfferBlockSectorService as S;
use App\Services\OfferBlockCatalogDataService;
session_name('basisCatalogPreview');session_start();$_SESSION['_csrf']??=bin2hex(random_bytes(24));
$_ENV['OFFER_SERVICE_GROUPS']='0';
$pdo=categoryCatalogPdo();sectorTestCatalog($pdo);
$pdo->exec("INSERT INTO offer_block_sectors VALUES ('basis','Basis','Deckblatt, Einleitung und Kontakt',5,1,'old','old')");
$pdo->exec("DELETE FROM offer_block_sectors WHERE code IN ('inactive','same')");
\App\Services\OfferBlockSectorSchemaService::ensure($pdo);
$pdo->exec('CREATE TABLE offer_block_sector_map (block_id INTEGER,sector_code TEXT,sort_order INTEGER,created_at TEXT,updated_at TEXT)');
$pdo->exec("UPDATE offer_blocks SET name='Individueller Basisbaustein mit einer langen Bezeichnung',code='custom.text.basis' WHERE id=10");
$pdo->exec("UPDATE offer_blocks SET name='Allgemeiner Zuschlag',code='custom.text.zuschlag',group_code='terms' WHERE id=12");
$codes=$_SESSION['basis_codes']??['basis'];
S::saveCodes($pdo,10,$codes);
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
 if(!hash_equals($_SESSION['_csrf'],(string)($_POST['_csrf']??'')))throw new RuntimeException('CSRF');
 S::saveCodes($pdo,10,(array)($_POST['sector_codes']??[]));
 $_SESSION['basis_codes']=S::codes($pdo,10);
 header('Location: /basis-preview?edit=10&saved=1');exit;
}
$_GET['edit']=10;
$data=(new OfferBlockCatalogDataService())->load($pdo);
$data+=['blocksSupportDeletion'=>true,'freightMatrixEditorReady'=>false];
$html=(new App\Views\ViewRenderer())->render('settings/blocks',$data);
$start=strpos($html,'</h1>');$body=substr($html,$start+5,-7);
echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Basis-Sparte – isolierte Prüfung</title>';
foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $a)echo '<link rel="stylesheet" href="/'.$a.'">';
echo '</head><body class="wc-design-system"><main class="uk-container w-container uk-margin-top">';
$title='Angebotsbausteine';$subtitle='Isolierte Prüfung: Basis und Allgemein';$compact=false;$kicker='Angebote';$subtitleBadge=null;$subtitleAsBadge=false;$subtitleStatus='neutral';$headerAsideHtml='';
$layout=file_get_contents(dirname(__DIR__,2).'/app/Admin/Layout.php');$start=strpos($layout,"echo '<header class=\"w-page-hero");$end=strpos($layout,"echo '</header>';",$start)+strlen("echo '</header>';");
eval(substr($layout,$start,$end-$start));
echo $body;
echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';
