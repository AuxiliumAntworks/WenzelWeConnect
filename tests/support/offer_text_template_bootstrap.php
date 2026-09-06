<?php
declare(strict_types=1);
require_once __DIR__.'/offer_contact_roles_bootstrap.php';

// Real template, alignment, structure and daily-price services share this
// isolated database. Only dialect differences are adapted by ContactTestPdo.
$contactPdo->exec('DELETE FROM offer_block_instances');
$contactPdo->exec('DELETE FROM offer_blocks');
foreach (['updated_by INTEGER','edit_status TEXT'] as $column) {
    $contactPdo->query('ALTER TABLE offer_block_instances ADD COLUMN '.$column);
}
foreach (['updated_by INTEGER','updated_at TEXT','sort_order INTEGER DEFAULT 100','is_active INTEGER DEFAULT 1'] as $column) {
    $contactPdo->query('ALTER TABLE offer_blocks ADD COLUMN '.$column);
}
$contactPdo->exec('CREATE UNIQUE INDEX text_template_instance_id ON offer_block_instances(id)');
$contactPdo->exec('CREATE TABLE offer_text_templates (id INTEGER PRIMARY KEY, block_id INTEGER, title TEXT, freight_type TEXT, content TEXT, text_align TEXT, is_default INTEGER, is_active INTEGER, sort_order INTEGER, created_by INTEGER, updated_by INTEGER, created_at TEXT, updated_at TEXT)');
$contactPdo->exec("INSERT INTO offer_blocks (id,name,code,block_type,group_code,default_data_json,default_text_align,sort_order,is_active) VALUES
    (1,'Einleitung','intro.signature','intro_text','intro','{\"keep\":\"Ä & B\",\"text_align\":\"left\"}','left',10,1),
    (2,'Ansprechpartner','wenzel.contact_persons_placeholder','contact_placeholder','contact_persons','{}','right',20,1),
    (3,'Fracht','freight.ftl','freight_matrix','freight_cost','invalid','left',30,1),
    (45,'Tagespreis','freight.spot','freight_spot','freight_cost','{}','left',40,0)");

function textTemplateTestRow(int $id, ?int $blockId, string $title, string $content, string $freight = 'general', string $align = 'justify', int $default = 0, int $active = 1, int $sort = 100): void {
    $stmt = App\Core\Database::pdo()->prepare('INSERT INTO offer_text_templates (id,block_id,title,content,freight_type,text_align,is_default,is_active,sort_order,created_by,updated_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,1,1,NOW(),NOW())');
    $stmt->execute([$id,$blockId,$title,$content,$freight,$align,$default,$active,$sort]);
}
textTemplateTestRow(1,null,'Einleitung * Standard','Global standard','general','left',1,1,1);
textTemplateTestRow(2,1,' Einleitung * Standard ','Block standard','general','right',0,1,100);
textTemplateTestRow(3,null,'Einleitung * Tagespreis','Daily intro','general','center',1,1,10);
textTemplateTestRow(4,1,'Einleitung * Tagespreis','Inactive daily','general','left',1,0,0);
textTemplateTestRow(5,2,'Road contact','Road content','road','left',1,1,1);
textTemplateTestRow(6,1,'Sea intro','Sea content','sea','left',0,1,30);

function textTemplateTestInstance(int $id, int $offerId, int $blockId, string $code, int $enabled = 1, array $data = []): void {
    $stmt = App\Core\Database::pdo()->prepare('INSERT INTO offer_block_instances (id,offer_id,block_id,block_code,is_enabled,data_json,sort_order,document_sort_order,content,edit_status,updated_by) VALUES (?,?,?,?,?,?,10,10,?,\'open\',1)');
    $stmt->execute([$id,$offerId,$blockId,$code,$enabled,json_encode($data,JSON_THROW_ON_ERROR),'Original '.$id]);
}
textTemplateTestInstance(101,10,1,'intro.signature',1,['keep'=>['unicode'=>'Ä & B'],'text_align'=>'left']);
textTemplateTestInstance(102,10,2,'wenzel.contact_persons_placeholder');
textTemplateTestInstance(103,10,45,'freight.spot');
textTemplateTestInstance(104,10,1,'intro.signature',0);
textTemplateTestInstance(201,11,1,'intro.signature');
textTemplateTestInstance(202,11,3,'freight.ftl');
textTemplateTestInstance(301,12,1,'intro.signature',1,['auto_daily_price_intro_template_applied'=>true,'auto_intro_template_manually_edited'=>true]);
textTemplateTestInstance(302,12,45,'freight.spot');

function textTemplateTestInstanceRow(int $id): array {
    $stmt = App\Core\Database::pdo()->prepare('SELECT * FROM offer_block_instances WHERE id=?');
    $stmt->execute([$id]);
    return $stmt->fetch();
}
