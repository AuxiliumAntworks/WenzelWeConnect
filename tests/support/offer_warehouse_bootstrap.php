<?php
declare(strict_types=1);

namespace App\Core {
    final class Database { public static function optionalPdo(): ?\PDO { try { return self::pdo(); } catch (\Throwable) { return null; } } public static function pdo(): \PDO { return new class extends \PDO { public function __construct() {} }; } }
}
namespace App\Services {
    final class OfferSettingStore {
        public static function save(\PDO $pdo, string $key, string $value, string $type = 'text', string $label = '', string $description = ''): void {
            $GLOBALS['warehouseTestSettings'][$key] = $value;
            $GLOBALS['warehouseTestWrites'][$key] = compact('value', 'type', 'label', 'description');
        }
    }
}
namespace {
require_once __DIR__.'/../../app/bootstrap.php';
require_once __DIR__.'/settings_reader_stub.php';

// Isolate the existing shared settings store from the production database.
$GLOBALS['warehouseTestSettings'] = [];
$GLOBALS['warehouseTestWrites'] = [];
function offer_setting_value(string $key, string $default = ''): string {
    return $GLOBALS['warehouseTestSettings'][$key] ?? $default;
}
function selected(mixed $a, mixed $b): string { return (string)$a === (string)$b ? ' selected' : ''; }

}
