<?php
declare(strict_types=1);
namespace App\Services {
    final class TenderSchemaService { public static function schemaEnsure(\PDO $pdo): void {} }
    final class TenderRepository {
        public static bool $missing=false;
        public static function full(\PDO $pdo,int $id): array {
            if (self::$missing) { throw new \OutOfBoundsException('Not found'); }
            return ['id'=>$id,'title'=>'Test','category_code'=>null];
        }
    }
    final class TenderPageService {
        public static function form(\PDO $pdo,array $tender,?int $actorId): array {
            return ['tender'=>$tender,'customers'=>[],'customerContacts'=>[],'wenzelContacts'=>[],'users'=>[]];
        }
    }
}
namespace {
require __DIR__.'/support/commercial_status_analysis_bootstrap.php';
require_once __DIR__.'/../app/Helpers/admin.php';
function current_user_id(): int { return 7; }
function csrf_check(): void {}
use App\Http\Controller\TenderController;
use App\Auth\Auth;
$assert=static function(bool $ok,string $message): void { if (!$ok) { throw new RuntimeException($message); } };
Auth::$allowed=['tenders.view','tenders.edit'];
foreach ([null,'','0','abc',[], '-1'] as $id) {
    $_SERVER['REQUEST_METHOD']='GET';$_GET=['id'=>$id];$_POST=[];
    ob_start();(new TenderController())->edit();$html=ob_get_clean();
    $assert(http_response_code()===400 && str_contains($html,'Zur Ausschreibungsübersicht'),'Missing/invalid ID renders 400 instead of throwing');
}
App\Services\TenderRepository::$missing=true;
$_GET=['id'=>'999'];ob_start();(new TenderController())->edit();$html=ob_get_clean();
$assert(http_response_code()===404 && str_contains($html,'nicht gefunden'),'Deleted record returns 404');
App\Services\TenderRepository::$missing=false;
$pdo->exec('PRAGMA query_only=OFF');$pdo->exec('ALTER TABLE tenders DROP COLUMN category_code');$pdo->exec('PRAGMA query_only=ON');
$_SERVER['REQUEST_METHOD']='POST';$_GET=[];$_POST=['id'=>'1','customer_id'=>'1','title'=>'Bearbeitung <Test>','category_code'=>'annual'];
ob_start();(new TenderController())->edit();$html=ob_get_clean();
$assert(http_response_code()===422 && str_contains($html,'332') && str_contains($html,'role="alert"'),'Missing migration shows form error rather than 500');
$assert(str_contains($html,'Bearbeitung &lt;Test&gt;') && str_contains($html,'value="annual" selected'),'Input and chosen category retained');
foreach (['tenders.view','tenders.edit'] as $denied) {
    Auth::$allowed=array_values(array_diff(['tenders.view','tenders.edit'],[$denied]));
    try { (new TenderController())->edit();throw new RuntimeException('Missing authorization'); } catch (RuntimeException $error) { $assert($error->getCode()===403,'Both permissions required'); }
}
echo "tender edit error tests passed\n";
}
