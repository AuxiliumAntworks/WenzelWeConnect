<?php
declare(strict_types=1);
namespace App\Auth { final class Auth { public static function requirePermission(string $permission):void {} } }
namespace App\Core { final class Database { public static function pdo():\PDO { return new \PDO('sqlite::memory:'); } } }
namespace App\Services {
    final class TenderSchemaService { public static function schemaEnsure(\PDO $pdo):void {} }
    final class TenderRepository { public static function full(\PDO $pdo,int $id):array {return ['id'=>$id];} }
    final class TenderDocumentService {
        public static function storeDocuments(\PDO $pdo,int $id,string $group,?array $files,string $note):array {
            return ['count'=>1,'errors'=>['Umbenannte_Datei<script>.pdf: '.TenderDocumentContentGuard::DUPLICATE]];
        }
    }
}
namespace {
    function require_login():void {}
    function current_user_id():int {return 7;}
    function csrf_check():void {}
    function e(mixed $value):string {return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
    function page_start(string $title,string $subtitle=''):void {
        echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"></head><body class="wc-design-system"><main class="uk-container w-container"><h1>'.e($title).'</h1>';
    }
    function page_end():void {echo '</main></body></html>';}
    $root=dirname(__DIR__);
    if(($argv[1]??'')==='--fixture'){
        foreach(['app/Views/ViewRenderer.php','app/Http/Controller/AbstractController.php','app/Services/TenderDocumentContentGuard.php','app/Http/Controller/TenderController.php'] as $file)require $root.'/'.$file;
        $_POST=['tender_id'=>1,'document_group'=>'final'];$_FILES=[];
        register_shutdown_function(static fn()=>print('<!-- HTTP '.http_response_code().' -->'));
        (new App\Http\Controller\TenderController())->documentUpload();
    }
    $process=proc_open([PHP_BINARY,__FILE__,'--fixture'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
    $html=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
    if(proc_close($process)!==0||$errors!==''||!str_contains($html,'<!-- HTTP 422 -->')||!str_contains($html,'1 Dokument(e) hochgeladen.')||!str_contains($html,'denselben Dateiinhalt')||!str_contains($html,'role="alert"')||!str_contains($html,'&lt;script&gt;')||str_contains($html,'<script>'))throw new RuntimeException('Legacy upload rejection must show escaped error, saved count and HTTP 422: '.$errors);
    echo "Tender upload error: actual controller, existing warning view, HTTP 422, partial count and escaped filename passed.\n";
}
