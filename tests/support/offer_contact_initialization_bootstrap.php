<?php
declare(strict_types=1);
require_once __DIR__.'/offer_block_instance_bootstrap.php';

function contactInitTestPdo(bool $optionalColumns = true): ContactTestPdo {
    $pdo = instanceTestPdo($optionalColumns);
    $pdo->exec('CREATE TABLE offer_block_categories (id INTEGER PRIMARY KEY,code TEXT)');
    $pdo->exec('CREATE TABLE offer_block_groups (id INTEGER PRIMARY KEY AUTOINCREMENT,code TEXT UNIQUE,name TEXT,description TEXT,sort_order INTEGER,is_active INTEGER,created_at TEXT,updated_at TEXT'
        .($optionalColumns ? ',default_number_prefix TEXT,is_required_offer INTEGER,is_required_pdf INTEGER,is_validation_relevant INTEGER' : '').')');
    $pdo->exec('CREATE TABLE offer_blocks (id INTEGER PRIMARY KEY AUTOINCREMENT,code TEXT UNIQUE,name TEXT,block_type TEXT,default_title TEXT,default_content TEXT,default_data_json TEXT,config_json TEXT,sort_order INTEGER,is_active INTEGER'
        .($optionalColumns ? ',category_id INTEGER,description TEXT,group_code TEXT,default_display_number TEXT,is_required INTEGER,is_repeatable INTEGER,created_at TEXT,updated_at TEXT,default_text_align TEXT,default_page_break_before INTEGER,default_page_break_after INTEGER,sector_code TEXT' : '').')');
    return $pdo;
}

function contactInitTestCatalog(PDO $pdo): void {
    $pdo->exec("INSERT INTO offer_block_categories VALUES (1,'other'),(2,'terms'),(3,'contact')");
    App\Services\OfferContactCatalogService::ensureContactGroup($pdo);
    App\Services\OfferContactCatalogService::ensureBookingPlaceholder($pdo);
    $stmt = $pdo->prepare('INSERT INTO offer_blocks (code,name,block_type,default_title,default_content,default_data_json,config_json,sort_order,is_active) VALUES (?,?,?,?,?,?,?,?,1)');
    foreach (['wenzel.contact_placeholder'=>'Unternehmen ÄÖÜ','wenzel.contact_persons_placeholder'=>'Ansprechpartner Grüße'] as $code=>$name) {
        $stmt->execute([$code,$name,'contact',$name,'','{}','{"editor":"contact_placeholder"}',261]);
    }
}

function contactInitTestTemplate(PDO $pdo, string $code): array {
    $stmt = $pdo->prepare('SELECT * FROM offer_blocks WHERE code=?');
    $stmt->execute([$code]);
    return $stmt->fetch();
}

function contactInitTestInstance(PDO $pdo, string $code, int $offerId = 10, array $data = [], ?int $enabled = 1, ?int $actorId = 7): int {
    $block = contactInitTestTemplate($pdo, $code);
    $block['default_data_json'] = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    App\Services\OfferBlockInstanceService::create($pdo, $block, $offerId, 100, $actorId);
    $id = (int)$pdo->lastInsertId();
    $pdo->prepare('UPDATE offer_block_instances SET is_enabled=? WHERE id=?')->execute([$enabled,$id]);
    return $id;
}

function contactInitTestState(PDO $pdo): array {
    $state = [];
    foreach (['offer_block_categories','offer_block_groups','offer_blocks','offer_block_instances'] as $table) {
        if (db_table_exists($pdo, $table)) { $state[$table] = $pdo->query('SELECT * FROM '.$table.' ORDER BY id')->fetchAll(); }
    }
    return $state;
}
