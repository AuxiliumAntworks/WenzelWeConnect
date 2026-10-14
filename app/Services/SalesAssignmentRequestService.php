<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use RuntimeException;
use Throwable;
use App\Core\Audit;

final class SalesAssignmentRequestService
{
    public static function target(PDO $pdo,string $type,int $id,bool $lock=false): array
    {
        if(!in_array($type,['customer','offer'],true)||$id<1)throw new RuntimeException('Ungültiger Bezug für die Kundenbetreuer-Änderung.');
        $sql=$type==='customer'?'SELECT id,name AS label FROM customers WHERE id=:id':'SELECT offers.*,offer_number AS label FROM offers WHERE id=:id';
        $stmt=$pdo->prepare($sql.($lock?' FOR UPDATE':''));$stmt->execute([':id'=>$id]);$row=$stmt->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new RuntimeException('Kunde oder Angebot wurde nicht gefunden.');
        return $row;
    }
    public static function current(PDO $pdo,string $type,int $id): array
    {
        $ids=$type==='customer'?[SalesAssignmentService::customerSalesId($pdo,$id)]:SalesAssignmentService::offerSalesIds($pdo,$id);
        $ids=array_values(array_unique(array_filter($ids)));sort($ids);return $ids;
    }
    public static function create(PDO $pdo,string $type,int $id,int $contactId,string $reason,int $actorId,?MailTransport $transport=null): array
    {
        if($actorId<1)throw new RuntimeException('Benutzer fehlt.');
        $reason=trim($reason);if($reason===''||mb_strlen($reason)>4000)throw new RuntimeException('Bitte eine Begründung mit höchstens 4.000 Zeichen eingeben.');
        if($contactId<0)throw new RuntimeException('Ungültiger Kundenbetreuer.');
        SalesAssignmentService::validIds($pdo,[$contactId]);SalesAssignmentRequestSchema::ensure($pdo);
        $pdo->beginTransaction();
        try {
            self::target($pdo,$type,$id,true);$previous=self::current($pdo,$type,$id);
            if($previous===($contactId>0?[$contactId]:[]))throw new RuntimeException('Diese Kundenbetreuer-Zuordnung besteht bereits.');
            $pending=$pdo->prepare("SELECT * FROM sales_assignment_requests WHERE entity_type=:type AND entity_id=:id AND requested_by=:actor AND status='pending' ORDER BY id DESC LIMIT 1");
            $pending->execute([':type'=>$type,':id'=>$id,':actor'=>$actorId]);
            if($row=$pending->fetch(PDO::FETCH_ASSOC)){$pdo->commit();return $row;}
            $key=bin2hex(random_bytes(16));$recipient=SalesAssignmentSettingsService::config($pdo)['recipient_id'];
            $stmt=$pdo->prepare("INSERT INTO sales_assignment_requests (request_key,entity_type,entity_id,previous_sales_json,requested_contact_id,reason,status,requested_by,notify_user_id,notification_status,created_at) VALUES (:key,:type,:id,:previous,:contact,:reason,'pending',:actor,:recipient,'pending',NOW())");
            $stmt->execute([':key'=>$key,':type'=>$type,':id'=>$id,':previous'=>json_encode($previous,JSON_THROW_ON_ERROR),':contact'=>$contactId?:null,':reason'=>$reason,':actor'=>$actorId,':recipient'=>$recipient?:null]);
            $stmt=$pdo->prepare('SELECT * FROM sales_assignment_requests WHERE request_key=:key');$stmt->execute([':key'=>$key]);$request=$stmt->fetch(PDO::FETCH_ASSOC);
            $pdo->commit();
        } catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
        Audit::log('sales_assignment.requested',$actorId,$type,(string)$id,['request_id'=>(int)$request['id'],'requested_contact_id'=>$contactId?:null]);
        return self::notify($pdo,$request,$transport);
    }
    public static function notify(PDO $pdo,array $request,?MailTransport $transport=null): array
    {
        $status='failed';$error='';
        try {
            $recipient=SalesAssignmentSettingsService::recipient($pdo,(int)($request['notify_user_id']??0));
            if(!$recipient)throw new RuntimeException('Kein aktiver berechtigter Benutzer als Benachrichtigungsempfänger konfiguriert.');
            $target=self::target($pdo,(string)$request['entity_type'],(int)$request['entity_id']);
            $subject='Kundenbetreuer-Änderung angefordert: '.(string)$target['label'];
            $requested=(int)($request['requested_contact_id']??0);
            $names=self::contactNames($pdo,[$requested]);
            $desired=$requested>0?($names[$requested]??('Kontakt #'.$requested)):'Zuordnung entfernen';
            $body='<p>Gewünschter Kundenbetreuer: '.e($desired).'</p><p>Für '.e((string)$target['label']).' wurde eine Änderung der Kundenbetreuer-Zuordnung angefordert.</p><p>'.nl2br(e((string)$request['reason'])).'</p><p><a href="'.e(rtrim(\App\Services\ApplicationUrlService::publicBase($_SERVER),'/').'/system/sales-assignment-requests#request-'.(int)$request['id']).'">Anforderung prüfen</a></p>';
            [$from,$name,$reply]=MailSenderService::context([]);
            if (!UserNotificationPreferenceService::enabled($pdo,(int)$recipient['id'],'sales_assignment_requested')) {
                $pdo->prepare('UPDATE sales_assignment_requests SET notification_status=:status,notification_error=:error WHERE id=:id')->execute([':status'=>'pending',':error'=>'E-Mail vom Empfänger deaktiviert.',':id'=>(int)$request['id']]);
                return array_replace($request,['notification_status'=>'pending','notification_error'=>'E-Mail vom Empfänger deaktiviert.']);
            }
            if(!MailDeliveryService::text((string)$recipient['email'],$subject,$body,$from,$name,$reply,'','',true,null,$transport))throw new RuntimeException('Benachrichtigung konnte nicht übergeben werden.');
            $status='sent';
        } catch(Throwable $e){$error=$e->getMessage();error_log('Sales assignment request notification failed: '.$error);}
        $pdo->prepare('UPDATE sales_assignment_requests SET notification_status=:status,notification_error=:error WHERE id=:id')->execute([':status'=>$status,':error'=>$error?:null,':id'=>(int)$request['id']]);
        return array_replace($request,['notification_status'=>$status,'notification_error'=>$error]);
    }
    public static function decide(PDO $pdo,int $id,bool $approve,string $note,int $actorId,bool $canManage): void
    {
        if(!$canManage||!SalesAssignmentSettingsService::allows($pdo,$actorId))throw new RuntimeException('Nur definierte Benutzer dürfen Anforderungen entscheiden.');
        SalesAssignmentRequestSchema::ensure($pdo);$pdo->beginTransaction();
        try {
            $stmt=$pdo->prepare('SELECT * FROM sales_assignment_requests WHERE id=:id FOR UPDATE');$stmt->execute([':id'=>$id]);$r=$stmt->fetch(PDO::FETCH_ASSOC);
            if(!$r)throw new RuntimeException('Anforderung nicht gefunden.');
            if($r['status']!=='pending')throw new RuntimeException('Diese Anforderung wurde bereits entschieden.');
            if($approve){
                $target=self::target($pdo,(string)$r['entity_type'],(int)$r['entity_id'],true);
                if(self::current($pdo,(string)$r['entity_type'],(int)$r['entity_id'])!==json_decode($r['previous_sales_json'],true,512,JSON_THROW_ON_ERROR))throw new RuntimeException('Die Zuordnung wurde inzwischen geändert. Bitte eine neue Anforderung erstellen.');
                if($r['entity_type']==='offer'&&OfferEditLockService::isLocked($target))throw new RuntimeException('Das Angebot zuerst zur Bearbeitung öffnen.');
                $sales=(int)($r['requested_contact_id']??0);
                if($r['entity_type']==='customer')SalesAssignmentService::saveCustomer($pdo,(int)$r['entity_id'],$sales,true);
                else SalesAssignmentService::saveOffer($pdo,(int)$r['entity_id'],$sales>0?[$sales]:[],true);
            }
            $status=$approve?'approved':'rejected';
            $pdo->prepare('UPDATE sales_assignment_requests SET status=:status,decided_by=:actor,decision_note=:note,decided_at=NOW() WHERE id=:id')->execute([':status'=>$status,':actor'=>$actorId,':note'=>mb_substr(trim($note),0,4000),':id'=>$id]);
            $pdo->commit();
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
        Audit::log('sales_assignment.'.$status,$actorId,(string)$r['entity_type'],(string)$r['entity_id'],['request_id'=>$id,'requested_contact_id'=>$r['requested_contact_id']]);
    }
    public static function rows(PDO $pdo): array
    {
        SalesAssignmentRequestSchema::ensure($pdo);
        $rows=$pdo->query("SELECT r.*,u.name AS requester_name,wc.name AS requested_contact_name,c.name AS customer_name,o.offer_number FROM sales_assignment_requests r LEFT JOIN users u ON u.id=r.requested_by LEFT JOIN wenzel_contacts wc ON wc.id=r.requested_contact_id LEFT JOIN customers c ON r.entity_type='customer' AND c.id=r.entity_id LEFT JOIN offers o ON r.entity_type='offer' AND o.id=r.entity_id ORDER BY CASE WHEN r.status='pending' THEN 0 ELSE 1 END,r.id DESC LIMIT 200")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $ids=[];
        foreach($rows as $row)$ids=array_merge($ids,json_decode((string)$row['previous_sales_json'],true) ?: []);
        $names=self::contactNames($pdo,$ids);
        foreach($rows as &$row){
            $previous=json_decode((string)$row['previous_sales_json'],true) ?: [];
            $row['previous_sales_label']=implode(', ',array_map(static fn($id): string=>$names[(int)$id]??('Kontakt #'.(int)$id),$previous)) ?: 'Keine Zuordnung';
        }
        unset($row);
        return $rows;
    }
    public static function contactNames(PDO $pdo,array $ids): array
    {
        $ids=array_values(array_unique(array_filter(array_map('intval',$ids))));
        if(!$ids)return [];
        $stmt=$pdo->prepare('SELECT id,name FROM wenzel_contacts WHERE id IN ('.implode(',',array_fill(0,count($ids),'?')).')');
        $stmt->execute($ids);return $stmt->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
    }
}
