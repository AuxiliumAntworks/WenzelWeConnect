<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\AddressMapService;
use App\Services\AddressMapSnapshotService;
use App\Services\AddressMapPdfService;
use App\Services\AddressMapImageService;
use App\Services\CustomerLiveSearchService;
use App\Services\PostalMapService;
use App\Services\RouteAddressService;
use DomainException;
use Throwable;

final class AddressMapController extends AbstractController
{
    public function index(): string
    {
        return \App\Http\CustomerLookupResponse::run(fn(): string => $this->indexResponse(), null);
    }

    private function indexResponse(): string
    {
        \require_login();Auth::requirePermission('customers.view');
        $countries=RouteAddressService::countryOptions(Database::pdo())+AddressMapService::countryNames()+['US'=>'Vereinigte Staaten','CA'=>'Kanada'];asort($countries,SORT_NATURAL|SORT_FLAG_CASE);
        // Nutzerentscheidung D2 (26.11.2026): im Mandantenweg speichern nach Mandantenrecht „Karten speichern“.
        $tenant=$this->tenant();
        $canSave=Auth::can('customers.edit') && ($tenant===null || $this->allowed($tenant,'action.address_map.save'));
        return $this->render('tools/address-map',['canSave'=>$canSave,'storageReady'=>AddressMapSnapshotService::ready(Database::pdo()),'countries'=>$countries,'tileUrl'=>\App\Services\IntermodalRoutingService::osmTileUrl(),'selectedCustomer'=>(new CustomerLiveSearchService())->selected(Database::pdo(),(int)($_GET['customer_id']??0))]);
    }
    public function customers(): string
    {
        return \App\Http\CustomerLookupResponse::run(fn(): string => $this->customersResponse(), ['items'=>[]]);
    }

