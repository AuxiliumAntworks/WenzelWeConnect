<?php
declare(strict_types=1);
// Verify that the compact view retains its complete form submission contract.
$_GET=['fresh'=>1,'long'=>1];$_SERVER['REQUEST_METHOD']='GET';
ob_start();require __DIR__.'/support/offer_template_compact_page.php';$html=(string)ob_get_clean();
$dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);$xpath=new DOMXPath($dom);
function compactAssert(bool $condition,string $message):void{if(!$condition)throw new RuntimeException($message);}
$pairs=[];
foreach($xpath->query('//form[contains(@class,"w-block-template-form")]//input[@name]') as $input){
 if($input->hasAttribute('disabled'))continue;
 if($input->getAttribute('type')==='checkbox'&&!$input->hasAttribute('checked'))continue;
 $pairs[]=urlencode($input->getAttribute('name')).'='.urlencode($input->getAttribute('value'));
}
foreach($xpath->query('//form//select[@name]') as $select){
 $options=$xpath->query('option[@selected]',$select);$option=$options->length?$options->item(0):$xpath->query('option',$select)->item(0);
 $pairs[]=urlencode($select->getAttribute('name')).'='.urlencode($option->getAttribute('value'));
}
parse_str(implode('&',$pairs),$post);
$pdo=new PDO('sqlite::memory:');
$plan=\App\Services\OfferServiceTemplateService::fromPost($pdo,$post,$blocks);
compactAssert($plan===$serviceGroups,'Rendered controls must preserve both group memberships and order.');
$post['service_order'][21][1]='5';
$reordered=\App\Services\OfferServiceTemplateService::fromPost($pdo,$post,$blocks);
compactAssert($reordered[0]===$plan[0]&&$reordered[1]['block_ids']===[21,9,18],'Independent order in the second group is lost.');
$post['service_membership'][18]=[0,1];
try{\App\Services\OfferServiceTemplateService::fromPost($pdo,$post,$blocks);throw new RuntimeException('Disallowed LVS membership accepted.');}catch(DomainException){}
compactAssert($xpath->query('//table/thead/tr/th[@scope="col"]')->length===3,'Accessible compact header missing.');
compactAssert($xpath->query('//table/tbody/tr/td[@data-label]')->length===count($blocks)*3,'Responsive labels missing.');
compactAssert($xpath->query('//header//a[contains(@class,"wc-page-header__back")]')->length===1,'Header return link missing or duplicated.');
foreach($blocks as $block){compactAssert(str_contains($html,e($block['code']))&&str_contains($html,e($blockSectors[$block['id']]['label'])),'Catalog metadata lost.');}
compactAssert(str_contains($html,'block-templates.css?v='.substr(hash_file('sha256',dirname(__DIR__).'/public/assets/admin/block-templates.css'),0,12)),'Stylesheet is not versioned by its content.');
echo "PASS: compact view retains form payload, multiple groups, independent ordering, assignment restrictions, metadata, responsive labels and header return.\n";
