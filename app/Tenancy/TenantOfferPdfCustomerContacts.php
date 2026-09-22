<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;

/** Shared order/ownership contract for the cover and customer text variables. */
final class TenantOfferPdfCustomerContacts
{
    public function select(array $stand): array
    {
        TenantOfferPdfLayout::assertStand($stand);
        $offer=$stand['content']['offer'];$assignments=$stand['content']['offer_customer_contacts']??[];
        foreach($assignments as $assignment)if((int)($assignment['offer_id']??$stand['offer_id'])!==(int)$stand['offer_id'])throw new DomainException('Fremde PDF-Ansprechpartnerzuordnung.');
        usort($assignments,static fn($a,$b)=>(int)($b['is_primary']??0)<=>(int)($a['is_primary']??0)
            ?: (int)($a['sort_order']??100)<=>(int)($b['sort_order']??100)
            ?: (int)$a['customer_contact_id']<=>(int)$b['customer_contact_id']);
        $ids=array_column($assignments,'customer_contact_id');
        if((int)($offer['customer_contact_id']??0)>0)array_unshift($ids,(int)$offer['customer_contact_id']);
        $result=[];
        foreach(array_unique(array_map('intval',$ids)) as $id){
            $contact=$stand['parties']['customer_contacts'][$id]??null;
            if(!$contact||(int)$contact['id']!==$id||(int)$contact['customer_id']!==(int)$offer['customer_id'])throw new DomainException('PDF-Ansprechpartnerstand fehlt oder gehört zu einem anderen Kunden.');
            $result[]=$contact;
        }
        return $result;
    }
}
