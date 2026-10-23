<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

/** Called within the existing lead page, with the same current tenant/read scope. */
final class TransportOrderDetailRenderer
{
    public static function render(PDO $pdo,int $leadId): ?string
    {
        if (!DatabaseSchema::tableExists($pdo,'public_transport_orders')) return null;
        $access=\App\Tenancy\LeadRequestContext::access($pdo);
        $scope=$access?->filter(false,true)??['where'=>'1=1','params'=>[]];
        $q=$pdo->prepare('SELECT o.*,r.token,r.company_name FROM public_transport_orders o JOIN public_lead_requests r ON r.id=o.request_id JOIN leads l ON l.id=r.lead_id WHERE l.id=:lead AND '.$scope['where'].' LIMIT 1');
        $q->execute([':lead'=>$leadId]+$scope['params']);$order=$q->fetch(PDO::FETCH_ASSOC);if (!$order) return null;
        $q=$pdo->prepare('SELECT * FROM public_transport_order_parts WHERE request_id=? ORDER BY position_no');$q->execute([$order['request_id']]);$parts=$q->fetchAll(PDO::FETCH_ASSOC);
        $variables=['{customer.name}'=>(string)$order['company_name'],'{transport.part_count}'=>(string)count($parts)];
        $html='<section class="wc-section uk-margin-bottom"><header class="wc-section__header"><div class="wc-section__heading"><h3 class="wc-section__title">Transportauftrag '.e($order['token']).'</h3><p class="wc-section__subtitle">'.count($parts).' vom Kunden geprüfte Teilaufträge</p></div></header><div class="wc-section__body">';
        $html.=CustomerTimeSlotBookingLinks::snapshotHtml($order['booking_link_json']??null);
        $html.=\editorjs_html(MailEditorService::applyMap($order['notes_json'],$variables));
        foreach ($parts as $part) {
            $fields=json_decode($part['fields_json'],true,16,JSON_THROW_ON_ERROR);
            $html.='<details class="wc-accordion" open><summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="file-text"></span><span class="wc-accordion__title">Teilauftrag '.(int)$part['position_no'].($fields['reference']!==''?' · '.e($fields['reference']):'').'</span><span class="wc-accordion__chevron" uk-icon="chevron-down"></span></summary><div class="wc-accordion__body"><div class="wc-form-grid">';
            foreach (['pickup'=>'Lieferantenadresse / Abholung','delivery'=>'Lieferadresse / Zustellung'] as $prefix=>$title) {
                $address=$fields[$prefix.'_company']."\n".$fields[$prefix.'_street']."\n".$fields[$prefix.'_zip'].' '.$fields[$prefix.'_city']."\n".CountryDisplayService::name($fields[$prefix.'_country']);
                $html.='<div class="wc-field"><strong>'.e($title).'</strong><div class="wc-field__value">'.nl2br(e($address)).'</div></div>';
            }
            $html.='</div>';
            foreach (['delivery_date','goods'] as $key) if ($fields[$key]!=='') $html.='<p><strong>'.e(TransportOrderFields::LABELS[$key]).':</strong> '.e($fields[$key]).'</p>';
            $html.=\editorjs_html(MailEditorService::applyMap($part['notes_json'],$variables+['{order.reference}'=>$fields['reference']]));
            $html.='<div class="wc-stack">';
            foreach (['order'=>'CMR / Transportauftrag','delivery'=>'Lieferschein'] as $kind=>$label) {
                $url=\App\Tenancy\LeadRequestContext::urlFor('/system/leads/document-download?id='.$leadId.'&document_id='.(int)$part[$kind.'_document_id'],$access);
                $html.='<a class="uk-button uk-button-default" href="'.e($url).'">'.e($label).'</a>';
            }
            $html.='</div></div></details>';
        }
        return $html.'</div></section>';
    }
}
