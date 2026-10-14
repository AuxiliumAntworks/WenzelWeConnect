<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth {
        public static bool $viewAs=false;
        public static bool $impersonating=false;
        public static function requireLogin():void {}
        public static function isViewAsActive():bool{return self::$viewAs;}
        public static function isImpersonating():bool{return self::$impersonating;}
        public static function user():array{return ['id'=>7];}
    }
}
namespace App\Core { final class Database { public static function pdo():object{return new \stdClass();} } }
namespace App\Http { final class OfferModuleAccess { public static function requireReady():void {} } }
namespace App\Services { final class OfferCommentService { public static function normalizeForStorage(string $text):string{return trim($text);} } }
namespace App\Tenancy {
    final class OfferReadMode {public static bool $enabled=true;public static function enabled():bool{return self::$enabled;}}
    final class PermissionConflict extends \DomainException {}
    final class TenantCustomerRelation {
        public static bool $conflict=false;
        public static function context(object $pdo):array {
            if(self::$conflict)throw new PermissionConflict('Arbeitsmandant gewechselt.');
            return ['tenant'=>2];
        }
    }
    final class TenantOfferNote {
        public static array $calls=[];
        public function __construct(object $pdo) {}
        public function create(int $actor,int $tenant,int $offer,string $body,?string $ip,?string $agent):int {
            self::$calls[]=compact('actor','tenant','offer','body','ip','agent');return 91;
        }
    }
}
namespace App\Http\Controller {
    final class NoteRedirect extends \RuntimeException {public function __construct(public readonly string $url,public readonly int $status){parent::__construct($url);}}
    abstract class AbstractController {
        protected function redirect(string $url,int $status=302):never{throw new NoteRedirect($url,$status);}
    }
    final class OfferController {public static int $legacy=0;public function noteCreate():void{self::$legacy++;}}
}
namespace {
    function csrf_check():void {if(($_POST['_csrf']??'')!=='valid')throw new \RuntimeException('CSRF');}
    function e(string $text):string{return htmlspecialchars($text,ENT_QUOTES,'UTF-8');}
    require dirname(__DIR__).'/app/Http/Controller/TenantOfferNoteController.php';
    $assert=static function(bool $okay,string $message):void{if(!$okay)throw new \RuntimeException($message);};
    $controller=new \App\Http\Controller\TenantOfferNoteController();
    $_SERVER=['REQUEST_METHOD'=>'POST','REMOTE_ADDR'=>'127.0.0.1','HTTP_USER_AGENT'=>'Test'];
    $_POST=['_csrf'=>'valid','offer_id'=>'12','comment_text'=>' Notiz '];
    try{$controller->create();throw new \RuntimeException('Missing redirect');}
    catch(\App\Http\Controller\NoteRedirect $redirect){$assert($redirect->url==='/system/offers/show?tenant=2&id=12&offer_note_saved=1&note_id=91#offer-comments'&&$redirect->status===302,'Existing note redirect changed');}
    $assert(\App\Tenancy\TenantOfferNote::$calls===[['actor'=>7,'tenant'=>2,'offer'=>12,'body'=>' Notiz ','ip'=>'127.0.0.1','agent'=>'Test']],'Current workspace or note payload lost');
    $_POST['comment_text']='  ';
    try{$controller->create();throw new \RuntimeException('Missing empty-note redirect');}
    catch(\App\Http\Controller\NoteRedirect $redirect){$assert($redirect->url==='/system/offers/show?tenant=2&id=12&offer_note_error=empty#offer-comments','Empty note changed redirect');}
    $_POST['comment_text']=' Notiz ';
    $_POST['extra']='1';$assert($controller->create()==='Nicht unterstützte Formularfelder.'&&http_response_code()===422,'Unknown field accepted');unset($_POST['extra']);
    $_POST['offer_id']='12x';$assert($controller->create()==='Ungültiges Notizformular.'&&http_response_code()===422,'Malformed offer accepted');$_POST['offer_id']='12';
    \App\Tenancy\TenantCustomerRelation::$conflict=true;$assert($controller->create()==='Arbeitsmandant gewechselt.'&&http_response_code()===409,'Changed workspace accepted');\App\Tenancy\TenantCustomerRelation::$conflict=false;
    \App\Auth\Auth::$viewAs=true;$assert($controller->create()==='Notizen sind im Ansichtswechsel gesperrt.'&&http_response_code()===403,'View-as wrote note');\App\Auth\Auth::$viewAs=false;
    $assert(count(\App\Tenancy\TenantOfferNote::$calls)===1,'Denied request wrote note');
    \App\Tenancy\OfferReadMode::$enabled=false;$assert($controller->create()===''&&\App\Http\Controller\OfferController::$legacy===1,'Legacy fallback lost');
    echo "Offer note controller: legacy form, current workspace, redirects, malformed input, conflict, view-as and fallback passed.\n";
}
