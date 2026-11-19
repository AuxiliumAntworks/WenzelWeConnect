<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;
use Throwable;

/**
 * Nutzerauftrag 12.11.2026: Kundenbetreuer werden im PDF-Kontaktbaustein immer unter dem
 * gepflegten Bereich „Vertrieb“ angedruckt, unabhängig vom Bereich ihrer Stammdaten.
 * Fehlt der Bereich (gelöscht, umbenannt, inaktiv), bleibt der Stammdatenbereich (bisheriges
 * Verhalten). Betrifft nur die Kundenbetreuer-Zeile; wer als Bereichsleitung angedruckt wird,
 * behält deren abgeleitete Bereiche, da groupPersons die höchste Rolle je Person wählt.
 */
final class OfferContactSalesArea
{
    public const AREA_NAME = 'Vertrieb';

    /** Ergebnis je Verbindung, nur für die Dauer des Requests. */
    private static ?\WeakMap $cache = null;

    /** @return array{area_id:int,area_name:string,area_sort:int}|null */
    public static function lookup(PDO $pdo): ?array
    {
        self::$cache ??= new \WeakMap();
        if (isset(self::$cache[$pdo])) return self::$cache[$pdo]['area'];
        $area = null;
        try {
            if (DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_areas')) {
                $columns = DatabaseSchema::columns($pdo, 'wenzel_contact_areas');
                $active = isset($columns['is_active']) ? ' AND is_active=1' : '';
                $sort = isset($columns['sort_order']) ? 'COALESCE(sort_order,999)' : '999';
                $stmt = $pdo->prepare('SELECT id, name, '.$sort.' AS sort_order FROM wenzel_contact_areas WHERE name=?'.$active.' ORDER BY id LIMIT 1');
                $stmt->execute([self::AREA_NAME]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if (is_array($row) && (int)$row['id'] > 0 && trim((string)$row['name']) !== '') {
                    $area = ['area_id' => (int)$row['id'], 'area_name' => trim((string)$row['name']), 'area_sort' => (int)$row['sort_order']];
                }
            }
        } catch (Throwable $error) {
            error_log('Offer contact sales area lookup failed: '.$error->getMessage());
            $area = null;
        }
        self::$cache[$pdo] = ['area' => $area];
        return $area;
    }

    public static function forget(?PDO $pdo = null): void
    {
        if ($pdo === null || self::$cache === null) { self::$cache = null; return; }
        unset(self::$cache[$pdo]);
    }

    /** Prüft einen erfassten Mandanten-PDF-Stand; null = kein Vertriebsbereich erfasst. */
    public static function validCaptured(mixed $area): ?array
    {
        if ($area === null) return null;
        if (!is_array($area) || !is_int($area['area_id'] ?? null) || $area['area_id'] < 1
            || !is_string($area['area_name'] ?? null) || trim($area['area_name']) === '' || !is_int($area['area_sort'] ?? null)) {
            throw new \DomainException('Ungültiger erfasster Vertriebsbereich.');
        }
        return ['area_id' => $area['area_id'], 'area_name' => trim($area['area_name']), 'area_sort' => $area['area_sort']];
    }

    /** Setzt bei Kundenbetreuer-Zeilen Bereich und Sortierung auf „Vertrieb“. */
    public static function apply(array $rows, ?array $area): array
    {
        if ($area === null) return $rows;
        foreach ($rows as &$row) {
            if (!is_array($row) || !self::isSalesRow($row)) continue;
            $row['area_id'] = $area['area_id'];
            $row['area_name'] = $area['area_name'];
            $row['area_sort'] = $area['area_sort'];
        }
        unset($row);
        return $rows;
    }

    private static function isSalesRow(array $row): bool
    {
        $role = trim((string)($row['assignment_role'] ?? ''));
        if ($role !== '') return $role === 'sales';
        return trim((string)($row['contact_role_code'] ?? '')) === 'sales';
    }
}
