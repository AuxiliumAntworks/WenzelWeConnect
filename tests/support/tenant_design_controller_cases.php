<?php
declare(strict_types=1);
// HTTP boundary doubles only; the controller, signed contexts and database service are real.
namespace App\Auth {
    final class Auth {
        public static function requireLogin(): void {}
        public static function user(): array {return ['id'=>4];}
        public static function isViewAsActive(): bool {return false;}
        public static function isImpersonating(): bool {return false;}
    }
}
namespace App\Core {
    final class Database {public static function pdo(): \PDO {return $GLOBALS['pdo'];}}
}
namespace App\Admin {
    final class Layout {public static function withDesignPreview(array $values,callable $render): string {return $render();}}
}
namespace App\Http\Controller {
    abstract class AbstractController {
        protected function redirect(string $url,int $code=302): never {throw new \DesignTestRedirect($url);}
        protected function render(string $view,array $data): string {$GLOBALS['designTestPage']=$data;return 'rendered';}
    }
}
namespace {
    final class DesignTestRedirect extends RuntimeException {}
    function csrf_check(): void {if(($_POST['_csrf']??'')!=='synthetic')throw new RuntimeException('csrf');}
    $pdo->exec('INSERT INTO user_roles VALUES(4,1)');
    $_ENV['TENANT_PERMISSION_UI']='1';$_ENV['TENANT_DESIGN_UI']='1';
    $_SESSION=[];$_GET=['scope'=>'2'];$_POST=[];$_SERVER['REQUEST_METHOD']='GET';
    $controller=new App\Http\Controller\TenantDesignController();
    repairAssert($controller->index()==='rendered','Design GET failed');
    $before=$service->load(4,2);
    $_SERVER['REQUEST_METHOD']='POST';
    $_POST=$GLOBALS['designTestPage']['fields']+['_csrf'=>'synthetic','operation'=>'preview'];
    try {$controller->index();throw new LogicException('Preview did not redirect');}
    catch(DesignTestRedirect $e){parse_str(parse_url($e->getMessage(),PHP_URL_QUERY),$draftQuery);}
    repairAssert($service->load(4,2)['version']===$before['version'],'Preview wrote profile');
    $_SERVER['REQUEST_METHOD']='GET';$_GET=$draftQuery;$_POST=[];
    repairAssert($controller->index()==='rendered','Inherited draft could not be opened');
    repairAssert($GLOBALS['designTestPage']['draft']['values']===[],'Disabled inputs became own values');
    $saveFields=$GLOBALS['designTestPage']['fields'];
    $_SERVER['REQUEST_METHOD']='POST';$_POST=$saveFields+['_csrf'=>'synthetic','operation'=>'save','draft'=>$draftQuery['draft']];
    try {$controller->index();throw new LogicException('Save did not redirect');}catch(DesignTestRedirect){}
    repairAssert($service->load(4,2)['own']===[],'Save did not preserve inheritance');
    $_SERVER['REQUEST_METHOD']='GET';$_GET=['scope'=>'2'];$_POST=[];$controller->index();
    $_SERVER['REQUEST_METHOD']='POST';$_POST=$GLOBALS['designTestPage']['fields']+['_csrf'=>'synthetic','operation'=>'preview','values'=>['color_primary'=>'#334455'],'own'=>['color_primary']];
    try {$controller->index();}catch(DesignTestRedirect $e){parse_str(parse_url($e->getMessage(),PHP_URL_QUERY),$draftQuery);}
    $base=$service->load(4,0);$changed=$base['own'];$changed['color_primary']='#556677';
    $service->save(4,0,$base['version'],$changed,'Concurrent base edit');
    $_SERVER['REQUEST_METHOD']='GET';$_GET=$draftQuery;$_POST=[];http_response_code(200);
    $response=$controller->index();
    repairAssert(http_response_code()===409 && str_contains($response,'Grundwert'),'Stale preview silently mixed base revisions');
    $_ENV['TENANT_DESIGN_UI']='0';http_response_code(200);$controller->index();
    repairAssert(http_response_code()===404,'Design activation gate changed');
}
