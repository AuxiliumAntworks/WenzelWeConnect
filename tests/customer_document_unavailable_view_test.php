<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
require_once __DIR__.'/../app/Helpers/helpers.php';
function renderDocumentSection(string $source, bool $ready, ?string $message): string {
    $start=strpos($source,'if($offerContext!==null && empty($customerDocumentTenantMode))');
    $end=strpos($source,'echo $customerTenderOriginalsPanel', $start);
    if($start===false || $end===false)throw new RuntimeException('Document section missing');
    $code=substr($source,$start,$end-$start);
    $code=str_replace("__DIR__.'/address-maps.php'",var_export(__DIR__.'/../app/Views/customers/address-maps.php',true),$code);
    $offerContext=null;$customerDocumentTenantMode=true;$id=22;
    // Teilpaket 5a (26.11.2026): the section uses the tenant boundary helpers of show.php (previous path: open).
    $tenantOpen=static fn(string $path): bool => true;$tenantClosed='Im aktuellen Mandanten noch nicht freigegeben';
    $customerDocumentCount=0;$customerDocuments=[];$customerAddressMaps=[];
    $canCreateCustomerDocument=false;$canUploadCustomerDocument=false;
    $customerDocumentsReady=$ready;$customerDocumentUnavailableMessage=$message;
    ob_start();eval($code);return ob_get_clean();
}
$source=file_get_contents(__DIR__.'/../app/Views/customers/show.php');
$message='Der Dokumentbereich ist derzeit nicht verfügbar. Bitte die Administration kontaktieren.';
$html=renderDocumentSection($source,false,$message);
foreach ([$message] as $expected)if(!str_contains($html,$expected))throw new RuntimeException('Missing unavailable notice');
foreach (['242_customer_documents.sql','<form','Neues Anschreiben','Anschreiben erstellen'] as $forbidden)if(str_contains($html,$forbidden))throw new RuntimeException('Incorrect unavailable action/message: '.$forbidden);
$escaped=renderDocumentSection($source,false,'<script>alert(1)</script>');
if(str_contains($escaped,'<script>') || !str_contains($escaped,'&lt;script&gt;'))throw new RuntimeException('Notice not escaped');
if(isset($argv[1]) && $argv[1]==='preview') {
    echo '<!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    foreach(['/vendor/uikit/uikit.min.css','/assets/admin/admin-pro.css','/assets/design-system/wc-design-system.css'] as $css)echo '<link rel="stylesheet" href="'.$css.'">';
    echo '<body><main class="uk-container uk-margin-top">'.str_replace(' hidden>','>',$html).'</main></body></html>';exit;
}
if(isset($argv[1])) {
    $before=file_get_contents($argv[1]);
    foreach([true,false] as $ready)if(renderDocumentSection($before,$ready,null)!==renderDocumentSection($source,$ready,null))throw new RuntimeException('Existing ready/legacy markup changed');
}
echo "Customer document view: unavailable notice, escaped output, no write actions; existing ready/legacy markup retained.\n";
