<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\CustomerTenderOriginals;
use App\Tenancy\{TenantCustomerRelation,TenantTenderMode,PermissionFormContext,PermissionConflict};

final class CustomerTenderOriginalController extends AbstractController
{
    public function panel(int $customer, ?int &$count=null): string
    {
        $count=0;
        if (!TenantTenderMode::enabled()||!Auth::can('customers.view')) return '';
        $service=$this->service();if (!$service->ready()) return '';
        try {
            $context=TenantCustomerRelation::tenderContext(Database::pdo());extract($context);
            $service->authorize($actor,$tenant,$customer);
            $documents=$service->listing($actor,$tenant,$customer);$count=count($documents);$canWrite=false;
            if (Auth::can('customers.edit')&&!Auth::isViewAsActive()&&!Auth::isImpersonating()) {
                try {$service->authorize($actor,$tenant,$customer,true);$canWrite=true;} catch (\DomainException) {}
            }
            $forms=[];$uploadFields=[];
            if ($canWrite) {
                $uploadFields=self::fields($context,['type'=>'customer_original_upload','customer'=>$customer]);
                foreach ($documents as $document) $forms[$document['id']]=self::fields($context,['type'=>'customer_original_years','customer'=>$customer,'document'=>(int)$document['id'],'expected'=>(int)$document['revision']]);
            }
            $flash=$_SESSION['customer_original_flash'][$actor.':'.$tenant.':'.$customer]??[];
            unset($_SESSION['customer_original_flash'][$actor.':'.$tenant.':'.$customer]);
            return $this->render('customers/tender-originals',compact('customer','tenant','documents','canWrite','forms','uploadFields','flash'));
        } catch (\DomainException|PermissionConflict $e) {return '';}
        catch (\RuntimeException $e) {if ($e->getCode()===403) return '';throw $e;}
    }
    public function upload(): string {return $this->write('customer_original_upload');}
    public function years(): string {return $this->write('customer_original_years');}
    public function download(): string
    {
        header('Cache-Control: private, no-store');Auth::requireLogin();Auth::requirePermission('customers.view');
        try {
            $context=TenantCustomerRelation::tenderContext(Database::pdo());
            $customer=self::id($_GET['customer_id']??null);$document=self::id($_GET['document_id']??null);
            $file=$this->service()->download($context['actor'],$context['tenant'],$customer,$document);
            header('Content-Type: application/octet-stream');header('X-Content-Type-Options: nosniff');
            header("Content-Disposition: attachment; filename=\"original-".$document."\"; filename*=UTF-8''".rawurlencode($file['name']));
            header('Content-Length: '.strlen($file['bytes']));return $file['bytes'];
        } catch (\Throwable $e) {return self::error($e);}
    }
    private function write(string $type): string
    {
        header('Cache-Control: no-store');Auth::requireLogin();Auth::requirePermission('customers.view');Auth::requirePermission('customers.edit');\csrf_check();
        try {
            if (Auth::isViewAsActive()||Auth::isImpersonating()) throw new \DomainException('In dieser Rollenansicht kann nicht gespeichert werden.');
            $context=TenantCustomerRelation::tenderContext(Database::pdo());$customer=self::id($_GET['customer_id']??null);
            $signed=self::verify($context,$type,$_POST);
            if (($signed['customer']??null)!==$customer) throw new \DomainException('Falscher Kundenbezug.');
            $service=$this->service();if (!$service->ready()) throw new \DomainException('Die Originaldokumentablage ist noch nicht verfügbar.');
            $service->authorize($context['actor'],$context['tenant'],$customer,true);$validContext=true;
            if ($type==='customer_original_upload') $service->upload($context['actor'],$context['tenant'],$customer,$signed['request'],self::files($_FILES['original_files']??null),$_POST['years']??null);
            else {
                if (!is_int($signed['document']??null)||!is_int($signed['expected']??null)) throw new \DomainException('Ungültiger Dokumentbezug.');
                $service->updateYears($context['actor'],$context['tenant'],$customer,$signed['document'],$signed['expected'],$signed['request'],$_POST['years']??null);
            }
            $flash=['success'=>$type==='customer_original_upload'?'Originaldokumente beim Kunden gespeichert.':'Verwendungsjahre gespeichert.'];
        } catch (\Throwable $e) {
            if (empty($validContext)||!($e instanceof \InvalidArgumentException||$e instanceof PermissionConflict)) return self::error($e);
            $flash=['error'=>$e->getMessage(),'years'=>is_string($_POST['years']??null)?mb_substr($_POST['years'],0,1000):'','document'=>$signed['document']??0];
        }
        $_SESSION['customer_original_flash'][$context['actor'].':'.$context['tenant'].':'.$customer]=$flash;
        $this->redirect('/system/customers/show?'.http_build_query(['id'=>$customer,'tenant'=>$context['tenant']]).'#customer-tab-documents',303);
    }
    public static function fields(array $context,array $data): array
    {
        $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));
        return PermissionFormContext::sign($data+['actor'=>$context['actor'],'tenant'=>$context['tenant'],'workspace'=>$context['workspace'],'request'=>bin2hex(random_bytes(16))],$_SESSION['tenant_permission_form_key']);
    }
    public static function verify(array $context,string $type,array $post): array
    {
        if (!is_string($post['context']??null)||!is_string($post['signature']??null)) throw new \InvalidArgumentException('Ungültiges Formular.');
        $signed=PermissionFormContext::verify($post['context'],$post['signature'],$_SESSION['tenant_permission_form_key']??'',$context['actor']);
        if (($signed['type']??null)!==$type||($signed['tenant']??null)!==$context['tenant']||!is_string($signed['request']??null)) throw new \DomainException('Falscher Formularbezug.');
        if (($signed['workspace']??null)!==$context['workspace']) throw new PermissionConflict('Arbeitsmandant wurde gewechselt. Bitte neu laden.');return $signed;
    }
    public static function id(mixed $value): int
    {
        $id=filter_var($value,FILTER_VALIDATE_INT);if (!$id||$id<1) throw new \InvalidArgumentException('Ungültige Datensatz-ID.');return $id;
    }
    private function service(): CustomerTenderOriginals {return new CustomerTenderOriginals(Database::pdo(),dirname(__DIR__,3));}
    public static function files(mixed $upload): array
    {
        if (!is_array($upload)||!is_array($upload['name']??null)||count($upload['name'])>20) throw new \InvalidArgumentException('Bitte 1 bis 20 Dateien auswählen.');
        $files=[];$total=0;
        foreach ($upload['name'] as $i=>$name) {
            $tmp=$upload['tmp_name'][$i]??null;
            if (($upload['error'][$i]??null)!==UPLOAD_ERR_OK||!is_string($name)||!is_string($tmp)||!is_uploaded_file($tmp)) throw new \InvalidArgumentException('Bitte vollständig übertragene Dateien auswählen.');
            $size=filesize($tmp);$total+=$size;
            if ($size===false||$size<1||$total>CustomerTenderOriginals::LIMIT) throw new \InvalidArgumentException('Die Dateien dürfen zusammen maximal 64 MiB groß und nicht leer sein.');
            $bytes=file_get_contents($tmp,false,null,0,CustomerTenderOriginals::LIMIT+1);if (!is_string($bytes)) throw new \InvalidArgumentException('Upload nicht lesbar.');
            $files[]=['name'=>$name,'bytes'=>$bytes];
        }
        return $files;
    }
    public static function error(\Throwable $e): string
    {
        $status=$e instanceof PermissionConflict?409:($e instanceof \DomainException?403:($e instanceof \InvalidArgumentException?422:($e->getCode()===403?403:0)));
        if (!$status) throw $e;http_response_code($status);return \e($e->getMessage());
    }
}
