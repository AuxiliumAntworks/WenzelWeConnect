<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\{Auth,SysadminAccess};
use App\Tenancy\OfferReadMode;
use PDO;
use DomainException;

/** Independent document-order codes; no address defaults or changes to legacy codes. */
final class TransportOrderAccessManagement
{
    public static function available(): bool
    {
        return TransportOrderService::enabled() && !OfferReadMode::enabled();
    }

    public static function find(PDO $pdo,int $customer): ?array
    {
        $q=$pdo->prepare("SELECT id,customer_id,token_hash,token_cipher,is_active,expires_at FROM customer_request_access_tokens WHERE customer_id=? AND access_type='document_order' LIMIT 1");
        $q->execute([$customer]);$row=$q->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        $row['code']=CustomerAccessCipher::decrypt($pdo,$row['token_cipher']);
        $row['version']=self::version($row);
        return $row;
    }

    private static function version(array $row): string
    {
        return hash('sha256',json_encode([(int)$row['id'],$row['token_hash'],(int)$row['is_active'],$row['expires_at']]));
    }

    private static function authorize(PDO $pdo,int $actor): void
    {
        if (!self::available()) throw new DomainException('Der Dokument-Bestellzugang ist derzeit nicht verfügbar.');
        $q=$pdo->prepare("SELECT id FROM users WHERE id=? AND status='active' FOR UPDATE");$q->execute([$actor]);
        if (!$q->fetchColumn()) throw new DomainException('Keine Berechtigung zur Verwaltung von Kundenzugängen.');
        // Lock current assignments as well as account activity during the credential change.
        $q=$pdo->prepare('SELECT r.id FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=? FOR UPDATE');$q->execute([$actor]);$q->fetchAll();
        if (Auth::viewAsRoleId()===null && SysadminAccess::allows($pdo,$actor,true)) return;
        if (!Auth::can('customers.edit')) throw new DomainException('Keine Berechtigung zur Verwaltung von Kundenzugängen.');
    }

