<?php
declare(strict_types=1);

namespace App\Auth {
    final class Auth {
        public static function requirePermission(string $permission): void {
            $GLOBALS['pdf_events'][] = $permission;
            if (!($GLOBALS['input']['allowed'] ?? true)) { http_response_code(403); exit('Forbidden'); }
        }
    }
}
namespace App\Core {
    final class Database {
        public static function pdo(): \PDO { $GLOBALS['pdf_events'][] = 'database'; return new \PdfRequestDatabase(); }
        public static function optionalPdo(): ?\PDO { return new \PdfRequestDatabase(); }
    }
}
namespace App\Http {
    final class OfferModuleAccess {
        public static function requireReady(): void {
            $GLOBALS['pdf_events'][] = 'ready';
            if (!($GLOBALS['input']['ready'] ?? true)) { http_response_code(503); exit('Unavailable'); }
        }
    }
    function header_remove(): void { $GLOBALS['pdf_headers'] = []; }
    function header(string $header): void { $GLOBALS['pdf_headers'][] = $header; }
}
namespace App\Services {
    final class OfferCompanyService {
        public static function assertOfferBlocksAllowed(\PDO $pdo, int $id): void { $GLOBALS['pdf_events'][] = ['offer_access', $id]; }
        public static function letterheadPath(\PDO $pdo, array $offer): ?string { return null; }
    }
    final class SettingsReader {
        public static function offer(?\PDO $pdo, string $key, mixed $default): mixed { return $default; }
    }
    final class OfferPdfDataService {
        public static function rows(\PDO $pdo, int $id, int $actor): array {
            $GLOBALS['pdf_events'][] = ['rows', $id, $actor]; return ['blocks'=>[], 'freight'=>[]];
        }
    }
    final class OfferPdfGenerationService {
        public static function debugStage(int $id, string $stage, float $since): float {
            $GLOBALS['pdf_stages'][] = [$id, $stage]; return microtime(true);
        }
        public static function render(\PDO $pdo, array $offer, array $rows, array $settings, ?string $letterhead, int $actor): string {
            $GLOBALS['pdf_events'][] = ['render', $offer['id'], $actor]; return "%PDF-1.4\nsynthetic regression fixture\n%%EOF";
        }
    }
}
namespace Mpdf { final class Mpdf {} }
namespace {
    final class PdfRequestDatabase extends PDO {
        public function __construct() {}
        public function prepare(string $query, array $options = []): PDOStatement|false {
            $GLOBALS['pdf_events'][] = 'prepare'; return new PdfRequestStatement();
        }
    }
    final class PdfRequestStatement extends PDOStatement {
        public function execute(?array $params = null): bool { $GLOBALS['pdf_params'] = $params; return true; }
        public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed {
            return ($GLOBALS['pdf_params'][':id'] > 0 && ($GLOBALS['input']['exists'] ?? true)) ? ['id'=>$GLOBALS['pdf_params'][':id'], 'offer_number'=>'TEST-695'] : false;
        }
    }
    function require_login(): void {
        $GLOBALS['pdf_events'][] = 'login';
        if (!($GLOBALS['input']['logged_in'] ?? true)) { http_response_code(401); exit('Unauthorized'); }
    }
    function current_user_id(): int { return 42; }

    $input = json_decode((string)file_get_contents('php://stdin'), true, 512, JSON_THROW_ON_ERROR);
    $_GET = $input['get'] ?? [];
    // The original URI may still contain an ID on a server-internal error request.
    $_SERVER['REQUEST_URI'] = '/system/offers/pdf?id=695';
    $_SERVER['REQUEST_TIME_FLOAT'] = microtime(true);
    $pdf_events = $pdf_stages = $pdf_headers = [];
    register_shutdown_function(static function(): void {
        fwrite(STDERR, json_encode(['status'=>http_response_code() ?: 200, 'events'=>$GLOBALS['pdf_events'],
            'stages'=>$GLOBALS['pdf_stages'], 'headers'=>$GLOBALS['pdf_headers'], 'params'=>$GLOBALS['pdf_params'] ?? null], JSON_THROW_ON_ERROR));
    });
    require __DIR__.'/../../app/Http/PdfResponse.php';
    require __DIR__.'/../../app/Services/OfferPdfService.php';
    (new App\Services\OfferPdfService())->streamFromRequest();
}
