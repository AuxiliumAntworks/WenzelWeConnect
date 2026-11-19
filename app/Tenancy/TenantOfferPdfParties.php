<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use DomainException;
use PDO;

/** Internal display-data resolver. Caller must authorize the offer in the same read transaction. */
final class TenantOfferPdfParties
{
    public function __construct(private readonly PDO $pdo) {}

    public function capture(int $tenant,array $snapshot): array
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('PDF parties require the caller snapshot transaction');
        $offer=$snapshot['offer'];
        if((int)$offer['tenant_id']!==$tenant)throw new DomainException('Fremder Angebotsstand.');
        $customerId=(int)$offer['customer_id'];
        $customer=$this->row('customers',$customerId,['id','name','name_addition','main_customer_number','street','street_addition','zip','city','country_code','email','phone']);
        $address=null;
        if(!empty($offer['customer_address_id'])){
            $address=$this->row('customer_addresses',(int)$offer['customer_address_id'],['id','customer_id','address_type','label','name','street','zip','city','country_code']);
            if((int)$address['customer_id']!==$customerId||($address['address_type']??'')!=='branch')throw new DomainException('Empfängeradresse ist keine Niederlassung des Angebotskunden.');
        }
        $recipient=$customer;
        if($address!==null){
            if(trim((string)($address['name']??''))!=='')$recipient['name']=$address['name'];
            $recipient['name_addition']='';$recipient['street_addition']='';
            foreach(['street','zip','city','country_code'] as $field)$recipient[$field]=$address[$field]??'';
        }
        $customerContacts=[];$ids=[];
        foreach($snapshot['offer_customer_contacts'] as $assignment)$ids[]=(int)$assignment['customer_contact_id'];
        if(!empty($offer['customer_contact_id']))$ids[]=(int)$offer['customer_contact_id'];
        $ids=array_unique($ids);sort($ids);
        foreach($ids as $id){
            $contact=$this->row('customer_contacts',$id,['id','customer_id','salutation','first_name','last_name','title','position','department','email','phone','mobile']);
            if((int)$contact['customer_id']!==$customerId)throw new DomainException('Ansprechpartner gehört nicht zum Angebotskunden.');
            $customerContacts[$id]=$contact;
        }
        $internal=[];$ids=[];
        foreach($snapshot['offer_contact_assignments'] as $assignment)$ids[]=(int)$assignment['contact_id'];
        foreach(['wenzel_processor_contact_id','wenzel_sales_contact_id'] as $field)if(!empty($offer[$field]))$ids[]=(int)$offer[$field];
        $ids=array_unique($ids);sort($ids);
        $access=new TenantOfferAccess($this->pdo);
        foreach($ids as $id){
            $access->contact($tenant,$id);
            $internal[$id]=$this->row('wenzel_contacts',$id,['id','name','first_name','last_name','salutation','role_title','function_title','email','phone','mobile','sort_order','area_id','department_id','signature_text','signature_height_mm','signature_height_px','signature_offset_y_mm']);
        }
        foreach($internal as &$contact){
            foreach(['area'=>'wenzel_contact_areas','department'=>'wenzel_contact_departments'] as $kind=>$table){
                $contact[$kind.'_name']='';$contact[$kind.'_sort']=999;
                if(!empty($contact[$kind.'_id'])){
                    $q=$this->pdo->prepare('SELECT name,sort_order FROM '.$table.' WHERE id=?');$q->execute([(int)$contact[$kind.'_id']]);$group=$q->fetch(PDO::FETCH_ASSOC);
                    if(!$group)throw new DomainException('Referenzierte Kontaktgruppe fehlt.');
                    $contact[$kind.'_name']=(string)$group['name'];$contact[$kind.'_sort']=(int)$group['sort_order'];
                }
            }
        }unset($contact);
        $assignmentDepartments=[];
        foreach ($snapshot['offer_contact_assignments'] as $assignment) {
            $role=$assignment['assignment_role']??'';
            if (!isset(\App\Services\ContactDepartmentService::ROLES[$role]) || !isset($assignment['department_id'])) continue;
            $meta=\App\Services\OfferContactDepartmentService::metadata($this->pdo,(int)$assignment['department_id']);
            if (!$meta) throw new DomainException('Referenzierte Angebotsabteilung fehlt.');
            $assignmentDepartments[$role][(int)$assignment['contact_id']]=$meta;
        }
        $tenantContacts=TenantContactScope::enabled($this->pdo);
        $userSignatures=$tenantContacts?[]:(new TenantOfferPdfUserSignatures($this->pdo))->capture($tenant,array_keys($internal));
        foreach($internal as $id=>&$contact){
            $contact['signature_user']=$userSignatures[$id]??null;
            if($tenantContacts){$contact['signature_text']=TenantContactSignature::text($this->pdo,(int)$id,$tenant);$contact['signature_user']=null;}
        }
        unset($contact);
        $companyId=(int)$offer['offer_company_id'];
        (new TenantOfferResources($this->pdo))->require($tenant,'company',$companyId);
        $company=$this->row('offer_companies',$companyId,['id','name','sender_name','sender_address','document_place','signature_address','signature_extra','signature_phone','signature_uid','signature_company_register','signature_court','signature_legal_notes','signature_certifications',...\App\Services\OfferValidityRevocation::COMPANY_COLUMNS]);
        $countryName=trim((string)($recipient['country_code']??''));
        if($countryName!=='' && DatabaseSchema::tableExists($this->pdo,'freight_countries')){
            $query=$this->pdo->prepare('SELECT name FROM freight_countries WHERE country_code=?');$query->execute([$countryName]);
            $name=$query->fetchColumn();if(is_string($name)&&trim($name)!=='')$countryName=trim($name);
        }
        return ['recipient_country_name'=>\App\Services\CountryDisplayService::name($countryName),'customer'=>$customer,'recipient'=>$recipient,'address'=>$address,'customer_contacts'=>$customerContacts,'internal_contacts'=>$internal,'internal_contact_departments'=>$assignmentDepartments,'sales_area'=>\App\Services\OfferContactSalesArea::lookup($this->pdo),'company'=>$company];
    }

    /** Offering company from the captured stand; tenant head office only as a fallback. No live reads. */
    public static function companyName(array $stand): string
    {
        $name=trim((string)($stand['parties']['company']['name']??''));
        if($name!=='')return $name;
        $contact=$stand['company_contact']??null;
        return is_array($contact)&&(int)($contact['tenant_id']??0)===(int)($stand['tenant_id']??-1)?trim((string)($contact['central']['company_name']??'')):'';
    }

    private function row(string $table,int $id,array $fields): array
    {
        // Whitelist optional display fields; file paths, private notes and credentials never enter this projection.
        $columns=DatabaseSchema::columns($this->pdo,$table);
        $required=match($table){'customers'=>['id','name','street','zip','city','country_code'],'customer_contacts'=>['id','customer_id','first_name','last_name'],'customer_addresses'=>['id','customer_id','address_type','name','street','zip','city','country_code'],'wenzel_contacts','offer_companies'=>['id','name']};
        foreach($required as $field)if(!isset($columns[$field]))throw new DomainException('PDF-Stammdatenschema fehlt.');
        $fields=array_values(array_filter($fields,static fn($field)=>isset($columns[$field])));
        $query=$this->pdo->prepare('SELECT `'.implode('`,`',$fields).'` FROM '.$table.' WHERE id=?');$query->execute([$id]);
        $row=$query->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new DomainException('Referenzierte PDF-Stammdaten sind nicht verfügbar.');
        return $row;
    }
}
