<?php
declare(strict_types=1);

namespace App\Auth {
    final class Auth {
        public static function user(): array { return ['id'=>15]; }
        public static function requireLogin(): void {}
        public static function requirePermission(string $permission): void {}
        public static function isViewAsActive(): bool { return false; }
        public static function isImpersonating(): bool { return false; }
    }
}
namespace App\Core {
    final class Database {
        public static \PDO $connection;
        public static function pdo(): \PDO { return self::$connection; }
    }
}
namespace App\Services {
    final class TenderDocumentService {
        public static function storageRoot(): string { return sys_get_temp_dir(); }
    }
}
namespace App\Tenancy {
    // Persistence is covered by tenant_tender_notes_mariadb_test.php. This test
    // exercises the real workspace, signed form context and controller boundary.
    final class TenantTenderNotes {
        public static array $writes=[];
        public function __construct(\PDO $pdo,string $root) {}
        public function save(mixed ...$args): void { self::$writes[]=$args; }
    }
}
namespace App\Http\Controller {
    abstract class AbstractController {
        protected function redirect(string $url,int $status=302): never {
            throw new \LogicException($url,$status);
        }
    }
}
namespace {
    spl_autoload_register(static function(string $class): void {
        if(str_starts_with($class,'App\\'))require dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';
    });
    function e(mixed $value): string { return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8'); }
    function csrf_check(): void {
        if(($_POST['_csrf']??'')!=='synthetic-csrf')throw new DomainException('CSRF');
    }
    function noteContextCheck(bool $condition,string $message): void {
        if(!$condition)throw new RuntimeException($message);
    }
    $_ENV['APP_ENV']='production';
    $_ENV['TENANT_TENDER_WORKFLOWS']='1';
    unset($_SERVER['HTTP_HOST']); // Hostless CLI fixture, never a production database.
    $_GET=[];$_SESSION=[];
    $pdo=App\Core\Database::$connection=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $pdo->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,status TEXT); INSERT INTO users VALUES(15,'active')");
    $pdo->exec("CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT,name TEXT,access_enabled INTEGER); INSERT INTO app_tenants VALUES(1,'wenzel','Wenzel',1)");
    $pdo->exec("CREATE TABLE user_tenant_memberships(user_id INTEGER,tenant_id INTEGER,status TEXT); INSERT INTO user_tenant_memberships VALUES(15,1,'active')");
    $pdo->exec('CREATE TABLE tenant_workspace_releases(tenant_id INTEGER,is_ready INTEGER); INSERT INTO tenant_workspace_releases VALUES(1,1)');
    $pdo->exec('CREATE TABLE roles(id INTEGER PRIMARY KEY,code TEXT,name TEXT); CREATE TABLE user_roles(user_id INTEGER,role_id INTEGER)');

    $context=App\Tenancy\TenantCustomerRelation::tenderContext($pdo);
    noteContextCheck(is_string($context['workspace'])&&strlen($context['workspace'])===32,'Workspace revision must be a string token');
    $controller=new App\Http\Controller\TenantTenderNoteController();
    $_SERVER['REQUEST_METHOD']='POST';
    $revisions=[$context['workspace'],'abcdef0123456789abcdef0123456789ab','00000000000000000000000000000001'];
    foreach($revisions as $revision){
        $_SESSION['tenant_workspace']['revision']=$revision;
        $context=App\Tenancy\TenantCustomerRelation::tenderContext($pdo);
        foreach(['noteCreate'=>0,'noteUpdate'=>7,'noteDelete'=>7] as $action=>$note){
            $expected=$note?str_repeat('a',64):'';
            $fields=App\Http\Controller\TenantTenderNoteController::fields($context['actor'],$context['tenant'],$context['workspace'],125,$note,$expected);
            $verified=App\Tenancy\PermissionFormContext::verify($fields['context'],$fields['signature'],$_SESSION['tenant_permission_form_key'],15);
            noteContextCheck($verified['workspace']===$revision,'Revision changed during signing (including leading zeroes)');
            noteContextCheck($verified['tender']===125&&$verified['subject']===$note&&$verified['expected']===$expected,'Record/version binding changed');
            $_POST=$fields+['_csrf'=>'synthetic-csrf','tender_id'=>'125','note_id'=>(string)$note,'body_html'=>'<p>Test</p>','status_code'=>'note','document_id'=>'','image_ids'=>[]];
            $before=count(App\Tenancy\TenantTenderNotes::$writes);
            try{$controller->{$action}();throw new RuntimeException('Missing successful redirect');}
            catch(LogicException $redirect){noteContextCheck($redirect->getCode()===303,'Unexpected redirect');}
            $writes=App\Tenancy\TenantTenderNotes::$writes;
            noteContextCheck(count($writes)===$before+1&&array_slice($writes[$before],0,5)===[15,1,125,$note,$expected],'Valid form did not reach persistence unchanged');
            noteContextCheck($writes[$before][10]===($action==='noteDelete'),'Delete intent changed');
        }
    }

    // Same tenant selected again: the changed revision must reject every write,
    // including uploads, before reaching persistence or processing a file.
    $_SESSION['tenant_workspace']['revision']=str_repeat('b',32);
    $before=count(App\Tenancy\TenantTenderNotes::$writes);
    foreach(['noteCreate','noteUpdate','noteDelete','noteImageUpload'] as $action){
        http_response_code(200);
        $result=$controller->{$action}();
        noteContextCheck(http_response_code()===409&&str_contains($result,'Arbeitsmandant wurde gewechselt'),'Stale workspace accepted by '.$action);
    }
    noteContextCheck(count(App\Tenancy\TenantTenderNotes::$writes)===$before,'Stale form reached persistence');

    $fields=App\Http\Controller\TenantTenderNoteController::fields(15,1,$_SESSION['tenant_workspace']['revision'],125,0,'');
    $_POST=$fields+['_csrf'=>'synthetic-csrf','tender_id'=>'125'];
    $payload=json_decode(base64_decode($fields['context']),true,512,JSON_THROW_ON_ERROR);
    $payload['workspace']=str_repeat('c',32);
    $_POST['context']=base64_encode(json_encode($payload,JSON_THROW_ON_ERROR));
    http_response_code(200);$controller->noteCreate();
    noteContextCheck(http_response_code()===403,'Tampered revision signature accepted');
    $_POST=$fields+['_csrf'=>'invalid','tender_id'=>'125'];
    http_response_code(200);$controller->noteCreate();
    noteContextCheck(http_response_code()===403,'Invalid CSRF accepted');
    noteContextCheck(count(App\Tenancy\TenantTenderNotes::$writes)===$before,'Invalid form reached persistence');
    echo "Tender note context: real workspace string, signed create/update/delete, leading zeroes, stale workspace/upload, signature and CSRF checks passed.\n";
}
