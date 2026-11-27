<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\Database;
use App\Services\OfferServiceGroupPolicy as Policy;
use App\Services\OfferServiceGroupService;
use DomainException;
use Throwable;

final class OfferServiceCatalogController extends AbstractController
{
    public function index(): string
    {
        \require_login();Auth::requirePermission('offers.edit');\App\Http\OfferModuleAccess::requireReady();
        // Grundmandant GM-1 (25.11.2026): shared block catalogue, tenant-ready (TenantBaseCatalog); no legacy-only lock.
        $pdo=Database::pdo();$id=(int)($_POST['id']??$_GET['id']??0);$error='';
        if(!Policy::ready($pdo))throw new DomainException('Leistungsgruppen sind noch nicht aktiviert.');
        $query=$pdo->prepare('SELECT * FROM offer_blocks WHERE id=?');$query->execute([$id]);$block=$query->fetch(\PDO::FETCH_ASSOC);
        if(!$block)throw new DomainException('Baustein nicht gefunden.');
        $service=new OfferServiceGroupService($pdo);try{$service->authorizeActor((int)\current_user_id());}catch(DomainException $e){http_response_code(403);return $this->render('settings/block-templates-error',['title'=>'Kein Zugriff','message'=>$e->getMessage(),'returnUrl'=>'/system/offers/blocks']);}
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
            \csrf_check();
            try{
                $pdo->beginTransaction();$service->authorizeActor((int)\current_user_id(),true);
                $query=$pdo->prepare('SELECT * FROM offer_blocks WHERE id=? FOR UPDATE');$query->execute([$id]);$current=$query->fetch(\PDO::FETCH_ASSOC);
                if(!$current || !hash_equals(OfferServiceGroupService::revision([$current]),(string)($_POST['revision']??'')))throw new DomainException('Bausteinvorgabe wurde inzwischen geändert. Bitte neu laden.');
                if(Policy::isBasis($current)||Policy::code($current)==='logistics.services')throw new DomainException('Basis-Bausteine und Gruppen erhalten keine Leistungszuordnung.');
                $kinds=Policy::validateKinds((array)($_POST['kinds']??[]));
                $pdo->prepare('UPDATE offer_blocks SET service_group_kinds=?,service_group_terms=?,updated_by=?,updated_at=NOW() WHERE id=?')->execute([json_encode($kinds,JSON_THROW_ON_ERROR),isset($_POST['terms'])?1:0,\current_user_id(),$id]);
                $pdo->commit();$this->redirect('/system/offers/blocks?edit='.$id.'&saved=1',303);
            }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$error=$e->getMessage();http_response_code(409);}
        }
        $revision=OfferServiceGroupService::revision([$block]);$kinds=Policy::kinds($block);$terms=Policy::terms($block);
        return $this->render('settings/block-service-group',compact('block','id','error','revision','kinds','terms'));
    }
}
