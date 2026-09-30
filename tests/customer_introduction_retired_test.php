<?php
declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

// An uninitialized PDO fails on any query: retirement must precede all side effects.
$pdo = new class extends PDO { public function __construct() {} };
try {
    App\Services\CustomerIntroductionService::send(['id'=>1], $pdo, 1, 'Alt', 'Alt');
    throw new LogicException('Retired introduction sender must reject delivery.');
} catch (RuntimeException $error) {
    if ($error->getMessage() !== 'Vorstellungsmails werden ausschließlich über das Newslettersystem versendet.') {
        throw $error;
    }
}
echo "customer introduction retired test passed\n";
