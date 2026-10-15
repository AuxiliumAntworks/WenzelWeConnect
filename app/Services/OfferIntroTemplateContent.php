<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

/** Explicit per-template introduction override; NULL keeps the library default. */
final class OfferIntroTemplateContent
{
    public static function forOffer(PDO $pdo, int $offerId): ?string
    {
        if ($offerId < 1 || !DatabaseSchema::cachedHasColumn($pdo, 'offer_templates', 'pdf_intro_content')) return null;
        $q = $pdo->prepare('SELECT t.pdf_intro_content FROM offers o JOIN offer_templates t ON t.id=o.template_id WHERE o.id=?');
        $q->execute([$offerId]);
        $value = $q->fetchColumn();
        return $value === false || $value === null ? null : (string)$value;
    }
}
