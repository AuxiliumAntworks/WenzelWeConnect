<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth {
        public static bool $allowed=true;
        public static int $checks=0;
        public static function requireLogin(): void {self::$checks++;if(!self::$allowed)throw new \DomainException('login');}
        public static function user(): array {return ['id'=>7];}
    }
}
namespace App\Core { final class Database {public static function pdo(): \PDO {return new \PDO('sqlite::memory:');}} }
namespace App\Services {
    final class TenantImprintService {
        public static int $calls=0;
        public static string $mode='empty';
        public function __construct(\PDO $pdo) {}
        public function current(int $actor,array &$session): ?array {
            self::$calls++;
            if($actor!==7)throw new \RuntimeException('Wrong actor');
            if(self::$mode==='revoked')throw new \DomainException('private');
            if(self::$mode==='broken')throw new \RuntimeException('private database detail');
            return null;
        }
    }
}
namespace {
    require dirname(__DIR__).'/app/Views/ViewRenderer.php';
    require dirname(__DIR__).'/app/Http/Controller/AbstractController.php';
    require dirname(__DIR__).'/app/Http/Controller/ImprintController.php';
    function e($value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
    function page_back_action($href,$label):void{}
    function page_start($title,$subtitle='', $compact=false,$kicker=null):void{}
    function page_end():void{}
    $_SESSION=[];$controller=new App\Http\Controller\ImprintController();
    foreach(['empty'=>200,'revoked'=>403,'broken'=>503] as $mode=>$status){
        App\Services\TenantImprintService::$mode=$mode;http_response_code(200);ob_start();$controller->index();$html=ob_get_clean();
        if(http_response_code()!==$status||str_contains($html,'private'))throw new RuntimeException('Unsafe error response');
        if($mode==='empty'&&!str_contains($html,'Arbeitsmandanten auswählen'))throw new RuntimeException('Missing empty state');
    }
    App\Auth\Auth::$allowed=false;$before=App\Services\TenantImprintService::$calls;
    try{$controller->index();throw new RuntimeException('Login bypass');}catch(DomainException $e){if($e->getMessage()!=='login')throw $e;}
    if(App\Services\TenantImprintService::$calls!==$before)throw new RuntimeException('Read before authentication');
    echo "Imprint controller: login first, empty workspace, revoked access and safe failure response passed.\n";
}
