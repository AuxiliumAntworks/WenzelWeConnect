<?php
declare(strict_types=1);
// Synthetic in-memory database only; exercise the unchanged service's POST and GET.
$eu = explode(' ', 'AT BE BG HR CY CZ DK EE FI FR DE GR HU IE IT LV LT LU MT NL PL PT RO SK SI ES SE');
$_SERVER['REQUEST_METHOD']='POST';
$_POST=['id'=>3,'_csrf'=>'synthetic','title'=>'EU-Auswahl Test','service_type'=>'additional_service','price_mode'=>'absolute','price_value'=>'8.50','countries'=>[...$eu,'CH'],'is_active'=>'on'];
ob_start();
require __DIR__.'/support/offer_services_eu_countries_page.php';
$html=ob_get_clean();
$saved=json_decode((string)$serviceOptionsPdo->query('SELECT countries_json FROM offer_service_options WHERE id=3')->fetchColumn(),true,512,JSON_THROW_ON_ERROR);
if ($saved !== [...$eu,'CH']) throw new RuntimeException('Saved country set changed.');
$dom=new DOMDocument(); @$dom->loadHTML($html); $xp=new DOMXPath($dom);
$checked=[];
foreach ($xp->query('//input[@name="countries[]" and @checked]') as $node) $checked[]=$node->getAttribute('value');
$expected=[...$eu,'CH'];sort($expected);sort($checked);
if ($checked!==$expected) throw new RuntimeException('GET view did not restore the saved selection.');
if ($xp->query('//button[@data-country-select-eu and @type="button"]')->length!==1) throw new RuntimeException('Exactly one non-submit EU button required.');
echo "EU selection saved and restored through real service/view with 27 EU countries plus Switzerland.\n";
