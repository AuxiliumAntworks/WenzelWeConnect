<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

final class SeaFreightOfferService
{
    public const EDITOR = 'sea_freight';
    public const BLOCK_CODE = 'sea.freight';

    public static function incoterms(): array
    {
        return ['EXW', 'FCA', 'FAS', 'FOB', 'CFR', 'CIF', 'CPT', 'CIP', 'DAP', 'DPU', 'DDP'];
    }

    public static function extraDefinitions(): array
    {
        return [
            'bill_of_lading' => ['title' => 'Bill of Lading', 'mode' => 'absolute', 'value' => '75', 'suffix' => 'EUR'],
            'export_declaration' => ['title' => 'Ausfuhranmeldung', 'mode' => 'absolute', 'value' => '65', 'suffix' => 'EUR', 'note' => 'inkl. 3 Zolltarifnummern'],
            'import_customs' => ['title' => 'Importverzollungshandling', 'mode' => 'absolute', 'value' => '75', 'suffix' => 'EUR'],
            'customs_outlay' => ['title' => 'Zoll', 'mode' => 'text', 'value' => 'laut Auslage', 'suffix' => ''],
            'cash_advance' => ['title' => 'Barvorlage auf anfallenden Zoll', 'mode' => 'percent', 'value' => '3', 'suffix' => '%'],
            'eust_direct' => ['title' => 'EUSt', 'mode' => 'text', 'value' => 'direkt auf Abgabenkonto', 'suffix' => ''],
            'insurance' => ['title' => 'Transportversicherung, falls über uns', 'mode' => 'permille', 'value' => '3', 'suffix' => '‰', 'note' => 'aus Warenwert + Frachtkosten'],
        ];
    }

    public static function emptyRelation(): array
    {
        $extras = [];
        foreach (self::extraDefinitions() as $code => $definition) {
            $extras[$code] = [
                'enabled' => false,
                'value' => (string)$definition['value'],
            ];
        }

        return [
            'origin_incoterm' => 'FCA',
            'origin_place' => '',
            'destination_incoterm' => 'DAP',
            'destination_place' => '',
            'quantity' => '1',
            'container_size' => '20',
            'container_type' => 'DC',
            'price' => '',
            'currency' => 'EUR',
            'handling' => 'loading_site',
            'free_time_hours' => '2',
            'routing' => '',
            'transit_days' => '',
            'carrier' => '',
            'extras' => $extras,
            'other_costs' => '',
            'notes' => '',
        ];
    }

    public static function emptyData(string $validUntil = ''): array
    {
        return [
            'relations' => [self::emptyRelation()],
            'valid_until' => self::date($validUntil),
            'validity_basis' => 'shipment',
        ];
    }

    public static function effectiveData(mixed $raw, string $validUntil = ''): array
    {
        $raw = is_array($raw) ? $raw : [];
        if (isset($raw['sea_freight']) && is_array($raw['sea_freight'])) {
            $raw = $raw['sea_freight'];
        }

        $relations = [];
        foreach ((array)($raw['relations'] ?? []) as $relation) {
            if (is_array($relation)) {
                $relations[] = self::normalizeRelation($relation);
            }
        }
        if (!$relations) {
            $relations[] = self::emptyRelation();
        }

        $basis = strtolower(trim((string)($raw['validity_basis'] ?? 'shipment')));
        if (!in_array($basis, ['shipment', 'booking', 'departure'], true)) {
            $basis = 'shipment';
        }

        return [
            'relations' => $relations,
            'valid_until' => self::date($validUntil !== '' ? $validUntil : (string)($raw['valid_until'] ?? '')),
            'validity_basis' => $basis,
        ];
    }

