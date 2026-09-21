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
$street='MIHAIL STRAJAN Nr. 5 Bl. A5 Sc. 2 Et. 2 Ap. 8';
$romanian='MUN. CRAIOVA 200010 Straße '.$street;
foreach ([$romanian,'Craiova 200010 Straße '.$street,'MUN. CRAIOVA 200010 Strada '.$street,'MUN. CRAIOVA 200010 Str. '.$street] as $value) {
    $parsed=Format::text($value,'RO');
    mailSame('', $parsed['error'],'Romanian locality-first layout recognized');
    mailSame($street,$parsed['fields']['street'],'Only the street label is removed; all address additions retained');
    mailSame('Craiova',$parsed['fields']['city'],'Municipality prefix removed');
    mailSame('200010',$parsed['fields']['zip'],'Romanian six-digit postcode recognized');
    mailSame($street."\n200010 Craiova,\nRumänien",$parsed['text'],'Romanian address formatted');
}
mailSame('RO',Format::text($romanian.', Rumänien')['country_code'],'Explicit country supports Romanian layout');
mailCheck(Format::text($romanian)['error']!=='','Romanian country not guessed from locality');
mailCheck(Format::text($romanian,'AT')['error']!=='','Romanian pattern not applied to other countries');
mailCheck(Format::text($romanian.', AT','RO')['error']!=='','Country conflict requires review');
mailCheck(Format::text('MUN. CRAIOVA 20001 Straße '.$street,'RO')['error']!=='','Incomplete postcode not split');
mailSame($romanian,Format::text($romanian)['text'],'Unrecognized original remains intact');
echo "shippingnet address format tests passed\n";
