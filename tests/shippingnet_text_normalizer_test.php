<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';
foreach (json_decode(file_get_contents(__DIR__.'/shippingnet_text_normalizer_cases.json'),true,512,JSON_THROW_ON_ERROR) as [$field,$left,$right,$equal]) {
    mailSame($equal,App\Services\ShippingnetTextNormalizer::key($left,$field)===App\Services\ShippingnetTextNormalizer::key($right,$field),$left.' / '.$right);
}
mailSame("Grazer Vorstadt 110\n8570 Voitsberg,\nÖsterreich",App\Services\ShippingnetAddressFormatService::format(['street'=>'Grazer Vorstadt 110','zip'=>'8570','city'=>'VOITSBERG','country_code'=>'AT']),'Requested multiline format and country name');
echo "shippingnet spelling tests passed\n";
