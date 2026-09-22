<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;
use PDO;
use RuntimeException;

final class OfferOperationalDataService
{
    /** @return array{before:array<string,string>,after:array<string,string>} */
    public function updateShippingnetOrderNumber(PDO $pdo, int $offerId, string $orderNumber): array
    {
        if ($offerId <= 0) {
            throw new InvalidArgumentException('Angebot fehlt.');
        }
        if (!\App\Core\DatabaseSchema::hasColumn($pdo, 'offers', 'shippingnet_order_number')) {
            throw new RuntimeException('Migration 303_offer_shippingnet_order_number.sql fehlt.');
        }

        if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offers', 'external_order_numbers_json')) {
            throw new InvalidArgumentException('Bitte die Angebotsseite neu laden und die Auftragsliste verwenden.');
        }

        $orderNumber = trim((string)preg_replace('/[\x00-\x1F\x7F]/u', '', $orderNumber));
        if (mb_strlen($orderNumber) > 100) {
            throw new InvalidArgumentException('Die Shipping.net-Auftragsnummer darf höchstens 100 Zeichen enthalten.');
        }

        $stmt = $pdo->prepare('SELECT shippingnet_order_number FROM offers WHERE id=:id LIMIT 1');
        $stmt->execute([':id' => $offerId]);
        $current = $stmt->fetchColumn();
        if ($current === false) {
            throw new RuntimeException('Angebot nicht gefunden.');
        }
        $before = trim((string)$current);

        $stmt = $pdo->prepare('UPDATE offers SET shippingnet_order_number=:order_number, updated_at=NOW() WHERE id=:id');
        $stmt->execute([
            ':order_number' => $orderNumber !== '' ? $orderNumber : null,
            ':id' => $offerId,
        ]);

        return [
            'before' => ['shippingnet_order_number' => $before],
            'after' => ['shippingnet_order_number' => $orderNumber],
        ];
    }
}
