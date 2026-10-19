<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{TenantCustomerDocumentMode,PermissionConflict,PermissionFormContext,TenantCustomerRelation,TenantWorkspace,
    TenantOfferCustomerDocumentPage,TenantOfferCustomerDocumentSubmission};
use DomainException;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/** Existing document actions behind the complete document release boundary. */
final class TenantOfferCustomerDocumentActionController extends AbstractController
{
    public function show(): string
    {
        if (!$this->available()) return 'Dokument nicht verfügbar.';
        Auth::requireLogin();
        try {
            $this->ownView();
            if (!in_array($_SERVER['REQUEST_METHOD']??'GET',['GET','HEAD'],true)) throw new InvalidArgumentException('Ungültige Anfrage.');
            $pdo=Database::pdo();\App\Tenancy\TenantCustomerDocumentReadiness::requireReady($pdo);$id=$this->positive($_GET['id']??null);
            $c=\App\Tenancy\TenantCustomerDocumentRequest::read($pdo,$id,$_GET);$offer=$c['offer'];
            $secret=$_SESSION['tenant_permission_form_key']??bin2hex(random_bytes(32));
            $page=(new TenantOfferCustomerDocumentPage($pdo))->data($c['actor'],$c['tenant'],$offer,$id,$c['workspace'],$secret);
            $_SESSION['tenant_permission_form_key']=$secret;
            return $this->render('documents/show',$page);
        } catch (Throwable $error) { return $this->failure($error); }
    }

    public function action(): string
    {
        if (!$this->available()) return 'Dokumentaktion nicht verfügbar.';
        Auth::requireLogin();
        try {
            $this->ownView();
            if (($_SERVER['REQUEST_METHOD']??'GET')!=='POST') throw new InvalidArgumentException('Ungültige Anfrage.');
            \csrf_check();
            $actor=(int)Auth::user()['id'];$secret=$_SESSION['tenant_permission_form_key']??'';
            $pdo=Database::pdo();\App\Tenancy\TenantCustomerDocumentReadiness::requireReady($pdo);
            $input=TenantOfferCustomerDocumentSubmission::input($_POST);
            $id=$this->positive($input['id']??null);
            $secret=$_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));
            $recoveryService=new \App\Tenancy\TenantCustomerDocumentRecovery($pdo);
            $recovery=$recoveryService->context($actor,$id,$input['document_action'],$secret,$input);
            if ($recovery!==null) {
                http_response_code(409);
                if ($input['document_action']==='restore_version') {
                    $data=(new \App\Tenancy\TenantCustomerDocumentPages($pdo))->edit($recovery,$id,[],$secret,[],[],'documents.version.restore');
                    $version=$this->positive($input['version_id']??null);$chosen=null;
                    foreach($data['versions'] as $candidate)if((int)$candidate['id']===$version)$chosen=$candidate;
                    if (!$chosen) throw new DomainException('Dokumentversion nicht verfügbar.');
                    $data['documentRecoveryMessage']=\App\Tenancy\TenantCustomerDocumentRecovery::MESSAGE.' Gewählt: Version '.(int)$chosen['version_number'].'. Verwenden Sie deren vorhandene Aktion „Wiederherstellen“.';
                    $data['documentRecoveryVersionId']=$version;
                    return $this->render('documents/edit',$data);
                }
                return $this->render('documents/show',$recoveryService->action($recovery,$id,$secret,$input));
            }
            if (!is_string($secret) || strlen($secret)<32 || !is_string($input['context']??null) || !is_string($input['signature']??null)) {
                throw new DomainException('Ungültiges Dokumentformular.');
            }
            $f=PermissionFormContext::verify($input['context'],$input['signature'],$secret,$actor);
            if (($f['type']??null)!=='offer_customer_document_action' || !is_int($f['tenant']??null)
                || !is_int($f['subject']??null) || !is_int($f['document']??null) || !is_string($f['workspace']??null)) {
                throw new DomainException('Falscher Dokumentformularbezug.');
            }
            $pdo=Database::pdo();
            $c=TenantCustomerRelation::documentContext($pdo,$f['tenant'],$f['workspace']);
            $result=(new TenantOfferCustomerDocumentSubmission($pdo))->submit($actor,$c['tenant'],$f['subject'],$f['document'],
                $c['workspace'],$secret,$input,substr((string)($_SERVER['REMOTE_ADDR']??''),0,64)?:null,
                substr((string)($_SERVER['HTTP_USER_AGENT']??''),0,1000)?:null);
            $target=$input['document_action']==='restore_version'?'/system/documents/edit?':'/system/documents/show?';
            if (isset($result['delivery_error'])) $_SESSION['document_delivery_error']=['id'=>$f['document'],'message'=>$result['delivery_error']];
            $this->redirect($target.http_build_query(['id'=>$f['document'],'tenant'=>$c['tenant'],
                'action_done'=>$input['document_action']]),303);
        } catch (Throwable $error) { return $this->failure($error); }
    }

    private function available(): bool
    {
        header('Cache-Control: private, no-store, no-cache, must-revalidate');
        if (!TenantCustomerDocumentMode::enabled() || !TenantWorkspace::enabled()) {http_response_code(TenantCustomerDocumentMode::selected()?503:404);return false;}
        return true;
    }

    private function ownView(): void
    {
        if (Auth::isViewAsActive() || Auth::isImpersonating()) throw new DomainException('Dokumentaktionen sind im Ansichtswechsel gesperrt.');
    }

    private function positive(mixed $value): int
    {
        if (!is_string($value) || !preg_match('/^[1-9][0-9]*$/D',$value)
            || ($id=filter_var($value,FILTER_VALIDATE_INT))===false) throw new InvalidArgumentException('Ungültiger Dokumentbezug.');
        return $id;
    }

    private function failure(Throwable $error): string
    {
        if ($error instanceof RuntimeException && $error->getCode()===503) {http_response_code(503);return \e($error->getMessage());}
        if ($error instanceof PermissionConflict) {http_response_code(409);return \e($error->getMessage());}
        if ($error instanceof DomainException || ($error instanceof RuntimeException && $error->getCode()===403)) {
            http_response_code(403);return 'Dokumentaktion nicht verfügbar.';
        }
        if ($error instanceof InvalidArgumentException) {http_response_code(422);return \e($error->getMessage());}
        error_log('Tenant document HTTP failed: '.get_class($error));
        http_response_code(500);return 'Die Dokumentanfrage konnte nicht verarbeitet werden.';
    }
}
