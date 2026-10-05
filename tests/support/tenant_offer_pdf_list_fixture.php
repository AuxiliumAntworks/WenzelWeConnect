<?php
declare(strict_types=1);
/** Synthetic rectangular SVG: detects aspect-ratio and baseline changes without production assets. */
function listIconTestFixture(array &$stand,string $content): array
{
    $pdo=new ContactTestPdo();
    $pdo->exec("CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT);INSERT INTO app_tenants VALUES(7,'wenzel'),(9,'other');CREATE TABLE branding_assets(asset_key TEXT PRIMARY KEY,file_path TEXT,is_active INTEGER)");
    $root=sys_get_temp_dir().'/weconnect-list-fixture-'.bin2hex(random_bytes(8));mkdir($root.'/storage/branding/logos',0700,true);
    $path='storage/branding/logos/main_icon-test.svg';
    $raw='<svg xmlns="http://www.w3.org/2000/svg" width="20" height="10" viewBox="0 0 20 10"><path fill="#82bc21" d="M0 0h20L10 10z"/></svg>';
    file_put_contents($root.'/'.$path,$raw);file_put_contents($root.'/storage/branding/logos/wenzel-logo.svg',$raw);
    $pdo->exec("INSERT INTO branding_assets VALUES('main_icon','".$path."',1)");
    $stand['structure']=['blocks'=>[['content'=>$content]]];
    $pdo->beginTransaction();$stand['list_icon']=(new App\Tenancy\TenantOfferPdfListIcon())->capture($pdo,$stand,$root);$pdo->rollBack();
    register_shutdown_function(static function()use($root,$path){foreach([$root.'/'.$path,$root.'/storage/branding/logos/wenzel-logo.svg',$root.'/storage/branding/logos/link.svg'] as $file)if(is_file($file)||is_link($file))unlink($file);foreach(['/storage/branding/logos','/storage/branding','/storage',''] as $dir)rmdir($root.$dir);});
    return compact('pdo','root','path','raw');
}
