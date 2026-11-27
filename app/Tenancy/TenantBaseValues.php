<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use DomainException;
use PDO;

/**
 * Base values of the neutral base tenant ("Grundmandant", "tenant 0", Konzept 25.11.2026 G1/G3, Paket GM-2): areas without
 * an own base store (offer templates, text templates, warehouse catalog, cooperation intro), filled once by migration 552
 * from the legacy owner with neutralised values. Mail templates and design keep their existing base sets (tenant/scope 0).
 */
final class TenantBaseValues
{
    public const AREAS = ['offer_templates', 'text_templates', 'warehouse_catalog', 'cooperation_intro'];

    public function __construct(private readonly PDO $pdo) {}

    public static function ready(PDO $pdo): bool
    {
        return DatabaseSchema::tableExists($pdo, 'tenant_base_values');
    }

    /** @return array<mixed>|null decoded values of the area, null if the area has no base value */
    public function get(string $area, bool $lock = false): ?array
    {
        if (!in_array($area, self::AREAS, true)) throw new DomainException('Unbekannter Grundwert-Bereich.');
        if (!self::ready($this->pdo)) return null;
        $s = $this->pdo->prepare('SELECT values_json FROM tenant_base_values WHERE area=?'.($lock ? ' FOR UPDATE' : ''));
        $s->execute([$area]);
        $raw = $s->fetchColumn();
        if ($raw === false) return null;
        $values = json_decode((string)$raw, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($values)) throw new DomainException('Ungültiger Grundwert: '.$area);
        return $values;
    }

    /** @return list<array<string,mixed>> rows of a list area (offer_templates, text_templates) with a positive source_id */
    public function rows(string $area, bool $lock = false): array
    {
        $rows = array_values(array_filter($this->get($area, $lock) ?? [], static fn($row): bool => is_array($row) && (int)($row['source_id'] ?? 0) > 0));
        return $rows;
    }
}
