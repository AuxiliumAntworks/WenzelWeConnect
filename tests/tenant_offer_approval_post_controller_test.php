<?php
declare(strict_types=1);

namespace App\Auth {
    final class Auth {
        public static function requireLogin():void {}
        public static function requirePermission(string $permission):void {$GLOBALS['permission']=$permission;}
        public static function isViewAsActive():bool {return false;}
        public static function isImpersonating():bool {return false;}
    }
}
namespace App\Core {final class Database {public static function pdo():\PDO{return new \PDO('sqlite::memory:');}}}
namespace App\Tenancy {
    final class OfferReadMode {public static function enabled():bool{return true;}}
    final class TenantCustomerRelation {public static function context(\PDO $pdo):array{return ['actor'=>11,'tenant'=>7,'workspace'=>'workspace'];}}
    final class TenantOfferAccess {
        public function __construct(\PDO $pdo){}
        public function offer(int $actor,int $tenant,int $id,string $operation):array{return ['id'=>$id];}
    }
    final class TenantOfferApprovalWorkflow {
        public function __construct(\PDO $pdo,string $root){}
        public function execute(int $actor,int $tenant,int $id,string $action,string $expected,string $request,array $input):string {
            $GLOBALS['workflow_calls'][]=compact('actor','tenant','id','action','expected','request','input');
            return $GLOBALS['outcome'];
        }
        public function notificationStatus():string{return $GLOBALS['notification'];}
        public function archiveStatus():string{return $GLOBALS['archive_status']??'archived';}
    }
}
namespace App\Http\Controller {
    final class CapturedRedirect extends \Exception {public function __construct(public string $url,public int $status){parent::__construct('redirect');}}
    abstract class AbstractController {
        protected function redirect(string $url,int $status=302):never {throw new CapturedRedirect($url,$status);}
        protected function render(string $view,array $data):string {throw new \LogicException('POST rendered a GET view');}
    }
}
namespace {
    function e(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
    function csrf_check():void {if(!empty($GLOBALS['bad_csrf']))throw new \DomainException('CSRF');}
    require __DIR__.'/../app/Tenancy/PermissionConflict.php';
    require __DIR__.'/../app/Tenancy/PermissionFormContext.php';
    require __DIR__.'/../app/Tenancy/TenantOfferApprovalResult.php';
    require __DIR__.'/../app/Http/Controller/TenantOfferOperationController.php';
    $controller=new App\Http\Controller\TenantOfferOperationController();
    $_SERVER['REQUEST_METHOD']='POST';$_GET=['id'=>'42','tenant'=>'7'];$_SESSION=['tenant_permission_form_key'=>'synthetic-secret'];
    $context=['actor'=>11,'tenant'=>7,'subject'=>42,'type'=>'offer_operation','action'=>'approval.request','workspace'=>'workspace','request'=>str_repeat('a',32),'expected'=>str_repeat('b',64)];
    foreach(['requested'=>'request','partial'=>'approve','approved'=>'approve','rejected'=>'reject'] as $outcome=>$action){
        foreach(['sent','none','uncertain','skipped'] as $notification){
            $GLOBALS['outcome']=$outcome;$GLOBALS['notification']=$notification;$GLOBALS['workflow_calls']=[];
            $_POST=App\Tenancy\PermissionFormContext::sign(array_replace($context,['action'=>'approval.'.$action]),'synthetic-secret')+['offer_id'=>'42','approval_note'=>'Preserved input'];
            try{$controller->$action();throw new \LogicException('Missing redirect');}
            catch(App\Http\Controller\CapturedRedirect $redirect){
                if($redirect->status!==303 || $redirect->url!==App\Tenancy\TenantOfferApprovalResult::redirect(42,7,$outcome,$notification))throw new \RuntimeException('Wrong POST redirect');
            }
            $calls=$GLOBALS['workflow_calls'];
            if(count($calls)!==1 || $calls[0]['actor']!==11 || $calls[0]['tenant']!==7 || $calls[0]['id']!==42 || $calls[0]['action']!==$action || $calls[0]['input']!==$_POST || $GLOBALS['permission']!=='offers.edit')throw new \RuntimeException('Workflow or existing outer protection changed');
        }
    }
    $GLOBALS['outcome']='approved';$GLOBALS['notification']='sent';$GLOBALS['archive_status']='failed';
    $_POST=App\Tenancy\PermissionFormContext::sign(array_replace($context,['action'=>'approval.approve']),'synthetic-secret');
    try{$controller->approve();throw new \LogicException('Missing historical redirect');}catch(App\Http\Controller\CapturedRedirect $redirect){
        parse_str((string)parse_url($redirect->url,PHP_URL_QUERY),$query);
        if(!isset($query['approval_approved'],$query['pdf_archive_error'])||isset($query['pdf_archived']))throw new \RuntimeException('Committed historical approval/archive error not preserved');
    }
    unset($GLOBALS['archive_status']);
    foreach(['tenant'=>8,'subject'=>43,'action'=>'approval.reject','workspace'=>'other','type'=>'other'] as $field=>$value){
        $_POST=App\Tenancy\PermissionFormContext::sign(array_replace($context,[$field=>$value]),'synthetic-secret');
        $GLOBALS['workflow_calls']=[];http_response_code(200);$controller->request();
        if($GLOBALS['workflow_calls']!==[] || !in_array(http_response_code(),[403,409],true))throw new \RuntimeException('Mismatched form reached workflow: '.$field);
    }
    $_POST=App\Tenancy\PermissionFormContext::sign($context,'synthetic-secret');$_POST['signature']='invalid';
    $GLOBALS['workflow_calls']=[];http_response_code(200);$controller->request();
    if($GLOBALS['workflow_calls']!==[] || http_response_code()!==403)throw new \RuntimeException('Invalid signature reached workflow');
    $_POST=App\Tenancy\PermissionFormContext::sign($context,'synthetic-secret');$GLOBALS['bad_csrf']=true;
    $GLOBALS['workflow_calls']=[];http_response_code(200);$controller->request();
    if($GLOBALS['workflow_calls']!==[] || http_response_code()!==403)throw new \RuntimeException('CSRF bypass');
    echo "PASS: 16 real-controller POST redirects, scoped signed form forwarding, retained outer permission, CSRF/signature/context rejection before workflow.\n";
}
