<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Security\Csrf;
use App\Services\{FreightConverterAccess,FreightConverterTemplates,FreightConverterDocumentTemplates,FreightConverterFiles,FreightConverterCustomers,FreightConverterCustomerUnavailable,FreightConverterStore};
use App\Tenancy\{PermissionFormContext,PermissionConflict};
use DomainException;
use InvalidArgumentException;
use Throwable;

final class FreightConverterDocumentTemplateController extends AbstractController
{
    private function actor(): int {return (int)(Auth::user()['id']??0);}
    private function headers(): void {header('Cache-Control: no-store, private');header('X-Content-Type-Options: nosniff');}
    private function scope(): array {return (new FreightConverterAccess(Database::pdo()))->context($this->actor(),$_SESSION);}
    private function verified(array $signed): array
    {
        if(!Csrf::valid($_SESSION,[],$_SERVER)||empty($_SESSION['freight_document_key']))throw new DomainException('Formularsitzung ungültig. Bitte neu laden.');
        $context=PermissionFormContext::verify((string)($signed['context']??''),(string)($signed['signature']??''),$_SESSION['freight_document_key'],$this->actor());
        $scope=$this->scope();
        if(($context['tenant']??0)!==$scope['tenant']||!(new FreightConverterTemplates(Database::pdo()))->canManage($scope))throw new DomainException('Keine Berechtigung zur Vorlagenbearbeitung.');
        return $context;
    }
    private function json(callable $fn): string
    {
        $this->headers();header('Content-Type: application/json; charset=utf-8');
        try {return json_encode($fn(),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);}
        catch(Throwable $e){$status=$e instanceof PermissionConflict?409:($e instanceof DomainException?403:($e instanceof InvalidArgumentException||$e instanceof \JsonException?422:503));http_response_code($status);if($status===503)error_log('Freight document template: '.$e->getMessage());return json_encode(['error'=>$status===503?'Dokumentvorlagen derzeit nicht verfügbar. Bitte Migration 471 und Serverablage prüfen.':$e->getMessage(),'errors'=>$e instanceof FreightConverterCustomerUnavailable?['customerId'=>$e->getMessage()]:[]],JSON_THROW_ON_ERROR);}
    }
    public function index(): string
    {
        $this->headers();
        try {
            $scope=$this->scope();$service=new FreightConverterDocumentTemplates(Database::pdo());$canManage=(new FreightConverterTemplates(Database::pdo()))->canManage($scope);
            $id=is_string($_GET['id']??null)?$_GET['id']:'';$definition=FreightConverterDocumentTemplates::empty();$revision=0;
            if($id!==''){$found=false;foreach($service->effective($scope['tenant']) as $t)if($t['id']===$id){$definition=array_intersect_key($t,$definition);$revision=$t['_revision'];$found=true;}if(!$found){http_response_code(404);return 'Vorlage nicht gefunden.';}}
            elseif(!$canManage)throw new DomainException('Keine Berechtigung zur Vorlagenerstellung.');
            $id=$id?:'document-'.bin2hex(random_bytes(16));
            $_SESSION['freight_document_key']??=bin2hex(random_bytes(32));
            $signed=PermissionFormContext::sign(['actor'=>$this->actor(),'tenant'=>$scope['tenant'],'template'=>$id,'revision'=>$revision],$_SESSION['freight_document_key']);
            $customer=$definition['customerId']!==''?(new FreightConverterCustomers(Database::pdo()))->selected($scope['tenant'],(int)$definition['customerId']):null;
            if(!$customer&&$definition['customerId']!=='')$customer=['id'=>$definition['customerId'],'name'=>'Nicht verfügbarer Kunde','subline'=>'Bitte Zuordnung prüfen oder entfernen.'];
            $ready=$service->ready();
            return $this->render('tools/freight-converter-document-template',compact('definition','revision','signed','customer','canManage','ready'));
        }catch(DomainException|PermissionConflict $e){http_response_code(403);return htmlspecialchars($e->getMessage(),ENT_QUOTES,'UTF-8');}
        catch(Throwable $e){http_response_code(503);error_log('Freight document form: '.$e->getMessage());return 'Dokumentvorlagen derzeit nicht verfügbar.';}
    }
    public function upload(): string
    {
        return $this->json(function(): array {
            $this->verified(json_decode((string)($_SERVER['HTTP_X_CONVERTER_CONTEXT']??''),true,8,JSON_THROW_ON_ERROR));
            $name=rawurldecode((string)($_SERVER['HTTP_X_FILE_NAME']??''));
            if(!preg_match('/\.(pdf|xlsx|xls|xlsm|csv|tsv)$/iD',$name))throw new InvalidArgumentException('Bitte ein PDF oder eine Excel-/CSV-Tabelle wählen.');
            if((int)($_SERVER['CONTENT_LENGTH']??0)>FreightConverterStore::MAX_FILE)throw new InvalidArgumentException('Je Datei sind maximal 25 MB erlaubt.');
            $input=fopen('php://input','rb');try{return (new FreightConverterFiles(Database::pdo()))->upload($this->actor(),$_SESSION,$this->actor(),$name,$input);}finally{if(is_resource($input))fclose($input);}
        });
    }
    public function save(): string
    {
        return $this->json(function(): array {
            $body=file_get_contents('php://input',false,null,0,65537);if(strlen($body)>65536)throw new InvalidArgumentException('Vorlagenpaket zu groß.');
            $input=json_decode($body,true,16,JSON_THROW_ON_ERROR);$context=$this->verified(is_array($input['signed']??null)?$input['signed']:[]);
            $definition=$input['definition']??null;$errors=FreightConverterDocumentTemplates::errors($definition);
            if(!empty($input['customerSearch'])&&empty($definition['customerId']))$errors['customerId']='Bitte einen Kunden aus der Trefferliste auswählen oder das Suchfeld leeren.';
            if($errors){http_response_code(422);return ['error'=>'Bitte die markierten Felder korrigieren.','errors'=>$errors];}
            (new FreightConverterDocumentTemplates(Database::pdo()))->save($this->actor(),$_SESSION,$context['tenant'],$context['template'],$context['revision'],$definition,(int)($input['sourceId']??0));
            return ['url'=>'/system/tools/freight-converter/templates/document?id='.rawurlencode($context['template']).'&saved=1'];
        });
    }
}
