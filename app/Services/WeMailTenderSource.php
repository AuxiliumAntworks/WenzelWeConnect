<?php
declare(strict_types=1);
namespace App\Services;

use PDO;
use DomainException;
use App\Tenancy\TenantTenderDocuments;

/** Read-only Graph source. Never changes, moves or sends the selected message. */
final class WeMailTenderSource
{
    public static function mailbox(PDO $pdo,int $actor,array $source,bool $lock=false): array
    {
        foreach(['connection_id','mailbox_id'] as $key)if(!isset($source[$key])||!is_int($source[$key])||$source[$key]<1)throw new DomainException('Bitte eine konkrete Mail in WeMail auswählen.');
        if(!is_string($source['message_id']??null)||$source['message_id']===''||strlen($source['message_id'])>2048)throw new DomainException('Keine gültige Mail ausgewählt.');
        $s=$pdo->prepare('SELECT m.*,c.connection_status,c.granted_scopes FROM user_m365_mailboxes m JOIN user_m365_connections c ON c.id=m.connection_id JOIN users u ON u.id=c.user_id WHERE m.id=? AND c.id=? AND c.user_id=? AND u.status="active"'.($lock?' FOR UPDATE':''));
        $s->execute([$source['mailbox_id'],$source['connection_id'],$actor]);$mailbox=$s->fetch(PDO::FETCH_ASSOC);
        if(!$mailbox||!M365MailboxService::canRead($mailbox)||empty($mailbox['can_read_attachments']))throw new DomainException('Die ausgewählte Mail ist mit diesem Postfachzugriff nicht verfügbar.');
        return $mailbox;
    }
    public static function metadata(PDO $pdo,int $actor,array $source): array
    {
        $mailbox=self::mailbox($pdo,$actor,$source);
        $access=M365ConnectionTokenService::accessToken($pdo,$actor,$source['connection_id']);
        $message=GraphClient::request('GET',M365MailboxService::messageUrl($mailbox,$source['message_id']).'?%24select='.rawurlencode('id,internetMessageId,changeKey,parentFolderId,isDraft,sentDateTime,receivedDateTime,lastModifiedDateTime,subject,from,toRecipients,ccRecipients'),$access);
        if(($message['id']??'')!==$source['message_id'])throw new DomainException('Die ausgewählte Mail stimmt nicht mit der geladenen Nachricht überein.');
        self::assertMessage($message);
        return $message;
    }
    public static function assertMessage(array $message): void
    {
        if(empty($message['id'])||empty($message['changeKey']))throw new DomainException('Bitte eine vollständig geladene Mail auswählen.');
    }
    /** Compatibility while the previously deployed inbox service is replaced. */
    public static function assertSent(array $message,array $folder): void
    {
        self::assertMessage($message);
    }
    public static function export(PDO $pdo,int $actor,array $source,string $expected): array
    {
        $message=self::metadata($pdo,$actor,$source);
        if(!hash_equals($expected,(string)$message['changeKey']))throw new DomainException('Die Mail wurde inzwischen geändert. Bitte erneut auswählen.');
        $mailbox=self::mailbox($pdo,$actor,$source);
        $access=M365ConnectionTokenService::accessToken($pdo,$actor,$source['connection_id']);
        $bytes=GraphClient::raw(M365MailboxService::messageUrl($mailbox,$source['message_id'],'/$value'),$access,'message/rfc822');
        self::validateMime($bytes);
        $after=self::metadata($pdo,$actor,$source);
        if(!hash_equals($expected,(string)$after['changeKey']))throw new DomainException('Die Mail wurde während der Übernahme geändert. Bitte erneut auswählen.');
        return ['bytes'=>$bytes,'message'=>$message,'mailbox'=>$mailbox];
    }
    public static function validateMime(string $bytes): void
    {
        if($bytes===''||strlen($bytes)>TenantTenderDocuments::LIMIT)throw new \InvalidArgumentException('Die vollständige Mail darf maximal 20 MiB groß sein.');
        $parts=preg_split('/\r?\n\r?\n/',$bytes,2);$header=$parts[0]??'';
        if(count($parts)!==2||!preg_match('/^(?:From|Date|Subject|MIME-Version|Content-Type):[^\r\n]*/mi',$header))throw new \InvalidArgumentException('Microsoft hat keine vollständige EML-Mail geliefert.');
    }
}
