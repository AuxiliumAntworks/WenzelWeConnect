<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

final class OfferFreightSnapshotReviewDisplayService
{
    public function __construct(private PDO $pdo)
    {
    }

    public function detailsForReport(array $report): array
    {
        $offerIds = [];
        foreach (['repair_groups', 'review_groups'] as $groupKey) {
            foreach (is_array($report[$groupKey] ?? null) ? $report[$groupKey] : [] as $group) {
                $offerId = (int)($group['offer_id'] ?? 0);
                if ($offerId > 0) {
                    $offerIds[$offerId] = $offerId;
                }
            }
        }
        if (!$offerIds) {
            return [];
        }

        ksort($offerIds);
        $placeholders = [];
        $parameters = [];
        foreach (array_values($offerIds) as $index=>$offerId) {
            $placeholder = ':offer_'.$index;
            $placeholders[] = $placeholder;
            $parameters[$placeholder] = $offerId;
        }
        $statement = $this->pdo->prepare(
            'SELECT o.id,o.offer_number,o.title,o.status,o.offer_date,c.name AS customer_name '
            .'FROM offers o LEFT JOIN customers c ON c.id=o.customer_id '
            .'WHERE o.id IN ('.implode(',', $placeholders).')'
        );
        foreach ($parameters as $placeholder=>$offerId) {
            $statement->bindValue($placeholder, $offerId, PDO::PARAM_INT);
        }
        $statement->execute();

        $details = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $offerId = (int)($row['id'] ?? 0);
            if ($offerId < 1 || !isset($offerIds[$offerId])) {
                continue;
            }
            $details[$offerId] = [
                'offer_number'=>trim((string)($row['offer_number'] ?? '')),
                'title'=>trim((string)($row['title'] ?? '')),
                'customer_name'=>trim((string)($row['customer_name'] ?? '')),
                'status'=>trim((string)($row['status'] ?? '')),
                'offer_date'=>trim((string)($row['offer_date'] ?? '')),
            ];
        }
        return $details;
    }
}
