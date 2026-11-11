<?php
declare(strict_types=1);
namespace App\Services;

/** Shares the Stückgut/LTL upper-quantity semantics with the matrix import. */
final class FreightMatrixShipmentTierService
{
    public static function definition(string $label): ?array
    {
        // „je Lademittel“ ist reine Darstellung (Nutzerentscheidung 10.11.2026) und ändert die Staffel nicht.
        $label = OfferFreightRowLabelService::withoutPerUnit($label);
        if (preg_match('/^Komplett(?:ladung)?$/iu', $label)) {
            return ['label'=>'Komplettladung', 'pallet_count'=>0, 'spot_type'=>'ftl', 'quantity'=>1, 'price_up_to_quantity'=>'0'];
        }
        if (!preg_match('/^(?:(bis)\s+)?([1-9]\d{0,4})\s*Pal\.?$/iu', $label, $match)) { return null; }
        $quantity = (int)$match[2];
        $upTo = ($match[1] ?? '') !== '';
        if (!$upTo && $quantity !== 1) { return null; }
        return ['label'=>($upTo ? 'bis ' : '').$quantity.' Pal.', 'pallet_count'=>$quantity,
            'spot_type'=>'piecegut', 'quantity'=>$quantity, 'price_up_to_quantity'=>$upTo ? '1' : '0'];
    }

    public static function isBound(string $label): bool
    {
        $definition = self::definition($label);
        return $definition !== null && ($definition['pallet_count'] === 0 || $definition['price_up_to_quantity'] === '1');
    }

    public static function offerUsesTiers(\PDO $pdo, int $offerId, int $setId, int $blockId): bool
    {
        $read = $pdo->prepare('SELECT DISTINCT from_text FROM offer_freight_tariff_lines WHERE offer_id=? AND tariff_set_id=? AND '.($blockId > 0 ? 'block_instance_id=?' : 'block_instance_id IS NULL'));
        $read->execute($blockId > 0 ? [$offerId, $setId, $blockId] : [$offerId, $setId]);
        foreach ($read->fetchAll(\PDO::FETCH_COLUMN) as $label) {
            if (self::isBound((string)$label)) { return true; }
        }
        return false;
    }

    public static function total(array $definition, float $price): float
    {
        return OfferFreightSpotService::totalPrice($definition + ['price'=>$price]);
    }
}
