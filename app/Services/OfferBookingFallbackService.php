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
    public static function rowWhenMissing(PDO $pdo, int $offerId, bool $hasWarehouseMail = false): ?array
    {
        if ($offerId <= 0) { return null; }
        $ids = [];
        if (DatabaseSchema::tableExists($pdo, 'offer_contact_assignments')) {
            $stmt = $pdo->prepare('SELECT contact_id FROM offer_contact_assignments WHERE offer_id=:id AND assignment_role="dispatcher"');
            $stmt->execute([':id'=>$offerId]);
            $ids = array_values(array_unique(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [])));
        }
        if (OfferContactAreaService::orderMailContextsForDispatchers($pdo, $ids)) { return null; }
        // A warehouse offer with its own booking address needs no dispatcher fallback.
        if (!$ids && $hasWarehouseMail) { return null; }
        return ['title'=>'Beauftragung', 'area_name'=>'', 'email'=>'', 'phone'=>'', 'note'=>'',
            'is_active'=>1, 'fallback_text'=>self::text($pdo, $offerId)];
    }
}
