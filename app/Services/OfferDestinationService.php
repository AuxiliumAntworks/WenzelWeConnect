<?php
declare(strict_types=1);

namespace App\Services;

final class OfferDestinationService
{
    public static function emptyRow(string $type): array {
        return [
            'type' => $type,
            'label' => $type === 'pickup' ? 'Abholadresse' : 'Lieferadresse',
            'name' => '',
            'street' => '',
            'zip' => '',
            'city' => '',
            'country' => 'AT',
        ];
    }

    public static function fromPost(array $post, string $prefix, string $type): array {
        $row = self::emptyRow($type);
        foreach (['label','name','street','zip','city','country'] as $field) {
            $row[$field] = trim((string)($post[$prefix.'_'.$field] ?? $row[$field]));
        }
        return $row;
    }

    public static function normalizeRow($row, string $type): array {
        $base = self::emptyRow($type);
        if (!is_array($row)) { return $base; }
        foreach (['label','name','street','zip','city','country'] as $field) {
            if (array_key_exists($field, $row)) { $base[$field] = trim((string)$row[$field]); }
        }
        if ($base['label'] === '') { $base['label'] = $type === 'pickup' ? 'Abholadresse' : 'Lieferadresse'; }
        if ($base['country'] === '') { $base['country'] = 'AT'; }
        return $base;
    }

    public static function normalize(array $data): array {
        $dest = $data['destinations'] ?? [];
        if (!is_array($dest)) { $dest = []; }
        return [
            'pickup' => self::normalizeRow($dest['pickup'] ?? [], 'pickup'),
            'delivery' => self::normalizeRow($dest['delivery'] ?? [], 'delivery'),
        ];
    }

    public static function recipientCountryFromData(array $data): string {
        $dest = self::normalize($data);
        $country = strtoupper(trim((string)($dest['delivery']['country'] ?? '')));
        if ($country === '') { $country = strtoupper(trim((string)($dest['pickup']['country'] ?? ''))); }
        return $country;
    }
}
