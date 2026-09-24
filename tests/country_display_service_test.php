<?php
declare(strict_types=1);
require __DIR__.'/support/offer_freight_spot_bootstrap.php';
use App\Services\CountryDisplayService as Countries;
use App\Views\OfferFreightSpotRenderer as Freight;
function countryDisplayCheck(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
foreach (['AT'=>'Österreich',' at '=>'Österreich','DE'=>'Deutschland','CH'=>'Schweiz','US'=>'Vereinigte Staaten','UK'=>'Vereinigtes Königreich','EL'=>'Griechenland','Österreich'=>'Österreich','ZZ'=>'ZZ',''=>''] as $value=>$expected) {
    countryDisplayCheck(Countries::name($value)===$expected, 'Country name: '.$value);
}
countryDisplayCheck(Countries::name('AT', ['AT'=>'Österreich (AT)'])==='Österreich', 'No ISO suffix from selection catalog.');
countryDisplayCheck(Countries::name('AT', ['AT'=>''])==='Österreich', 'Empty catalog label falls back.');
countryDisplayCheck(Countries::name('XX', ['XX'=>'Sondergebiet (XX)'])==='Sondergebiet', 'Custom catalog names remain supported.');
countryDisplayCheck(App\Services\CountryCatalogService::name($countryTestPdo, 'AT')==='Österreich', 'Catalog display name is spelled out.');
countryDisplayCheck(isset(App\Services\CountryCatalogService::options($countryTestPdo)['AT']), 'Selection keys remain ISO codes.');
$tours=[['rate'=>'85','unit'=>'hour','loading'=>[['country'=>'AT','kind'=>'address','address'=>'Straße AT 12']], 'unloading'=>[['country'=>'DE','kind'=>'area','area'=>'80–89']]]];
$original=$tours;
foreach (['html','plain'] as $format) {
    $out=Freight::$format(['spot_tours'=>$tours]);
    countryDisplayCheck(str_contains($out,'Österreich') && str_contains($out,'Deutschland'), 'All tour stop countries are spelled out: '.$format);
    countryDisplayCheck(str_contains($out,'Straße AT 12'), 'Free address text must not be rewritten.');
    countryDisplayCheck(!str_contains($out,'Österreich (AT)'), 'No redundant ISO suffix.');
}
countryDisplayCheck($tours===$original, 'Rendering never mutates saved addresses.');
echo "Country display: names, aliases, catalog, unknown values, ISO persistence and tour output passed.\n";
