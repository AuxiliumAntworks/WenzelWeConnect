<?php
declare(strict_types=1);
namespace App\Services;

use PDO;
use App\Core\DatabaseSchema;

final class MailOfferSourceService
{
    public static function selection(PDO $pdo,int $actor,array $input): array
    {
        $connection=(int)($input['connection_id']??0);$mailbox=(int)($input['mailbox_id']??0);
        if($connection<1||$mailbox<1)throw new \DomainException('Bitte eine konkrete Nachricht in WeMail auswählen.');
        $selection=M365SelectionService::selection($pdo,$actor,$connection,$mailbox,(string)($input['folder_id']??''));
        // selection() normally falls back to a different mailbox; never do so for an explicit source.
        if(empty($selection['mailbox']) || (int)$selection['connection_id']!==$connection || (int)$selection['mailbox_id']!==$mailbox)throw new \DomainException('Das ausgewählte Postfach ist nicht mehr zugänglich.');
        return $selection;
    }
    public static function load(PDO $pdo,int $actor,array $input): array
    {
        $selection=self::selection($pdo,$actor,$input);
        $id=$input['message_id']??'';
        if(!is_string($id)||$id===''||strlen($id)>2048)throw new \InvalidArgumentException('Keine gültige Mail ausgewählt.');
        $access=M365ConnectionTokenService::accessToken($pdo,$actor,(int)$selection['connection_id']);
        $message=GraphClient::request('GET',M365MailboxService::messageUrl($selection['mailbox'],$id).'?%24select='.rawurlencode('id,internetMessageId,subject,from,body,receivedDateTime,hasAttachments'),$access);
        $body=$message['body']??[];
        $text=strtolower((string)($body['contentType']??''))==='html'?LeadMailMessageService::plainText((string)($body['content']??'')):trim((string)($body['content']??''));
        if($text==='')throw new \InvalidArgumentException('Diese Mail enthält keinen lesbaren Text. Bitte die Anfrage zuerst als Mailtext bereitstellen.');
        if(mb_strlen($text)>MailOfferAiService::MAX_TEXT)throw new \InvalidArgumentException('Die Mail enthält mehr als 20.000 Zeichen. Bitte die konkrete Anfrage als kürzere Mail öffnen.');
        $sender=GraphMailMessageService::addressParts($message['from']??null);
        return ['message_id'=>$id,'connection_id'=>(int)$selection['connection_id'],'mailbox_id'=>(int)$selection['mailbox_id'],'folder_id'=>$selection['folder_id'],
            'subject'=>(string)($message['subject']??''),'text'=>$text,'sender'=>$sender,'has_attachments'=>!empty($message['hasAttachments']),
            'match'=>self::match($pdo,(string)($sender['email']??''))];
    }
    public static function match(PDO $pdo,string $email): array
    {
        $empty=['customer_id'=>0,'contact_id'=>0,'label'=>'Keine eindeutige E-Mail-Zuordnung. Bitte Kunde und Ansprechpartner im nächsten Schritt auswählen.'];
        if(!filter_var($email,FILTER_VALIDATE_EMAIL))return $empty;
        $email=mb_strtolower(trim($email));$candidates=[];$contacts=[];
        $active=DatabaseSchema::hasColumn($pdo,'customers','status')?" AND c.status<>'archived'":'';
        if(DatabaseSchema::hasColumn($pdo,'customers','email')){
            $s=$pdo->prepare('SELECT c.id,c.name FROM customers c WHERE LOWER(TRIM(c.email))=?'.$active);$s->execute([$email]);
            foreach($s->fetchAll(PDO::FETCH_ASSOC) as $row)$candidates[(int)$row['id']]=$row['name'];
        }
        $conditions=['LOWER(TRIM(cc.email))=?'];$params=[$email];
        if(DatabaseSchema::hasColumn($pdo,'customer_contacts','email_secondary')){$conditions[]='LOWER(TRIM(cc.email_secondary))=?';$params[]=$email;}
        $contactActive=DatabaseSchema::hasColumn($pdo,'customer_contacts','status')?" AND cc.status='active'":'';
        // Funktionspostfächer werden nicht automatisch Ansprechpartner (Nutzerauftrag 19.11.2026).
        $contactActive.=\App\Services\CustomerContactFunctionMailbox::selectionFilterSql($pdo,'cc');
        $s=$pdo->prepare('SELECT cc.id,cc.customer_id,c.name FROM customer_contacts cc JOIN customers c ON c.id=cc.customer_id WHERE ('.implode(' OR ',$conditions).')'.$active.$contactActive);$s->execute($params);
        foreach($s->fetchAll(PDO::FETCH_ASSOC) as $row){$candidates[(int)$row['customer_id']]=$row['name'];$contacts[(int)$row['id']]=(int)$row['customer_id'];}
        if(count($candidates)!==1)return $empty;
        return ['customer_id'=>(int)array_key_first($candidates),'contact_id'=>count($contacts)===1?(int)array_key_first($contacts):0,
            'label'=>'Kunde anhand der E-Mail-Adresse erkannt: '.reset($candidates).(count($contacts)===1?' · Ansprechpartner erkannt.':' · Ansprechpartner bitte auswählen.')];
    }
    public static function catalog(PDO $pdo): array
    {
        $deleted=DatabaseSchema::hasColumn($pdo,'offer_blocks','deleted_at')?' AND deleted_at IS NULL':'';
        $rows=$pdo->query('SELECT * FROM offer_blocks WHERE is_active=1'.$deleted.' ORDER BY sort_order,name,id')->fetchAll(PDO::FETCH_ASSOC);
        $catalog=[];
        foreach($rows as $row){
            $editor=OfferBlockEditorRegistry::kind($row);
            if(in_array($editor,['contact_group','contact_placeholder','logistics_group'],true))continue;
            $row['id']=(int)$row['id'];$row['editor']=$editor;$catalog[$row['id']]=$row;
        }
        return $catalog;
    }
}
