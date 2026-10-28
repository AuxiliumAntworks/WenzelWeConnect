<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Security\Csrf;
use App\Services\{FreightConverterTemplates,FreightConverterCustomers,FreightConverterCustomerUnavailable};
use App\Tenancy\{PermissionConflict,PermissionFormContext};
use DomainException;
use InvalidArgumentException;
use Throwable;

final class FreightConverterTemplateController extends AbstractController
{
    public function customers(): string
    {
        header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store, private');header('X-Content-Type-Options: nosniff');
        try {
            if(!is_string($_GET['q']??''))throw new InvalidArgumentException('Ungültiger Suchtext.');
            $items=(new FreightConverterCustomers(Database::pdo()))->search((int)(Auth::user()['id']??0),$_SESSION,$_GET['q']??'');
            return json_encode(['items'=>$items],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        } catch(Throwable $e) {
            $status=$e instanceof PermissionConflict?409:($e instanceof DomainException?403:($e instanceof InvalidArgumentException?422:503));http_response_code($status);
            if($status===503)error_log('Freight customer search: '.$e->getMessage());
            return json_encode(['error'=>$status===503?'Kundensuche derzeit nicht verfügbar.':$e->getMessage()],JSON_THROW_ON_ERROR);
        }
    }

    public function index(): string
    {
        header('Cache-Control: no-store, private');header('X-Content-Type-Options: nosniff');
        $actor=(int)(Auth::user()['id']??0);$service=new FreightConverterTemplates(Database::pdo());
        try {$catalog=$service->listing($actor,$_SESSION);}
        catch(DomainException|PermissionConflict $e){http_response_code(403);return htmlspecialchars($e->getMessage(),ENT_QUOTES,'UTF-8');}
        catch(Throwable $e){http_response_code(503);error_log('Freight templates: '.$e->getMessage());return 'Vorlagen derzeit nicht verfügbar.';}
        $id=is_string($_GET['id']??null)?$_GET['id']:'';$selected=null;
        foreach($catalog['templates'] as $template)if($template['id']===$id)$selected=$template;
        if($id!=='' && !$selected){http_response_code(404);return 'Vorlage nicht gefunden.';}
        if(!empty($selected['custom'])){header('Location: /system/tools/freight-converter/templates/document?id='.rawurlencode($id),true,302);return '';}
        $error='';$errors=[];$values=$selected?FreightConverterTemplates::values($selected):[];
        $_SESSION['freight_converter_template_key']??=bin2hex(random_bytes(32));
        $definitionHash=hash_file('sha256',dirname(__DIR__,2).'/Resources/freight-converter/templates.json');
        $signed=$selected?PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$catalog['scope']['tenant'],'template'=>$id,'revision'=>$selected['_revision'],'definition'=>$definitionHash],$_SESSION['freight_converter_template_key']):[];
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
            try {
                if(!$selected || !$catalog['canManage'])throw new DomainException('Keine Berechtigung zur Vorlagenbearbeitung.');
                if(!Csrf::valid($_SESSION,$_POST,$_SERVER))throw new DomainException('Formularsitzung ungültig. Bitte neu laden.');
                $verified=PermissionFormContext::verify((string)($_POST['context']??''),(string)($_POST['signature']??''),$_SESSION['freight_converter_template_key'],$actor);
                if(($verified['tenant']??0)!==$catalog['scope']['tenant'] || ($verified['template']??'')!==$id || ($verified['definition']??'')!==$definitionHash)throw new PermissionConflict('Vorlagenbezug geändert. Bitte neu laden.');
                // Preserve the submitted version after errors; never silently authorize an overwrite.
                $signed=['context'=>(string)$_POST['context'],'signature'=>(string)$_POST['signature']];
                if(!is_array($_POST['values']??null))throw new InvalidArgumentException('Vorlagenwerte fehlen.');
                $values=$_POST['values'];$reset=($_POST['action']??'')==='reset';
                if(!$reset)$errors=$service->validate($selected,$values);
                if(!$reset && ($values['customerId']??'')==='' && is_string($_POST['customer_search']??null) && trim($_POST['customer_search'])!=='')$errors['customerId']='Bitte einen Kunden aus der Trefferliste auswählen oder das Suchfeld leeren.';
                if($errors)throw new InvalidArgumentException('Bitte die markierten Felder korrigieren.');
                $service->save($actor,$_SESSION,$id,(int)($verified['revision']??-1),$values,$reset);
                header('Location: /system/tools/freight-converter/templates?id='.rawurlencode($id).'&saved=1',true,303);return '';
            }catch(Throwable $e){
                if($e instanceof FreightConverterCustomerUnavailable)$errors['customerId']=$e->getMessage();
                $status=$e instanceof PermissionConflict?409:($e instanceof DomainException?403:($e instanceof InvalidArgumentException?422:503));http_response_code($status);
                if($status===503)error_log('Freight templates save: '.$e->getMessage());
                $error=$status===503?'Vorlage konnte nicht gespeichert werden. Bitte Migration 470 und Datenbankverbindung prüfen.':$e->getMessage();
            }
        }
        $selectedCustomer=null;
        if($selected && is_string($values['customerId']??null) && preg_match('/^[1-9]\d{0,17}$/D',$values['customerId'])) {
            $selectedCustomer=(new FreightConverterCustomers(Database::pdo()))->selected($catalog['scope']['tenant'],(int)$values['customerId']);
            if(!$selectedCustomer)$selectedCustomer=['id'=>(int)$values['customerId'],'name'=>'Nicht verfügbarer Kunde','subline'=>'Bitte Zuordnung prüfen oder entfernen.'];
        }
        $customerSearch=$selectedCustomer['name']??(is_string($_POST['customer_search']??null)?mb_substr($_POST['customer_search'],0,200):'');
        return $this->render('tools/freight-converter-templates',compact('catalog','selected','values','signed','error','errors','selectedCustomer','customerSearch'));
    }
}
