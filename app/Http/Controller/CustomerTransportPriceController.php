<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Security\Csrf;
use App\Services\CustomerTransportPrices;
use App\Tenancy\{LeadRequestContext,LeadRecordAccess,LeadTenantMode,OfferReadMode,PermissionFormContext,TenantWorkspace};

final class CustomerTransportPriceController extends AbstractController
{
    private static function mode(): string {return (LeadTenantMode::enabled()?'lead':'legacy').':'.(OfferReadMode::enabled()?'tenant':'global');}

    public static function url(int $customer, ?array $customerContext): string
    {
        $access=LeadRequestContext::access(Database::pdo());
        $params=['id'=>$customer];
        $tenant=$access?->tenant ?? ($customerContext['tenant']??null);
        if($tenant!==null)$params['tenant']=$tenant;
        return '/system/customers/transport-prices?'.http_build_query($params);
    }

    public function index(): string
    {
        Auth::requireLogin();Auth::requirePermission('customers.view');
        header('Cache-Control: no-store');
        try {
            $context=\App\Tenancy\TenantCustomerRelation::context(Database::pdo());
            return $this->page((int)($_GET['id']??0),$context);
        } catch (\RuntimeException $error) {
            if(!in_array($error->getCode(),[403,404,409],true))throw $error;
            http_response_code($error->getCode());return \e($error->getMessage());
        }
    }

    private function page(int $customer,?array $customerContext): string
    {
        $pdo=Database::pdo();$actor=(int)(Auth::user()['id']??0);
        $access=LeadRequestContext::access($pdo);$legacyTenantRead=false;
        if (!$access && $customerContext) {$access=new LeadRecordAccess($pdo,$actor,(int)$customerContext['tenant']);$legacyTenantRead=true;}
        $service=new CustomerTransportPrices($pdo,$actor,$access,$legacyTenantRead);
        $customerName=$service->customerName($customer);
        $prices=$service->page($customer,(int)($_GET['transport_page']??1),(int)($_GET['transport_size']??25));
        $_SESSION['transport_price_form_key']??=bin2hex(random_bytes(32));
        foreach($prices['rows'] as &$row) {
            $row['form']=self::sign(['type'=>'customer_transport_price','actor'=>$actor,'customer'=>$customer,'request'=>(int)$row['id'],'tenant'=>$access?->tenant,'legacy_tenant'=>$legacyTenantRead,'mode'=>self::mode(),'revision'=>(int)$row['revision']]);
            $row['order_date_display']=\App\Services\LeadDateService::activity($row)?->format('d.m.Y')??'—';
            foreach($row['stops'] as &$stop) {
                $stop['documents']=[];
                foreach(['order'=>'CMR','delivery'=>'Lieferschein'] as $kind=>$label) {
                    if(($document=(int)($stop[$kind.'_document_id']??0))>0) {
                        $stop['documents'][]=['label'=>$label.' · Teilauftrag '.($stop['position_no']??1),'icon'=>$kind==='order'?'file-pdf':'file-text','url'=>LeadRequestContext::urlFor('/system/leads/document-download?id='.(int)$row['lead_id'].'&document_id='.$document,$access)];
                    }
                }
            }
            unset($stop);
            $row['url']=LeadRequestContext::urlFor('/system/leads/show?id='.(int)$row['lead_id'],$access);
        }
        unset($row);
        $base=['id'=>$customer,'transport_size'=>$prices['size']];if($access)$base['tenant']=$access->tenant;
        return $this->render('customers/transport-prices',['customerName'=>$customerName,'prices'=>$prices,'priceBase'=>$base,'priceCsrf'=>Csrf::token($_SESSION)]);
    }

    private static function sign(array $context): array {return PermissionFormContext::sign($context,$_SESSION['transport_price_form_key']);}

    public function save(): void
    {
        Auth::requireLogin();Auth::requirePermission('customers.edit');
        header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
        if (!Csrf::valid($_SESSION,$_POST,$_SERVER)) {http_response_code(419);echo json_encode(['ok'=>false,'message'=>'Die Formularsitzung ist abgelaufen. Ihre Eingaben bleiben erhalten.']);return;}
        try {
            $actor=(int)(Auth::user()['id']??0);
            if (!is_string($_POST['context']??null) || !is_string($_POST['signature']??null) || empty($_SESSION['transport_price_form_key'])) throw new \RuntimeException('Ungültiger Formularbezug.',422);
            try {$context=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$_SESSION['transport_price_form_key'],$actor);}
            catch (\DomainException $e) {throw new \RuntimeException('Ungültiger Formularbezug.',422,$e);}
            if (($context['type']??'')!=='customer_transport_price' || ($context['mode']??'')!==self::mode()) throw new \RuntimeException('Der Arbeitskontext hat sich geändert. Bitte die Seite neu laden.',409);
            $pdo=Database::pdo();$access=null;
            if ($context['tenant']!==null) {
                $workspace=(new TenantWorkspace($pdo))->state($actor,$_SESSION);
                if (!in_array($context['tenant'],array_column($workspace['available'],'id'))) throw new \RuntimeException('Der Arbeitsmandant ist nicht verfügbar.',403);
                $access=new LeadRecordAccess($pdo,$actor,$context['tenant']);
            }
            $result=(new CustomerTransportPrices($pdo,$actor,$access,$context['legacy_tenant']))->save($context['customer'],$context['request'],$context['revision'],$_POST);
            if($result['ok']) {$context['revision']=$result['revision'];$result['form']=self::sign($context);$result['message']='Gespeichert.';}
            else http_response_code(422);
        } catch (\RuntimeException $error) {
            $status=in_array($error->getCode(),[403,404,409,422],true)?$error->getCode():500;http_response_code($status);
            if($status===500)error_log('Transport price save failed: '.get_class($error));
            $result=['ok'=>false,'message'=>$status===500?'Speichern fehlgeschlagen. Ihre Eingaben bleiben erhalten.':$error->getMessage()];
        } catch (\Throwable $error) {http_response_code(500);error_log('Transport price save failed: '.get_class($error));$result=['ok'=>false,'message'=>'Speichern fehlgeschlagen. Ihre Eingaben bleiben erhalten.'];}
        echo json_encode($result,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    }
}
