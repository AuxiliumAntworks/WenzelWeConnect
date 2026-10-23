<?php
declare(strict_types=1);
// Synthetic local pages; no application configuration, provider calls or production writes.
$root=dirname(__DIR__,2);
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(str_starts_with($path,'/assets/')||str_starts_with($path,'/vendor/'))return false;
if($path==='/preview') {
 $argv[1]=json_encode(['matrix_import_text'=>"Tarif für Pakete 262x95,5x2 cm – 15 KG\n".file_get_contents($root.'/tests/fixtures/freight_matrix_parcel_country.tsv'),'matrix_import_price_basis'=>'PP','matrix_import_sender_location'=>'Synthetischer Standort']);
 require __DIR__.'/freight_matrix_bundle_preview.php';return;
}
require __DIR__.'/offer_freight_parcel_country_page.php';
