<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth {
        public static string $denied='';
        public static function user(): array { return ['id' => 2]; }
        public static function requirePermission(string $permission): void {
            if (self::$denied===$permission) throw new \DomainException($permission);
        }
    }
}
namespace App\Core {
    final class Database {
        public static \PDO $db;
        public static int $reads=0;
        public static function pdo(): \PDO { self::$reads++; return self::$db; }
    }
}
namespace App\Http { final class OfferModuleAccess { public static function requireReady(): void {} } }
namespace App\Services { final class SpotPriceRequestSchemaService { public static function schemaEnsure(\PDO $pdo): void {} } }
namespace App\Http\Controller {
    abstract class AbstractController {
        protected function redirect(string $url,int $status=302): never { throw new \LogicException($url,$status); }
    }
}
namespace App\Tenancy { final class OfferReadMode { public static function enabled(): bool { return true; } } final class TenantPriceRequestAccess { public static function requireRequest(\PDO $pdo, int $id, string $action): void {} public static function current(): ?self { return null; } public static function display(string $action): bool { return true; } public static function scope(\PDO $pdo, string $alias = 'spr'): string { return ''; } } final class TenantPriceRequestMail { public static function tenantOf(\PDO $pdo, array|int $request): ?int { return null; } } }
namespace {
    require __DIR__.'/support/price_request_conversation_mail_fake.php';
    require __DIR__.'/../app/Services/PriceRequestConversationNotificationService.php';
    require __DIR__.'/../app/Services/ApplicationUrlService.php';
    require __DIR__.'/../app/Views/ViewRenderer.php';
    require __DIR__.'/../app/Services/PriceRequestConversationService.php';
    require __DIR__.'/../app/Http/Controller/PriceRequestConversationController.php';
    require __DIR__.'/../app/Http/TenantOfferRouteBoundary.php';
    require __DIR__.'/support/price_request_conversation_fixture.php';
    function require_login(): void { if (empty($GLOBALS['loggedIn'])) throw new DomainException('login'); }
    function csrf_check(): void { if (($_POST['_csrf']??'')!=='fixture') throw new DomainException('csrf'); }
    function current_user_id(): int { return 2; }
    function checkConversation(bool $ok,string $message): void { if (!$ok) throw new RuntimeException($message); }
    $pdo=\App\Core\Database::$db=conversationFixture();
    $controller=new \App\Http\Controller\PriceRequestConversationController();
    $_SESSION=[];
    $_POST=['id'=>'18','message'=>'Wann wird geladen?','_csrf'=>'fixture','user_id'=>'1','author_name'=>'Gefälscht'];
    foreach (['login','offers.view','offers.edit','csrf'] as $denied) {
        $GLOBALS['loggedIn']=$denied!=='login'; \App\Auth\Auth::$denied=$denied;
        $_POST['_csrf']=$denied==='csrf'?'bad':'fixture';
        try { $controller->create(); throw new RuntimeException('Missing guard'); }
        catch (DomainException $e) { checkConversation($e->getMessage()===$denied,'Wrong guard'); }
    }
    checkConversation(\App\Core\Database::$reads===0,'Guards precede database');
    \App\Auth\Auth::$denied=''; $_POST['_csrf']='fixture';
    try { $controller->create(); } catch (LogicException $redirect) {
        checkConversation($redirect->getCode()===303 && $redirect->getMessage()==='/system/offers/price-requests/show?id=18#rueckfragen','POST redirect');
    }
    $row=$pdo->query('SELECT * FROM spot_price_request_messages')->fetch(PDO::FETCH_ASSOC);
    checkConversation($row['user_id']===2 && $row['author_name']==='Disposition Test','Author is authenticated user');
    checkConversation($_SESSION['price_request_conversation'][18]===['saved'=>true],'Success flash');
    checkConversation(count(\App\Services\MailDeliveryService::$sent)===1 && \App\Services\MailDeliveryService::$sent[0]['to']==='office@example.test','Saved question notifies creator');
    checkConversation(!str_contains(json_encode(\App\Services\MailDeliveryService::$sent),'Wann wird geladen?'),'Mail excludes question text');
    foreach (['',str_repeat('x',5001),['malformed']] as $invalid) {
        $_POST['message']=$invalid;
        try { $controller->create(); } catch (LogicException) {}
        checkConversation(isset($_SESSION['price_request_conversation'][18]['error']),'Validation error flash');
        checkConversation($_SESSION['price_request_conversation'][18]['message']===(is_string($invalid)?$invalid:''),'Draft retained');
    }
    checkConversation((int)$pdo->query('SELECT COUNT(*) FROM spot_price_request_messages')->fetchColumn()===1,'Invalid posts not saved');
    checkConversation(count(\App\Services\MailDeliveryService::$sent)===1,'Invalid posts do not send mail');
    foreach ([false,true] as $throw) {
        \App\Services\MailDeliveryService::$fail=['office@example.test'];
        \App\Services\MailDeliveryService::$throw=$throw;
        $_POST['message']='Weitere Rückfrage';
        try { $controller->create(); } catch (LogicException) {}
        $flash=$_SESSION['price_request_conversation'][18];
        checkConversation(!empty($flash['saved']) && isset($flash['warning']) && !isset($flash['message'],$flash['error']),'Mail failure preserves saved result without draft for duplicate submission');
    }
    checkConversation((int)$pdo->query('SELECT COUNT(*) FROM spot_price_request_messages')->fetchColumn()===3,'Mail failure must not undo persistence');
    \App\Services\M365SenderService::$fail=true;
    try { $controller->create(); } catch (LogicException) {}
    checkConversation(!empty($_SESSION['price_request_conversation'][18]['saved']) && isset($_SESSION['price_request_conversation'][18]['warning']),'Sender failure preserves saved message with warning');
    checkConversation((int)$pdo->query('SELECT COUNT(*) FROM spot_price_request_messages')->fetchColumn()===4,'Sender error must not undo persistence');
    $_POST['id']='999'; ob_start(); $controller->create(); ob_end_clean();
    checkConversation(http_response_code()===404,'Missing request is 404');
    checkConversation(count(\App\Services\MailDeliveryService::$sent)===3,'Missing request does not send mail');
    // Paket C-II-b2: the route is tenant-ready; access is decided by TenantPriceRequestAccess::requireRequest.
    ob_start(); $allowed=\App\Http\TenantOfferRouteBoundary::enforce('POST','/system/offers/price-requests/messages',true); ob_end_clean();
    checkConversation($allowed,'Tenant-ready route passes the route boundary');
    checkConversation(substr_count((string)file_get_contents(__DIR__.'/../app/Http/Controller/PriceRequestConversationController.php'),"TenantPriceRequestAccess::requireRequest(\$pdo, \$requestId, 'participate')")===2,'Conversation gate missing');
    $routes=file_get_contents(__DIR__.'/../app/Http/routes.php');
    checkConversation(str_contains($routes,"\$router->post('/system/offers/price-requests/messages', [PriceRequestConversationController::class, 'create'], ['offers.view', 'offers.edit'], tenantReady: true);"),'Explicit route permissions and tenant-ready route');
    $GLOBALS['loggedIn']=true; \App\Auth\Auth::$denied='';
    $_POST=['id'=>18,'last_message_id'=>3,'action'=>'complete','_csrf'=>'fixture','user_id'=>1];
    foreach (['login','offers.view','offers.edit','csrf'] as $denied) {
        $GLOBALS['loggedIn']=$denied!=='login'; \App\Auth\Auth::$denied=$denied;
        $_POST['_csrf']=$denied==='csrf'?'bad':'fixture';
        try { $controller->status(); throw new RuntimeException('Missing status guard'); }
        catch (DomainException $e) { checkConversation($e->getMessage()===$denied,'Status guard'); }
    }
    $GLOBALS['loggedIn']=true; \App\Auth\Auth::$denied=''; $_POST['_csrf']='fixture';
    try { $controller->status(); } catch (LogicException) {}
    checkConversation(isset($_SESSION['price_request_conversation'][18]['error']),'Stale form cannot complete');
    $conversation=new \App\Services\PriceRequestConversationService();
    $conversation->add($pdo,18,1,'Antwort');
    $_POST['last_message_id']=(int)$conversation->state($pdo,18,2)['last_message_id'];
    \App\Services\M365SenderService::$fail=false;
    \App\Services\MailDeliveryService::$fail=[];
    \App\Services\MailDeliveryService::$throw=false;
    $mailCount=count(\App\Services\MailDeliveryService::$sent);
    try { $controller->status(); } catch (LogicException $redirect) {
        checkConversation($redirect->getCode()===303,'Status POST redirect');
    }
    checkConversation($_SESSION['price_request_conversation'][18]['status_saved']==='Rückfrage abgeschlossen.','Receiver completion flash');
    checkConversation($conversation->state($pdo,18,2)['status']==='completed','Controller persists completion');
    checkConversation(count(\App\Services\MailDeliveryService::$sent)===$mailCount+1,'Successful completion sends one mail to the other participant');
    try { $controller->status(); } catch (LogicException) {}
    checkConversation(count(\App\Services\MailDeliveryService::$sent)===$mailCount+1,'Repeated completion does not send again');
    $_POST['action']='reopen';
    try { $controller->status(); } catch (LogicException) {}
    checkConversation($conversation->state($pdo,18,2)['status']==='open','Explicit reopening');
    checkConversation(count(\App\Services\MailDeliveryService::$sent)===$mailCount+1,'Reopening does not resend completion notification');
    foreach (['delivery','exception','sender'] as $failure) {
        \App\Services\MailDeliveryService::$fail=['office@example.test'];
        \App\Services\MailDeliveryService::$throw=$failure==='exception';
        \App\Services\M365SenderService::$fail=$failure==='sender';
        $_POST['action']='complete';
        try { $controller->status(); } catch (LogicException) {}
        checkConversation($conversation->state($pdo,18,2)['status']==='completed','Mail failure never undoes completion');
        $flash=$_SESSION['price_request_conversation'][18];
        checkConversation(isset($flash['status_saved'],$flash['warning']) && !isset($flash['error']),'Saved completion with visible mail warning');
        $_POST['action']='reopen';
        try { $controller->status(); } catch (LogicException) {}
    }
    checkConversation(str_contains($routes,"\$router->post('/system/offers/price-requests/conversation-status', [PriceRequestConversationController::class, 'status'], ['offers.view', 'offers.edit'], tenantReady: true);"),'Status route explicitly protected');
    ob_start(); $allowed=\App\Http\TenantOfferRouteBoundary::enforce('POST','/system/offers/price-requests/conversation-status'); ob_end_clean();
    checkConversation(!$allowed,'Status action remains inside tenant boundary');
    echo "Price request conversation controller: login, permissions, CSRF, author, validation, redirect and tenant boundary passed.\n";
}
