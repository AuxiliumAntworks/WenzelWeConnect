<?php
declare(strict_types=1);
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if($path==='/basis-preview'||in_array(rtrim($path,'/'),['/system/offers/blocks','/system/settings/blocks'],true)){
    require __DIR__.'/offer_basis_catalog_page.php';
    return;
}
return require __DIR__.'/offer_service_groups_router.php';
