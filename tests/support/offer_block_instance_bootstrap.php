<?php
declare(strict_types=1);
require_once __DIR__.'/offer_pdf_generation_bootstrap.php';

function instanceTestPdo(bool $optionalColumns = true): ContactTestPdo {
    $pdo = new ContactTestPdo();
    $optional = $optionalColumns ? ',structure_area TEXT,group_code TEXT,sector_code TEXT,display_number TEXT,document_sort_order INTEGER,edit_status TEXT,page_break_before INTEGER,page_break_after INTEGER' : '';
    $pdo->exec('CREATE TABLE offer_block_instances (id INTEGER PRIMARY KEY AUTOINCREMENT,offer_id INTEGER,block_id INTEGER,block_code TEXT,title TEXT,content TEXT,data_json TEXT,page_hint TEXT,sort_order INTEGER,is_enabled INTEGER,created_by INTEGER,updated_by INTEGER,created_at TEXT,updated_at TEXT'.$optional.')');
    return $pdo;
}
function instanceTestTemplate(array $extra = [], array $data = []): array {
    return $extra + ['id'=>5,'code'=>'custom.text','name'=>'Größe & Grüße','block_type'=>'text',
        'default_title'=>'','default_content'=>'<p>Grüße aus Österreich</p>',
        'default_data_json'=>json_encode($data,JSON_UNESCAPED_UNICODE),'config_json'=>'{"editor":"free_text"}',
        'default_text_align'=>'right','default_page_break_before'=>1,'default_page_break_after'=>0,
        'sort_order'=>345,'default_display_number'=>'2.3','structure_area_key'=>'general',
        'group_code'=>'general','sector_code'=>'logistics'];
}
function instanceTestRows(PDO $pdo): array {
    return $pdo->query('SELECT * FROM offer_block_instances ORDER BY id')->fetchAll();
}
