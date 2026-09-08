<?php
declare(strict_types=1);

namespace App\Services;


final class CustomerOrderAccessPolicy
{
    public static function allowed(mixed $stored, array $available): array
    {
        $availableCodes=array_map('strval',array_keys($available));
        if ($stored === null || trim((string)$stored) === '') { return $availableCodes; }
        $decoded=json_decode((string)$stored,true);
        if (!is_array($decoded)) { return $availableCodes; }
        return array_values(array_intersect($availableCodes,array_map('strval',$decoded)));
    }

    public static function selected(mixed $posted, array $available): array
    {
        return array_values(array_intersect(array_map('strval',array_keys($available)),array_map('strval',(array)$posted)));
    }

    public static function stackable(mixed $value): ?string
    {
        $value=trim((string)$value);
        return in_array($value,['yes','no'],true) ? $value : null;
    }
}
