<?php
declare(strict_types=1);
namespace App\Services;

use PDO;

/** Offer-owned scope text; historical records and older open forms keep their contract. */
final class OfferFreightBasisScope
{
    public static function compose(array $values, string $country, string $loadUnit): string
    {
        $number = static function(mixed $raw): string {
            if (!is_scalar($raw)) return '';
            $value = str_replace(',', '.', trim((string)$raw));
            if ($value === '' || !is_numeric($value) || !is_finite((float)$value) || (float)$value < 0) return '';
            return rtrim(rtrim(number_format((float)$value, 2, ',', ''), '0'), ',');
        };
        $parts = [trim($country)];
        $dimensions = [];
        foreach (['length'=>'Länge', 'width'=>'Breite', 'height'=>'Höhe'] as $key=>$label) {
            $value = $number($values['matrix_basis_pallet_'.$key.'_cm'] ?? '');
            if ($value !== '' && $value !== '0') $dimensions[$label] = $value;
        }
        if (count($dimensions) === 3) $parts[] = implode(' × ', $dimensions).' cm';
        elseif ($dimensions) {
            $parts[] = implode(' × ', array_map(static fn($label, $value) => $label.' '.$value.' cm', array_keys($dimensions), array_values($dimensions)));
        }
        $from = $number($values['matrix_basis_weight_from'] ?? '');
        $to = $number($values['matrix_basis_weight_to'] ?? '');
        if ($from !== '' && $to !== '') $parts[] = $from.'–'.$to.' kg';
        elseif ($from !== '') $parts[] = 'ab '.$from.' kg';
        elseif ($to !== '') $parts[] = 'bis '.$to.' kg';
        $parts[] = trim($loadUnit);
        return implode(' · ', array_filter($parts, static fn($part) => $part !== ''));
    }

    /**
     * Nutzerauftrag 12.11.2026: Anzeigezeilen für die Angebotsübersicht – jeder Teil (Land, Maße, Gewicht, Lademittel)
     * in einer eigenen Zeile. Der gespeicherte Text bleibt unverändert.
     * @return list<string>
     */
    public static function overviewLines(string $scope): array
    {
        return array_values(array_filter(array_map('trim', explode(' · ', trim($scope))), static fn($part) => $part !== ''));
    }

    public static function loadUnitLabel(array $row): string
    {
        // Dimensions are displayed separately in the scope.
        unset($row['length_cm'], $row['width_cm']);
        return FreightMatrixCatalogService::palletTypeSelectLabel($row);
    }

    public static function preparePost(PDO $pdo, array $post): array
    {
        if (($post['matrix_basis_scope_mode'] ?? '') !== 'composed_v1' || empty($post['matrix_basis_present'])) return $post;
        $code = trim((string)($post['matrix_basis_pallet_type_code'] ?? ''));
        $label = '';
        if ($code !== '') {
            $stmt = $pdo->prepare('SELECT * FROM freight_pallet_types WHERE code=:code LIMIT 1');
            $stmt->execute([':code'=>$code]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $label = self::loadUnitLabel($row ?: ['code'=>$code, 'name'=>$post['matrix_basis_pallet_type_name'] ?? $code]);
        }
        $post['matrix_basis_country_scope'] = self::compose($post, CountryDisplayService::name((string)($post['matrix_basis_country_code'] ?? '')), $label);
        return $post;
    }
}
