<?php
declare(strict_types=1);
require __DIR__.'/support/offer_block_catalog_category_bootstrap.php';

use App\Services\OfferBlockCatalogDataService as Catalog;
use App\Views\ViewRenderer;

$pdo = categoryCatalogPdo();
$_GET = ['edit'=>'12'];
$data = (new Catalog())->load($pdo);
categorySame('content', $data['editBlock']['block_type'], 'Catalog sync stopped using the raw configured editor.');
categorySame('freight', $data['derivedFachtyp'], 'Edit display stopped using the detected editor.');
categorySame('Fracht', $data['derivedFachtypLabel'], 'Edit type label missing.');
categorySame('Inhalt', $data['blockTypeLabels'][12], 'List label must use the stored type.');
categorySame('freight_spot', $data['requiredGroupForEdit'], 'Detected spot lost its fixed category.');
categorySame('Tagespreise', $data['requiredGroupName'], 'Fixed category label was not resolved from active groups.');
$pdo->exec("UPDATE offer_block_groups SET is_active=0 WHERE code='freight_spot'");
$data = (new Catalog())->load($pdo);
categorySame('freight_spot',$data['requiredGroupName'],'Missing active category must display its fixed code.');

$_GET = ['edit'=>'11'];
$data = (new Catalog())->load($pdo);
categorySame('destinationen',$data['requiredGroupForEdit'],'Canonical destination code lost its fixed category.');
categorySame('Destinationen <Süd>',$data['requiredGroupName'],'Category labels were prematurely escaped.');
$html = (new ViewRenderer())->render('settings/blocks',$data);
$dom = new DOMDocument();
$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NOERROR|LIBXML_NOWARNING);
$xpath = new DOMXPath($dom);
categorySame('destinationen',$xpath->query('//input[@name="group_code"]')->item(0)->getAttribute('value'),'Fixed category input changed.');
categorySame(0,$xpath->query('//form[@method="post"]//select[@name="group_code"]')->length,'Fixed category became editable.');
categorySame(true,str_contains($html,'Destinationen &lt;Süd&gt;'),'Prepared category label lost HTML escaping.');
categorySame(true,str_contains($html,'Größe &amp; Süd'),'Catalog list lost UTF-8 or escaping.');

$_GET = ['edit'=>'10','group_code'=>'terms'];
$data = (new Catalog())->load($pdo);
categorySame(10,(int)$data['editBlock']['id'],'List filter incorrectly hid the selected edit block.');
categorySame('',$data['requiredGroupForEdit'],'Ordinary block acquired a fixed category.');
$html = (new ViewRenderer())->render('settings/blocks',$data);
$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NOERROR|LIBXML_NOWARNING);
$xpath = new DOMXPath($dom);
categorySame('freight_costs',$xpath->query('//form[@method="post"]//select[@name="group_code"]/option[@selected]')->item(0)->getAttribute('value'),'Editable category lost its stored selection.');

$_GET = ['edit'=>'13'];
$data = (new Catalog())->load($pdo);
categorySame(13,(int)$data['editBlock']['id'],'Deleted edit block no longer loads through the explicit ID fallback.');
categorySame('Inhalt',$data['derivedFachtypLabel'],'Fallback edit lookup omitted prepared classification.');
categorySame(false,isset($data['blockTypeLabels'][13]),'Deleted block entered ordinary list labels.');
$_GET = ['q'=>'no matches','edit'=>'999'];
$data = (new Catalog())->load($pdo);
categorySame([], $data['blockTypeLabels'], 'Empty result acquired list type labels.');
categorySame(null,$data['editBlock'],'Missing edit ID acquired a block.');
foreach (['derivedFachtyp','derivedFachtypLabel','requiredGroupForEdit','requiredGroupName'] as $key) {
    categorySame('',$data[$key],'Missing edit block left an undefined prepared value: '.$key);
}
echo "offer block catalog category test passed\n";
