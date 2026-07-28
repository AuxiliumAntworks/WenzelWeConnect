<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

final class OfferContactAssignmentService
{
    public function save(PDO $pdo,int $offerId,int $customerId,array $saved,array $post): void
    {
        if(isset($post['customer_contacts_present'])){\wenzel_offer_customer_contacts_save($pdo,$offerId,$customerId,(int)$saved['customer_contact_id'],(array)$saved['customer_contact_ids'],(array)$saved['customer_contact_email_ids']);}
        if(!isset($post['wenzel_contacts_present'])){
            $this->assignCustomerDefaultSalesContact($pdo,$offerId,$customerId,!empty($saved['is_new']));
            return;
        }
        $posted=is_array($post['wenzel_contacts']??null)?$post['wenzel_contacts']:[];
        if(isset($post['wenzel_processor_contact_id']))$posted['processor'][]=(int)$post['wenzel_processor_contact_id'];
        if(isset($post['wenzel_sales_contact_id']))$posted['sales'][]=(int)$post['wenzel_sales_contact_id'];
        $pdf=is_array($post['wenzel_contacts_pdf']??null)?$post['wenzel_contacts_pdf']:[];
        if(isset($post['wenzel_processor_show_on_pdf']))$pdf['processor']=1;if(isset($post['wenzel_sales_show_on_pdf']))$pdf['sales']=1;
        $assignments=[];
        foreach(['processor','sales','dispatcher','mailbox'] as $role){$ids=$posted[$role]??[];if(!is_array($ids))$ids=[$ids];$ids=array_values(array_unique(array_filter(array_map('intval',$ids),static fn(int $id): bool=>$id>0)));foreach($ids as $contactId){if(\wenzel_contact_is_valid_for_offer_role($pdo,$contactId,$role))$assignments[]=['contact_id'=>$contactId,'role'=>$role,'show_on_pdf'=>isset($pdf[$role])?1:0];}}
        if(!array_filter($assignments,static fn(array $row): bool=>$row['role']==='processor')&&!$this->isPureDailyPriceOffer($pdo,$offerId)){try{$fallback=\offer_author_wenzel_contact($offerId);if($fallback&&(int)($fallback['id']??0)>0&&\wenzel_contact_is_valid_for_offer_role($pdo,(int)$fallback['id'],'processor'))$assignments[]=['contact_id'=>(int)$fallback['id'],'role'=>'processor','show_on_pdf'=>1];}catch(Throwable){}}
        $assignments=\wenzel_offer_apply_area_lead_assignments($pdo,$assignments,!\wenzel_offer_is_pure_daily_price_offer($pdo,$offerId));
        if(\db_table_exists($pdo,'offer_contact_assignments'))\wenzel_offer_contact_assignments_save($pdo,$offerId,$assignments);
    }

    private function assignCustomerDefaultSalesContact(PDO $pdo,int $offerId,int $customerId,bool $isNew): void
    {
        if(!$isNew||$offerId<=0||$customerId<=0||!\db_table_exists($pdo,'offer_contact_assignments'))return;
        $defaults=\wenzel_customer_default_offer_contact_ids($pdo,$customerId);
        $salesId=(int)($defaults['sales']??0);
        if($salesId<=0||!\wenzel_contact_is_valid_for_offer_role($pdo,$salesId,'sales'))return;
        \wenzel_offer_contact_assignments_save($pdo,$offerId,[[
            'contact_id'=>$salesId,
            'role'=>'sales',
            'show_on_pdf'=>1,
        ]]);
    }

    private function isPureDailyPriceOffer(PDO $pdo,int $offerId): bool
    {
        return $offerId>0&&\wenzel_offer_is_pure_daily_price_offer($pdo,$offerId);
    }
}
