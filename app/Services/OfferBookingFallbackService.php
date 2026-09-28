<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;
use Throwable;

final class OfferBookingFallbackService
{
    public const DEFAULT_TEXT = 'Wird bei Beauftragung bekanntgegben.';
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
        foreach ($contexts as $context) {
            if (trim((string)($context['email'] ?? '')) === '') {
                $names[] = (string)$context['department_name'];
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
            'is_active'=>1, 'fallback_text'=>$text,
        ], array_values(array_unique($names)));
    }
}
