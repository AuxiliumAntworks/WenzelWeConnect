<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\Database;
use App\Services\CustomerDocumentActionText;
use App\Tenancy\{TenantCustomerDocumentReadiness,TenantCustomerDocumentRequest,TenantCustomerDocumentPages,TenantCustomerRelation,TenantCustomerDocumentForm,TenantCustomerDocumentLegacyForm,TenantCustomerDocumentMutation,TenantCustomerDocumentUpload,TenantCustomerDocumentLookup,TenantCustomerDocumentOutput,TenantCustomerDocumentReconciliation,PermissionConflict};
use DomainException;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/** Complete existing document surface; each route delegates to a scoped service. */
final class TenantCustomerDocumentController extends AbstractController
{
    public function index(): string
    {
        try {$this->login();$pdo=Database::pdo();$context=$this->context();return $this->render('documents/index',(new TenantCustomerDocumentPages($pdo))->index($context,$_GET,$this->secret()));}
        catch (Throwable $error) {return $this->failure($error);}
    }
    public function show(): string {return (new TenantOfferCustomerDocumentActionController())->show();}
    public function edit(): string
    {
        $input=[];$context=null;$id=0;
        try {
            $this->login();$pdo=Database::pdo();$post=($_SERVER['REQUEST_METHOD']??'GET')==='POST';
            $id=TenantCustomerDocumentRequest::id(($post?$_POST:$_GET)['id']??0,true);
            if ($post) {
                \csrf_check();$input=$_POST;$actor=(int)Auth::user()['id'];
                if ($id>0 || array_key_exists('context',$input) || array_key_exists('signature',$input)) {
                    $recovery=(new \App\Tenancy\TenantCustomerDocumentRecovery($pdo))->context($actor,$id,'edit',$this->secret(),$input);
                    if ($recovery!==null) {
                        $data=(new TenantCustomerDocumentPages($pdo))->edit($recovery,$id,$_GET,$this->secret(),$input);
                        $data['documentRecoveryMessage']=\App\Tenancy\TenantCustomerDocumentRecovery::MESSAGE;
                        http_response_code(409);return $this->render('documents/edit',$data);
                    }
                }
                if (!array_key_exists('context',$input) && !array_key_exists('signature',$input)) {
                    $f=(new TenantCustomerDocumentLegacyForm($pdo))->context($actor,$id,$input,$_SESSION);$context=$f;
                } else {$f=TenantCustomerDocumentForm::verify($actor,'edit',$this->secret(),$input);$context=TenantCustomerRelation::documentContext($pdo,$f['tenant'],$f['workspace']);}
                $service=new TenantCustomerDocumentMutation($pdo);
                $result=$id?$service->save($actor,$context['tenant'],$id,$f['expected'],$f['request'],$input):$service->create($actor,$context['tenant'],$f['request'],$input);
                $saveAction=(string)($input['save_action']??'save');
                if ($saveAction==='save_internal' && $id>0) $this->redirect('/system/documents/send-internal?'.http_build_query(['id'=>$result['document_id'],'tenant'=>$context['tenant'],'saved'=>1]),303);
                $target=$saveAction==='save_close'?'/system/documents?':'/system/documents/edit?id='.$result['document_id'].'&';
                $this->redirect($target.http_build_query(['tenant'=>$context['tenant'],'saved'=>1]),303);
            }
            $context=$id?TenantCustomerDocumentRequest::read($pdo,$id,$_GET):$this->context();
            return $this->render('documents/edit',(new TenantCustomerDocumentPages($pdo))->edit($context,$id,$_GET,$this->secret()));
        } catch (Throwable $error) {
            if ($context!==null && $input && ($error instanceof InvalidArgumentException || $error instanceof PermissionConflict || $error instanceof RuntimeException)) {
                try {
                    http_response_code($error instanceof PermissionConflict?409:422);
                    return $this->render('documents/edit',(new TenantCustomerDocumentPages(Database::pdo()))->edit($context,$id,$_GET,$this->secret(),$input,[$error instanceof \PDOException?'Die Änderung konnte nicht gespeichert werden. Ihre Eingaben bleiben erhalten.':$error->getMessage()]));
                } catch (Throwable) {}
            }
            return $this->failure($error);
        }
    }
    public function action(): string
    {
        if (($_POST['document_action']??'')!=='reconcile') return (new TenantOfferCustomerDocumentActionController())->action();
        try {
            $this->login();\csrf_check();$pdo=Database::pdo();$actor=(int)Auth::user()['id'];
            $f=TenantCustomerDocumentForm::verify($actor,'reconcile',$this->secret(),$_POST);$c=TenantCustomerRelation::documentContext($pdo,$f['tenant'],$f['workspace']);
            $extra=$f['extra'];if (!is_string($extra['kind']??null) || !is_int($extra['delivery_id']??null)) throw new DomainException('Ungültiger Versandbeleg.');
            $data=(new \App\Tenancy\TenantOfferCustomerDocumentDetail($pdo))->data($actor,$c['tenant'],(int)($extra['offer']??0),$f['document']);
            $text=CustomerDocumentActionText::input($_POST,$data['document']);
            foreach (['resolution','proof','comment'] as $key) if (!is_string($text[$key]??null)) throw new InvalidArgumentException('Unvollständige Versandklärung.');
            (new TenantCustomerDocumentReconciliation($pdo))->resolve($actor,$c['tenant'],$f['document'],$extra['kind'],$extra['delivery_id'],$f['request'],$text['resolution'],$text['proof'],$text['comment'],$f['expected']);
            $this->redirect('/system/documents/show?'.http_build_query(['id'=>$f['document'],'tenant'=>$c['tenant'],'action_done'=>'reconcile']).'#document-delivery-reconciliation',303);
        } catch (Throwable $error) {
            if (isset($f,$c,$extra) && ($error instanceof InvalidArgumentException || $error instanceof RuntimeException)) {
                try {
                    http_response_code($error instanceof PermissionConflict?409:422);
                    $page=(new \App\Tenancy\TenantOfferCustomerDocumentPage(Database::pdo()))->data($actor,$c['tenant'],(int)($extra['offer']??0),$f['document'],$c['workspace'],$this->secret());
                    $page['documentReconciliationErrors']=[$error instanceof \PDOException?'Die Versandklärung konnte nicht gespeichert werden. Ihre Eingaben bleiben erhalten.':$error->getMessage()];
                    $page['documentReconciliationPosted']=['key'=>$extra['kind'].'-'.$extra['delivery_id'],'input'=>$_POST];
                    return $this->render('documents/show',$page);
                } catch (Throwable) {}
            }
            return $this->failure($error);
        }
    }
    public function upload(): string
    {
        $uploaded=[];$customer=0;$offer=0;$context=null;
        try {
            $this->login();\csrf_check();$pdo=Database::pdo();$actor=(int)Auth::user()['id'];
            if (!array_key_exists('context',$_POST) && !array_key_exists('signature',$_POST)) {$f=(new TenantCustomerDocumentLegacyForm($pdo))->context($actor,0,$_POST,$_SESSION);$context=$f;}
            else {$f=TenantCustomerDocumentForm::verify($actor,'upload',$this->secret(),$_POST);$context=TenantCustomerRelation::documentContext($pdo,$f['tenant'],$f['workspace']);}
            $customer=TenantCustomerDocumentRequest::id($_POST['customer_id']??null);$contact=TenantCustomerDocumentRequest::id($_POST['customer_contact_id']??0,true);$offer=TenantCustomerDocumentRequest::id($_POST['offer_id']??0,true);
            $files=$this->files($_FILES['documents']??($_FILES['document']??[]));if (!$files) throw new InvalidArgumentException('Bitte mindestens eine Datei auswählen.');
            $service=new TenantCustomerDocumentUpload($pdo);
            foreach ($files as $index=>$file) $uploaded[]=$service->store($actor,$context['tenant'],$customer,$contact,$offer,substr(hash('sha256',$f['request'].':'.$index),0,32),$file);
            $this->redirect($this->uploadTarget($context['tenant'],$customer,$offer,$uploaded),303);
        } catch (Throwable $error) {
            if ($context!==null) {
                $message=($uploaded?count($uploaded).' Datei(en) wurden hochgeladen. Eine weitere Datei ist fehlgeschlagen. ':'').(!($error instanceof \PDOException) && ($error instanceof InvalidArgumentException || $error instanceof DomainException || $error instanceof RuntimeException)?$error->getMessage():'Upload fehlgeschlagen.');
                $this->redirect($this->uploadTarget($context['tenant'],$customer,$offer,$uploaded,$message),303);
            }
            return $this->failure($error);
        }
    }
    public function offerSearch(): string {return $this->lookup('offer');}
    public function customerSearch(): string {return $this->lookup('customer');}
    public function contactSearch(): string {return $this->lookup('contact');}
    private function lookup(string $kind): string
    {
        try {$this->login();$q=$_GET['q']??'';if (!is_string($q)) throw new InvalidArgumentException('Ungültige Suche.');$items=(new TenantCustomerDocumentLookup(Database::pdo()))->search($this->context(),$kind,$q,TenantCustomerDocumentRequest::id($_GET['customer_id']??0,true));return $this->json(['ok'=>true,'items'=>$items]);}
        catch (Throwable $error) {$status=$error instanceof PermissionConflict?409:($error instanceof DomainException?403:500);return $this->json(['ok'=>false,'items'=>[]],$status);}
    }
    public function download(): ?string {return $this->binary(false);}
    public function pdf(): ?string {return $this->binary(false);}
    public function publicDownload(): ?string {return $this->binary(true);}
    public function publicPortal(): string
    {
        try {$this->headers();$pdo=Database::pdo();TenantCustomerDocumentReadiness::requireReady($pdo);$token=$_GET['token']??null;if (!is_string($token)) throw new DomainException('Ungültiger Link.');$document=(new TenantCustomerDocumentOutput($pdo))->portal($token,(string)($_SERVER['HTTP_HOST']??''));return (new \App\Views\ViewRenderer())->render('documents/public',compact('document'));}
        catch (Throwable $error) {return $this->failure($error,true);}
    }
    private function binary(bool $public): ?string
    {
        try {
            $this->headers();$pdo=Database::pdo();TenantCustomerDocumentReadiness::requireReady($pdo);$service=new TenantCustomerDocumentOutput($pdo);
            if ($public) {$token=$_GET['token']??null;if (!is_string($token)) throw new DomainException('Ungültiger Link.');$output=$service->publicDownload($token,(string)($_SERVER['HTTP_HOST']??''),$_SERVER);}
            else {$this->login();$id=TenantCustomerDocumentRequest::id($_GET['id']??null);$c=TenantCustomerDocumentRequest::read($pdo,$id,$_GET);$output=$service->internal($c['actor'],$c['tenant'],$id);}
            [$filename,$binary,$mime]=$output;$safe=preg_replace('/[^A-Za-z0-9._-]+/','_',$filename)?:'dokument';
            header('Content-Type: '.$mime);header('Content-Length: '.strlen($binary));header('Content-Disposition: '.(!$public&&($_GET['disposition']??'')==='inline'?'inline':'attachment').'; filename="'.$safe.'"; filename*=UTF-8\'\''.rawurlencode($filename));
            if (($_SERVER['REQUEST_METHOD']??'GET')!=='HEAD') echo $binary;return null;
        } catch (Throwable $error) {return $this->failure($error,$public);}
    }
    private function json(array $data,int $status=200): string {http_response_code($status);header('Content-Type: application/json; charset=utf-8');return json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);}
    private function context(): array
    {
        $c=TenantCustomerRelation::documentContext(Database::pdo());
        if (isset($_GET['workspace']) && (!is_string($_GET['workspace']) || !hash_equals($c['workspace'],$_GET['workspace']))) throw new PermissionConflict('Arbeitsmandant wurde gewechselt.');
        return $c;
    }
    private function login(): void
    {
        $this->headers();Auth::requireLogin();if (Auth::isViewAsActive() || Auth::isImpersonating()) throw new DomainException('Dokumentaktionen sind im Ansichtswechsel gesperrt.');TenantCustomerDocumentReadiness::requireReady(Database::pdo());
    }
    private function secret(): string {return $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));}
    private function headers(): void {header('Cache-Control: private, no-store, no-cache, must-revalidate');header('X-Content-Type-Options: nosniff');header('Referrer-Policy: no-referrer');}
    private function failure(Throwable $error,bool $public=false): string
    {
        if ($error instanceof RuntimeException && $error->getCode()===503) {http_response_code(503);return \e($error->getMessage());}
        if ($error instanceof PermissionConflict) {http_response_code(409);return \e($error->getMessage());}
        if ($error instanceof DomainException || ($error instanceof RuntimeException && in_array($error->getCode(),[403,404],true))) {http_response_code($public?404:403);return 'Dokument nicht verfügbar.';}
        if ($error instanceof InvalidArgumentException) {http_response_code(422);return \e($error->getMessage());}
        error_log('Tenant document request failed: '.get_class($error));http_response_code(500);return 'Dokumentanfrage konnte nicht verarbeitet werden.';
    }
    private function files(mixed $files): array
    {
        if (!is_array($files) || !isset($files['name'])) return [];
        if (!is_array($files['name'])) return [$files];$result=[];
        foreach (array_keys($files['name']) as $index) {$row=[];foreach (['name','type','tmp_name','error','size'] as $key) $row[$key]=$files[$key][$index]??($key==='error'?UPLOAD_ERR_NO_FILE:'');$result[]=$row;}return $result;
    }
    private function uploadTarget(int $tenant,int $customer,int $offer,array $ids,?string $error=null): string
    {
        $query=['tenant'=>$tenant]+($error!==null?['document_upload_error'=>$error]:['documents_uploaded'=>count($ids)]);
        if (($_POST['return_to_customer']??'')==='1' && $customer) return '/system/customers/show?'.http_build_query(['id'=>$customer]+$query).'#customer-tab-documents';
        if (($_POST['return_to_offer']??'')==='1' && $offer) return '/system/offers/documents?'.http_build_query(['id'=>$offer]+$query);
        if ($error!==null) return '/system/documents?'.http_build_query(['tenant'=>$tenant,'upload_error'=>$error]);
        return '/system/documents/show?'.http_build_query(['id'=>$ids[0],'tenant'=>$tenant,'uploaded'=>1]);
    }
}
