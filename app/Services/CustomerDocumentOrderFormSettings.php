<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use DomainException;
use PDO;

/** Customer-owned settings for the document-order form. */
final class CustomerDocumentOrderFormSettings
{
    public const RECIPIENTS = 'document_order_internal_to';
    public const BOOKING_LINK = 'document_order_booking_link_id';

    public static function ready(PDO $pdo): bool
    {
        $columns=DatabaseSchema::columns($pdo,'customers');
        return isset($columns[self::RECIPIENTS],$columns[self::BOOKING_LINK],$columns[CustomerTimeSlotBookingLinks::FIELD])
            && DatabaseSchema::hasColumn($pdo,'public_transport_orders','booking_link_json');
    }

    public static function version(array $customer): string
    {
        return hash('sha256',(string)($customer[self::RECIPIENTS]??'')."\0".(string)($customer[self::BOOKING_LINK]??''));
    }

    public static function recipient(PDO $pdo,int $customerId): string
    {
        if (self::ready($pdo) && $customerId>0) {
            $query=$pdo->prepare('SELECT document_order_internal_to FROM customers WHERE id=?');
            $query->execute([$customerId]);
            $value=$query->fetchColumn();
            if (is_string($value) && trim($value)!=='') return PublicRequestSettingsService::validateDocumentRecipients($value);
        }
        return PublicRequestSettingsService::internalRecipient('document_order');
    }

    public static function bookingLink(PDO $pdo,int $customerId): ?array
    {
        if (!self::ready($pdo) || $customerId<1) return null;
        $query=$pdo->prepare('SELECT document_order_booking_link_id,time_slot_booking_links_json FROM customers WHERE id=?');
        $query->execute([$customerId]);
        $row=$query->fetch(PDO::FETCH_ASSOC);
        $id=$row[self::BOOKING_LINK]??null;
        if (!is_string($id) || $id==='') return null;
        try {
            $links=CustomerTimeSlotBookingLinks::normalize(json_decode((string)($row['time_slot_booking_links_json']??''),true,8,JSON_THROW_ON_ERROR));
            foreach ($links as $link) if (hash_equals($link['id'],$id)) return $link;
        }
        catch (\InvalidArgumentException) { return null; }
        catch (\JsonException) { return null; }
        return null;
    }

    public static function validateBookingLink(mixed $id,array $links): string
    {
        if (!is_string($id) || ($id!=='' && !preg_match('/^[a-f0-9]{64}$/D',$id))) throw new DomainException('Bitte einen hinterlegten Zeitfenster-Buchungslink auswählen.');
        if ($id==='') return '';
        foreach($links as $link) if (hash_equals((string)$link['id'],$id)) return $id;
        throw new DomainException('Dieser Zeitfenster-Buchungslink ist nicht mehr vorhanden. Bitte die Auswahl aktualisieren.');
    }
}
