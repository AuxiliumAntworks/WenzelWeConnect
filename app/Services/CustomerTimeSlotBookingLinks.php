<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use InvalidArgumentException;
use PDO;
use RuntimeException;

/** Bounded customer logistics catalog. URLs are never fetched by the server. */
final class CustomerTimeSlotBookingLinks
{
    public const FIELD = 'time_slot_booking_links_json';
    public const MAX_LINKS = 20;

    public static function url(mixed $value): string
    {
        if (!is_string($value)) throw new InvalidArgumentException('Bitte einen HTTP-/HTTPS-Link eingeben.');
        $value=trim($value);$parts=parse_url($value);
        if ($value==='' || strlen($value)>2048 || preg_match('/[\x00-\x20\x7f\\\\]/',$value)
            || !filter_var($value,FILTER_VALIDATE_URL) || !is_array($parts)
            || !in_array(strtolower($parts['scheme']??''),['http','https'],true)
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidArgumentException('Bitte einen gültigen HTTP-/HTTPS-Link ohne Zugangsdaten mit maximal 2048 Zeichen eingeben.');
        }
        return $value;
    }

    public static function normalize(mixed $rows): array
    {
        if (!is_array($rows) || count($rows)>self::MAX_LINKS) throw new InvalidArgumentException('Bitte höchstens 20 benannte Buchungslinks erfassen.');
        $result=[];
        foreach (array_values($rows) as $index=>$row) {
            if (!is_array($row) || !is_string($row['label']??null) || !is_string($row['url']??null)) throw new InvalidArgumentException('Buchungslink '.($index+1).': Bezeichnung und Link prüfen.');
            $label=trim($row['label']);$url=trim($row['url']);
            if ($label==='' && $url==='') continue;
            if ($label==='' || mb_strlen($label)>120 || preg_match('/[\x00-\x1f\x7f]/',$label)) throw new InvalidArgumentException('Buchungslink '.($index+1).': Bitte eine Bezeichnung mit höchstens 120 Zeichen eingeben.');
            try {$url=self::url($url);}catch(InvalidArgumentException $e){throw new InvalidArgumentException('Buchungslink '.($index+1).': '.$e->getMessage());}
            $id=hash('sha256',$label."\0".$url);
            $result[$id]=['id'=>$id,'label'=>$label,'url'=>$url];
        }
        return array_values($result);
    }

    public static function posted(array $input,array $columns): array
    {
        if (!array_key_exists('booking_links_present',$input)) return [];
        $links=self::normalize(array_key_exists('booking_links',$input)?$input['booking_links']:[]);
        if (!isset($columns[self::FIELD])) throw new RuntimeException('Die Buchungslinks können nach der Datenbankaktualisierung gespeichert werden (Migration 465).');
        return [self::FIELD=>$links ? json_encode($links,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE) : null];
    }

    public static function forCustomer(PDO $pdo,int $customerId): array
    {
        if (!DatabaseSchema::hasColumn($pdo,'customers',self::FIELD)) return [];
        $query=$pdo->prepare('SELECT time_slot_booking_links_json FROM customers WHERE id=?');$query->execute([$customerId]);
        $json=$query->fetchColumn();
        if (!$json) return [];
        return self::normalize(json_decode($json,true,8,JSON_THROW_ON_ERROR));
    }

    public static function selection(PDO $pdo,int $customerId,mixed $id): ?array
    {
        if ($id==='') return null;
        if (!is_string($id) || !preg_match('/^[a-f0-9]{64}$/D',$id)) throw new InvalidArgumentException('Bitte einen hinterlegten Buchungslink auswählen oder die Auswahl entfernen.');
        foreach (self::forCustomer($pdo,$customerId) as $link) {
            if (hash_equals($link['id'],$id)) {
                if (!DatabaseSchema::hasColumn($pdo,'public_transport_orders','booking_link_json')) throw new InvalidArgumentException('Die Zeitfensterbuchung ist noch nicht freigeschaltet. Bitte die Administration kontaktieren.');
                return $link;
            }
        }
        throw new InvalidArgumentException('Dieser Buchungslink ist nicht mehr verfügbar. Bitte das Formular nach Sicherung Ihrer Eingaben erneut öffnen oder keinen Buchungslink mitgeben.');
    }

    public static function snapshotHtml(mixed $snapshot,bool $mail=false): string
    {
        if (!$snapshot) return '';
        try {
            $row=is_string($snapshot)?json_decode($snapshot,true,8,JSON_THROW_ON_ERROR):$snapshot;
            $link=self::normalize([$row])[0]??null;
        } catch (\Throwable) {return '';}
        if (!$link) return '';
        return (new \App\Views\ViewRenderer())->render('transport-orders/booking-link',compact('link','mail'));
    }
}
