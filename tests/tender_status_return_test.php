<?php
declare(strict_types=1);
namespace App\Core { final class Database {public static function pdo(): object{return new \stdClass();}} }
namespace App\Auth { final class Auth {
    public static function requireLogin():void{}
    public static function requirePermission(string $permission):void{}
    public static function isViewAsActive():bool{return false;}
    public static function isImpersonating():bool{return false;}
} }
namespace App\Tenancy {
    final class TenantTenderMode {public static function enabled():bool{return true;}}
    final class TenantCustomerRelation {public static function tenderContext(object $pdo):array{return ['actor'=>7,'tenant'=>1,'workspace'=>'revision'];}}
    final class TenantTenderWorkspace {public function __construct(object $pdo){} public function requireWrite(int $actor,int $tenant):void{} public static function workflowLocked(string $status):bool{return $status!=='draft';}}
    final class TenantTenderParticipation {public function __construct(object $pdo){} public function version(int $actor,int $tenant,int $id):string{return 'version';}}
    final class TenantTenderStatus {
        public static array $writes=[];
        public static array $manualWrites=[];
        public function __construct(object $pdo){}
        public function options(array $row):array{return ['submitted'=>'Abgegeben','won'=>'Gewonnen'];}
        public function change(mixed ...$args):void{self::$writes[]=$args;}
        public function changeManual(mixed ...$args):void{self::$manualWrites[]=$args;}
    }
}
namespace App\Http\Controller {
    class ReturnRedirect extends \RuntimeException {public function __construct(public string $url,public int $status){parent::__construct('redirect');}}
    abstract class AbstractController {
        protected function render(string $view,array $data):string{return (new \App\Views\ViewRenderer())->render($view,$data);}
        protected function redirect(string $url,int $status=302):never{throw new ReturnRedirect($url,$status);}
    }
}
namespace {
    require dirname(__DIR__).'/vendor/autoload.php';
    function e(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
    function csrf_field():string{return '<input name="_csrf" value="synthetic">';}
    function csrf_check():void{}
    function returnCheck(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
    $_SESSION=['tenant_permission_form_key'=>str_repeat('a',64)];
    $_SERVER['REQUEST_METHOD']='POST';$_GET=['tenant'=>1,'id'=>125,'tab'=>'overview'];
    $controller=new App\Http\Controller\TenantTenderStatusController();
    foreach([true,false,'legacy','manual'] as $mode){
        $html=$controller->form(7,1,'revision',['id'=>125,'status_code'=>$mode==='manual'?'draft':'submitted'],true,$mode===true);
        $dom=new DOMDocument();@$dom->loadHTML($html);$x=new DOMXPath($dom);$_POST=['status_code'=>'won','reason'=>''];
        foreach(['context','signature'] as $key)$_POST[$key]=$x->query('//input[@name="'.$key.'"]')->item(0)->getAttribute('value');
        $signed=App\Tenancy\PermissionFormContext::verify($_POST['context'],$_POST['signature'],$_SESSION['tenant_permission_form_key'],7);
        returnCheck($signed['return']===($mode===true?'overview':'capture'),'Return context not signed');
        if($mode==='legacy'){
            unset($signed['return']);$_POST=array_merge($_POST,App\Tenancy\PermissionFormContext::sign($signed,$_SESSION['tenant_permission_form_key']));
        }
        $_POST['return']='https://example.invalid/'; // An unsigned return must have no effect.
        try{$controller->change();throw new RuntimeException('Missing redirect');}
        catch(App\Http\Controller\ReturnRedirect $redirect){
            parse_str(parse_url($redirect->url,PHP_URL_QUERY),$query);
            returnCheck(parse_url($redirect->url,PHP_URL_PATH)==='/system/tenders/show'&&$redirect->status===303,'Unsafe redirect');
            returnCheck(($query['tab']??null)===($mode===true?'overview':null),'Wrong return destination');
            returnCheck(($query['section']??null)===($mode===true?'status':null)&&$query['saved']==='1','Success/section context missing');
        }
    }
    returnCheck(count(App\Tenancy\TenantTenderStatus::$writes)===3&&count(App\Tenancy\TenantTenderStatus::$manualWrites)===1,'Wrong write service used');
    $_POST['signature']='invalid';returnCheck($controller->change()!==''&&http_response_code()===403,'Invalid signature accepted');
    returnCheck(count(App\Tenancy\TenantTenderStatus::$writes)===3,'Tampered form reached write');
    echo "Status controller: signed overview return, unchanged capture/legacy forms, unsigned return ignored, tampered signature rejected.\n";
}
