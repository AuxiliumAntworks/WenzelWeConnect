<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{PermissionConflict,TenantCustomerDocumentInternalMail,TenantCustomerDocumentReadiness,TenantCustomerDocumentRequest};
use DomainException;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/** Nutzerauftrag 26.11.2026: eigene Versandseite „Dokument intern senden“ (Mandantenweg). */
final class TenantCustomerDocumentInternalMailController extends AbstractController
{
    public function index(): string
    {
        $context=null;$id=0;$verified=false;$post=($_SERVER['REQUEST_METHOD']??'GET')==='POST';
        try {
            header('Cache-Control: private, no-store, no-cache, must-revalidate');header('X-Content-Type-Options: nosniff');header('Referrer-Policy: no-referrer');
            Auth::requireLogin();
            if (Auth::isViewAsActive() || Auth::isImpersonating()) throw new DomainException('Dokumentaktionen sind im Ansichtswechsel gesperrt.');
            $pdo=Database::pdo();TenantCustomerDocumentReadiness::requireReady($pdo);
            $id=TenantCustomerDocumentRequest::id(($post?$_POST:$_GET)['id']??null);
            $context=TenantCustomerDocumentRequest::read($pdo,$id,$_GET);
            $service=new TenantCustomerDocumentInternalMail($pdo);
            if ($post) {
                \csrf_check();
                $form=TenantCustomerDocumentInternalMail::verify($context['actor'],$context['tenant'],$id,$context['workspace'],$this->secret(),$_POST);$verified=true;
                $result=$service->send($context['actor'],$context['tenant'],$id,$form['expected'],$form['request'],$_POST);
                $this->redirect('/system/documents/show?'.http_build_query(['id'=>$id,'tenant'=>$context['tenant'],'internal_mail'=>$result['status'],'internal_mail_copy'=>$result['copy']]),303);
            }
            return $this->render('documents/send-internal',$service->page($context['actor'],$context['tenant'],$id,$context['workspace'],$this->secret()));
        } catch (Throwable $error) {
            // Business errors keep the user on the form with all entered values.
            if ($post && $verified && $context!==null && ($error instanceof InvalidArgumentException || $error instanceof PermissionConflict || ($error instanceof DomainException && !str_contains($error->getMessage(),'nicht verfügbar')))) {
                try {
                    http_response_code($error instanceof PermissionConflict?409:422);
                    $input=array_intersect_key($_POST,array_flip(['sender_mailbox_id']));
                    $data=(new TenantCustomerDocumentInternalMail(Database::pdo()))->page($context['actor'],$context['tenant'],$id,$context['workspace'],$this->secret(),$input);
                    return $this->render('documents/send-internal',$data+['mailError'=>$error->getMessage(),'posted'=>$_POST,'fieldErrors'=>self::fieldErrors($error->getMessage())]);
                } catch (Throwable) {}
            }
            return $this->failure($error);
        }
    }

    private static function fieldErrors(string $message): array
    {
        return match(true) {
            str_contains($message,'mindestens einen Empfänger')=>['to_user_ids'=>$message],
            str_contains($message,'Betreff')=>['subject'=>$message],
            str_contains($message,'Nachricht')=>['mail_message'=>$message],
            str_contains($message,'Antwortadresse')=>['reply_to_email'=>$message],
            default=>[],
        };
    }
    private function secret(): string {return $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));}
    private function failure(Throwable $error): string
    {
        if ($error instanceof RuntimeException && $error->getCode()===503) {http_response_code(503);return \e($error->getMessage());}
        if ($error instanceof PermissionConflict) {http_response_code(409);return \e($error->getMessage());}
        if ($error instanceof DomainException || ($error instanceof RuntimeException && in_array($error->getCode(),[403,404],true))) {http_response_code(403);return 'Dokument nicht verfügbar.';}
        if ($error instanceof InvalidArgumentException) {http_response_code(422);return \e($error->getMessage());}
        error_log('Tenant document internal mail failed: '.get_class($error));http_response_code(500);return 'Dokumentversand konnte nicht verarbeitet werden.';
    }
}
