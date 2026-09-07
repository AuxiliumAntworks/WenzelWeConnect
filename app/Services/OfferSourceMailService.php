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
        $selection=\App\Services\M365SelectionService::selection($pdo,$userId,$connectionId,$mailboxId,$folderId);$mailbox=$selection['mailbox']??null;
        if(!$mailbox)throw new RuntimeException('Das Quellpostfach ist nicht mehr verfügbar.');
        $access=\App\Services\M365ConnectionTokenService::accessToken($pdo,$userId,(int)$selection['connection_id']);
        $mime=\App\Services\GraphClient::raw(\App\Services\M365MailboxService::messageUrl($mailbox,$messageId,'/$value'),$access,'message/rfc822');
        \App\Services\OfferSourceMailStorageService::store($pdo,$offerId,$mime,$subject, $userId);
        Audit::log('offer.source_mail.saved',$userId,'offer',(string)$offerId,['message_id'=>$messageId,'sha256'=>hash('sha256',$mime),'size'=>strlen($mime)]);
    }
}
