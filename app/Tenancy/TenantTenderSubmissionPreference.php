<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;

/** Intended submission route; separate from immutable proof of actual submission. */
final class TenantTenderSubmissionPreference
{
    public const FIELDS = ['submission_type', 'submission_email'];
    public function __construct(private PDO $pdo) {}

    public static function ready(PDO $pdo): bool
    {
        try {
            $pdo->query('SELECT submission_type,submission_email,revision FROM tenant_tender_submission_preferences LIMIT 0');
            return true;
        } catch (\PDOException) { return false; }
    }

    public static function normalize(array $input): array
    {
        if (array_diff(array_keys($input), self::FIELDS)) throw new \InvalidArgumentException('Ungültige Abgabeangaben.');
        $type = array_key_exists('submission_type', $input) ? $input['submission_type'] : '';
        $email = array_key_exists('submission_email', $input) ? $input['submission_email'] : '';
        if (!is_string($type) || !in_array($type, ['', 'portal', 'mail', 'other'], true)) {
            throw new \InvalidArgumentException('Ungültige Art der Abgabe.');
        }
        if (!is_string($email) || !mb_check_encoding($email, 'UTF-8') || preg_match('/[\x00-\x1f\x7f]/u', $email)) {
            throw new \InvalidArgumentException('Ungültige E-Mail-Adresse für die Abgabe.');
        }
        $email = trim($email);
        if (strlen($email) > 254 || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) {
            throw new \InvalidArgumentException('Ungültige E-Mail-Adresse für die Abgabe.');
        }
        return ['submission_type' => $type, 'submission_email' => $email];
    }

    public function read(int $actor, int $tenant, int $tender): array
    {
        (new TenantTenderWorkspace($this->pdo))->find($actor, $tenant, $tender);
        $statement = $this->pdo->prepare('SELECT submission_type,submission_email,revision FROM tenant_tender_submission_preferences WHERE tenant_id=? AND tender_id=?');
        $statement->execute([$tenant, $tender]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return $row ? ['submission_type' => $row['submission_type'], 'submission_email' => $row['submission_email'], 'expected' => (string)$row['revision']]
            : ['submission_type' => '', 'submission_email' => '', 'expected' => ''];
    }

    public function save(int $actor, int $tenant, int $tender, string $expected, array $input): void
    {
        if (!$this->pdo->inTransaction()) throw new \LogicException('Abgabeangaben benötigen die Ausschreibungstransaktion.');
        $workspace = new TenantTenderWorkspace($this->pdo);
        $workspace->requireWrite($actor, $tenant);
        $workspace->find($actor, $tenant, $tender, true);
        $data = self::normalize($input);
        $current = $this->read($actor, $tenant, $tender);
        if (!hash_equals($current['expected'], $expected)) throw new PermissionConflict('Die Art der Abgabe wurde inzwischen geändert. Bitte neu laden.');
        // An absent mail field belongs to an inactive panel or an older form, not a deletion.
        if (!array_key_exists('submission_email', $input)) $data['submission_email'] = $current['submission_email'];
        $statement = $this->pdo->prepare('INSERT INTO tenant_tender_submission_preferences(tenant_id,tender_id,submission_type,submission_email) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE submission_type=VALUES(submission_type),submission_email=VALUES(submission_email),revision=revision+1');
        $statement->execute([$tenant, $tender, $data['submission_type'], $data['submission_email']]);
    }
}
