<?php
declare(strict_types=1);
header('Content-Type: text/html; charset=utf-8');
require __DIR__ . '/../app/bootstrap.php';
use App\Core\Env;
use App\Core\Database;

echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><title>Installationsprüfung</title><style>body{font-family:Arial,sans-serif;margin:40px}.ok{color:green}.bad{color:#b00020}code{background:#eee;padding:2px 4px}</style></head><body>';
echo '<h1>Wenzel Kalkulation – Installationsprüfung</h1>';
function row(string $label, bool $ok, string $hint=''): void { echo '<p><strong>'.htmlspecialchars($label).':</strong> <span class="'.($ok?'ok':'bad').'">'.($ok?'OK':'FEHLER').'</span> '.htmlspecialchars($hint).'</p>'; }
row('PHP-Version >= 8.3', version_compare(PHP_VERSION, '8.3.0', '>='), PHP_VERSION);
row('PDO MySQL geladen', extension_loaded('pdo_mysql'));
row('.env vorhanden', is_file(__DIR__ . '/../.env'), 'Falls nicht: .env.example nach .env kopieren.');
row('Storage branding lesbar', is_dir(__DIR__ . '/../storage/branding'));
try {
    Env::load(__DIR__ . '/../.env');
    $pdo = Database::pdo();
    row('Datenbankverbindung', true, Env::get('DB_DATABASE', ''));
    foreach (['users','roles','permissions','customers','design_settings','branding_assets'] as $table) {
        try { $pdo->query("SELECT 1 FROM `$table` LIMIT 1"); row("Tabelle {$table}", true); }
        catch (Throwable $e) { row("Tabelle {$table}", false, $e->getMessage()); }
    }
} catch (Throwable $e) {
    row('Datenbankverbindung', false, $e->getMessage());
}
echo '<hr><p>Diese Datei nach erfolgreicher Installation löschen: <code>public/install_check.php</code></p>';
echo '</body></html>';
