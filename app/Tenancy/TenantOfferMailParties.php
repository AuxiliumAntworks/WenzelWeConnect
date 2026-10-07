<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use PDO;

/** Read-only sender/recipient data for the existing customer-PDF mail form. */
final class TenantOfferMailParties
{
    public function __construct(private readonly PDO $pdo) {}

    /** Keys intentionally match offers/send-mail; this does not send, grant or create portal links. */
    public function data(int $actor,int $tenant,int $offerId,array $input=[]): array
    {
        if($this->pdo->inTransaction())throw new \LogicException('Mail form preparation owns its read snapshot.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction();
        try{$result=$this->build($actor,$tenant,$offerId,$input);$this->pdo->commit();return $result;}
        catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }

    /** Reuse only the matching authorized mail snapshot; never start a nested transaction. */
    public function inSnapshot(int $actor,int $tenant,int $offerId,array $input=[]): array
    {
        TenantOfferMailReadSnapshot::assertCurrent($this->pdo,$actor,$tenant,$offerId,'pdf.send');
        return $this->build($actor,$tenant,$offerId,$input);
    }

    private function build(int $actor,int $tenant,int $offerId,array $input): array
    {
        $explicit=TenantOfferPersonalSender::mailboxId($input);
        $access=new TenantOfferAccess($this->pdo);
        $offer=$access->offer($actor,$tenant,$offerId,'pdf.send');
        $access->customer($tenant,(int)$offer['customer_id']);
        $s=$this->pdo->prepare('SELECT c.name AS customer_name,c.customer_logo_path,c.email AS customer_email,
            cc.id AS selected_contact_id,cc.email AS contact_email,cc.salutation AS contact_salutation,
            cc.title AS contact_title,cc.first_name AS contact_first_name,cc.last_name AS contact_last_name,
            cc.first_name,cc.last_name
            FROM customers c LEFT JOIN customer_contacts cc ON cc.id=? AND cc.customer_id=c.id WHERE c.id=?');
        $s->execute([(int)($offer['customer_contact_id']??0),(int)$offer['customer_id']]);
        $customer=$s->fetch(PDO::FETCH_ASSOC);
        if(!$customer || ((int)($offer['customer_contact_id']??0)>0 && !$customer['selected_contact_id'])) {
            throw new DomainException('Der Hauptansprechpartner gehört nicht zum Unternehmen des Angebots. Bitte die Zuordnung prüfen.');
        }
        unset($customer['selected_contact_id']);
        $offer+=$customer;
        $toDefault=trim((string)(($offer['contact_email']??'')?:($offer['customer_email']??'')));
        // Same primary/receive_email/order/deduplication rules as OfferCustomerContactService.
        // Explicit offer/tenant/customer join, no ensureSchema or implicit contact backfill on GET.
        $s=$this->pdo->prepare('SELECT cc.email FROM offer_customer_contacts occ
            JOIN offers o ON o.id=occ.offer_id AND o.tenant_id=?
            JOIN customer_contacts cc ON cc.id=occ.customer_contact_id AND cc.customer_id=o.customer_id
            WHERE o.id=? AND occ.is_primary=0 AND occ.receive_email=1
            ORDER BY occ.is_primary DESC,occ.sort_order,cc.last_name,cc.first_name,cc.id');
        $s->execute([$tenant,$offerId]);$emails=[];
        foreach($s->fetchAll(PDO::FETCH_COLUMN) as $email) {
            $email=trim((string)$email);
            if($email!=='' && filter_var($email,FILTER_VALIDATE_EMAIL))$emails[]=$email;
        }
        $ccDefault=implode(', ',array_values(array_unique($emails)));
        $options=(new TenantM365SenderAccess($this->pdo))->options($actor,$tenant);
        $s=$this->pdo->prepare('SELECT last_sender_mailbox_id,default_sender_mailbox_id FROM user_m365_mail_preferences WHERE user_id=?');
        $s->execute([$actor]);$preferences=$s->fetch(PDO::FETCH_ASSOC)?:[];
        $selected=self::selection($options,$preferences,$explicit);
        $senderOptions=array_map(self::presentation(...),$options);
        $senderSelected=$selected===null?null:self::presentation($selected);
        return compact('offer','toDefault','ccDefault','senderOptions','senderSelected');
    }

    private static function selection(array $options,array $preferences,?int $explicit): ?array
    {
        if($explicit!==null) {
            foreach($options as $option)if((int)$option['id']===$explicit)return $option;
            throw new DomainException('Das gewählte Microsoft-Absenderpostfach ist für diesen Benutzer und Mandanten nicht freigegeben.');
        }
        // Preserve the existing last/default/first ordering within the permitted subset.
        $preferred=(int)($preferences['last_sender_mailbox_id']??$preferences['default_sender_mailbox_id']??0);
        foreach($options as $option)if((int)$option['id']===$preferred)return $option;
        foreach($options as $option)if(!empty($option['is_default_sender']))return $option;
        return $options[0]??null;
    }

    private static function presentation(array $sender): array
    {
        // No OAuth material, internal grant metadata or another user's account data in the view.
        return array_intersect_key($sender,array_flip(['id','connection_id','mailbox_address','display_name','mailbox_type','connection_email','connection_name']));
    }
}
