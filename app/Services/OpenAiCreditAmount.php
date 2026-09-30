<?php
declare(strict_types=1);
namespace App\Services;

use RuntimeException;

/** USD in integer trillionths; no floating-point addition/subtraction. */
final class OpenAiCreditAmount
{
    private const SCALE = 12;

    public static function units(string $value): int
    {
        if (strlen($value) > 100 || !preg_match('/^(-?)(\d+)(?:\.(\d+))?(?:[eE]([+-]?\d{1,3}))?$/D', $value, $m)) {
            throw new RuntimeException('Invalid decimal amount');
        }
        $fraction = $m[3] ?? '';
        $digits = ltrim($m[2].$fraction, '0');
        if ($digits === '') { return 0; }
        $shift = self::SCALE + (int)($m[4] ?? 0) - strlen($fraction);
        $roundUp = false;
        if ($shift >= 0) {
            if (strlen($digits) + $shift > 19) { throw new RuntimeException('Amount overflow'); }
            $digits .= str_repeat('0', $shift);
        } else {
            $keep = strlen($digits) + $shift;
            $roundUp = $keep >= 0 && (int)$digits[$keep] >= 5;
            $digits = $keep > 0 ? substr($digits, 0, $keep) : '0';
        }
        $maximum = (string)PHP_INT_MAX;
        if (strlen($digits) > strlen($maximum) || (strlen($digits) === strlen($maximum) && strcmp($digits, $maximum) > 0)) {
            throw new RuntimeException('Amount overflow');
        }
        $units = self::add((int)$digits, (int)$roundUp);
        return $m[1] === '-' ? -$units : $units;
    }

    public static function add(int $left, int $right): int
    {
        $sum = $left + $right;
        if (!is_int($sum) || $sum === PHP_INT_MIN) { throw new RuntimeException('Amount overflow'); }
        return $sum;
    }

    public static function decimal(int $units): string
    {
        $digits = str_pad((string)abs($units), self::SCALE + 1, '0', STR_PAD_LEFT);
        return ($units < 0 ? '-' : '').substr($digits, 0, -self::SCALE).'.'.substr($digits, -self::SCALE);
    }

    /** Four places normally; retain tiny nonzero values down to internal precision. */
    public static function display(string $value): string
    {
        $units = self::units($value);
        if ($units !== 0 && abs($units) < 100000000) {
            return rtrim(self::decimal($units), '0');
        }
        $rounded = intdiv(abs($units), 100000000) + (int)(abs($units) % 100000000 >= 50000000);
        $digits = str_pad((string)$rounded, 5, '0', STR_PAD_LEFT);
        return ($units < 0 ? '-' : '').substr($digits, 0, -4).'.'.substr($digits, -4);
    }
}
