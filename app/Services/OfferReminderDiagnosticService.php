<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use DateTimeInterface;
use App\Core\DatabaseSchema;

final class OfferReminderDiagnosticService
{
    public static function deliverySourceLabel(array $offer): string {
        if (trim((string)($offer['delivered_at'] ?? '')) !== '') { return 'delivered_at'; }
        if (trim((string)($offer['sent_at'] ?? '')) !== '') { return 'sent_at'; }
        if (trim((string)($offer['mail_log_sent_at'] ?? '')) !== '') { return 'Mailprotokoll'; }
        return 'fehlt';
    }

    public static function customerEmail(array $offer): string {
        $email = trim((string)($offer['customer_contact_email'] ?? ''));
        if ($email !== '') { return $email; }
        return trim((string)($offer['customer_email'] ?? ''));
    }

    public static function check(PDO $pdo, array $offer, string $type, ?DateTimeInterface $now = null): array {
        $isCustomer = $type === 'customer';
        $enabled = $isCustomer ? \App\Services\OfferReminderSettingsService::customerEnabled($pdo) : \App\Services\OfferReminderSettingsService::salesEnabled($pdo);
        $days = $isCustomer ? \App\Services\OfferReminderSettingsService::customerDays($pdo) : \App\Services\OfferReminderSettingsService::salesDays($pdo);
        $repeatDays = $isCustomer ? \App\Services\OfferReminderSettingsService::customerRepeatDays($pdo) : \App\Services\OfferReminderSettingsService::salesRepeatDays($pdo);
        $statusAllowed = \App\Services\OfferReminderScheduleService::statusAllowed($pdo, (string)($offer['status'] ?? ''), $type);
        $recipient = '';
        if ($isCustomer) {
            $recipient = self::customerEmail($offer);
        } else {
            $sales = \App\Services\OfferReminderScheduleService::salesContact($pdo, (int)($offer['id'] ?? 0));
            $recipient = trim((string)($sales['email'] ?? ''));
        }
        return OfferReminderDecisionService::check($offer, $type, $enabled, $days, $repeatDays, $statusAllowed, $recipient, $now);
    }

    public static function rows(PDO $pdo, int $limit = 50, ?DateTimeInterface $now = null, ?int $tenant = null): array {
        try {
            if (!DatabaseSchema::tableExists($pdo, 'offers')) { return []; }
            $limit = max(1, min(200, $limit));
            $deliveryExpr = \App\Services\OfferReminderScheduleService::deliverySql($pdo, 'o');
            $selects = ['o.*', 'c.name AS customer_name', 'c.email AS customer_email', $deliveryExpr.' AS effective_delivery_at'];
            if (DatabaseSchema::tableExists($pdo, 'offer_mail_log')) {
                $selects[] = '(SELECT MIN(oml.created_at) FROM offer_mail_log oml WHERE oml.offer_id=o.id AND oml.status="sent") AS mail_log_sent_at';
            } else {
                $selects[] = 'NULL AS mail_log_sent_at';
            }
            $joinContact = '';
            if (DatabaseSchema::tableExists($pdo, 'customer_contacts') && DatabaseSchema::hasColumn($pdo, 'offers','customer_contact_id')) {
                $selects[] = 'cc.email AS customer_contact_email';
                $joinContact = ' LEFT JOIN customer_contacts cc ON cc.id=o.customer_contact_id';
            } else {
                $selects[] = 'NULL AS customer_contact_email';
            }
            $sql = 'SELECT '.implode(',', $selects).' FROM offers o LEFT JOIN customers c ON c.id=o.customer_id'.$joinContact.($tenant!==null?' WHERE o.tenant_id='.(int)$tenant:'').' ORDER BY COALESCE('.$deliveryExpr.', o.updated_at, o.created_at) DESC, o.id DESC LIMIT '.$limit;
            $rows = $pdo->query($sql)->fetchAll();
            $out = [];
            foreach ($rows as $r) {
                $r['customer_check'] = self::check($pdo, $r, 'customer', $now);
                $r['sales_check'] = self::check($pdo, $r, 'sales', $now);
                $out[] = $r;
            }
            return $out;
        } catch (Throwable $e) {
            return [['id'=>0,'offer_number'=>'Diagnosefehler','title'=>'','status'=>'','customer_name'=>'','effective_delivery_at'=>'','mail_log_sent_at'=>'','customer_check'=>['result'=>'Fehler','reason'=>$e->getMessage(),'level'=>'danger','days'=>0,'due_at'=>'','recipient'=>''],'sales_check'=>['result'=>'Fehler','reason'=>$e->getMessage(),'level'=>'danger','days'=>0,'due_at'=>'','recipient'=>'']]];
        }
    }
}
