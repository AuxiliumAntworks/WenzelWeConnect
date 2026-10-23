<?php
declare(strict_types=1);
namespace App\Tenancy;

use InvalidArgumentException;

/** Four explicitly approved actions; declaring them never assigns roles or enables a policy. */
final class TenantAddressMapActionCatalog
{
    public const SCOPE = 'customers';

    public static function all(): array
    {
        return [
            'action.address_map.use' => ['label'=>'Karten verwenden', 'level'=>AccessLevel::Read],
            'action.address_map.save' => ['label'=>'Karten speichern', 'level'=>AccessLevel::Write],
            'action.address_map.delete' => ['label'=>'Karten löschen', 'level'=>AccessLevel::Write],
            'action.address_map.pdf' => ['label'=>'Karten-PDF exportieren', 'level'=>AccessLevel::Read],
        ];
    }

    public static function requiredLevel(string $action): AccessLevel
    {
        return self::all()[$action]['level'] ?? throw new InvalidArgumentException('Unbekannte Kartenaktion.');
    }
}
