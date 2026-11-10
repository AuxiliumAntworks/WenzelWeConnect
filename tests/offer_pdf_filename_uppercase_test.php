<?php
declare(strict_types=1);
// Nutzerauftrag 06.11.2026: Angebots-PDF-Dateinamen mit großgeschriebenem Präfix (ANGEBOT-WEL26-00869.pdf).
// Source boundary for the ID-based tenant names, which have no isolated unit test; number-based names are covered
// by tenant_offer_pdf_filename_test.php and offer_pdf_attachment_service_test.php.
$root=dirname(__DIR__);
$expected=[
    'app/Services/OfferPdfAttachmentService.php'=>["return 'ANGEBOT-' . preg_replace("],
    'app/Services/OfferPdfService.php'=>["\$filename = 'ANGEBOT-' . preg_replace("],
    'app/Tenancy/TenantOfferPublicLink.php'=>["UploadFilename::normalize('ANGEBOT-'.\$number.'.pdf')"],
    'app/Tenancy/TenantOfferPdfOutput.php'=>["?'ANGEBOT-':'FREIGABE-ANGEBOT-').\$offer.'.pdf'"],
    'app/Tenancy/TenantOfferArchive.php'=>["'filename'=>'ANGEBOT-'.\$offerId.'-archiv-'.\$documentId.'.pdf'"],
    'app/Tenancy/TenantOfferInternalDelivery.php'=>["('ANGEBOT-'.\$offer.'.pdf')"],
];
foreach($expected as $file=>$needles){
    $source=(string)file_get_contents($root.'/'.$file);
    foreach($needles as $needle)if(!str_contains($source,$needle)){fwrite(STDERR,"Missing uppercase filename in $file: $needle\n");exit(1);}
    if(preg_match("/['\"](freigabe-)?angebot-['\"]/",$source)){fwrite(STDERR,"Lowercase offer filename prefix left in $file\n");exit(1);}
}
echo "Offer PDF filename prefixes are uppercase in all download, mail, link, approval and archive paths.\n";
