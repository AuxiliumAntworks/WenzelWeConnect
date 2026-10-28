<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Security\Csrf;
use App\Services\{FreightConverterAccess,FreightConverterStore,FreightConverterFiles};
use App\Tenancy\{PermissionConflict,PermissionFormContext};
use DomainException;
use Throwable;

final class FreightConverterController extends AbstractController
{
    private function headers(): void
    {
        header('Cache-Control: no-store, private');header('X-Content-Type-Options: nosniff');
    }
    private function actor(): int {return (int)(Auth::user()['id']??0);}
    private function owner(): int {return max(0,(int)($_GET['owner']??0));}
    public function index(): string
    {
        $this->headers();
        try {
            $context=(new FreightConverterStore(Database::pdo()))->scope($this->actor(),$_SESSION,$this->owner());
            $_SESSION['freight_converter_form_key']??=bin2hex(random_bytes(32));
            $context['signed']=PermissionFormContext::sign(['actor'=>$context['actor'],'tenant'=>$context['tenant'],'owner'=>$context['owner'],'expires'=>time()+43200],$_SESSION['freight_converter_form_key']);
        } catch(DomainException|PermissionConflict $e){http_response_code(403);return htmlspecialchars($e->getMessage(),ENT_QUOTES,'UTF-8');}
        return $this->render('tools/freight-converter',compact('context'));
    }
    public function script(): string
    {
        $this->headers();
        try {(new FreightConverterAccess(Database::pdo()))->context($this->actor(),$_SESSION);}
        catch(DomainException|PermissionConflict){http_response_code(403);header('Content-Type: text/plain; charset=utf-8');return 'Nicht berechtigt.';}
        header('Content-Type: text/javascript; charset=utf-8');
        return 'import {readField as readDocumentTemplateField} from "/assets/admin/freight-converter-mapping.js?v='.hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/freight-converter-mapping.js').'";'."\n".'const DEFAULT_TEMPLATES = '.json_encode(\App\Services\FreightConverterTemplates::defaults(),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE).";\n".(string)file_get_contents(dirname(__DIR__,2).'/Resources/freight-converter/converter.js');
    }
    private function json(callable $callback): string
    {
        $this->headers();header('Content-Type: application/json; charset=utf-8');
        try {return json_encode($callback(),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);}
        catch(Throwable $e){
            $status=$e instanceof PermissionConflict?409:($e instanceof DomainException?403:($e instanceof \InvalidArgumentException||$e instanceof \JsonException?422:503));
            http_response_code($status);
            if($status===503)error_log('Freight converter: '.$e->getMessage());
            return json_encode(['error'=>$status===503?'Speicherung nicht verfügbar. Bitte erneut versuchen; bei Erstinstallation Migration 469 und Serververzeichnis prüfen.':$e->getMessage()],JSON_UNESCAPED_UNICODE);
        }
    }
    private function writeContext(array $signed): array
    {
        if(!Csrf::valid($_SESSION,[], $_SERVER)) throw new DomainException('Formularsitzung ungültig. Bitte neu laden.');
        if(empty($_SESSION['freight_converter_form_key']))throw new DomainException('Formularbezug fehlt.');
        $context=PermissionFormContext::verify((string)($signed['context']??''),(string)($signed['signature']??''),(string)($_SESSION['freight_converter_form_key']??''),$this->actor());
        $live=(new FreightConverterStore(Database::pdo()))->scope($this->actor(),$_SESSION,(int)($context['owner']??0));
        if(($context['tenant']??0)!==$live['tenant'])throw new DomainException('Mandantenbezug ungültig.');
        return $live;
    }
    public function state(): string {return $this->json(fn()=>(new FreightConverterStore(Database::pdo()))->load($this->actor(),$_SESSION,$this->owner()));}
    public function save(): string
    {
        return $this->json(function(){
            $body=file_get_contents('php://input',false,null,0,FreightConverterStore::MAX_BODY+1);
            if(strlen($body)>FreightConverterStore::MAX_BODY)throw new \InvalidArgumentException('Speicherpaket überschreitet 8 MB. Bitte kleinere Exportpakete verwenden.');
            $input=json_decode($body,true,32,JSON_THROW_ON_ERROR);
            if(!is_array($input)||!is_array($input['signed']??null))throw new \InvalidArgumentException('Formularbezug fehlt.');
            $scope=$this->writeContext($input['signed']);
            return (new FreightConverterStore(Database::pdo()))->save($this->actor(),$_SESSION,$scope['owner'],$input);
        });
    }
    public function events(): string {return $this->json(fn()=>(new FreightConverterStore(Database::pdo()))->events($this->actor(),$_SESSION,$this->owner(),max(0,(int)($_GET['before']??0))));}
    public function files(): string {return $this->json(fn()=>(new FreightConverterFiles(Database::pdo()))->listing($this->actor(),$_SESSION,$this->owner(),max(0,(int)($_GET['before']??0))));}
    public function upload(): string
    {
        return $this->json(function(){
            $signed=json_decode((string)($_SERVER['HTTP_X_CONVERTER_CONTEXT']??''),true,8,JSON_THROW_ON_ERROR);
            if(!is_array($signed))throw new \InvalidArgumentException('Formularbezug fehlt.');
            $scope=$this->writeContext($signed);
            if ((int)($_SERVER['CONTENT_LENGTH']??0)>FreightConverterStore::MAX_FILE) throw new \InvalidArgumentException('Je Datei sind maximal 25 MB erlaubt.');
            $input=fopen('php://input','rb');
            try{return (new FreightConverterFiles(Database::pdo()))->upload($this->actor(),$_SESSION,$scope['owner'],rawurldecode((string)($_SERVER['HTTP_X_FILE_NAME']??'')),$input);}
            finally{if(is_resource($input))fclose($input);}
        });
    }
    public function download(): string
    {
        $this->headers();
        try {
            $id=max(0,(int)($_GET['id']??0));
            if(in_array($_GET['kind']??'',['protocol','csv'],true)){
                $body=(new FreightConverterStore(Database::pdo()))->protocol($this->actor(),$_SESSION,$this->owner(),$id,($_GET['kind']??'')==='csv');
                header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="'.(($_GET['kind']??'')==='csv'?'frachtdaten':'exportprotokoll').'-'.$id.'.csv"');return $body;
            }
            $file=(new FreightConverterFiles(Database::pdo()))->file($this->actor(),$_SESSION,$this->owner(),$id);
            header("Content-Security-Policy: default-src 'none'; sandbox");
            header('Content-Type: application/octet-stream');header('Content-Length: '.$file['file_size']);
            header("Content-Disposition: attachment; filename=\"original-".$id."\"; filename*=UTF-8''".rawurlencode($file['original_name']));
            readfile($file['path']);return '';
        }catch(DomainException|PermissionConflict){http_response_code(403);return 'Nicht berechtigt.';}
        catch(Throwable $e){http_response_code(503);error_log('Freight converter download: '.$e->getMessage());return 'Datei derzeit nicht verfügbar.';}
    }
}
