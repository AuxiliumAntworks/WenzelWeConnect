<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

final class OfferRejectionService
{
    public static function options(PDO $pdo, bool $activeOnly=true, bool $initialize=true): array {
        if ($initialize) { OfferRejectionSchemaService::ensure($pdo); }
        try {
            $sql='SELECT id,label,sort_order,is_active FROM offer_rejection_reasons'.($activeOnly?' WHERE is_active=1':'').' ORDER BY sort_order,label,id';
            return $pdo->query($sql)->fetchAll() ?: [];
        } catch (Throwable $e) { return []; }
    }

    public static function save(PDO $pdo, array $input): void
    {
        OfferRejectionSchemaService::ensure($pdo);
        $ids = (array)($input['rejection_reason_id'] ?? []);
        $labels = (array)($input['rejection_reason_label'] ?? []);
        $sorts = (array)($input['rejection_reason_sort'] ?? []);
        $active = (array)($input['rejection_reason_active'] ?? []);
        $update = $pdo->prepare('UPDATE offer_rejection_reasons SET label=:label,sort_order=:sort,is_active=:active,updated_at=NOW() WHERE id=:id');
        $insert = $pdo->prepare('INSERT INTO offer_rejection_reasons (label,sort_order,is_active,created_at,updated_at) VALUES (:label,:sort,:active,NOW(),NOW())');
        for ($i = 0, $max = max(count($ids), count($labels)); $i < $max; $i++) {
            $id = (int)($ids[$i] ?? 0);
            $label = trim((string)($labels[$i] ?? ''));
            if ($label === '') { continue; }
            $data = [
                ':label'=>$label,
                ':sort'=>max(0, (int)($sorts[$i] ?? (($i + 1) * 10))),
                ':active'=>isset($active[$i]) ? 1 : 0,
            ];
            if ($id > 0) {
                $data[':id'] = $id;
                $update->execute($data);
            } else {
                $insert->execute($data);
            }
        }
    }

    public static function activeReason(PDO $pdo, int $id): array
    {
        $statement = $pdo->prepare('SELECT id,label FROM offer_rejection_reasons WHERE id=:id AND is_active=1 LIMIT 1');
        $statement->execute([':id'=>$id]);
        return $statement->fetch() ?: [];
    }
}
