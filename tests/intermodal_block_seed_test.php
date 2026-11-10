<?php
declare(strict_types=1);
/*
 * Baustein „Intermodale Zustellung“ (intermodal.delivery): Das automatische Anlegen darf einen vorhandenen
 * Baustein nicht mehr überschreiben (Nutzerentscheidung 05.11.2026). Vorher wurde der Baustein bei jedem
 * Aufruf der Bausteinpflege bzw. Terminalauswahl mit festen Werten neu geschrieben, wodurch Vorbelegungen
 * (intermodal_defaults) verloren gingen. Synthetische Daten, SQLite, keine Produktivverbindung.
 */
require __DIR__.'/../app/bootstrap.php';
if (!function_exists('current_user_id')) { function current_user_id(): int { return 7; } }

use App\Services\IntermodalOfferService;

$failures = 0;
function ok(bool $condition, string $message): void { global $failures; if (!$condition) { $failures++; fwrite(STDERR, "FAIL: $message\n"); } }

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec('CREATE TABLE offer_blocks (id INTEGER PRIMARY KEY AUTOINCREMENT, category_id INTEGER NULL, code TEXT UNIQUE, name TEXT, description TEXT,
    block_type TEXT, group_code TEXT, sector_code TEXT, structure_area_key TEXT, default_display_number TEXT, default_title TEXT, default_content TEXT,
    default_text_align TEXT, default_data_json TEXT, config_json TEXT, is_required INTEGER, is_repeatable INTEGER, sort_order INTEGER, is_active INTEGER,
    created_by INTEGER, updated_by INTEGER, created_at TEXT, updated_at TEXT)');

// Fehlt der Baustein, wird er angelegt.
IntermodalOfferService::routeBlockSeed($pdo);
$row = $pdo->query("SELECT * FROM offer_blocks WHERE code='intermodal.delivery'")->fetch();
ok(is_array($row) && $row['name'] === 'Intermodale Zustellung', 'Fehlender Baustein wird angelegt');
ok(is_array($row) && str_contains((string)$row['default_data_json'], 'intermodal_route'), 'Angelegter Baustein mit Intermodal-Editor');

// Vorhandener Baustein mit Bausteinpflege und Vorbelegung bleibt unverändert.
$custom = json_encode(['editor'=>'intermodal_route','intermodal'=>['title'=>'Intermodale Zustellung'],
    'intermodal_defaults'=>['load_securing'=>'Gurte je Lademittel','special_notes'=>'Wochenendzustellung']], JSON_UNESCAPED_UNICODE);
$pdo->prepare("UPDATE offer_blocks SET name='Intermodal angepasst', default_data_json=:d, sort_order=5, is_active=0, created_at='2026-01-01 00:00:00', updated_at='2026-01-02 00:00:00' WHERE code='intermodal.delivery'")
    ->execute([':d'=>$custom]);
$before = $pdo->query("SELECT * FROM offer_blocks WHERE code='intermodal.delivery'")->fetch();
IntermodalOfferService::routeBlockSeed($pdo);
IntermodalOfferService::routeBlockSeed($pdo);
$after = $pdo->query("SELECT * FROM offer_blocks WHERE code='intermodal.delivery'")->fetch();
ok($after === $before, 'Vorhandener Baustein wird nicht überschrieben (Name, Vorbelegung, Sortierung, Aktiv, Zeitstempel)');
ok((int)$pdo->query("SELECT COUNT(*) FROM offer_blocks WHERE code='intermodal.delivery'")->fetchColumn() === 1, 'Kein doppelter Baustein');

if ($failures > 0) { fwrite(STDERR, "$failures Fehler\n"); exit(1); }
echo "intermodal block seed tests passed\n";
