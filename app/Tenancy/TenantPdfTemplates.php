<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;

/**
 * Decision T2 (06.11.2026): annual and daily PDF templates per tenant. In the tenant offer path the tenant's own copy
 * of a layout key is preferred, otherwise the granted shared template (S9). The previous path (tenant null) keeps its
 * rule: templates owned by another tenant stay invisible (LegacyOfferResourceFilter). One row per layout key.
 */
final class TenantPdfTemplates
{
    public const KEYS = ['annual','daily'];

    /** @return list<array<string,mixed>> ordered annual, daily */
    public static function rows(PDO $pdo, ?int $tenant, string $columns = 't.*'): array
    {
        if (preg_match('/^[a-z_.*, ]+$/', $columns) !== 1) throw new \InvalidArgumentException('Ungültige Spaltenliste.');
        $sql = "SELECT $columns, t.id AS id, t.pdf_layout_key AS pdf_layout_key FROM offer_templates t WHERE t.pdf_layout_key IN ('annual','daily')";
        if ($tenant === null) {
            $rows = $pdo->query($sql.LegacyOfferResourceFilter::condition($pdo, 'template', 't')." ORDER BY FIELD(t.pdf_layout_key,'annual','daily'), t.id")->fetchAll(PDO::FETCH_ASSOC);
            return self::firstPerKey($rows, []);
        }
        $rows = (new TenantOfferResources($pdo))->filter($tenant, 'template', $pdo->query($sql." ORDER BY FIELD(t.pdf_layout_key,'annual','daily'), t.id")->fetchAll(PDO::FETCH_ASSOC));
        $own = [];
        if ($rows) {
            $ids = array_map(static fn(array $row): int => (int)$row['id'], $rows);
            $s = $pdo->prepare("SELECT resource_id FROM tenant_offer_resources WHERE resource_kind='template' AND owner_tenant_id=? AND resource_id IN (".implode(',', array_fill(0, count($ids), '?')).')');
            $s->execute([$tenant, ...$ids]);
            $own = array_flip(array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN)));
        }
        return self::firstPerKey($rows, $own);
    }

    /** @return array<string,mixed>|null */
    public static function forKey(PDO $pdo, ?int $tenant, string $key, string $columns = 't.*'): ?array
    {
        foreach (self::rows($pdo, $tenant, $columns) as $row) if ($row['pdf_layout_key'] === $key) return $row;
        return null;
    }

    /** Own rows win, then the lowest id per key. @param array<int,int> $own */
    private static function firstPerKey(array $rows, array $own): array
    {
        $result = [];
        foreach (self::KEYS as $key) {
            $pick = null;
            foreach ($rows as $row) {
                if ($row['pdf_layout_key'] !== $key) continue;
                if ($pick === null || (isset($own[(int)$row['id']]) && !isset($own[(int)$pick['id']]))) $pick = $row;
            }
            if ($pick !== null) $result[] = $pick;
        }
        return $result;
    }
}
