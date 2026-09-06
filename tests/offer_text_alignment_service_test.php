<?php
declare(strict_types=1);
require __DIR__.'/support/offer_text_template_bootstrap.php';

use App\Services\OfferTextAlignmentService as Alignment;
use App\Views\OfferContentRenderer as Content;

$pdo = $contactPdo;
orderingAssertSame(['left','justify','center','right'],array_keys(Alignment::options()),'Alignment options/order changed.');
foreach ([null,'','invalid','CENTER'] as $value) { orderingAssertSame('left',Alignment::normalize($value),'Invalid alignment did not use left fallback.'); }
orderingAssertSame('right',Alignment::normalize(' right '),'Alignment whitespace was not trimmed.');
foreach (Alignment::options() as $align=>$_) {
    $style = 'text-align:'.$align.';'.($align==='justify'?'text-justify:inter-word;':'');
    orderingAssertSame($style,Content::textAlignStyle($align),'Alignment CSS changed.');
    orderingAssertSame($align,Content::textAlignCssValue($align),'Alignment CSS value changed.');
    orderingAssertSame('<p class="kept" style="'.$style.'">Before</p><div>Middle</div><p style="'.$style.'">After</p>',Content::applyTextAlign(' <p class="kept">Before</p><div>Middle</div><p>After</p> ',$align),'Paragraph attributes, non-paragraph HTML or alignment styling changed.');
}
orderingAssertSame('',Content::applyTextAlign(' ','right'),'Empty content produced alignment markup.');
$_SESSION['user_id'] = 999;
$other = $pdo->query('SELECT * FROM offer_blocks WHERE id=2')->fetch();
orderingAssertSame(1,Alignment::applyToDefaultBlocks(1,'center',104),'Targeted library update count changed.');
$library = $pdo->query('SELECT * FROM offer_blocks WHERE id=1')->fetch();
contactRoleAssert($library['default_text_align']==='center' && $library['updated_by']===104 && json_decode($library['default_data_json'],true)===['keep'=>'Ä & B','text_align'=>'center'],'Library update lost JSON fields or explicit actor.');
orderingAssertSame($other,$pdo->query('SELECT * FROM offer_blocks WHERE id=2')->fetch(),'Targeted alignment update changed another library block.');
$otherInstance = textTemplateTestInstanceRow(102);
orderingAssertSame(4,Alignment::applyToExistingInstances(1,'right',42),'Targeted instance update omitted another offer or disabled instance.');
foreach ([101,104,201,301] as $id) {
    $row = textTemplateTestInstanceRow($id);
    contactRoleAssert($row['updated_by']===42 && json_decode($row['data_json'],true)['text_align']==='right' && $row['content']==='Original '.$id,'Instance update changed content or ignored explicit actor.');
}
orderingAssertSame($otherInstance,textTemplateTestInstanceRow(102),'Instance filter changed an unrelated block.');
orderingAssertSame(0,Alignment::applyToDefaultBlocks(999,'right',43),'Missing library ID modified defaults.');
orderingAssertSame(0,Alignment::applyToExistingInstances(999,'right',43),'Missing library ID modified instances.');
$pdo->query('ALTER TABLE offer_blocks DROP COLUMN default_text_align');
orderingAssertSame(1,Alignment::applyToDefaultBlocks(3,'invalid',null),'Older schema or invalid JSON prevented alignment update.');
$invalid = $pdo->query('SELECT * FROM offer_blocks WHERE id=3')->fetch();
contactRoleAssert(json_decode($invalid['default_data_json'],true)===['text_align'=>'left'] && $invalid['updated_by']===null,'Invalid legacy JSON or nullable actor fallback changed.');
$counts = Alignment::justifyAll(44);
orderingAssertSame(['blocks'=>4,'instances'=>8],$counts,'Global justification scope/count changed.');
$audit = $pdo->query('SELECT * FROM audit_logs ORDER BY id DESC LIMIT 1')->fetch();
contactRoleAssert($audit['event_type']==='offer.text_align.bulk_justify' && $audit['user_id']===44 && $audit['entity_type']==='offer_text_settings' && $audit['entity_id']==='bulk' && json_decode($audit['new_data'],true)===$counts,'Bulk justification audit changed.');
foreach ($pdo->query('SELECT data_json FROM offer_block_instances') as $row) { orderingAssertSame('justify',json_decode($row['data_json'],true)['text_align'],'Bulk justification missed an instance.'); }
echo "offer text alignment service test passed\n";
