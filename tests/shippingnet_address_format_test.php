<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';
use App\Services\ShippingnetAddressFormatService as Format;
$expected="Auer-Welsbach-Gasse 36\n8055 Graz,\nÖsterreich";
foreach (['Auer-Welsbach-Gasse 36, 8055 GRAZ, AT','Auer-Welsbach-Gasse 36 AT-8055 Graz',"Auer-Welsbach-Gasse 36\n8055 GRAZ\nÖsterreich",'Auer-Welsbach-Gasse 36, A-8055 GRAZ'] as $value) {
    mailSame($expected,Format::text($value)['text'],'Equivalent addresses have a single display format');
    mailSame('AT',Format::text($value)['country_code'],'Country detected from explicit address evidence');
}
mailSame($expected,Format::format(['street'=>'Auer-Welsbach-Gasse 36','zip'=>'AT-8055','city'=>'GRAZ','country_code'=>'Austria']),'Structured address uses same format');
mailSame('DE',Format::fields(['country_code'=>'Deutschland'])['country_code'],'Country names recognized');
mailSame('GR',Format::fields(['country_code'=>'EL'])['country_code'],'Greek country alias recognized');
mailSame('',Format::text('Auer-Welsbach-Gasse 36, 8055 Graz')['country_code'],'City and postcode never infer country');
mailCheck(Format::fields(['country_code'=>'AT','zip'=>'DE-8055'])['error']!=='','Conflicting structured countries require review');
mailCheck(Format::text('Auer-Welsbach-Gasse 36 DE-8055 Graz, AT')['error']!=='','Conflicting free text countries require review');
mailCheck(Format::fields(['country_code'=>'Atlantis'])['error']!=='','Unknown country name never guessed');
mailSame('10 Downing Street, SW1A 2AA London, GB',Format::text('10 Downing Street, SW1A 2AA London, GB')['text'],'Unsupported postal formats preserved');
mailSame('',Format::text('')['text'],'Empty values stay empty');
echo "shippingnet address format tests passed\n";
