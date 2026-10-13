<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

/** Offer-local output exclusions; never changes recipients or contact assignments. */
final class OfferOrderMailPdfService
{
    public const KEY = 'hidden_order_mails';

    public static function normalize(mixed $values): array
    {
        if (!is_array($values)) return [];
        $emails = [];
        foreach (array_slice($values, 0, 500) as $value) {
            if (!is_string($value)) continue;
            $email = strtolower(trim($value));
            if (strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL)) $emails[$email] = $email;
        }
        return array_values($emails);
    }

    public static function stored(PDO $pdo, int $offerId): array
    {
        if ($offerId <= 0 || !DatabaseSchema::hasColumn($pdo, 'offers', 'contact_pdf_roles_json')) return [];
        $stmt = $pdo->prepare('SELECT contact_pdf_roles_json FROM offers WHERE id=:id');
        $stmt->execute([':id'=>$offerId]);
        $data = json_decode((string)($stmt->fetchColumn() ?: ''), true);
        return self::normalize(is_array($data) ? ($data[self::KEY] ?? []) : []);
    }

    /** Only currently derived mailboxes can be changed by this form. */
    public static function fromPost(PDO $pdo, int $offerId, array $post): array
    {
        $hidden = self::stored($pdo, $offerId);
        if (!isset($post['offer_order_mail_pdf_present'])) return $hidden;
        $stmt = $pdo->prepare('SELECT contact_id FROM offer_contact_assignments WHERE offer_id=:id AND assignment_role="dispatcher"');
        $stmt->execute([':id'=>$offerId]);
        $contexts = OfferContactAreaService::orderMailContextsForDispatchers($pdo, $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [], false, OfferContactDepartmentService::stored($pdo, $offerId)['dispatcher'] ?? []);
        $allowed = array_values(array_intersect(self::normalize(array_column($contexts, 'email')), self::normalize($post['offer_order_mail_pdf_seen'] ?? [])));
        // A concurrently changed department address was never offered by this form.
        $visible = self::normalize($post['offer_order_mail_pdf'] ?? []);
        return array_values(array_unique(array_merge(array_diff($hidden, $allowed), array_diff($allowed, $visible))));
    }

    public static function filter(PDO $pdo, int $offerId, array $rows, bool $fallback = true): array
    {
        $hidden = self::stored($pdo, $offerId);
        if (!$hidden || !$rows) return $rows;
        $visible = array_values(array_filter($rows, static fn(array $row): bool => !in_array(strtolower(trim((string)($row['email'] ?? ''))), $hidden, true)));
        if ($visible || !$fallback) return $visible;
        return [['title'=>'Beauftragung', 'area_name'=>'', 'email'=>'', 'phone'=>'', 'note'=>'', 'is_active'=>1,
            'fallback_text'=>OfferBookingFallbackService::text($pdo, $offerId)]];
    }
}
