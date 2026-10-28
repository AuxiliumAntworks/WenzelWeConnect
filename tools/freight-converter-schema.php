<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }

$options = array_slice($argv, 1);
if ($options === ['--help']) {
    echo "Lesende Vorschau: php tools/freight-converter-schema.php\n";
    echo "Begrenzte Ausführung: php tools/freight-converter-schema.php --apply\n";
    echo "Ausschließlich 469, 470 und 471; keine Bestandsänderung, Nachricht oder Aktivierung.\n";
    echo "Fremde Altmigrationen werden weder ausgeführt noch als erledigt markiert.\n";
    exit;
}
if ($options !== [] && $options !== ['--apply']) {
    fwrite(STDERR, "Unbekannte Optionen. Nur --help oder --apply sind zulässig.\n");
    exit(2);
}

// Avoid the web bootstrap and its notification hooks for an operator CLI.
$root = dirname(__DIR__);
if (is_file($root.'/vendor/autoload.php')) { require $root.'/vendor/autoload.php'; }
else {
    spl_autoload_register(static function (string $class) use ($root): void {
        if (str_starts_with($class, 'App\\')) {
            $file = $root.'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
            if (is_file($file)) { require $file; }
        }
    });
}
try {
    \App\Core\Env::load($root.'/.env');
    $pdo = \App\Core\Database::pdo();
    $runner = new \App\Database\MigrationRunner($pdo, $root.'/_database/migrations');
    $apply = $options === ['--apply'];
    if ($apply) {
        $pdo->exec('SET SESSION lock_wait_timeout=5');
        $pdo->exec('SET SESSION innodb_lock_wait_timeout=5');
        $result = $runner->migrateSelected(['469_freight_converter_storage.sql','470_freight_converter_templates.sql','471_freight_converter_document_templates.sql']);
    } else {
        $pdo->exec('SET TRANSACTION READ ONLY');
        $pdo->beginTransaction();
        try {
            $result = $runner->migrateSelected(['469_freight_converter_storage.sql','470_freight_converter_templates.sql','471_freight_converter_document_templates.sql'], true);
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $error;
        }
    }
    echo json_encode(['mode'=>$apply ? 'applied' : 'read_only_preview', 'migrations'=>$result], JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Frachtdaten-Schema abgebrochen: '.$error->getMessage()."\n");
    exit(1);
}
