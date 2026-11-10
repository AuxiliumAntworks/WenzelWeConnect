<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;
use Throwable;

final class OfferBookingFallbackService
{
    public const DEFAULT_TEXT = 'Wird bei Beauftragung bekanntgegeben.';
    public const MAX_LENGTH = 2000;

    public static function text(PDO $pdo, int $offerId): string
    {
        if ($offerId <= 0 || !DatabaseSchema::hasColumn($pdo, 'offers', 'booking_fallback_text')) { return self::DEFAULT_TEXT; }
        $stmt = $pdo->prepare('SELECT booking_fallback_text FROM offers WHERE id=:id');
        $stmt->execute([':id'=>$offerId]);
        $text = trim((string)$stmt->fetchColumn());
        return $text !== '' ? $text : self::DEFAULT_TEXT;
    }

    public static function save(PDO $pdo, int $offerId, array $post): void
    {
        if ($offerId <= 0 || !isset($post['booking_fallback_present'])) { return; }
        $raw = $post['booking_fallback_text'] ?? '';
        $text = is_scalar($raw) ? mb_substr(trim((string)$raw), 0, self::MAX_LENGTH, 'UTF-8') : '';
        if (!DatabaseSchema::hasColumn($pdo, 'offers', 'booking_fallback_text')) {
            try { $pdo->exec('ALTER TABLE offers ADD COLUMN booking_fallback_text TEXT NULL'); }
            catch (Throwable $e) { if (!DatabaseSchema::hasColumn($pdo, 'offers', 'booking_fallback_text')) { throw $e; } }
        }
        $stmt = $pdo->prepare('UPDATE offers SET booking_fallback_text=:text WHERE id=:id');
        $stmt->execute([':text'=>$text !== '' ? $text : null, ':id'=>$offerId]);
    }

    /** Use exactly the department-mail availability shown in the offer editor. */
    public static function rowsWhenMissing(PDO $pdo, int $offerId, bool $hasWarehouseMail = false): array
    {
        if ($offerId <= 0) { return []; }
        $ids = [];
        if (DatabaseSchema::tableExists($pdo, 'offer_contact_assignments')) {
            $stmt = $pdo->prepare('SELECT contact_id FROM offer_contact_assignments WHERE offer_id=:id AND assignment_role="dispatcher"');
            $stmt->execute([':id'=>$offerId]);
            $ids = array_values(array_unique(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [])));
        }
        $contexts = OfferContactAreaService::orderMailContextsForDispatchers($pdo, $ids, true, OfferContactDepartmentService::stored($pdo,$offerId)['dispatcher']??[]);
        $names = [];
        $departmentIds = [];
        foreach ($contexts as $context) {
            if (trim((string)($context['email'] ?? '')) === '') {
                $names[] = (string)$context['department_name'];
                $departmentIds[(string)$context['department_name']] = (int)($context['department_id'] ?? 0);
            }
        }
        if (!$contexts) {
            $areaIds = OfferContactAreaService::dispatcherAreaIds($pdo, $ids, OfferContactDepartmentService::stored($pdo,$offerId)['dispatcher']??[]);
            if ($areaIds && DatabaseSchema::tableExists($pdo, 'wenzel_contact_areas')) {
                $stmt = $pdo->prepare('SELECT name FROM wenzel_contact_areas WHERE is_active=1 AND id IN ('.implode(',', array_fill(0, count($areaIds), '?')).') ORDER BY sort_order,name');
                $stmt->execute($areaIds);
                $names = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
            }
            if (!$names && ($ids || !$hasWarehouseMail)) { $names = ['']; }
        }
        $text = self::text($pdo, $offerId);
        return array_map(static fn(string $name): array => [
            'title'=>'Beauftragung', 'area_name'=>$name, 'email'=>'', 'phone'=>'', 'note'=>'',
            'is_active'=>1, 'fallback_text'=>$text, 'fallback_department_id'=>$departmentIds[$name] ?? 0,
        ], array_values(array_unique($names)));
    }

    /**
     * Nutzerentscheidung 09.11.2026: Liefert der Lagerbaustein eine Buchungsmail, entfällt
     * der Platzhalter für Lagerabteilungen. Erkennung über den Namen der Abteilung bzw.
     * ihres zugeordneten Bereichs (gemeinsame Lager-Stichwörter). Andere Abteilungen bleiben.
     */
    public static function withoutWarehouseCovered(PDO $pdo, array $rows, bool $hasWarehouseMail): array
    {
        if (!$hasWarehouseMail || !$rows) { return $rows; }
        $departmentIds = array_values(array_unique(array_filter(array_map(
            static fn(array $row): int => (int)($row['fallback_department_id'] ?? 0), $rows
        ))));
        $areaNames = [];
        if ($departmentIds && DatabaseSchema::cachedTableExists($pdo, 'wenzel_department_area_assignment')
            && DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_areas')) {
            try {
                $stmt = $pdo->prepare('SELECT a.department_id, area.name FROM wenzel_department_area_assignment a
                    JOIN wenzel_contact_areas area ON area.id=a.area_id
                    WHERE a.department_id IN ('.implode(',', array_fill(0, count($departmentIds), '?')).')');
                $stmt->execute($departmentIds);
                foreach ($stmt->fetchAll(PDO::FETCH_NUM) ?: [] as [$departmentId, $areaName]) {
                    $areaNames[(int)$departmentId] = (string)$areaName;
                }
            } catch (Throwable $e) {
                error_log('Booking fallback area lookup failed: '.$e->getMessage());
            }
        }
        return array_values(array_filter($rows, static function (array $row) use ($areaNames): bool {
            $departmentId = (int)($row['fallback_department_id'] ?? 0);
            return !OfferStructureService::isWarehouseLabel((string)($row['area_name'] ?? ''))
                && !OfferStructureService::isWarehouseLabel($areaNames[$departmentId] ?? '');
        }));
    }
}
