<?php
declare(strict_types=1);
require __DIR__.'/offer_block_pdf_template_tabs_test.php';
categoryTestBlock($pdo,['id'=>3,'code'=>'wenzel.contact_group','group_code'=>'contact_group','name'=>'Kontakt']);
$_GET=['edit'=>3];
$data=(new App\Services\OfferBlockCatalogDataService())->load($pdo)+['blocksSupportDeletion'=>true,'matrixOptions'=>[],'freightMatrixEditorReady'=>false,'serviceOptionsForm'=>[]];
$before=$view->render('settings/blocks',$data);
$template['pdf_contact_blocks_mode']='hide';
$after=$view->render('settings/blocks',$data+['pdfTemplatePanel'=>['templates'=>[$template],'selected'=>11,'contactsReady'=>true]]);
$a=document($before);$b=document($after);
categorySame($a->query($base)->item(0)->C14N(),$b->query($base)->item(0)->C14N(),'Contact base editor changed');
categorySame(0,$b->query('//form//form')->length,'Nested form');
categorySame(1,$b->query('//select[@name="contact_blocks_mode"]/option[@value="hide" and @selected]')->length,'Stored contact mode missing');
categorySame(0,$b->query('//select[@name="cover_intro_mode"]')->length,'Unrelated layout selection shown');
categorySame(0,$b->query('//input[starts-with(@name,"intro[")]')->length,'Unrelated intro fields shown');
categorySame(true,App\Services\OfferBlockPdfTemplatePanel::supports(['code'=>'wenzel.contact_group']),'Contact panel missing');
echo "PASS: contact base form DOM unchanged, shared tabs, independent PDF selection, no unrelated layout fields.\n";
