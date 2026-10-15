<?php
declare(strict_types=1);
namespace App\Services;
use PDO;

/** Redisplay valid selections and text after a rejected preset without writing offer data. */
final class OfferCreationTemplatePostback
{
    public static function values(array $offer,array $post): array
    {
        foreach (['offer_company_id','customer_id','customer_address_id','customer_contact_id','template_id',
            'title','project_name','status','offer_date','valid_from','valid_from_previous','valid_until','currency','customer_reminder_days','sales_reminder_days',
            'customer_note','internal_note','ai_assistant_note','load_securing_mode','load_securing_requirements',
            'expected_revenue','expected_revenue_period','closing_probability'] as $key) {
            if (isset($post[$key]) && is_scalar($post[$key])) $offer[$key]=$post[$key];
        }
        $offer['show_load_securing']=!empty($post['show_load_securing'])?1:0;
        return $offer;
    }

    public static function data(PDO $pdo,array $data,array $offer,array $post,bool $canManageSales): array
    {
        if (isset($post['customer_contacts_present'])) {
            $ids=array_values(array_unique(array_filter(array_map('intval',(array)($post['customer_contact_ids']??[$offer['customer_contact_id']??0])))));
            $data['contacts']=[];
            if ($ids) {
                $s=$pdo->prepare('SELECT * FROM customer_contacts WHERE customer_id=? AND id IN ('.implode(',',array_fill(0,count($ids),'?')).')');
                $s->execute([(int)$offer['customer_id'],...$ids]);$rows=$s->fetchAll(PDO::FETCH_ASSOC);
                $byId=array_column($rows,null,'id');$mailIds=array_map('intval',(array)($post['customer_contact_email_ids']??[]));
                foreach($ids as $id)if(isset($byId[$id]))$data['contacts'][]=$byId[$id]+['receive_email'=>in_array($id,$mailIds,true)?1:0];
            }
        }
        if (isset($post['wenzel_contacts_present'])) foreach (['processor','sales','dispatcher'] as $role) {
            if ($role==='sales' && !$canManageSales) continue;
            $allowed=array_column($data['wenzelOfferContactRoles'][$role]['contacts']??[],'id');
            $data['assignedWenzelContacts'][$role]=array_values(array_intersect(array_map('intval',(array)($post['wenzel_contacts'][$role]??[])),$allowed));
        }
        foreach ($data['offerContactDepartments']['options']??[] as $role=>$contacts) foreach($contacts as $id=>$options) {
            $value=$post['wenzel_contact_departments'][$role][$id]??null;
            if (is_scalar($value) && in_array((int)$value,array_map('intval',array_column($options,'id')),true)) $data['offerContactDepartments']['selected'][$role][$id]=(int)$value;
        }
        if (isset($post['offer_contact_pdf_present']) || isset($post['offer_order_mail_pdf_present'])) $data['contactDefaultsExplicit']=true;
        if (isset($post['offer_contact_pdf_present'])) foreach (OfferContactPdfService::LABELS as $role=>$label) $data['contactPdfRoles'][$role]=empty($post['offer_contact_pdf'][$role])?0:1;
        if (isset($post['booking_fallback_text']) && is_string($post['booking_fallback_text'])) $data['bookingFallbackText']=$post['booking_fallback_text'];
        if (isset($post['offer_order_mail_pdf_present'])) $data['hiddenOrderMails']=array_values(array_diff((array)($post['offer_order_mail_pdf_seen']??[]),(array)($post['offer_order_mail_pdf']??[])));
        if (isset($post['offer_daily_order_mail_present']) && !empty($data['dailyOrderMail'])) {
            $data['dailyOrderMail']['checked']=($post['offer_daily_order_mail']??'0')==='1';
            $data['dailyOrderMail']['explicit']=true;
        }
        return $data;
    }
}
