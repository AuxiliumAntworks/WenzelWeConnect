<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

final class OfferMailPrefillService
{
    public function apply(PDO $pdo,array $offer,int $userId,string $messageId,int $connectionId,int $mailboxId,string $folderId): array
    {
        $result=['offer'=>$offer,'notice'=>'','error'=>'','subject'=>''];
        if(trim($messageId)==='')return $result;
        try{
            \App\Services\M365ConnectionSchemaService::ensure($pdo);$selection=\App\Services\M365SelectionService::selection($pdo,$userId,$connectionId,$mailboxId,$folderId);$mailbox=$selection['mailbox']??null;if(!$mailbox)throw new \RuntimeException('Das ausgewählte Microsoft-Postfach ist nicht mehr verfügbar.');
            $access=\App\Services\M365ConnectionTokenService::accessToken($pdo,$userId,(int)$selection['connection_id']);$select='id,subject,from,receivedDateTime,bodyPreview,body,hasAttachments';$message=\App\Services\GraphClient::request('GET',\App\Services\M365MailboxService::messageUrl($mailbox,$messageId).'?%24select='.rawurlencode($select),$access);
            $sender=\App\Services\GraphMailMessageService::addressParts(is_array($message['from']??null)?$message['from']:null);$match=\App\Services\LeadMailCustomerService::matchSender($pdo,(string)($sender['email']??''));$subject=trim((string)($message['subject']??''));$result['subject']=$subject;
            $body=is_array($message['body']??null)?$message['body']:[];$content=(string)($body['content']??'');$text=strtolower((string)($body['contentType']??''))==='html'?\App\Services\LeadMailMessageService::plainText($content):trim($content);if($text==='')$text=trim((string)($message['bodyPreview']??''));$received=\App\Services\GraphMailMessageService::dateToDatabase((string)($message['receivedDateTime']??''));
            if((int)($match['customer_id']??0)>0){$offer['customer_id']=(int)$match['customer_id'];$offer['customer_contact_id']=(int)($match['contact_id']??0);}if($subject!=='')$offer['title']=$subject;
            $header='Übernommene Kundenmail'."\n".'Von: '.trim((string)($sender['name']??'').((string)($sender['email']??'')!==''?' <'.(string)$sender['email'].'>':''))."\n".'Empfangen: '.($received?:'—')."\n".'Betreff: '.($subject!==''?$subject:'(ohne Betreff)');$offer['internal_note']=trim($header."\n\n".$text);
            $result['offer']=$offer;$result['notice']='Kundenmail wurde übernommen. '.(string)($match['label']??'Kundenzuordnung bitte prüfen.');
        }catch(Throwable $e){$result['error']='Die Kundenmail konnte nicht übernommen werden: '.$e->getMessage();}
        return $result;
    }
}
