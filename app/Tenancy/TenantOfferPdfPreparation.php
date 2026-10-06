<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use PDO;

/** Internal PDF input capture. Does not render, fetch assets, send mail or repair missing children. */
final class TenantOfferPdfPreparation
{
    public function __construct(private readonly PDO $pdo,private readonly ?string $projectRoot=null) {}

    public function capture(int $actor,int $tenant,int $offerId,string $action='pdf.open'): array
    {
        if(!in_array($action,['pdf.open','pdf.download','pdf.send','link.send','approval.request','approval.approve','internal.send'],true))throw new \InvalidArgumentException('Ungültige PDF-Aktion.');
        return $this->captureAuthorized($actor,$tenant,$offerId,$action,null,'');
    }

    public function capturePublic(string $token,string $host):array
    {
        return $this->captureAuthorized(null,null,null,'pdf.download',$token,$host);
    }

    private function captureAuthorized(?int $actor,?int $tenant,?int $offerId,string $action,?string $token,string $host):array
    {
        if($this->pdo->inTransaction())throw new \LogicException('PDF preparation owns its read-only transaction');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction();
        try {
            $access=new TenantOfferAccess($this->pdo);
            $offer=$token===null?$access->offer($actor,$tenant,$offerId,$action):TenantPublicOfferAccess::offer($this->pdo,$token,$host);
            $tenant=(int)$offer['tenant_id'];$offerId=(int)$offer['id'];
            $snapshot=(new TenantOfferContentSnapshot($this->pdo))->capture($tenant,$offerId);
            foreach($snapshot as $table=>$rows)if($rows===null)throw new DomainException('PDF-Datenschema ist unvollständig: '.$table);
            (new TenantOfferCalculationAccess($this->pdo))->validate($tenant,$snapshot);
            $resources=new TenantOfferResources($this->pdo);
            $resources->require($tenant,'company',(int)($offer['offer_company_id']??0));
            if(!empty($offer['template_id']))$resources->require($tenant,'template',(int)$offer['template_id']);
            foreach($snapshot['offer_contact_assignments'] as $contact)$access->contact($tenant,(int)$contact['contact_id']);
            foreach(['wenzel_processor_contact_id','wenzel_sales_contact_id'] as $field)if(!empty($offer[$field]))$access->contact($tenant,(int)$offer[$field]);
            $customerId=(int)$offer['customer_id'];
            foreach($snapshot['offer_customer_contacts'] as $contact)$this->customerReference('customer_contacts',(int)$contact['customer_contact_id'],$customerId);
            if(!empty($offer['customer_contact_id']))$this->customerReference('customer_contacts',(int)$offer['customer_contact_id'],$customerId);
            if(!empty($offer['customer_address_id']))$this->customerReference('customer_addresses',(int)$offer['customer_address_id'],$customerId);
            $designService=new TenantOfferPdfDesign($this->pdo);
            $design=$token===null?$designService->forOffer($actor,$tenant,$offerId,$action):$designService->forPublicOffer($token,$host);
            $parties=(new TenantOfferPdfParties($this->pdo))->capture($tenant,$snapshot);
            $catalogs=(new TenantOfferPdfCatalogs($this->pdo))->capture($tenant,$snapshot);
            $pdfSettings=(new TenantOfferPdfSettings())->capture($this->pdo,$tenant);
            $useLetterhead=($pdfSettings['source']??'')!=='wenzel_offer_settings'||$pdfSettings['values']['pdf_use_letterhead']==='1';
            $assets=(new TenantOfferPdfAssets($this->pdo,$this->projectRoot??dirname(__DIR__,2)))->capture($tenant,$offer,$design,$useLetterhead);
            $assets['images']=(new TenantOfferPdfImages($this->pdo,$this->projectRoot??dirname(__DIR__,2)))->capture($tenant,$snapshot);
            $mapService=new TenantOfferPdfMaps($this->pdo,$this->projectRoot??dirname(__DIR__,2));
            $assets['maps']=$token===null?$mapService->capture($actor,$tenant,$offerId,$action):$mapService->capturePublic($token,$host);
            $result=['tenant_id'=>$tenant,'offer_id'=>$offerId,'content'=>$snapshot,'design'=>$design,'parties'=>$parties,'catalogs'=>$catalogs,'assets'=>$assets];
            $result['pdf_settings']=$pdfSettings;
            if(empty($snapshot['offer']['offer_date']))$result['date_fallback']=date('Y-m-d');
            $result['load_securing']=(new TenantOfferPdfLoadSecuring())->capture($this->pdo,$tenant,$snapshot['offer'],$this->projectRoot??dirname(__DIR__,2));
            $result['structure_rules']=(new TenantOfferPdfRules($this->pdo))->capture($tenant);
            $result['structure']=(new TenantOfferPdfStructure())->build($result);
            $result['matrix_presentation']=(new TenantOfferPdfMatrixPresentation())->capture($this->pdo,$result);
            $result['matrix_labels']=(new TenantOfferPdfMatrixLabels())->capture($this->pdo,$result);
            $result['payment_terms']=(new TenantOfferPdfPaymentTerms())->capture($this->pdo,$result);
            $result['warehouse_catalog']=(new TenantOfferPdfWarehouseCatalog($this->pdo))->capture($tenant,$result['structure']);
            $result['intermodal_presentation']=(new TenantOfferPdfIntermodalPresentation($this->projectRoot??dirname(__DIR__,2)))->capture($tenant,$result['structure'],$design);
            $result['company_contact']=(new TenantOfferPdfCompanyContact())->capture($this->pdo,$tenant,$result['structure']);
            $result['contact_presentation']=(new TenantOfferPdfContactPresentation())->capture($this->pdo,$result);
            $result['list_icon']=(new TenantOfferPdfListIcon())->capture($this->pdo,$result,$this->projectRoot??dirname(__DIR__,2));
            $result['service_references']=(new TenantOfferPdfServiceReferences($this->pdo))->capture($tenant,$result['structure']);
            $result['destination_countries']=(new TenantOfferPdfCountries($this->pdo))->capture($result['structure'],$snapshot);
            $result['layout']=(new TenantOfferPdfLayout())->build($result);
            $result['cover_html']=(new TenantOfferPdfCover())->render($result);
            $result['sha256']=hash('sha256',json_encode($result,JSON_THROW_ON_ERROR));
            $this->pdo->commit();
            return $result;
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }

    private function customerReference(string $table,int $id,int $customer): void
    {
        $query=$this->pdo->prepare('SELECT id FROM '.$table.' WHERE id=? AND customer_id=?');$query->execute([$id,$customer]);
        if(!$query->fetchColumn())throw new DomainException('Kontakt oder Adresse gehört nicht zum Angebotskunden.');
    }
}
