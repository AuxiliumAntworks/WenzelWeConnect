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

    /** Resolve the legacy ID/number URL, then bind the agreement inside the PDF snapshot. */
    public function captureCooperation(int $actor,int $tenant,int $id,string $number=''): array
    {
        if($id<1 && $number==='')throw new DomainException('Kooperationsvereinbarung fehlt.');
        if(strlen($number)>190)throw new DomainException('Ungültige Kooperationsnummer.');
        $query=$this->pdo->prepare($number!==''
            ? 'SELECT offer_id FROM cooperation_agreements WHERE agreement_number=? LIMIT 1'
            : 'SELECT offer_id FROM cooperation_agreements WHERE id=? LIMIT 1');
        $query->execute([$number!==''?$number:$id]);
        $offerId=(int)$query->fetchColumn();
        if($offerId<1)throw new DomainException('Kooperationsvereinbarung nicht verfügbar.');
        return $this->captureAuthorized($actor,$tenant,$offerId,'cooperation.open',null,'',
            ['id'=>$id,'number'=>$number]);
    }

    public function capturePublic(string|TenantOfferLinkGrant $token,string $host):array
    {
        return $this->captureAuthorized(null,null,null,'pdf.download',$token,$host);
    }

    private function captureAuthorized(?int $actor,?int $tenant,?int $offerId,string $action,string|TenantOfferLinkGrant|null $token,string $host,?array $cooperationRef=null):array
    {
        if($this->pdo->inTransaction())throw new \LogicException('PDF preparation owns its read-only transaction');
        // Decision C11: catalog-referenced services are resolved with the existing output code before the snapshot
        // transaction (that code may run schema DDL); access is checked first and again inside the transaction.
        // Only for signed-in actors: the existing block data code needs the session workspace. The public link path
        // stays unchanged (delivery for further tenants is deferred, decision C3).
        $serviceResolution=null;
        if($token===null){
            (new TenantOfferAccess($this->pdo))->offer($actor,$tenant,$offerId,$action);
            $serviceResolution=(new TenantOfferPdfServiceResolution($this->pdo))->resolve($offerId);
        }else{
            // Public binding (customer link or token): the verified offer determines the tenant whose catalog the
            // resolution reads; it is bound again inside the snapshot transaction below.
            $public=TenantPublicOfferAccess::find($this->pdo,$token,$host);
            if($public){
                $publicOffer=(int)$public['id'];
                $serviceResolution=\App\Services\TenantWarehouseCatalogReader::within((int)$public['tenant_id'],fn()=>(new TenantOfferPdfServiceResolution($this->pdo))->resolve($publicOffer));
            }
        }
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction();
        try {
            $access=new TenantOfferAccess($this->pdo);
            $offer=$token===null?$access->offer($actor,$tenant,$offerId,$action):TenantPublicOfferAccess::offer($this->pdo,$token,$host);
            $tenant=(int)$offer['tenant_id'];$offerId=(int)$offer['id'];
            if($cooperationRef!==null){
                $access->offer($actor,$tenant,$offerId,'view');
                $access->customer($tenant,(int)$offer['customer_id']);
                $query=$this->pdo->prepare($cooperationRef['number']!==''
                    ? 'SELECT * FROM cooperation_agreements WHERE agreement_number=? LIMIT 1'
                    : 'SELECT * FROM cooperation_agreements WHERE id=? LIMIT 1');
                $query->execute([$cooperationRef['number']!==''?$cooperationRef['number']:$cooperationRef['id']]);
                $agreement=$query->fetch(PDO::FETCH_ASSOC);
                if(!$agreement || (int)$agreement['offer_id']!==$offerId)throw new DomainException('Kooperationsvereinbarung nicht verfügbar.');
                $query=$this->pdo->prepare('SELECT code FROM app_tenants WHERE id=?');$query->execute([$tenant]);
                $code=$query->fetchColumn();
                if(!is_string($code))throw new DomainException('Angebotsmandant fehlt.');
                $companyName=$code==='wenzel'?'Wenzel Logistics GmbH':trim((string)(new TenantCompanyContacts($this->pdo))->load($tenant)['central']['company_name']);
                if($companyName==='')throw new DomainException('Rechtlicher Firmenname des Angebotsmandanten fehlt.');
            }
            $snapshot=(new TenantOfferContentSnapshot($this->pdo))->capture($tenant,$offerId);
            foreach($snapshot as $table=>$rows)if($rows===null)throw new DomainException('PDF-Datenschema ist unvollständig: '.$table);
            $snapshot['offer_contact_assignments']=self::pdfContactAssignments($this->pdo,$snapshot['offer_contact_assignments']);
            $boundServices=$serviceResolution===null?[]:(new TenantOfferPdfServiceResolution($this->pdo))->bind($tenant,$snapshot,$serviceResolution);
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
            $signatureAuthor=$this->signatureAuthor($tenant,$offerId,$snapshot['offer_contact_assignments']);
            $contactSnapshot=$snapshot;
            if($signatureAuthor>0)$contactSnapshot['offer_contact_assignments'][]=['offer_id'=>$offerId,'contact_id'=>$signatureAuthor,'assignment_role'=>'signature_author'];
            $parties=(new TenantOfferPdfParties($this->pdo))->capture($tenant,$contactSnapshot);
            $catalogs=(new TenantOfferPdfCatalogs($this->pdo))->capture($tenant,$snapshot);
            $pdfSettings=(new TenantOfferPdfSettings())->capture($this->pdo,$tenant);
            if($cooperationRef!==null && $code!=='wenzel' && ($pdfSettings['source']??'')!=='tenant_design'){
                throw new DomainException('Fremde PDF-Einstellungen im Kooperationsstand.');
            }
            $useLetterhead=($pdfSettings['source']??'')!=='wenzel_offer_settings'||$pdfSettings['values']['pdf_use_letterhead']==='1';
            $assets=(new TenantOfferPdfAssets($this->pdo,$this->projectRoot??dirname(__DIR__,2)))->capture($tenant,$offer,$design,$useLetterhead);
            $assets['images']=(new TenantOfferPdfImages($this->pdo,$this->projectRoot??dirname(__DIR__,2)))->capture($tenant,$contactSnapshot);
            $mapService=new TenantOfferPdfMaps($this->pdo,$this->projectRoot??dirname(__DIR__,2));
            $assets['maps']=$token===null?$mapService->capture($actor,$tenant,$offerId,$action):$mapService->capturePublic($token,$host);
            $result=['tenant_id'=>$tenant,'offer_id'=>$offerId,'content'=>$snapshot,'design'=>$design,'parties'=>$parties,'catalogs'=>$catalogs,'assets'=>$assets];
            if($signatureAuthor>0)$result['signature_author_contact_id']=$signatureAuthor;
            $globalVariables=(new TenantOfferPdfGlobalVariables())->capture($this->pdo,$tenant);
            if($globalVariables!==[])$result['global_text_variables']=$globalVariables;
            if($cooperationRef!==null)$result['cooperation']=['agreement'=>$agreement,'company_name'=>$companyName,'tenant_code'=>$code];
            $result['pdf_settings']=$pdfSettings;
            if(empty($snapshot['offer']['offer_date']))$result['date_fallback']=date('Y-m-d');
            $result['load_securing']=(new TenantOfferPdfLoadSecuring())->capture($this->pdo,$tenant,$snapshot['offer'],$this->projectRoot??dirname(__DIR__,2));
            $result['structure_rules']=(new TenantOfferPdfRules($this->pdo))->capture($tenant);
            if($boundServices)$result['service_resolution']=$boundServices;
            $result['structure']=(new TenantOfferPdfStructure())->build($result);
            $result['matrix_presentation']=(new TenantOfferPdfMatrixPresentation())->capture($this->pdo,$result);
            $result['matrix_labels']=(new TenantOfferPdfMatrixLabels())->capture($this->pdo,$result);
            $result['payment_terms']=(new TenantOfferPdfPaymentTerms())->capture($this->pdo,$result);
            $result['warehouse_catalog']=(new TenantOfferPdfWarehouseCatalog($this->pdo))->capture($tenant,$result['structure']);
            $result['intermodal_presentation']=(new TenantOfferPdfIntermodalPresentation($this->projectRoot??dirname(__DIR__,2)))->capture($tenant,$result['structure'],$design);
            $result['company_contact']=(new TenantOfferPdfCompanyContact())->capture($this->pdo,$tenant,$result['structure']);
            $result['tenant_name']=(new TenantOfferPdfTenantName())->capture($this->pdo,$tenant);
            $result['contact_presentation']=(new TenantOfferPdfContactPresentation())->capture($this->pdo,$result);
            $result['list_icon']=(new TenantOfferPdfListIcon())->capture($this->pdo,$result,$this->projectRoot??dirname(__DIR__,2));
            $result['service_references']=(new TenantOfferPdfServiceReferences($this->pdo))->capture($tenant,$result['structure']);
            $destinationIcons=(new TenantOfferPdfDestinationIcons())->capture($this->pdo,$tenant,$result['structure']);
            if($destinationIcons!==null)$result['destination_icons']=$destinationIcons;
            $result['destination_countries']=(new TenantOfferPdfCountries($this->pdo))->capture($result['structure'],$snapshot);
            $result['layout']=(new TenantOfferPdfLayout())->build($result);
            $result['cover_html']=(new TenantOfferPdfCover())->render($result);
            $result['sha256']=hash('sha256',json_encode($result,JSON_THROW_ON_ERROR));
            $this->pdo->commit();
            return $result;
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }

    /**
     * 27.11.2026 (Wenzel-Umschaltung, Nutzerentscheidung: Altdaten wie bisher behandeln, alle Mandanten): Wie der bisherige
     * PDF-Weg (OfferContactAssignmentService) nur Zuordnungen mit PDF-Rolle und aktivem Kontakt berücksichtigen. Altzeilen ohne
     * Rolle oder mit inaktivem Kontakt werden übersprungen statt das PDF abzubrechen; die Mandantenfreigabe der übrigen Kontakte
     * bleibt Pflicht.
     */
    public static function pdfContactAssignments(PDO $pdo,array $rows): array
    {
        $rows=array_values(array_filter($rows,static fn(array $row): bool=>in_array((string)($row['assignment_role']??''),self::PDF_CONTACT_ROLES,true)));
        $ids=array_values(array_unique(array_map(static fn(array $row): int=>(int)$row['contact_id'],$rows)));
        if($ids===[])return [];
        $query=$pdo->prepare('SELECT id FROM wenzel_contacts WHERE is_active=1 AND id IN ('.implode(',',array_fill(0,count($ids),'?')).')');
        $query->execute($ids);$active=array_flip(array_map('intval',$query->fetchAll(PDO::FETCH_COLUMN)));
        return array_values(array_filter($rows,static fn(array $row): bool=>isset($active[(int)$row['contact_id']])));
    }

    /**
     * 27.11.2026 (Nutzerentscheidung „Verfasser, nur lesend“, alle Mandanten): Ohne Innendienst-Zuordnung nutzt der bisherige Weg
     * für die Innendienst-Signatur den Verfasser (OfferSignatureService::contactForRole). Hier wird er nur gelesen, nie als
     * Innendienst gespeichert (kein ensureAuthorProcessor). Nur ein aktiver, für den Mandanten freigegebener Kontakt.
     */
    private function signatureAuthor(int $tenant,int $offerId,array $assignments): int
    {
        foreach($assignments as $row)if(($row['assignment_role']??'')==='processor')return 0;
        $author=\App\Services\OfferContactDefaultService::authorContact($offerId,$this->pdo);
        // Nur ein echter Kontaktdatensatz (die Kontaktabfragen liefern department_name), nicht der Rückfall auf den Benutzer.
        if(!is_array($author)||!array_key_exists('department_name',$author)||(int)($author['id']??0)<1)return 0;
        try{(new TenantOfferAccess($this->pdo))->contact($tenant,(int)$author['id']);}catch(DomainException){return 0;}
        return (int)$author['id'];
    }

    private const PDF_CONTACT_ROLES=['processor','sales','dispatcher','area_lead','warehouse','mailbox'];

    private function customerReference(string $table,int $id,int $customer): void
    {
        $query=$this->pdo->prepare('SELECT id FROM '.$table.' WHERE id=? AND customer_id=?');$query->execute([$id,$customer]);
        if(!$query->fetchColumn())throw new DomainException('Kontakt oder Adresse gehört nicht zum Angebotskunden.');
    }
}
