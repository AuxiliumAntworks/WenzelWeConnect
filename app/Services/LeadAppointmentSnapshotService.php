<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

final class LeadAppointmentSnapshotService
{
    public static function snapshot(PDO $pdo,int $leadId): array {
        if($leadId<1) return [];
        \App\Tenancy\LeadRequestContext::access($pdo)?->requireRecord($leadId);
        $st=$pdo->prepare('SELECT id,customer_id,customer_contact_id,offer_id,responsible_user_id,lead_type_code,subject,location,is_teams_meeting,description,start_at,end_at,source FROM leads WHERE id=:lead_id LIMIT 1');
        $st->execute([':lead_id'=>$leadId]);
        $lead=$st->fetch();
        if(!$lead) return [];
        $attendees=[];
        foreach(\App\Services\LeadAttendeeService::load($pdo,$leadId) as $row){
            $email=mb_strtolower(trim((string)($row['email']??'')),'UTF-8');
            if($email==='') continue;
            $attendees[]=[
                'email'=>$email,
                'name'=>trim((string)($row['display_name']??'')),
                'type'=>trim((string)($row['attendee_type']??'')),
            ];
        }
        usort($attendees,static function(array $a,array $b): int {
            return strcmp($a['email'].'|'.$a['type'].'|'.$a['name'],$b['email'].'|'.$b['type'].'|'.$b['name']);
        });
        $description=trim(str_replace(["\r\n","\r"],["\n","\n"],\App\Services\LeadContentService::text($lead['description']??'')));
        return [
            'customer_id'=>(int)($lead['customer_id']??0),
            'customer_contact_id'=>(int)($lead['customer_contact_id']??0),
            'offer_id'=>(int)($lead['offer_id']??0),
            'responsible_user_id'=>(int)($lead['responsible_user_id']??0),
            'lead_type_code'=>trim((string)($lead['lead_type_code']??'')),
            'subject'=>trim((string)($lead['subject']??'')),
            'location'=>trim((string)($lead['location']??'')),
            'is_teams_meeting'=>!empty($lead['is_teams_meeting']),
            'description'=>$description,
            'start_at'=>trim((string)($lead['start_at']??'')),
            'end_at'=>trim((string)($lead['end_at']??'')),
            'source'=>trim((string)($lead['source']??'')),
            'attendees'=>$attendees,
        ];
    }

    public static function hash(array $snapshot): string {
        if(!$snapshot) return '';
        return hash('sha256',json_encode($snapshot,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION));
    }
}
