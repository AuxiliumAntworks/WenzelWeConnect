<?php
declare(strict_types=1);

namespace App\Services;

/** Offer-block-local catalog preference; never changes the logistics group. */
final class OfferAdditionalServiceFilter
{
    public const KEY = 'additional_services_freight_filter';
    public const TYPE_KEY = 'additional_services_type_filter';

    public static function options(): array
    {
        return [
            '' => 'Automatisch',
            'piece_goods' => 'Stückgut ohne Paket',
            'parcel' => 'Paketversand',
            'ltl' => 'Teilladung',
            'ftl' => 'Komplettladung',
            'warehouse' => 'Lager',
        ];
    }

    public static function typeOptions(): array
    {
        return ['' => 'Zusatzleistung / Zuschläge', 'additional_service' => 'Zusatzleistung', 'surcharge' => 'Zuschläge'];
    }

    public static function typeValue(array $block): string
    {
        if (!OfferServiceOptionsService::isAdditionalServicesBlock($block)) return '';
        if (($fixed = OfferServiceSections::fixedType($block)) !== null) return $fixed;
        $raw = array_key_exists(self::TYPE_KEY, $block) ? $block : json_decode((string)($block['data_json'] ?? ''), true);
        $value = is_array($raw) ? ($raw[self::TYPE_KEY] ?? '') : '';
        return is_string($value) && array_key_exists($value, self::typeOptions()) ? $value : '';
    }

    public static function typeFromPost(array $block, array $post): string
    {
        if (!OfferServiceOptionsService::isAdditionalServicesBlock($block)) return '';
        if (($fixed = OfferServiceSections::fixedType($block)) !== null) return $fixed;
        if (!array_key_exists(self::TYPE_KEY, $post)) return self::typeValue($block);
        if (!is_string($post[self::TYPE_KEY]) || !array_key_exists($post[self::TYPE_KEY], self::typeOptions())) {
            throw new \DomainException('Ungültige Typkategorie für Zusatzleistungen. Bitte den Baustein neu öffnen.');
        }
        return $post[self::TYPE_KEY];
    }

    /** The separate additional-transit section retains its existing selection. */
    public static function filterTypes(array $services, array $block): array
    {
        $type = self::typeValue($block);
        if ($type === '') return $services;
        return array_values(array_filter($services, static function ($service) use ($type): bool {
            if (!is_array($service)) return false;
            // Historical copies without explicit metadata remain additional services.
            $itemType = $service['service_type'] ?? 'additional_service';
            return $itemType === 'transit_time' || ($itemType === 'surcharge' ? 'surcharge' : 'additional_service') === $type;
        }));
    }

    public static function normalize(mixed $value): string
    {
        return is_string($value) && array_key_exists($value, self::options()) ? $value : '';
    }

    public static function value(array $block): string
    {
        if (!OfferServiceOptionsService::isAdditionalServicesBlock($block)) return '';
        if (array_key_exists(self::KEY, $block)) return self::normalize($block[self::KEY]);
        $raw = json_decode((string)($block['data_json'] ?? ''), true);
        return self::normalize(is_array($raw) ? ($raw[self::KEY] ?? '') : '');
    }

    public static function withData(array $block, array $data): array
    {
        if (OfferServiceOptionsService::isAdditionalServicesBlock($block)) {
            $block[self::KEY] = array_key_exists(self::KEY, $data)
                ? self::normalize($data[self::KEY])
                : self::value($block);
        }
        if (OfferServiceOptionsService::isAdditionalServicesBlock($block)) {
            $block[self::TYPE_KEY] = self::typeValue(array_replace($block, array_intersect_key($data, [self::TYPE_KEY => true])));
        }
        return $block;
    }

    public static function fromPost(array $block, array $post): string
    {
        if (!OfferServiceOptionsService::isAdditionalServicesBlock($block)) return '';
        if (!array_key_exists(self::KEY, $post)) return self::value($block);
        if (!is_string($post[self::KEY]) || !array_key_exists($post[self::KEY], self::options())) {
            throw new \DomainException('Ungültige Frachtart für Zusatzleistungen. Bitte den Baustein neu öffnen.');
        }
        return $post[self::KEY];
    }
}
