<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\{Audit,DatabaseSchema};
use PDO;
use RuntimeException;

final class LeadMailContactService
{
    public static function addresses(array $message, array $mailbox, array $user): array
    {
        $from=strtolower(trim((string)($message['from']['emailAddress']['address']??'')));
        $own=array_filter(array_map(static fn($email):string=>strtolower(trim((string)$email)),[$mailbox['mailbox_address']??'', $user['email']??'']));
        $addresses=[$from];
        if(in_array($from,$own,true)){
            $addresses=[];
            foreach(array_merge($message['toRecipients']??[],$message['ccRecipients']??[]) as $recipient){
                $email=strtolower(trim((string)($recipient['emailAddress']['address']??'')));
                if(!in_array($email,$own,true)){$addresses[]=$email;}
            }
        }
        return array_values(array_unique(array_filter($addresses)));
    }

    public static function options(PDO $pdo, int $customerId): array
    {
        if($customerId<1){return [];}
        $columns=DatabaseSchema::columns($pdo,'customer_contacts');
        $where='customer_id=:customer_id';
        if(isset($columns['status'])){$where.=" AND status='active'";}
        if(isset($columns['deleted_at'])){$where.=' AND deleted_at IS NULL';}
        // Funktionspostfächer sind keine Lead-Ansprechpartner (Nutzerauftrag 19.11.2026, Migration 522).
        if(isset($columns['is_function_mailbox'])){$where.=' AND COALESCE(is_function_mailbox,0)=0';}
        $stmt=$pdo->prepare('SELECT id,first_name,last_name,email FROM customer_contacts WHERE '.$where.' ORDER BY last_name,first_name,id');
        $stmt->execute([':customer_id'=>$customerId]);
        return array_map(static function(array $row):array {
            $name=PersonNameService::listLabel($row);
            $email=trim((string)$row['email']);
            return ['id'=>(int)$row['id'],'name'=>($name!==''?$name:'Ansprechpartner #'.$row['id']).($email!==''?' · '.$email:''),'email'=>strtolower($email)];
        },array_values(PersonNameService::sorted($stmt->fetchAll(PDO::FETCH_ASSOC))));
    }

    public static function suggested(array $options, array $addresses): int
    {
        $matches=array_values(array_filter($options,static fn(array $item):bool=>$item['email']!==''&&in_array($item['email'],$addresses,true)));
        return count($matches)===1?(int)$matches[0]['id']:0;
    }

    public static function validate(PDO $pdo, int $customerId, int $contactId): void
    {
        if($contactId===0){return;}
        foreach(self::options($pdo,$customerId) as $option){if($option['id']===$contactId){return;}}
        throw new RuntimeException('Bitte einen aktiven Ansprechpartner des ausgewählten Unternehmens auswählen.');
    }

    // Called inside the mail import transaction so contact and mail are saved together.
    public static function apply(PDO $pdo, int $leadId, int $customerId, int $contactId, ?int $actorId): void
    {
        if($contactId===0){return;}
        \App\Tenancy\LeadRecordAccess::forRecord($pdo,(int)$actorId,$leadId)?->requireRecord($leadId,true);
        self::validate($pdo,$customerId,$contactId);
        $stmt=$pdo->prepare('SELECT customer_contact_id FROM leads WHERE id=:id AND customer_id=:customer_id');
        $stmt->execute([':id'=>$leadId,':customer_id'=>$customerId]);
        $row=$stmt->fetch(PDO::FETCH_ASSOC);
        if(!$row){throw new RuntimeException('Die Firmenzuordnung des Leads hat sich geändert. Bitte erneut auswählen.');}
        $previous=(int)($row['customer_contact_id']??0);
        if($previous===$contactId){return;}
        $pdo->prepare('UPDATE leads SET customer_contact_id=:contact_id WHERE id=:id AND customer_id=:customer_id')->execute([':contact_id'=>$contactId,':id'=>$leadId,':customer_id'=>$customerId]);
        Audit::log('lead.mail_contact_assigned',$actorId,'lead',(string)$leadId,['previous_contact_id'=>$previous,'customer_contact_id'=>$contactId]);
    }
}
