<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Services\AddressMapSnapshotService;
use DomainException;
use Throwable;

final class OfferAddressMapController extends AbstractController
{
    public function assign(): void
    {
        \require_login();Auth::requirePermission('offers.edit');Auth::requirePermission('customers.view');\csrf_check();
        $offerId=(int)($_POST['offer_id']??0);$mapId=(int)($_POST['map_id']??0);$remove=($_POST['action']??'')==='remove';
        try{
            (new AddressMapSnapshotService())->assign(Database::pdo(),$offerId,$mapId,(int)\current_user_id(),$remove);
            Audit::log($remove?'offer.address_map.removed':'offer.address_map.added',\current_user_id(),'offer',(string)$offerId,['map_id'=>$mapId]);
            \redirect('/system/offers/documents?id='.$offerId.'&map_saved=1');
        }catch(Throwable $e){
            if(!$e instanceof DomainException)error_log('Offer address map assignment failed: '.$e->getMessage());
            \redirect('/system/offers/documents?id='.$offerId.'&map_error='.rawurlencode($e instanceof DomainException?$e->getMessage():'Die Karte konnte nicht zugeordnet werden.'));
        }
    }
}
