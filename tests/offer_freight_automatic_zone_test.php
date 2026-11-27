<?php
declare(strict_types=1);
// Exercise the real request handler. Catalog/storage collaborators are isolated;
// freight_matrix_europallet_storage_test.php covers real model creation/reuse.
namespace App\Core {
    final class DatabaseSchema { public static function cachedTableExists(\PDO $pdo, string $table): bool { return true; } public static function cachedHasColumn(\PDO $pdo, string $table, string $column): bool { return false; } }
}
namespace App\Services {
    function current_user_id(): int { return 1; }
    function redirect(string $url): never { throw new \ZoneImportRedirect($url); }
    final class FreightPalletSchemaService { public static function ensureShortLabel(\PDO $pdo): void {} }
    final class OfferLogisticsContextService { public static function normalizeFreightType(mixed $type, string $fallback): string { return (string)$type; } }
    final class FreightMatrixImportService {
        public static array $calls = [];
        public function createTariffSet(\PDO $pdo, array $validation, array $basis): int { return 1; }
        public function import(\PDO $pdo, int $id, string $raw, bool $replace, bool $create, string $sender): array {
            self::$calls[] = [$replace,$create,$sender,$pdo->inTransaction()];
            // End the isolated request before materializing offer data.
            throw new \RuntimeException('synthetic-storage-boundary');
        }
    }
}
namespace {
    require __DIR__.'/../app/bootstrap.php';
    final class ZoneImportRedirect extends RuntimeException {}
    $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('CREATE TABLE freight_pallet_types (code TEXT, name TEXT, short_label TEXT, is_active INT)');
    $pdo->exec("INSERT INTO freight_pallet_types VALUES ('EUP','Europalette','EUP',1)");
    session_start();
    $post = ['action'=>'import_offer_excel_matrix','excel_matrix_data'=>"AT\tZone 1\nPLZ\t80-85\n1 EUP\t10,50",'freight_type'=>'piece_goods','freight_sender_country'=>'AT','freight_sender_zip'=>'8502','freight_sender_city'=>'Premstätten','freight_load_unit_code'=>'EUP'];
    foreach ([[],['create_missing_zone_model'=>''],['create_missing_zone_model'=>'0'],['create_missing_zone_model'=>'1']] as $legacy) {
        $_POST = $post + $legacy;
        try { (new App\Services\OfferFreightSaveService())->handle($pdo,1,0,0); }
        catch (ZoneImportRedirect $e) {
            parse_str((string)parse_url($e->getMessage(), PHP_URL_QUERY), $query);
            $message = App\Services\OfferFreightImportFeedback::resolve(1, 0, $query['excel_import_error'] ?? '');
            if (!str_contains($message,'synthetic-storage-boundary')) { throw new RuntimeException('Import did not reach storage: '.$e->getMessage()); }
        }
        if ($pdo->inTransaction()) { throw new RuntimeException('Failed import was not rolled back'); }
        if (array_key_exists('create_missing_zone_model',$_SESSION['freight_import_draft_1_0'])) { throw new RuntimeException('Obsolete option retained in draft'); }
        if ($_SESSION['freight_import_draft_1_0']['excel_matrix_data'] !== $post['excel_matrix_data']) { throw new RuntimeException('Draft data lost'); }
    }
    if (App\Services\FreightMatrixImportService::$calls !== array_fill(0,4,[true,true,'AT 8502 Premstätten',true])) { throw new RuntimeException('Automatic model creation not enabled within transaction'); }
    foreach (['excel_matrix_data'=>'invalid','freight_sender_country'=>'','freight_load_unit_code'=>'invalid'] as $field=>$invalid) {
        $_POST = array_replace($post,[$field=>$invalid]);
        try { (new App\Services\OfferFreightSaveService())->handle($pdo,1,0,0); }
        catch (ZoneImportRedirect $e) { if (str_contains($e->getMessage(),'synthetic-storage-boundary')) { throw new RuntimeException('Invalid input reached storage'); } }
    }
    if (count(App\Services\FreightMatrixImportService::$calls)!==4) { throw new RuntimeException('Validation changed'); }
    echo "Automatic zone request: absent/legacy options, transaction, rollback, draft and validation passed\n";
}
