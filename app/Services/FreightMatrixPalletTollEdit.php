<?php
declare(strict_types=1);
namespace App\Services;

use PDO;
use DomainException;

final class FreightMatrixPalletTollEdit
{
    public static function draftKey(int $offer, int $block, int $set): string
    {
        return 'pallet_toll_draft_'.$offer.'_'.$block.'_'.$set;
    }

    /** Called inside the existing authorized save transaction, before any writes. */
    public static function validate(PDO $pdo, int $offer, int $block, int $set, mixed $prices): void
    {
        $read = $pdo->prepare('SELECT l.id,l.price_row_id,z.zone_number FROM offer_freight_tariff_lines l JOIN freight_tariff_zones z ON z.id=l.zone_id AND z.tariff_set_id=l.tariff_set_id WHERE l.offer_id=? AND l.tariff_set_id=? AND '.($block > 0 ? 'l.block_instance_id=?' : 'l.block_instance_id IS NULL').' FOR UPDATE');
        $read->execute($block > 0 ? [$offer,$set,$block] : [$offer,$set]);
        $lines = $read->fetchAll();
        if (!is_array($prices) || count($prices) !== count($lines) || !$lines) throw new DomainException('Bitte Fracht und Maut für jede Zeile vollständig erfassen.');
        $rows = [];
        foreach ($lines as $line) {
            $raw = $prices[$line['id']] ?? null;
            // The editor uses decimal values without currency symbols or grouping.
            if (!is_string($raw) || !preg_match('/^\d{1,8}(?:[,.]\d{1,2})?$/D', trim($raw))) throw new DomainException('Bitte gültige Fracht- und Mautpreise eingeben.');
            $number = (int)$line['zone_number']; $row = (int)$line['price_row_id'];
            if (!isset(FreightMatrixPalletToll::COLUMNS[$number]) || isset($rows[$row][$number])) throw new DomainException('Die Fracht-/Mautzuordnung ist nicht eindeutig.');
            $rows[$row][$number] = FreightMatrixPalletToll::cents(trim($raw));
        }
        foreach ($rows as $parts) if (count($parts) !== 2 || array_sum($parts) > 9999999999) throw new DomainException('Bitte beide Preisbestandteile innerhalb des zulässigen Bereichs erfassen.');
    }
}
