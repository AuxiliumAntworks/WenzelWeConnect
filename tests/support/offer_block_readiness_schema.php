<?php
declare(strict_types=1);

// Supply actual tables/columns to the extracted checks; no readiness stubs.
function readinessTestSchema(PDO $pdo, bool $editor = true, bool $templates = true): void {
    foreach (['offer_block_categories','offer_blocks','offer_block_instances','offer_locations','offer_surcharge_types','wenzel_contact_departments','wenzel_contacts','offer_contact_assignments'] as $table) {
        $pdo->exec('CREATE TABLE IF NOT EXISTS '.$table.' (id INTEGER PRIMARY KEY)');
    }
    if ($editor) {
        $pdo->exec('CREATE TABLE IF NOT EXISTS offer_block_groups (id INTEGER PRIMARY KEY)');
        foreach (['offer_blocks'=>['group_code','default_display_number'], 'offer_block_instances'=>['group_code','display_number','document_sort_order','edit_status','required_hint']] as $table=>$columns) {
            $present = array_column($pdo->query('PRAGMA table_info('.$table.')')->fetchAll(),'name');
            foreach ($columns as $column) {
                if (!in_array($column,$present,true)) { $pdo->query('ALTER TABLE '.$table.' ADD COLUMN '.$column.' TEXT'); }
            }
        }
    }
    if ($templates) {
        $pdo->exec('CREATE TABLE IF NOT EXISTS offer_block_template_sets (id INTEGER PRIMARY KEY)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS offer_block_template_items (id INTEGER PRIMARY KEY)');
    }
}
