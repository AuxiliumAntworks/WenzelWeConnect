<?php
declare(strict_types=1);

namespace App\Views;

use App\Services\CountryDisplayService;
use App\Services\TransportOrderFields;

/** Shared, email-safe summary for the internal notice and customer receipt. */
final class TransportOrderMailSummary
{
    public static function render(array $request): string
    {
        $parts=$request['transport_order_parts'];
        $variables=['{customer.name}'=>(string)($request['company_name']??''),'{transport.part_count}'=>(string)count($parts)];
        $html='<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="width:100%;table-layout:fixed;border-collapse:collapse;">';
        $html.='<tr><td style="padding:0 0 12px;color:#111429;font-size:17px;font-weight:800;">Transportauftrag · '.count($parts).' Teilauftrag'.(count($parts)===1?'':'e').'</td></tr>';
        $notes=TransportOrderFields::plainNotes((string)($request['transport_order_notes']??''),$variables);
        if (trim($notes)!=='') $html.='<tr><td style="padding:0 0 14px;color:#273044;font-size:13px;line-height:1.5;">'.nl2br(e($notes)).'</td></tr>';
        foreach ($parts as $i=>$part) {
            $fields=$part['fields'];
            $reference=trim((string)($fields['reference']??''));
            $heading='Teilauftrag '.($i+1).($reference!==''?' · '.$reference:'');
            $html.='<tr><td style="padding:0 0 14px;"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="width:100%;table-layout:fixed;border:1px solid #dfe5ec;border-radius:12px;border-collapse:separate;background:#ffffff;">';
            $html.='<tr><td style="padding:11px 13px;background:#f7f9fb;border-bottom:1px solid #dfe5ec;color:#111429;font-size:14px;font-weight:800;overflow-wrap:anywhere;">'.e($heading).'</td></tr>';
            $html.=self::address('Abholung',(string)($fields['pickup_company']??''),(string)($fields['pickup_street']??''),(string)($fields['pickup_zip']??''),(string)($fields['pickup_city']??''),(string)($fields['pickup_country']??''));
            $html.=self::address('Zustellung',(string)($fields['delivery_company']??''),(string)($fields['delivery_street']??''),(string)($fields['delivery_zip']??''),(string)($fields['delivery_city']??''),(string)($fields['delivery_country']??''));
            $html.=self::detail('Liefertermin',(string)($fields['delivery_date']??''));
            $html.=self::detail('Waren / Mengen laut Dokument',(string)($fields['goods']??''));
            $partNotes=TransportOrderFields::plainNotes((string)($part['notes']??''),$variables+['{order.reference}'=>$reference]);
            $html.=self::detail('Zusatzinformationen',$partNotes);
            $html.='</table></td></tr>';
        }
        return $html.'</table>';
    }

    private static function address(string $label,string $company,string $street,string $zip,string $city,string $country): string
    {
        $place=trim($zip.' '.$city);
        $country=$country!==''?CountryDisplayService::name($country):'';
        $lines=array_filter([$company,$street,$place,$country],static fn(string $value): bool=>trim($value)!=='');
        return self::detail($label,implode("\n",$lines));
    }

    private static function detail(string $label,string $value): string
    {
        if (trim($value)==='') return '';
        return '<tr><td style="padding:9px 13px;border-bottom:1px solid #e5e9ef;"><div style="color:#657084;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;margin-bottom:3px;">'.e($label).'</div><div style="color:#111429;font-size:13px;line-height:1.5;overflow-wrap:anywhere;">'.nl2br(e($value)).'</div></td></tr>';
    }
}
