<?php
declare(strict_types=1);

require_once __DIR__.'/offer_block_data_bootstrap.php';

// Real PDO queries, block data, editor detection, structure and canonical numbering.
$serviceOptionsPdo->exec('CREATE TABLE offer_blocks (id INTEGER PRIMARY KEY, name TEXT, code TEXT, block_type TEXT, config_json TEXT, default_title TEXT, default_data_json TEXT, default_text_align TEXT, structure_area_key TEXT)');
$serviceOptionsPdo->exec('CREATE TABLE offer_structure_rules (id INTEGER PRIMARY KEY, area_key TEXT UNIQUE, label TEXT, parent_key TEXT, sort_order INTEGER, numbering_enabled INTEGER, is_superblock INTEGER, is_active INTEGER, created_at TEXT, updated_at TEXT)');
foreach (['block_id INTEGER', 'title TEXT', 'structure_parent_id INTEGER', 'structure_manual_order INTEGER', 'structure_area TEXT'] as $column) {
    $serviceOptionsPdo->query('ALTER TABLE offer_block_instances ADD COLUMN '.$column);
}

function logisticsTestBlock(int $id, string $code, array $data = [], int $parent = 0, int $offerId = 1, ?int $order = null, int $enabled = 1): void {
    $pdo = App\Core\Database::pdo();
    $stmt = $pdo->prepare('INSERT INTO offer_block_instances (id, offer_id, block_code, data_json, structure_parent_id, document_sort_order, sort_order, is_enabled) VALUES (?,?,?,?,?,?,?,?)');
    $stmt->execute([$id, $offerId, $code, json_encode($data, JSON_THROW_ON_ERROR), $parent, $order ?? $id, $order ?? $id, $enabled]);
}

function logisticsTestData(int $id, array $data): void {
    $stmt = App\Core\Database::pdo()->prepare('UPDATE offer_block_instances SET data_json=? WHERE id=?');
    $stmt->execute([json_encode($data, JSON_THROW_ON_ERROR), $id]);
}
