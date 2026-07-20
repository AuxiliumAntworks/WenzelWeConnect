<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use PDO;
use RuntimeException;

final class OfferSourceMailService
{
    public function save(PDO $pdo,int $offerId,int $userId,string $messageId,int $connectionId,int $mailboxId,string $folderId,string $subject): void
    {
        if($offerId<=0||trim($messageId)==='')return;
        $selection=\wenzel_m365_mail_selection($pdo,$userId,$connectionId,$mailboxId,$folderId);$mailbox=$selection['mailbox']??null;
        if(!$mailbox)throw new RuntimeException('Das Quellpostfach ist nicht mehr verfügbar.');
        $access=\wenzel_m365_mail_access_token($pdo,$userId,(int)$selection['connection_id']);
        $mime=\wenzel_graph_request_raw(\wenzel_m365_mail_message_url($mailbox,$messageId,'/$value'),$access,'message/rfc822');
        \wenzel_offer_store_source_mail($pdo,$offerId,$mime,$subject);
        Audit::log('offer.source_mail.saved',$userId,'offer',(string)$offerId,['message_id'=>$messageId,'sha256'=>hash('sha256',$mime),'size'=>strlen($mime)]);
    }
}
