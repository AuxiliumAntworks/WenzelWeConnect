<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/app/bootstrap.php';
App\Core\Env::load(dirname(__DIR__).'/.env');
try {
    App\Services\CustomerAccessKeyService::key(App\Core\Database::pdo());
    echo "Kundenschlüssel geschützt bzw. ausschließlich aus APP_KEY abgeleitet. Bestehende Codes bleiben unverändert.\n";
} catch (Throwable) {
    fwrite(STDERR,"Schlüsselschutz fehlgeschlagen. APP_KEY und Datenbankzustand prüfen; keine Schlüsselwerte ausgeben.\n");
    exit(1);
}
