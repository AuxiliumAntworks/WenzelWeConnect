<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth { public static bool $allowed = true; public static function requirePermission(string $p): void { if (!self::$allowed || $p !== 'offers.edit') throw new \DomainException('permission'); } }
}
namespace App\Core { final class Database { public static function pdo(): \PDO { return new \PDO('sqlite::memory:'); } } }
namespace App\Services {
    final class OfferLoadingImportContextService { public function load(\PDO $pdo,int $offer,int $block): array { if ($offer!==1 || $block!==2) throw new \RuntimeException('not found',404); return ['catalog'=>['EUR'=>'Europalette'],'addresses'=>[['city'=>'Zeltweg']]]; } }
    final class OfferLoadingImportAiService {
        public const MAX_TEXT_LENGTH=20000;
        public function extract(string $text,array $catalog,array $addresses): array {
            if ($text==='invalid') throw new \InvalidArgumentException('invalid');
            if ($text==='failed') throw new \RuntimeException('safe failure',502);
            if ($catalog!==['EUR'=>'Europalette'] || $addresses!==[['city'=>'Zeltweg']]) throw new \LogicException('Context tampered');
            return ['rows'=>[]];
        }
    }
}
namespace {
    require __DIR__.'/../app/Http/Controller/AbstractController.php';require __DIR__.'/../app/Http/Controller/OfferLoadingImportController.php';
    function require_login(): void { if (empty($GLOBALS['loggedIn'])) throw new DomainException('login'); }
    function csrf_check(): void { if (($_POST['_csrf']??'')!=='fixture') throw new DomainException('csrf'); }
    $controller=new \App\Http\Controller\OfferLoadingImportController();
    $_SESSION=[];$_POST=['text'=>'Text','offer_id'=>'1','block_id'=>'2','_csrf'=>'fixture','customer_id'=>'999','catalog'=>['evil'],'addresses'=>['evil']];
    foreach (['login','permission','csrf'] as $expected) {
        $GLOBALS['loggedIn']=$expected!=='login';\App\Auth\Auth::$allowed=$expected!=='permission';$_POST['_csrf']=$expected==='csrf'?'bad':'fixture';
        try {$controller->extract();throw new LogicException('Guard missing');}catch(DomainException $e){if($e->getMessage()!==$expected)throw $e;}
    }
    $_POST['_csrf']='fixture';
    $result=json_decode($controller->extract(),true);if(!$result['ok'])throw new RuntimeException('Expected success');
    foreach ([['text'=>[]],['offer_id'=>[]],['block_id'=>'-2'],['text'=>str_repeat('x',80001)],['text'=>'invalid']] as $changes) {
        $original=$_POST;$_POST=array_replace($_POST,$changes);$controller->extract();if(http_response_code()!==422)throw new RuntimeException('Validation failed');$_POST=$original;
    }
    $_POST['block_id']='999';$controller->extract();if(http_response_code()!==404)throw new RuntimeException('Context failure');$_POST['block_id']='2';
    $_SESSION['offer_loading_ai_attempts']=array_fill(0,5,time());$controller->extract();if(http_response_code()!==429)throw new RuntimeException('Limit failure');
    $_SESSION['offer_loading_ai_attempts']=array_fill(0,5,time()-61);$_POST['text']='failed';$controller->extract();if(http_response_code()!==502)throw new RuntimeException('Upstream failure');
    echo "Loading AI controller: login, permission, CSRF, validation, server context and rate limit passed.\n";
}
