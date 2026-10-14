<?php
declare(strict_types=1);
require __DIR__.'/support/offer_block_catalog_category_bootstrap.php';
$pdo=categoryCatalogPdo();
categoryTestBlock($pdo,['id'=>2,'code'=>'wenzel.contact_group','group_code'=>'contact','name'=>'Kontakt','block_type'=>'contact_group']);
$_GET=['edit'=>2];
$data=(new App\Services\OfferBlockCatalogDataService())->load($pdo)+['blocksSupportDeletion'=>true,'matrixOptions'=>[],'freightMatrixEditorReady'=>false,'serviceOptionsForm'=>[]];
$view=new App\Views\ViewRenderer();
$before=$view->render('settings/blocks',$data);
$template=['id'=>11,'name'=>'Jahresofferte <Prüfung>','is_active'=>1,'owner_name'=>'Muster & Co','pdf_cover_intro_mode'=>'separate','pdf_company_section_enabled'=>0,'form'=>['context'=>'signed','signature'=>'signature']];
$after=$view->render('settings/blocks',$data+['pdfTemplatePanel'=>['templates'=>[$template],'selected'=>11,'companyReady'=>true]]);
function document(string $html): DOMXPath { $dom=new DOMDocument();$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NOERROR|LIBXML_NOWARNING);return new DOMXPath($dom); }
$a=document($before);$b=document($after);
$base='//form[input[@name="action" and @value="save_block"]]';
categorySame($a->query($base)->item(0)->C14N(),$b->query($base)->item(0)->C14N(),'The base form changed while adding tabs.');
categorySame(0,$b->query('//form//form')->length,'Nested template form');
categorySame(1,$b->query('//*[@role="tab" and @aria-selected="true" and @id="block-pdf-tab-11"]')->length,'Selected template');
categorySame(1,$b->query('//*[@id="block-pdf-panel-0" and @hidden]')->length,'Inactive base panel remains attached');
categorySame(true,str_contains($after,'Jahresofferte &lt;Prüfung&gt;'),'Unsafe template label');
categorySame(1,$b->query('//script[contains(@src,"offer-block-pdf-tabs.js?v=")]')->length,'Missing versioned asset');
categorySame('/system/settings/offers',$GLOBALS['fixture_back'][0],'Shared header back target');
categorySame(true,App\Services\OfferBlockPdfTemplatePanel::supports(['code'=>'cover.customer']),'Cover omitted');
categorySame(false,App\Services\OfferBlockPdfTemplatePanel::supports(['code'=>'freight.costs','group_code'=>'freight_costs']),'Unrequested block settings');
echo "PASS: real library forms unchanged, separate template form, preserved base DOM, active tab, escaping, versioned asset, header return and cover/intro scope.\n";

categorySame(1,$b->query('//select[@name="company_section_enabled"]/option[@value="0" and @selected]')->length,'Contact company setting not shown');
categorySame(0,$b->query('//select[@name="cover_intro_mode"]')->length,'Unrelated layout field in contact tab');