    public static function change(PDO $pdo,int $customer,string $action,string $version=''): void
    {
        if (!in_array($action,['create','rotate','activate','deactivate'],true)) throw new DomainException('Ungültige Zugangsaktion.');
        if ($pdo->inTransaction()) throw new \LogicException('Access management owns its transaction.');
        $actor=(int)($_SESSION['user_id']??0);
        $pdo->beginTransaction();
        try {
            self::authorize($pdo,$actor);
            $q=$pdo->prepare('SELECT id,status FROM customers WHERE id=? FOR UPDATE');$q->execute([$customer]);$company=$q->fetch(PDO::FETCH_ASSOC);
            if (!$company) throw new DomainException('Kunde nicht gefunden.');
            if ($action!=='deactivate' && in_array($company['status'],['blocked','archived'],true)) throw new DomainException('Für gesperrte oder archivierte Kunden kann kein Zugang aktiviert werden.');
            $q=$pdo->prepare("SELECT id,token_hash,is_active,expires_at FROM customer_request_access_tokens WHERE customer_id=? AND access_type='document_order' FOR UPDATE");$q->execute([$customer]);$row=$q->fetch(PDO::FETCH_ASSOC);
            // Repeated creation must neither rotate nor reactivate an existing code.
            if ($action==='create' && $row) {$pdo->commit();return;}
            if ($action!=='create' && (!$row || !hash_equals(self::version($row),$version))) throw new DomainException('Der Zugang wurde inzwischen geändert. Bitte die Seite neu laden.');
            if (in_array($action,['create','rotate'],true)) {
                $code=CustomerAccessCodeService::generate();
                $hash=hash_hmac('sha256',CustomerAccessCodeService::normalize($code),CustomerAccessCipher::key($pdo));
                $cipher=CustomerAccessCipher::encrypt($pdo,$code);
                if ($action==='create') {
                    $q=$pdo->prepare("INSERT INTO customer_request_access_tokens (customer_id,token_hash,token_cipher,token_prefix,access_type,is_active,created_by,updated_by,created_at,updated_at) VALUES (?,?,?,?,'document_order',1,?,?,NOW(),NOW())");
                    $q->execute([$customer,$hash,$cipher,substr($code,0,8),$actor,$actor]);$accessId=(int)$pdo->lastInsertId();
                } else {
                    $q=$pdo->prepare('UPDATE customer_request_access_tokens SET token_hash=?,token_cipher=?,token_prefix=?,last_used_at=NULL,use_count=0,updated_by=?,updated_at=NOW() WHERE id=?');
                    $q->execute([$hash,$cipher,substr($code,0,8),$actor,$row['id']]);$accessId=(int)$row['id'];
                }
            } else {
                $q=$pdo->prepare('UPDATE customer_request_access_tokens SET is_active=?,updated_by=?,updated_at=NOW() WHERE id=?');
                $q->execute([$action==='activate'?1:0,$actor,$row['id']]);$accessId=(int)$row['id'];
            }
            // Audit failure must roll back the access change. Never include codes or ciphers.
            $q=$pdo->prepare('INSERT INTO audit_logs (user_id,event_type,entity_type,entity_id,ip_address,user_agent,message,new_data,created_at) VALUES (?,?,?,?,?,?,?,?,NOW())');
            $q->execute([$actor,'customer.document_order_access.'.$action,'customer',(string)$customer,substr((string)($_SERVER['REMOTE_ADDR']??''),0,45),substr((string)($_SERVER['HTTP_USER_AGENT']??''),0,255),'Dokument-Bestellzugang geändert',json_encode(['access_id'=>$accessId,'action'=>$action],JSON_THROW_ON_ERROR)]);
            $pdo->commit();
        } catch (\Throwable $e) {if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public static function configureForm(PDO $pdo,int $customer,string $version,mixed $recipients,mixed $bookingLink): void
    {
        if ($pdo->inTransaction()) throw new \LogicException('Document form settings own their transaction.');
        $normalized=PublicRequestSettingsService::validateDocumentRecipients($recipients);
        if (!CustomerDocumentOrderFormSettings::ready($pdo)) throw new DomainException('Die Formulareinstellungen stehen nach der Datenbankaktualisierung zur Verfügung (Migration 466).');
        $actor=(int)($_SESSION['user_id']??0);
        $pdo->beginTransaction();
        try {
            self::authorize($pdo,$actor);
            $q=$pdo->prepare('SELECT id,status,document_order_internal_to,document_order_booking_link_id,time_slot_booking_links_json FROM customers WHERE id=? FOR UPDATE');
            $q->execute([$customer]);$row=$q->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new DomainException('Kunde nicht gefunden.');
            if (!hash_equals(CustomerDocumentOrderFormSettings::version($row),$version)) throw new DomainException('Die Formulareinstellungen wurden inzwischen geändert. Bitte die Seite neu laden.',409);
            $links=CustomerTimeSlotBookingLinks::normalize(json_decode((string)($row['time_slot_booking_links_json']??''),true)?:[]);
            $selected=CustomerDocumentOrderFormSettings::validateBookingLink($bookingLink,$links);
            $q=$pdo->prepare('UPDATE customers SET document_order_internal_to=?,document_order_booking_link_id=? WHERE id=?');
            $q->execute([$normalized?:null,$selected?:null,$customer]);
            $q=$pdo->prepare('INSERT INTO audit_logs (user_id,event_type,entity_type,entity_id,ip_address,user_agent,message,new_data,created_at) VALUES (?,?,?,?,?,?,?,?,NOW())');
            $q->execute([$actor,'customer.document_order_form.updated','customer',(string)$customer,substr((string)($_SERVER['REMOTE_ADDR']??''),0,45),substr((string)($_SERVER['HTTP_USER_AGENT']??''),0,255),'Dokument-Bestellformular eingestellt',json_encode(['recipient_count'=>$normalized===''?0:count(explode(',',$normalized)),'booking_link_selected'=>$selected!==''],JSON_THROW_ON_ERROR)]);
            $pdo->commit();
        } catch (\Throwable $error) {if($pdo->inTransaction())$pdo->rollBack();throw $error;}
    }
}
