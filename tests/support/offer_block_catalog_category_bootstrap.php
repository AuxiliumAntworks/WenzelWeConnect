<?php
declare(strict_types=1);
require_once __DIR__.'/offer_block_ordering_bootstrap.php';
require_once __DIR__.'/offer_block_category_bootstrap.php';

function categoryCatalogPdo(): CategoryTestPdo {
    global $serviceOptionsPdo;
    $pdo = new CategoryTestPdo(); categoryTestSchema($pdo);
    // Keep structure/ordering and their real queries; copy only auxiliary schemas.
    foreach ($serviceOptionsPdo->query("SELECT name,sql FROM sqlite_master WHERE type='table' AND sql IS NOT NULL") as $table) {
        if (!db_table_exists($pdo,$table['name'])) { $pdo->exec($table['sql']); }
    }
    $pdo->exec('CREATE TABLE offer_block_categories (id INTEGER PRIMARY KEY,name TEXT,description TEXT,sort_order INTEGER)');
    $pdo->exec("INSERT INTO offer_block_categories VALUES (1,'Allgemein','',1)");
    foreach (['category_id INTEGER DEFAULT 1','name TEXT DEFAULT "Baustein"','description TEXT DEFAULT ""','default_title TEXT DEFAULT ""','default_content TEXT DEFAULT ""','sort_order INTEGER DEFAULT 100','is_required INTEGER DEFAULT 0','is_repeatable INTEGER DEFAULT 1','default_display_number TEXT DEFAULT ""','default_text_align TEXT DEFAULT "left"','default_page_break_before INTEGER DEFAULT 0','default_page_break_after INTEGER DEFAULT 0','sector_code TEXT DEFAULT "general"'] as $column) {
        $pdo->exec('ALTER TABLE offer_blocks ADD COLUMN '.$column);
    }
    $pdo->exec("INSERT INTO offer_block_groups VALUES (1,'terms','Bedingungen & Größe','',1,1),(2,'freight_costs','Frachtkosten','',2,1),(3,'destinationen','Destinationen <Süd>','',3,1),(4,'freight_spot','Tagespreise','',4,1)");
    categoryTestBlock($pdo,['id'=>10,'code'=>'custom.text.legacy','group_code'=>'freight_costs','config_json'=>'{"editor":"free_text"}','name'=>'Größe & Süd']);
    categoryTestBlock($pdo,['id'=>11,'code'=>'route.destinations','group_code'=>'terms','config_json'=>'{"editor":"free_text"}','name'=>'Destination Österreich']);
    categoryTestBlock($pdo,['id'=>12,'code'=>'freight_costs.spot','group_code'=>'freight_spot','config_json'=>'{"editor":"free_text"}','name'=>'Tagespreise']);
    categoryTestBlock($pdo,['id'=>13,'code'=>'custom.deleted','group_code'=>'terms','config_json'=>'{"editor":"free_text"}','name'=>'Archiviert','deleted_at'=>'2026-09-01','is_active'=>0]);
    (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
    App\Services\OfferStructureService::rules(true);
    return $pdo;
}

// Page-shell and access boundaries are outside the category extraction.
function offer_block_is_deleted(array $block): bool { return !empty($block['deleted_at']); }
function current_user_is_admin(): bool { return false; }
function page_start(string $title, string $subtitle = ''): void { echo '<main><h1>'.e($title).'</h1>'; }
function page_end(): void { echo '</main>'; }
function alert_saved(): void {}
function checked(bool $value): string { return $value ? ' checked' : ''; }

function page_back_action(string $href, string $label="Zurück"): void { $GLOBALS["fixture_back"] = [$href,$label]; }
