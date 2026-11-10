<?php
declare(strict_types=1);
require __DIR__.'/../../app/bootstrap.php';
use App\Admin\Ui;
function page_start(string $title, string $subtitle=''): void {
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    foreach (['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $asset) { echo '<link rel="stylesheet" href="/'.$asset.'">'; }
    echo '</head><body class="wc-design-system">';
    $headerAsideHtml = $GLOBALS['wenzel_page_header_aside_html'] ?? '';
    $compact=false;$kicker='Angebote';$subtitleBadge=null;$subtitleAsBadge=false;
    // Render the actual common header markup without authenticated layout/database setup.
    $source=file_get_contents(__DIR__.'/../../app/Admin/Layout.php');
    $start=strpos($source, '        echo \'<main class="uk-container w-container uk-margin-large-top');
    $end=strpos($source, '        \\App\\Views\\WorkspaceRenderer::render();', $start);
    eval(substr($source,$start,$end-$start));
}
function alert_saved(): void {}
require __DIR__.'/../../app/Helpers/admin.php';
session_start();
$offerId=1;$blockInstanceId=0;$offer=['offer_number'=>'TEST-1','customer_name'=>'Synthetisches Unternehmen'];
$recipientCountry='';$selectedCountry='AT';$sets=[['id'=>1]];$lines=[];
$countryOptions=['AT'=>'Österreich','DE'=>'Deutschland'];
$freightPalletTypes=[['code'=>'EUP','name'=>'Europalette','short_label'=>'EUP']];
$freightBlockData=['freight_type'=>'piece_goods'];
if (($argv[2]??'')==='filled') {
    $freightBlockData += ['freight_matrix_sender_zip'=>'8502','freight_matrix_sender_city'=>'Sehr langer synthetischer Absenderort Premstätten','freight_matrix_basis_weight_from'=>'0','freight_matrix_basis_weight_to'=>'1200','freight_matrix_basis_pallet_length_cm'=>'120','freight_matrix_basis_pallet_width_cm'=>'80','freight_matrix_basis_pallet_height_cm'=>'180','freight_matrix_basis_stackable'=>'ja'];
    $_SESSION['freight_import_draft_1_0']=['excel_matrix_data'=>"AT\tZone 1\nPLZ\t80-85\n1 EUP\t10,50",'create_missing_zone_model'=>''];
}
$_SESSION['freight_import_draft_1_0']['matrix_import_price_basis']=$argv[3]??'';
// Konzept Frachtmatrix-Vereinheitlichung, Schritt 4: neuer Importablauf mit Feld „Zonenangaben“.
if (($argv[4]??'')==='layout') { $freightLayoutImportEnabled=true; $_SESSION['freight_import_draft_1_0']['matrix_import_zone_kind']=$argv[5]??''; }
$root=dirname(__DIR__,2);
if (($argv[1]??'')==='before') { $root=getenv('OFFER_IMPORT_BASELINE_ROOT') ?: $root.'/baseline'; }
$source=file_get_contents($root.'/app/Views/offers/freight.php');
$end=strpos($source,'    $quickMatrixLabel =');
eval('?>'.substr($source,0,$end));
echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';
