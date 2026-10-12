<?php
declare(strict_types=1);
namespace App\Services;

use InvalidArgumentException;
use RuntimeException;

/** Shared company preference; does not restrict or trigger either delivery path. */
final class CustomerOfferDeliveryPreference
{
    public const FIELD = 'preferred_offer_delivery';
    public const OPTIONS = [''=>'Keine Vorauswahl', 'link'=>'Link per E-Mail', 'pdf'=>'PDF im Anhang'];

    public static function value(mixed $value): string
    {
        return is_string($value) && isset(self::OPTIONS[$value]) ? $value : '';
    }

    public static function posted(array $input, array $columns): array
    {
        // Forms opened before deployment must not erase a newer preference.
        if (!array_key_exists(self::FIELD, $input)) { return []; }
        $value = $input[self::FIELD];
        if (!is_string($value) || !array_key_exists($value, self::OPTIONS)) {
            throw new InvalidArgumentException('Bitte eine gültige bevorzugte Versandart auswählen.');
        }
        if (!isset($columns[self::FIELD])) {
            throw new RuntimeException('Die bevorzugte Versandart benötigt zuerst Datenbankmigration 402.');
        }
        return [self::FIELD=>$value === '' ? null : $value];
    }

    public static function buttonClass(string $preference, string $mode): string
    {
        $preference = self::value($preference);
        if ($preference === '') { return $mode === 'link' ? ' is-primary' : ''; }
        return $preference === $mode ? ' is-primary' : ' is-alternative';
    }
}