    private function customersResponse(): string
    {
        \require_login();Auth::requirePermission('customers.view');
        return $this->json(['items'=>(new CustomerLiveSearchService())->search(Database::pdo(),mb_substr($this->input($_GET,'q'),0,200))]);
    }
    public function prepare(): string
    {
        \require_login();Auth::requirePermission('customers.view');\csrf_check();
        try{
            $service=new AddressMapService();
            $tenant=$this->input($_POST,'source')==='customer'?$this->tenant():null;
            $rows=$this->input($_POST,'source')==='customer'?($tenant!==null?$this->reader()->customerRows($tenant['actor'],$tenant['tenant'],(int)($_POST['customer_id']??0)):$service->customer(Database::pdo(),(int)($_POST['customer_id']??0))):$service->parse($this->input($_POST,'list'),$this->input($_POST,'country','AT'));
            return $this->json(['rows'=>$rows,'source'=>$this->input($_POST,'source')==='customer'?AddressMapSnapshotService::sourceTable($rows):['text'=>$this->input($_POST,'list'),'default_country'=>$this->input($_POST,'country','AT')]]);
        }catch(DomainException $e){return $this->json(['error'=>$e->getMessage()],422);}
    }
    public function locate(): string
    {
        \require_login();Auth::requirePermission('customers.view');\csrf_check();
        if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
        try{
            $country=$this->input($_POST,'country');$raw=$this->input($_POST,'rows');
            if(strlen($raw)>8000000)throw new DomainException('Zu viele Adressdaten.');
            $input=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
            if(!is_array($input) || count($input)>AddressMapService::MAX_ROWS)throw new DomainException('Ungültige Adressliste.');
            $rows=[];$service=new AddressMapService();
            foreach($input as $row){
                if(!is_array($row))throw new DomainException('Ungültige Adresszeile.');
                $row=$service->row($row,(int)($row['line']??0),'');
                if($row['status']!=='pending' || $row['country_code']!==$country)throw new DomainException('Ungültige Länderzuordnung.');
                $rows[]=$row;
            }
            return $this->json(['rows'=>(new PostalMapService())->locate($country,$rows)]);
        }catch(Throwable $e){return $this->json(['error'=>$e instanceof \RuntimeException?$e->getMessage():'Die Adressdaten konnten nicht verarbeitet werden.'],422);}
    }
    public function saved(): string
    {
        \require_login();Auth::requirePermission('customers.view');
        try {
            if(($tenant=$this->tenant())!==null){
                // Tenant path: own maps only, with a signed save form for the loaded map or a new map of the customer.
                if((int)($_GET['id']??0)>0){$map=$this->reader()->find($tenant['actor'],$tenant['tenant'],(int)$_GET['id']);return $this->json(['map'=>$map,'form'=>$this->form($tenant,(int)$map['customer_id'],(int)$map['id'],(string)$map['version'],'save')]);}
                $customer=(int)($_GET['customer_id']??0);
                return $this->json(['items'=>$this->reader()->forCustomer($tenant['actor'],$tenant['tenant'],$customer),'form'=>$customer>0?$this->form($tenant,$customer,0,'new','save'):null]);
            }
            $service=new AddressMapSnapshotService();
            if((int)($_GET['id']??0)>0){$map=$service->find(Database::pdo(),(int)$_GET['id']);unset($map['image_name']);return $this->json(['map'=>$map]);}
            return $this->json(['items'=>$service->forCustomer(Database::pdo(),(int)($_GET['customer_id']??0))]);
        }catch(DomainException $e){return $this->json(['error'=>$e->getMessage()],422);}
    }
    public function save(): string
    {
        \require_login();Auth::requirePermission('customers.edit');\csrf_check();
        try {
            if(($tenant=$this->tenant())!==null){
                $this->requireNoViewAs();
                $customer=(int)($_POST['customer_id']??0);$mapId=(int)($_POST['map_id']??0);
                // Never executes an unsigned, expired or foreign form; returns a fresh signed form for an explicit new save.
                $form=null;
                if(!\App\Tenancy\TenantAddressMapForm::needsReview($_POST)){
                    try{$form=\App\Tenancy\TenantAddressMapForm::verify($tenant['actor'],$tenant['tenant'],$tenant['workspace'],'save',$_POST,$this->secret());}catch(DomainException){$form=null;}
                }
                if($form===null){
                    $current=$mapId>0?(string)$this->reader()->find($tenant['actor'],$tenant['tenant'],$mapId)['version']:'new';
                    return $this->json(['requires_review'=>true,'error'=>'Der Kartenstand wurde neu geprüft. Bitte erneut speichern.','form'=>$this->form($tenant,$customer,$mapId,$current,'save')],409);
                }
                $result=$this->writer()->save($tenant['actor'],$tenant['tenant'],$customer,$mapId,(string)$form['version'],(string)$form['request'],$this->input($_POST,'title'),$this->rows(),$this->sourceData());
                return $this->json(['id'=>(int)$result['id'],'form'=>$this->form($tenant,$customer,(int)$result['id'],(string)$result['version'],'save')]);
            }
            $id=(new AddressMapSnapshotService())->save(Database::pdo(),(int)($_POST['customer_id']??0),$this->input($_POST,'title'),$this->rows(),(int)\current_user_id(),source:$this->sourceData(),mapId:(int)($_POST['map_id']??0));
            \App\Core\Audit::log('customer.address_map.saved',\current_user_id(),'customer',(string)(int)$_POST['customer_id'],['map_id'=>$id]);
            return $this->json(['id'=>$id]);
        }catch(Throwable $e){return $this->failure($e);}
    }
    public function delete(): void
    {
        \require_login();Auth::requirePermission('customers.edit');\csrf_check();
        $customerId=(int)($_POST['customer_id']??0);$mapId=(int)($_POST['map_id']??0);
        $tenant=null;
        try {
            if(($tenant=$this->tenant())!==null){
                $this->requireNoViewAs();
                $form=\App\Tenancy\TenantAddressMapForm::verify($tenant['actor'],$tenant['tenant'],$tenant['workspace'],'delete',$_POST,$this->secret());
                $this->writer()->delete($tenant['actor'],$tenant['tenant'],$customerId,$mapId,(string)$form['version'],(string)$form['request']);
                \redirect('/system/customers/show?id='.$customerId.'&tenant='.$tenant['tenant'].'&map_deleted=1#customer-tab-documents');
                return;
            }
            (new AddressMapSnapshotService())->deleteForCustomer(Database::pdo(),$mapId,$customerId);
        }catch(Throwable $e){
            if(!$e instanceof DomainException)error_log('Address map deletion failed: '.$e->getMessage());
            \redirect('/system/customers/show?id='.$customerId.($tenant!==null?'&tenant='.$tenant['tenant']:'').'&map_delete_error='.rawurlencode($e instanceof DomainException?$e->getMessage():'Die Karte konnte nicht gelöscht werden.').'#customer-tab-documents');
            return;
        }
        try {\App\Core\Audit::log('customer.address_map.deleted',\current_user_id(),'customer',(string)$customerId,['map_id'=>$mapId]);}
        catch(Throwable $e){error_log('Address map deletion audit failed: '.$e->getMessage());}
        \redirect('/system/customers/show?id='.$customerId.'&map_deleted=1#customer-tab-documents');
    }
    public function pdf(): string
    {
        \require_login();Auth::requirePermission('customers.view');\csrf_check();
        if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
        try {
            if(($tenant=$this->tenant())!==null){
                $id=(int)($_POST['map_id']??0);
                $pdf=(new \App\Tenancy\TenantAddressMapPdfExport(Database::pdo(),dirname(__DIR__,3)))->create($tenant['actor'],$tenant['tenant'],$id,$this->input($_POST,'title','Adresskarte'),$id>0?[]:$this->rows(),(int)($_POST['customer_id']??0));
                header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="adresskarte.pdf"');header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');
                return $pdf;
            }
            $service=new AddressMapSnapshotService();$id=(int)($_POST['map_id']??0);
            $map=$service->exportData(Database::pdo(),$id,$this->input($_POST,'title','Adresskarte'),$id>0?[]:$this->rows(),(int)($_POST['customer_id']??0));
            $png=$id>0?(string)file_get_contents($service->imagePath($map)):(new AddressMapImageService())->render($map['rows']);
            $pdf=AddressMapPdfService::create(Database::pdo(),$map,$png);
            header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="adresskarte.pdf"');header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');
            return $pdf;
        }catch(Throwable $e){return $this->failure($e);}
    }
    /** Tenant context in the tenant customer path (null = previous path). */
    private function tenant(): ?array
    {
        return \App\Tenancy\TenantCustomerRelation::context(Database::pdo());
    }
    private function requireNoViewAs(): void
    {
        if(Auth::isViewAsActive()||Auth::isImpersonating())throw new DomainException('Karten sind im Ansichtswechsel nicht änderbar.');
    }
    private function allowed(array $tenant,string $action): bool
    {
        try{(new \App\Tenancy\TenantAddressMapAccess(Database::pdo()))->require((int)$tenant['actor'],(int)$tenant['tenant'],$action);return true;}catch(Throwable){return false;}
    }
    private function secret(): string { return $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32)); }
    private function form(array $tenant,int $customer,int $map,string $version,string $action): ?array
    {
        if($customer<1 || !Auth::can('customers.edit') || !$this->allowed($tenant,$action==='delete'?'action.address_map.delete':'action.address_map.save'))return null;
        return \App\Tenancy\TenantAddressMapForm::sign((int)$tenant['actor'],(int)$tenant['tenant'],(string)$tenant['workspace'],$customer,$map,$version,$action,$this->secret());
    }
    private function reader(): \App\Tenancy\TenantAddressMapReader { return new \App\Tenancy\TenantAddressMapReader(Database::pdo(),dirname(__DIR__,3)); }
    private function writer(): \App\Tenancy\TenantAddressMapWriter { return new \App\Tenancy\TenantAddressMapWriter(Database::pdo(),dirname(__DIR__,3)); }
    private function sourceData(): ?array
    {
        if(!isset($_POST['source_json']))return null;
        $raw=$this->input($_POST,'source_json');if(strlen($raw)>5000000)throw new DomainException('Die Rohdaten sind zu groß.');
        try{$source=json_decode($raw,true,8,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new DomainException('Ungültige Rohdaten.');}
        if(!is_array($source))throw new DomainException('Ungültige Rohdaten.');return $source;
    }
    private function rows(): array
    {
        $raw=$this->input($_POST,'rows');if(strlen($raw)>8000000)throw new DomainException('Zu viele Adressdaten.');
        try{$rows=json_decode($raw,true,32,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new DomainException('Ungültige Adressdaten.');}
        if(!is_array($rows))throw new DomainException('Ungültige Adressliste.');
        return AddressMapSnapshotService::normalize($rows);
    }
    private function failure(Throwable $e): string
    {
        if($e instanceof \App\Tenancy\PermissionConflict)return $this->json(['error'=>$e->getMessage()],409);
        if($e instanceof DomainException || get_class($e)===\RuntimeException::class)return $this->json(['error'=>$e->getMessage()],422);
        error_log('Address map export/storage failed: '.$e->getMessage());
        return $this->json(['error'=>'Die Karte konnte nicht verarbeitet werden. Bitte erneut versuchen.'],500);
    }
    private function input(array $data,string $key,string $default=''): string
    {
        return is_scalar($data[$key]??$default)?(string)($data[$key]??$default):'';
    }
    private function json(array $data,int $status=200): string
    {
        http_response_code($status);header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store, private');
        return json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    }
}
