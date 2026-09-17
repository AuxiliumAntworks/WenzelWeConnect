<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use InvalidArgumentException;
use PDO;

/** Email fields owned by the internal contact administration, not the public page. */
final class WenzelContactEmailService
{
    public static function ensureSchema(PDO $pdo): void
    {
        if (DatabaseSchema::cachedHasColumn($pdo, 'wenzel_contacts', 'email_secondary')) { return; }
        $pdo->exec('ALTER TABLE wenzel_contacts ADD COLUMN email_secondary VARCHAR(180) NULL');
        DatabaseSchema::cachedColumns($pdo, 'wenzel_contacts', true);
    }

    public static function normalize(array $input): array
    {
        $result = [];
        foreach (['email'=>'E-Mail-Adresse','email_secondary'=>'zweite E-Mail-Adresse'] as $key=>$label) {
            $value = $input[$key] ?? '';
            if (!is_string($value)) { throw new InvalidArgumentException('Bitte eine gültige '.$label.' eingeben.'); }
            $value = trim($value);
            if ($value !== '' && (strlen($value) > 180 || !filter_var($value, FILTER_VALIDATE_EMAIL))) {
                throw new InvalidArgumentException('Bitte eine gültige '.$label.' eingeben (maximal 180 Zeichen).');
            }
            $result[$key] = $value;
        }
        return $result;
    }
}
