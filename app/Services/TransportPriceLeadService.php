<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use App\Tenancy\{LeadRecordAccess,LeadRequestContext};
use PDO;

/** Price snapshots use the existing authorized lead and price-write transaction. */
final class TransportPriceLeadService
{
    public static function forLead(PDO $pdo, int $leadId, ?LeadRecordAccess $access = null): ?array
    {
        if (!DatabaseSchema::tableExists($pdo,'customer_transport_prices')
            || !DatabaseSchema::tableExists($pdo,'public_lead_requests')) return null;
        $access ??= LeadRequestContext::access($pdo);
        $scope=$access?->filter(false,true) ?? ['where'=>'1=1','params'=>[]];
        $q=$pdo->prepare("SELECT r.token,p.internal_order_number,p.price_eur,p.updated_at,p.updated_by,u.name updated_by_name FROM public_lead_requests r JOIN leads l ON l.id=r.lead_id LEFT JOIN customer_transport_prices p ON p.request_id=r.id LEFT JOIN users u ON u.id=p.updated_by WHERE l.id=:lead AND r.request_kind='order' AND ".$scope['where'].' ORDER BY r.id DESC LIMIT 1');
        $q->execute([':lead'=>$leadId]+$scope['params']);
        return $q->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public static function price(?string $value): string
    {
        return $value === null || $value === '' ? 'Nicht angegeben' : number_format((float)$value,2,',','.').' €';
    }

    public static function actor(array $row): string
    {
        $name=trim((string)($row['updated_by_name']??''));
        return $name !== '' ? $name : ((int)($row['updated_by']??0)>0 ? 'Benutzer #'.(int)$row['updated_by'] : 'Nicht bekannt');
    }

    public static function date(?string $value): string
    {
        return $value ? date('d.m.Y H:i',strtotime($value)) : 'Nicht bekannt';
    }

    /** Caller has locked and authorized the order, customer, actor and price revision. */
    public static function append(PDO $pdo, array $order, array $actor, ?array $before, array $after): void
    {
        if (!$pdo->inTransaction()) throw new \LogicException('Transportpreis-Verlauf benötigt die Speichertransaktion.');
        $actorId=(int)$actor['id'];
        $actorName=self::actor(['updated_by'=>$actorId,'updated_by_name'=>$actor['name']??'']);
        $lines=['Transportpreis gespeichert · Transportauftrag '.$order['token'],
            'Erfasst von: '.$actorName.' (Benutzer #'.$actorId.')',
            'Preis: '.self::price($after['price_eur']),
            'Interne Auftragsnummer: '.($after['internal_order_number']!==''?$after['internal_order_number']:'Nicht angegeben')];
        if ($before !== null) {
            $lines[]='Bisheriger Stand vom '.self::date($before['updated_at']).' · '.self::actor($before).' (Benutzer #'.(int)$before['updated_by'].')';
            $lines[]='Bisheriger Preis: '.self::price($before['price_eur']);
            $lines[]='Bisherige interne Auftragsnummer: '.($before['internal_order_number']!==''?$before['internal_order_number']:'Nicht angegeben');
        }
        $q=$pdo->prepare('INSERT INTO lead_entries (lead_id,user_id,entry_text,result_code,created_at,updated_at) VALUES (?,?,?,NULL,NOW(),NOW())');
        $q->execute([(int)$order['lead_id'],$actorId,implode("\n",$lines)]);
        // Record activity without changing status, completion or follow-up dates.
        $pdo->prepare('UPDATE leads SET updated_by=?,updated_at=NOW() WHERE id=?')->execute([$actorId,(int)$order['lead_id']]);
    }
}