    public static function dataFromPost(array $existing = [], string $validUntil = ''): array
    {
        $postedRelations = $_POST['sea_relations'] ?? null;
        $raw = self::effectiveData($existing, $validUntil);
        if (is_array($postedRelations)) {
            $raw['relations'] = $postedRelations;
        }
        if (isset($_POST['sea_validity_basis'])) {
            $raw['validity_basis'] = (string)$_POST['sea_validity_basis'];
        }
        if (isset($_POST['sea_valid_until']) && trim((string)$_POST['sea_valid_until']) !== '') {
            $raw['valid_until'] = (string)$_POST['sea_valid_until'];
        }
        return self::effectiveData($raw, $validUntil);
    }

    public static function validUntilForOffer(PDO $pdo, int $offerId): string
    {
        if ($offerId <= 0) {
            return '';
        }
        try {
            $stmt = $pdo->prepare('SELECT valid_until FROM offers WHERE id=:id LIMIT 1');
            $stmt->execute([':id' => $offerId]);
            return self::date((string)($stmt->fetchColumn() ?: ''));
        } catch (Throwable) {
            return '';
        }
    }

    public static function hasBusinessData(array $relation): bool
    {
        $relation = self::normalizeRelation($relation);
        return trim((string)$relation['origin_place']) !== ''
            || trim((string)$relation['destination_place']) !== ''
            || trim((string)$relation['price']) !== '';
    }

    private static function normalizeRelation(array $raw): array
    {
        $relation = self::emptyRelation();
        foreach (array_keys($relation) as $key) {
            if ($key === 'extras') {
                continue;
            }
            if (array_key_exists($key, $raw) && is_scalar($raw[$key])) {
                $relation[$key] = trim((string)$raw[$key]);
            }
        }

        $relation['origin_incoterm'] = self::incoterm((string)$relation['origin_incoterm'], 'FCA');
        $relation['destination_incoterm'] = self::incoterm((string)$relation['destination_incoterm'], 'DAP');
        $relation['quantity'] = self::unsignedDecimal((string)$relation['quantity'], '1');
        $relation['container_size'] = in_array((string)$relation['container_size'], ['20', '40', '45'], true) ? (string)$relation['container_size'] : '20';
        $relation['container_type'] = in_array((string)$relation['container_type'], ['DC', 'HC', 'DC / HC', 'Reefer', 'Open Top', 'Flat Rack'], true) ? (string)$relation['container_type'] : 'DC';
        $relation['currency'] = strtoupper(substr(preg_replace('/[^A-Z]/', '', strtoupper((string)$relation['currency'])) ?: 'EUR', 0, 3));
        $relation['handling'] = in_array((string)$relation['handling'], ['loading_site', 'unloading_site', 'none'], true) ? (string)$relation['handling'] : 'loading_site';
        $relation['free_time_hours'] = self::unsignedDecimal((string)$relation['free_time_hours'], '2');
        $relation['transit_days'] = self::unsignedDecimal((string)$relation['transit_days'], '');

        $definitions = self::extraDefinitions();
        $postedExtras = isset($raw['extras']) && is_array($raw['extras']) ? $raw['extras'] : [];
        foreach ($definitions as $code => $definition) {
            $posted = isset($postedExtras[$code]) && is_array($postedExtras[$code]) ? $postedExtras[$code] : [];
            $relation['extras'][$code] = [
                'enabled' => self::truthy($posted['enabled'] ?? false),
                'value' => trim((string)($posted['value'] ?? $definition['value'])),
            ];
        }
        return $relation;
    }

    private static function incoterm(string $value, string $fallback): string
    {
        $value = strtoupper(trim($value));
        return in_array($value, self::incoterms(), true) ? $value : $fallback;
    }

    private static function unsignedDecimal(string $value, string $fallback): string
    {
        $value = trim(str_replace(',', '.', $value));
        if ($value === '' && $fallback === '') {
            return '';
        }
        return preg_match('/^\d+(?:\.\d+)?$/', $value) ? $value : $fallback;
    }

    private static function truthy(mixed $value): bool
    {
        return in_array(strtolower(trim((string)$value)), ['1', 'true', 'yes', 'on'], true);
    }

    private static function date(string $value): string
    {
        $value = trim($value);
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : '';
    }
}
