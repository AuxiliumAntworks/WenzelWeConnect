<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferBlockDataService;
use App\Services\OfferBlockEditorRegistry;
use App\Services\OfferContactAssignmentService;
use App\Services\OfferContactBlockService;
use App\Services\OfferContactDataService;
use DomainException;
use PDO;

/** Capture existing contact selection in the authorized read transaction, without repairing assignments. */
final class TenantOfferPdfContactPresentation
{
    private const PERSON_FIELDS=['id','name','first_name','last_name','function_title','role_title','email','phone','mobile','assignment_role','area_id','area_name','area_sort','department_id','department_name','department_sort','contact_role_name','contact_role_code','contact_role_sort','sort_order'];

    public function capture(PDO $pdo,array $stand): ?array
    {
        if(!$pdo->inTransaction())throw new \LogicException('Contact output requires snapshot transaction');
        TenantOfferPdfLayout::assertStand($stand);
        $blocks=$stand['structure']['blocks'];$needed=false;
        foreach($blocks as $block)if(OfferContactBlockService::isGroup($block)||OfferBlockEditorRegistry::isContactPlaceholder($block)){$needed=true;break;}
        if(!$needed && !\App\Services\OfferSalesOrderMailService::stored($pdo,(int)$stand['offer_id']) && \App\Services\OfferDailyOrderMailService::forOffer($pdo,(int)$stand['offer_id'])===null)return null;
        $tenant=(int)$stand['tenant_id'];$offer=(int)$stand['offer_id'];
        $check=$pdo->prepare('SELECT id FROM offers WHERE id=? AND tenant_id=?');$check->execute([$offer,$tenant]);
        if(!$check->fetchColumn())throw new DomainException('Fremder PDF-Kontaktstand.');
        $access=new TenantOfferAccess($pdo);$checked=[];
        $authorize=static function(int $id)use($access,$tenant,&$checked):void{if(!isset($checked[$id])){$access->contact($tenant,$id);$checked[$id]=true;}};
        foreach($stand['content']['offer_contact_assignments']??[] as $assignment){
            if((int)$assignment['offer_id']!==$offer)throw new DomainException('Fremde Kontaktzuordnung.');
            $authorize((int)$assignment['contact_id']);
        }
        $persons=static function(array $data)use($pdo,$offer,$authorize):array{
            $rows=OfferContactAssignmentService::personsForPdf($pdo,$offer,$data,true);
            foreach($rows as &$row){$authorize((int)$row['id']);$row=array_intersect_key($row,array_flip(self::PERSON_FIELDS));}unset($row);
            return $rows;
        };
        $query=$pdo->prepare('SELECT code FROM app_tenants WHERE id=?');$query->execute([$tenant]);
        if(isset($stand['warehouse_catalog']))TenantOfferPdfWarehouseCatalog::validateResolved($stand['warehouse_catalog'],$tenant);
        $booking=OfferContactDataService::bookingRowsForPdf($offer,$pdo,$authorize,$query->fetchColumn()==='wenzel',$stand['warehouse_catalog']??[]);
        $suppressed=[];
        foreach(['company','persons','booking'] as $key)$suppressed[$key]=OfferContactBlockService::childDeletedOrSuppressed($pdo,$offer,$key,true);
        $result=['tenant_id'=>$tenant,'offer_id'=>$offer,'default'=>['persons'=>$persons([]),'booking'=>$booking,'suppressed'=>$suppressed],'blocks'=>[]];
        foreach($blocks as $block){
            if(!OfferBlockEditorRegistry::isContactPlaceholder($block))continue;
            $result['blocks'][(int)$block['id']]=['persons'=>$persons(OfferContactBlockService::pdfData($block)),'booking'=>$booking];
        }
        $coverEmails=\App\Services\OfferSalesOrderMailService::coverEmails($pdo,$offer,$authorize,$booking);
        if ($coverEmails) $result['cover_order_mails']=$coverEmails;
        return $result;
    }
}
