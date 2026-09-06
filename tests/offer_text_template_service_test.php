<?php
declare(strict_types=1);
require __DIR__.'/support/offer_text_template_bootstrap.php';

use App\Services\OfferTextTemplateService as Templates;

$pdo = $contactPdo;
contactRoleAssert(Templates::ready(), 'Template table was not recognized.');
orderingAssertSame([1,3], array_column(Templates::forBlock(),'id'), 'Global template selection changed.');
orderingAssertSame([1,3,2], array_column(Templates::forBlock(1,'general'),'id'), 'Block/global filters or default priority changed.');
orderingAssertSame([1,3,6,2], array_column(Templates::forBlock(1,'sea'),'id'), 'Freight-specific templates lost their general fallback.');
orderingAssertSame([1,5,3], array_column(Templates::forBlock(2,'road'),'id'), 'Template title/sort/default ordering changed.');
orderingAssertSame(2, Templates::automaticIntro($pdo,'standard')['id'], 'Automatic intro did not prefer block-specific templates.');
orderingAssertSame(3, Templates::automaticIntro($pdo,'daily_price')['id'], 'Inactive daily template overrode the active template.');
orderingAssertSame(2, Templates::automaticIntro($pdo,'unknown')['id'], 'Unknown profile did not use standard intro.');

$_SESSION['user_id'] = 999;
$_POST = ['title'=>'Ambient title','content'=>'Ambient content'];
$content = '{"blocks":[{"type":"paragraph","data":{"text":"Quoted \\"text\\" & Ümlaut"}}]}';
$id = Templates::save($pdo,0,['title'=>'  New title  ','content'=>' '.$content.' ','freight_type'=>'invalid','text_align'=>'invalid','block_id'=>0,'is_active'=>'0','is_default'=>'0'],104);
$created = Templates::settingsData($pdo,$id)['edit'];
contactRoleAssert($id > 6 && $created['title']==='New title' && $created['content']===$content, 'Template create changed trimming/content or read ambient POST.');
contactRoleAssert($created['created_by']===104 && $created['updated_by']===104, 'Create ignored explicit actor.');
contactRoleAssert($created['block_id']===null && $created['freight_type']==='general' && $created['text_align']==='left', 'Create normalization changed.');
contactRoleAssert($created['is_active']===1 && $created['is_default']===1 && $created['sort_order']===100, 'Checkbox-presence/default semantics changed.');
$unchanged = Templates::settingsData($pdo,1)['edit'];
orderingAssertSame($id, Templates::save($pdo,$id,['title'=>'','block_id'=>2,'freight_type'=>' road ','content'=>'Edited','text_align'=>' right ','sort_order'=>25],42), 'Update changed template ID.');
$updated = Templates::settingsData($pdo,$id)['edit'];
contactRoleAssert($updated['title']==='Neuer Mustertext' && $updated['freight_type']==='road' && $updated['text_align']==='right' && $updated['block_id']===2, 'Update normalization changed.');
contactRoleAssert($updated['created_by']===104 && $updated['updated_by']===42 && $updated['is_active']===0 && $updated['is_default']===0, 'Update changed creator or omitted unchecked values.');
orderingAssertSame($unchanged, Templates::settingsData($pdo,1)['edit'], 'Update modified another template.');
Templates::save($pdo,$id,['title'=>'Active','is_active'=>1],null);
Templates::deactivate($pdo,$id,43);
$deleted = Templates::settingsData($pdo,$id)['edit'];
contactRoleAssert($deleted['is_active']===0 && $deleted['updated_by']===43 && $deleted['created_by']===104, 'Deactivate deleted data or lost its actor.');
Templates::deactivate($pdo,0,44);
orderingAssertSame($deleted, Templates::settingsData($pdo,$id)['edit'], 'Invalid deactivate changed template data.');
$settings = Templates::settingsData($pdo,999);
contactRoleAssert($settings['edit']===null && $settings['form']['text_align']==='justify' && $settings['form']['is_active']===1, 'New-template form defaults changed.');
orderingAssertSame([1,2,3], array_column($settings['blocks'],'id'), 'Settings offered inactive library blocks or changed order.');
contactRoleAssert(in_array($id,array_column($settings['rows'],'id'),true), 'Settings hid deactivated templates.');
$pdo->exec('DROP TABLE offer_text_templates');
contactRoleAssert(!Templates::ready() && Templates::forBlock()===[] && Templates::automaticIntro($pdo,'standard')===null, 'Missing template schema no longer degrades gracefully.');
echo "offer text template service test passed\n";
