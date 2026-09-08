<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use App\Core\Audit;

final class LeadCalendarCategoryService
{
    public static function config(PDO $pdo, string $type,bool $offerSent=false): array {
        if($offerSent){
            return [
                'name'=>\App\Services\LeadCalendarSettingsService::get($pdo, 'lead_calendar_category_offer_sent_name','Wenzel – Angebot gesendet'),
                'color'=>\App\Services\LeadCalendarSettingsService::get($pdo, 'lead_calendar_category_offer_sent_color','preset4')
            ];
        }
        $map=[
            'appointment'=>['key'=>'appointment','name'=>'Wenzel – Termin','color'=>'preset0'],
            'phone'=>['key'=>'phone','name'=>'Wenzel – Telefonat','color'=>'preset7'],
            'mail'=>['key'=>'mail','name'=>'Wenzel – Mail','color'=>'preset3'],
            'request'=>['key'=>'request','name'=>'Wenzel – Anfrage','color'=>'preset5'],
            'comment'=>['key'=>'comment','name'=>'Wenzel – Kommentar','color'=>'preset8'],
            'introduction'=>['key'=>'introduction','name'=>'Wenzel – Vorstellung','color'=>'preset3'],
        ];
        $cfg=$map[$type]??$map['mail'];
        return [
            'name'=>\App\Services\LeadCalendarSettingsService::get($pdo, 'lead_calendar_category_'.$cfg['key'].'_name',$cfg['name']),
            'color'=>\App\Services\LeadCalendarSettingsService::get($pdo, 'lead_calendar_category_'.$cfg['key'].'_color',$cfg['color'])
        ];
    }

    public static function ensure(?int $actorId, string $access,string $name,string $color): void {
        $name=trim($name); if($name==='') return;
        $allowed=array_merge(['none'],array_map(static fn($i)=>'preset'.$i,range(0,24)));
        if(!in_array($color,$allowed,true))$color='preset0';
        try{
            $list=\App\Services\GraphClient::request('GET','https://graph.microsoft.com/v1.0/me/outlook/masterCategories?%24top=100',$access);
            foreach(($list['value']??[]) as $row){
                if(mb_strtolower(trim((string)($row['displayName']??'')),'UTF-8')===mb_strtolower($name,'UTF-8')){
                    if((string)($row['color']??'')!==$color && !empty($row['id'])){
                        \App\Services\GraphClient::request('PATCH','https://graph.microsoft.com/v1.0/me/outlook/masterCategories/'.rawurlencode((string)$row['id']),$access,['color'=>$color]);
                    }
                    return;
                }
            }
            \App\Services\GraphClient::request('POST','https://graph.microsoft.com/v1.0/me/outlook/masterCategories',$access,['displayName'=>$name,'color'=>$color]);
        }catch(Throwable $e){
            // Die Termin-Synchronisierung darf bei fehlender Kategorie-Berechtigung nicht blockieren.
            Audit::log('lead.outlook.category_failed',$actorId,'outlook_category',$name,['error'=>$e->getMessage()]);
        }
    }
}
