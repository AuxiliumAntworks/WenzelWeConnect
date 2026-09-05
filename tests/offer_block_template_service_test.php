<?php
declare(strict_types=1);
require __DIR__.'/support/offer_block_data_bootstrap.php';

use App\Services\OfferBlockTemplateService as Template;

$assert = static function(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } };
$pdo = $serviceOptionsPdo;
foreach ([
    'block_id INTEGER','title TEXT','content TEXT','updated_by INTEGER','updated_at TEXT',
    'group_code TEXT','display_number TEXT','structure_area TEXT','page_break_before INTEGER',
    'page_break_after INTEGER','structure_parent_id INTEGER',
] as $column) { $pdo->query('ALTER TABLE offer_block_instances ADD COLUMN '.$column); }
$pdo->exec('CREATE UNIQUE INDEX template_test_instance_id ON offer_block_instances(id)');
$pdo->exec('CREATE TABLE audit_logs (id INTEGER PRIMARY KEY, user_id INTEGER, event_type TEXT, entity_type TEXT, entity_id TEXT, ip_address TEXT, user_agent TEXT, message TEXT, new_data TEXT, created_at TEXT)');
$pdo->exec("INSERT INTO offer_block_instances (id,offer_id,block_id,is_enabled,title,content,data_json,sort_order,document_sort_order,structure_parent_id) VALUES (10,1,5,1,'Alter Titel','Alter Text','{}',123,124,77),(20,2,5,1,'Anderes Angebot','Unverändert','{}',9,9,88)");
$block = [
    'block_id'=>5, 'block_code'=>'old.code', 'title'=>'Alter Titel',
    'library_code'=>'custom.table', 'config_json'=>'{"editor":"table"}',
    'library_name'=>'Neue Bibliotheksbezeichnung','library_default_title'=>' Neuer Titel ',
    'default_data_json'=>'{"table_rows":[["Alter Standard"]]}',
    'library_default_data_json'=>'{"table_rows":[["Aktueller Standard"]],"custom":"aus Vorlage"}',
    'library_default_content'=>'Aktueller Text','library_default_text_align'=>'right',
    'library_default_page_break_before'=>1,'library_default_page_break_after'=>1,
    'library_group_code'=>'tables','library_default_display_number'=>'3.2',
    'library_sort_order'=>345,'library_structure_area_key'=>'general',
];
$_SESSION['user_id'] = 999;
$_POST = ['warehouse_location'=>'Ambient warehouse'];
$snapshot = Template::currentLibrarySnapshot($block, [], 42, '2026-09-05T13:00:00+02:00');
$assert($snapshot['table_rows'] === [['Aktueller Standard']] && $snapshot['custom'] === 'aus Vorlage', 'Snapshot used saved instance defaults instead of joined current library defaults.');
$assert($snapshot['template_reloaded_by'] === 42 && $snapshot['template_reloaded_at'] === '2026-09-05T13:00:00+02:00', 'Snapshot ignored explicit user/time.');
$assert($snapshot['page_break_mode'] === 'before_after' && $snapshot['page_break_before'] && $snapshot['page_break_after'] && $snapshot['text_align'] === 'right' && $snapshot['keep_together'], 'Snapshot lost template page flow or alignment.');
foreach ([[0,0,'none'],[1,0,'before'],[0,1,'after']] as [$before,$after,$mode]) {
    $s = Template::currentLibrarySnapshot(array_replace($block, ['library_default_page_break_before'=>$before,'library_default_page_break_after'=>$after]), [], null);
    $assert($s['page_break_mode'] === $mode && $s['template_reloaded_by'] === null, 'Snapshot page-break combination or nullable identity changed.');
}

Template::reloadInstanceFromCurrentLibrary($pdo, 1, 10, $block, [], 42);
$row = $pdo->query('SELECT * FROM offer_block_instances WHERE id=10')->fetch();
$stored = json_decode($row['data_json'], true, flags:JSON_THROW_ON_ERROR);
$assert($row['title'] === 'Neuer Titel' && $row['content'] === 'Aktueller Text' && $stored['table_rows'] === [['Aktueller Standard']], 'Template reload did not persist title, content and data together.');
$assert($row['updated_by'] === 42 && $stored['template_reloaded_by'] === 42 && strtotime($stored['template_reloaded_at']) !== false, 'Reload used ambient identity or omitted timestamp.');
$assert($row['block_code'] === 'custom.table' && $row['group_code'] === 'tables' && $row['display_number'] === '3.2' && $row['document_sort_order'] === 345 && $row['structure_area'] === 'general', 'Reload lost optional library metadata.');
$assert($row['page_break_before'] === 1 && $row['page_break_after'] === 1 && $row['sort_order'] === 123 && $row['structure_parent_id'] === 77 && $row['is_enabled'] === 1, 'Reload changed unrelated instance fields or omitted page breaks.');
$audit = $pdo->query('SELECT * FROM audit_logs ORDER BY id DESC LIMIT 1')->fetch();
$meta = json_decode($audit['new_data'], true, flags:JSON_THROW_ON_ERROR);
$assert($audit['event_type'] === 'offer.block.template.reloaded' && $audit['user_id'] === 42 && $audit['entity_id'] === '10' && $meta === ['offer_id'=>1,'block_id'=>5,'block_code'=>'custom.table'], 'Reload audit event, actor or entity metadata changed.');

$otherBefore = $pdo->query('SELECT * FROM offer_block_instances WHERE id=20')->fetch();
Template::reloadInstanceFromCurrentLibrary($pdo, 1, 20, $block, [], 42);
$assert($pdo->query('SELECT * FROM offer_block_instances WHERE id=20')->fetch() === $otherBefore, 'Offer ID filter permitted overwriting another offer.');
$auditCount = (int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
foreach ([[0,10,$block],[1,0,$block],[1,10,array_replace($block,['block_id'=>0])]] as [$offerId,$id,$invalid]) {
    $thrown = false;
    try { Template::reloadInstanceFromCurrentLibrary($pdo, $offerId, $id, $invalid, [], 42); }
    catch (RuntimeException) { $thrown = true; }
    $assert($thrown, 'Invalid offer/instance/template reference did not fail.');
}
$assert((int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn() === $auditCount, 'Invalid reference reached the write/audit path.');

$paymentBlock = array_replace($block, ['block_code'=>'logistics.payment_terms','library_default_title'=>'']);
Template::reloadInstanceFromCurrentLibrary($pdo, 1, 10, $paymentBlock, [], 43);
$payment = $pdo->query('SELECT * FROM offer_block_instances WHERE id=10')->fetch();
$paymentData = json_decode($payment['data_json'],true);
$assert($payment['content'] === '{offer.payment_terms_content}' && $paymentData['system_content'] === 'customer_payment_terms' && $paymentData['content_mode'] === 'variables' && $paymentData['default_edit_status'] === 'complete', 'Legacy payment terms reload lost its special content semantics.');
$assert($payment['title'] === 'Neue Bibliotheksbezeichnung', 'Empty template title did not fall back to library name.');

// Installations without optional instance columns still support the same action.
foreach (['block_code','group_code','display_number','document_sort_order','structure_area','page_break_before','page_break_after'] as $column) {
    $pdo->query('ALTER TABLE offer_block_instances DROP COLUMN '.$column);
}
Template::reloadInstanceFromCurrentLibrary($pdo, 1, 10, $block, [], 44);
$assert($pdo->query('SELECT updated_by FROM offer_block_instances WHERE id=10')->fetchColumn() === 44, 'Older instance schema no longer supports template reload.');
echo "offer block template service test passed\n";
