<?php
declare(strict_types=1);
require __DIR__.'/support/offer_text_template_bootstrap.php';

use App\Services\OfferTextTemplateService as Templates;

$pdo = $contactPdo;
$_SESSION['user_id'] = 999;
$other = textTemplateTestInstanceRow(201);
$disabled = textTemplateTestInstanceRow(104);
orderingAssertSame(1, Templates::applyAutomaticIntro($pdo,10,104), 'Daily intro was not applied once.');
$intro = textTemplateTestInstanceRow(101);
$data = json_decode($intro['data_json'],true,flags:JSON_THROW_ON_ERROR);
contactRoleAssert($intro['content']==='Daily intro' && $intro['updated_by']===104 && $intro['edit_status']==='complete', 'Daily intro content/status/actor changed.');
contactRoleAssert($data['auto_intro_template_profile']==='daily_price' && $data['auto_text_template_id']===3 && $data['text_align']==='center' && $data['keep']===['unicode'=>'Ä & B'], 'Daily template metadata overwrote unrelated data.');
contactRoleAssert(textTemplateTestInstanceRow(102)['edit_status']==='complete' && textTemplateTestInstanceRow(103)['edit_status']==='open', 'Daily completion did not isolate intro/contact blocks.');
orderingAssertSame($other,textTemplateTestInstanceRow(201),'Automatic intro changed another offer.');
orderingAssertSame($disabled,textTemplateTestInstanceRow(104),'Automatic intro changed a disabled block.');
$data['auto_intro_template_manually_edited'] = true;
$pdo->prepare('UPDATE offer_block_instances SET content=?,data_json=? WHERE id=101')->execute(['Manual text',json_encode($data,JSON_THROW_ON_ERROR)]);
orderingAssertSame(0,Templates::applyAutomaticIntro($pdo,10,42),'Same profile reapplied its template.');
orderingAssertSame('Manual text',textTemplateTestInstanceRow(101)['content'],'Same-profile maintenance erased manual text.');

// Daily status repair precedes template lookup, even if no active template exists.
$pdo->exec('UPDATE offer_text_templates SET is_active=0 WHERE id=3');
$pdo->exec("UPDATE offer_block_instances SET edit_status='open' WHERE id IN (101,102)");
orderingAssertSame(0,Templates::applyAutomaticIntro($pdo,10,43),'Missing template reported a content update.');
contactRoleAssert(textTemplateTestInstanceRow(101)['content']==='Manual text' && textTemplateTestInstanceRow(102)['edit_status']==='complete', 'Missing template lost manual content or prevented status repair.');
$pdo->exec('UPDATE offer_text_templates SET is_active=1 WHERE id=3');

// Changing the profile intentionally reapplies the corresponding template.
$pdo->exec('UPDATE offer_block_instances SET is_enabled=0 WHERE id=103');
textTemplateTestInstance(105,10,3,'freight.ftl');
orderingAssertSame(1,Templates::applyAutomaticIntro($pdo,10,44),'Daily-to-standard profile change did not reapply intro.');
$standard = textTemplateTestInstanceRow(101);
$standardData = json_decode($standard['data_json'],true,flags:JSON_THROW_ON_ERROR);
contactRoleAssert($standard['content']==='Block standard' && $standardData['auto_intro_template_profile']==='standard' && $standardData['text_align']==='right' && !isset($standardData['auto_intro_template_manually_edited']), 'Profile change lost template priority or retained old manual marker.');
orderingAssertSame(1,Templates::applyAutomaticIntro($pdo,11,45),'Standard offer intro was not initialized.');
orderingAssertSame('open',textTemplateTestInstanceRow(201)['edit_status'],'Standard intro was automatically marked complete.');
orderingAssertSame(0,Templates::applyAutomaticIntro($pdo,12,46),'Historical daily marker was not treated as already applied.');
orderingAssertSame('Original 301',textTemplateTestInstanceRow(301)['content'],'Historical marker lost manual intro text.');

$pdo->exec("INSERT INTO offer_blocks (id,name,code,block_type,group_code) VALUES (7,'Legacy Einleitung','legacy.intro','text','intro'),(8,'Typed Einleitung','typed.intro','intro_text','other')");
textTemplateTestInstance(107,11,7,'legacy.intro');
textTemplateTestInstance(108,11,8,'typed.intro');
orderingAssertSame(2,Templates::applyAutomaticIntro($pdo,11,47),'Library group/type aliases did not receive intro content.');
orderingAssertSame('Block standard',textTemplateTestInstanceRow(107)['content'],'Library intro group was ignored.');
orderingAssertSame('Block standard',textTemplateTestInstanceRow(108)['content'],'Library intro type was ignored.');
$pdo->exec('UPDATE offer_block_instances SET is_enabled=1 WHERE id=103');
$pdo->exec('UPDATE offer_block_instances SET is_enabled=0 WHERE id=105');
$pdo->query('ALTER TABLE offer_block_instances DROP COLUMN edit_status');
orderingAssertSame(1,Templates::applyAutomaticIntro($pdo,10,null),'Older schema could not switch back to daily profile.');
orderingAssertSame(null,textTemplateTestInstanceRow(101)['updated_by'],'Nullable actor was replaced by ambient session.');
orderingAssertSame(0,Templates::applyAutomaticIntro($pdo,0,48),'Invalid offer triggered updates.');
echo "offer automatic intro template test passed\n";
