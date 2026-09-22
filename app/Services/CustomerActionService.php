<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use Throwable;

final class CustomerActionService
{
    public function generatePriceList(): void
    {
        require_login(); Auth::requirePermission('customers.edit'); Auth::requirePermission('offers.view'); csrf_check();
        $customerId = (int)($_POST['customer_id'] ?? 0);
        try {
            $priceListId = CustomerPriceListService::generateFromOffer(Database::pdo(), $customerId, (int)($_POST['offer_id'] ?? 0), (int)(current_user_id() ?? 0));
            Audit::log('customer.price_list.generated', current_user_id(), 'customer', (string)$customerId, ['price_list_id'=>$priceListId, 'offer_id'=>(int)($_POST['offer_id'] ?? 0)]);
            redirect('/system/customers/edit?id='.$customerId.'&price_list_generated=1#customer-price-lists');
        } catch (Throwable $e) {
            $_SESSION['customer_price_list_error'] = $e->getMessage();
            redirect('/system/customers/edit?id='.$customerId.'&price_list_error=generate#customer-price-lists');
        }
    }

    public function activatePriceList(): void
    {
        require_login(); Auth::requirePermission('customers.edit'); Auth::requirePermission('offers.view'); csrf_check();
        $customerId = (int)($_POST['customer_id'] ?? 0);
        try {
            $priceListId = (int)($_POST['price_list_id'] ?? 0);
            CustomerPriceListService::activate(Database::pdo(), $customerId, $priceListId, (int)(current_user_id() ?? 0));
            Audit::log('customer.price_list.activated', current_user_id(), 'customer', (string)$customerId, ['price_list_id'=>$priceListId]);
            redirect('/system/customers/edit?id='.$customerId.'&price_list_activated=1#customer-price-lists');
        } catch (Throwable $e) {
            $_SESSION['customer_price_list_error'] = $e->getMessage();
            redirect('/system/customers/edit?id='.$customerId.'&price_list_error=activate#customer-price-lists');
        }
    }

    public function configureFormPriceList(): void
    {
        require_login(); Auth::requirePermission('customers.edit'); csrf_check();
        $customerId=(int)($_POST['customer_id']??0);
        $accessType=(string)($_POST['access_type']??'request')==='order'?'order':'request';
        try {
            CustomerPriceListService::configureAccess(Database::pdo(),$customerId,$accessType,(string)($_POST['delivery_input_mode']??'time_window'),(int)($_POST['price_list_id']??0)?:null);
            Audit::log('customer.form_price_list.configured',current_user_id(),'customer',(string)$customerId,['access_type'=>$accessType,'delivery_input_mode'=>(string)($_POST['delivery_input_mode']??'time_window'),'price_list_id'=>(int)($_POST['price_list_id']??0)?:null]);
            redirect('/system/customers/edit?id='.$customerId.'&price_list_access_saved=1#customer-price-lists');
        } catch(Throwable $e) {
            $_SESSION['customer_price_list_error']=$e->getMessage();
            redirect('/system/customers/edit?id='.$customerId.'&price_list_error=access#customer-price-lists');
        }
    }


}
