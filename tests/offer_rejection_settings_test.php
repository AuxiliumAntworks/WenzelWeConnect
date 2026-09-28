<?php
declare(strict_types=1);
namespace App\Http {
    final class OfferModuleAccess { public static function requireReady(): void {} }
}
namespace App\Http\Controller {
function csrf_check(): void { if (($_POST['_csrf'] ?? '') !== 'test') throw new \RuntimeException('csrf'); }
function redirect(string $url): never { throw new \RuntimeException('redirect:'.$url); }
}
namespace {
require __DIR__.'/support/offer_status_bootstrap.php';
function page_start(...$args): void {}
function page_end(): void {}
function alert_saved(): void {}
function checked(bool $value): string { return $value ? ' checked' : ''; }
$pdo=statusFixture();
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$controller=new App\Http\Controller\OfferSettingsController();
$_SERVER['REQUEST_METHOD']='GET';
ob_start();$controller->offerRejectionReasons();$html=ob_get_clean();
trashSame(true,str_contains($html,'Zu teuer'),'Existing reasons rendered');
trashSame(6,substr_count($html,'name="rejection_reason_label[]"'),'Existing reasons plus three new rows');
trashSame(false,str_contains($html,'name="status_key[]"'),'Dedicated page cannot edit statuses');
$before=App\Services\OfferRejectionService::options($pdo,false);
$_SERVER['REQUEST_METHOD']='POST';
$_POST=['rejection_reason_id'=>[1,0],'rejection_reason_label'=>['Preis < Prüfung','Neue Ursache'],'rejection_reason_sort'=>[10,1],'rejection_reason_active'=>[1=>1]];
trashThrows(fn()=>$controller->offerRejectionReasons(),'csrf');
trashSame($before,App\Services\OfferRejectionService::options($pdo,false),'CSRF failure leaves catalog untouched');
$pdo->exec("UPDATE offers SET rejection_reason_id=1,rejection_reason_label='Zu teuer' WHERE id=12");
$offerBefore=trashOffer($pdo,12);
$_POST['_csrf']='test';
trashThrows(fn()=>$controller->offerRejectionReasons(),'redirect:/system/settings/offer-rejection-reasons?saved=1');
trashSame('Neue Ursache',App\Services\OfferRejectionService::options($pdo)[0]['label'],'New active reason appears in selection order');
trashSame([],App\Services\OfferRejectionService::activeReason($pdo,1),'Deactivated reason cannot be selected');
trashSame($offerBefore,trashOffer($pdo,12),'Historical offer unchanged');
trashSame(0,(int)$pdo->query('SELECT COUNT(*) FROM offer_statuses')->fetchColumn(),'Saving reasons does not seed or alter statuses');
$_SERVER['REQUEST_METHOD']='GET';
ob_start();$controller->offerRejectionReasons();$html=ob_get_clean();
trashSame(true,str_contains($html,'Preis &lt; Prüfung'),'Inactive label remains editable and escaped');
$router=require dirname(__DIR__).'/app/Http/routes.php';
$routes=(new ReflectionProperty($router,'routes'))->getValue($router);
foreach (['GET','POST'] as $method) {
    $route=$routes[$method]['/system/settings/offer-rejection-reasons'];
    trashSame($routes[$method]['/system/settings/offer-statuses']['access'],$route['access'],'Same access as status settings');
    trashSame([App\Http\Controller\OfferSettingsController::class,'offerRejectionReasons'],$route['handler'],'Dedicated route handler');
}
echo "Offer rejection settings: render, create, edit, deactivate, CSRF, history and routes passed.\n";
}
