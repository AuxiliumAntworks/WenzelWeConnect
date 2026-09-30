<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

/** Compatibility entry point for the retired direct introduction mail. */
final class CustomerIntroductionService
{
    public static function send(array $user, PDO $pdo, int $contactId, string $subjectInput, string $bodyInput): array
    {
        throw new RuntimeException('Vorstellungsmails werden ausschließlich über das Newslettersystem versendet.');
    }
}
