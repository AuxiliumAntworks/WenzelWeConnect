<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

final class OfferExternalOrderService
{
    public const SYSTEMS = ['shippingnet'=>'Shipping.net', 'translogica'=>'Translogica'];

    public static function ready(PDO $pdo): bool
    {
        return DatabaseSchema::hasColumn($pdo, 'offers', 'external_order_numbers_json');
    }

    public static function rows(array $offer): array
    {
        if (($offer['external_order_numbers_json'] ?? null) !== null) {
            $rows = json_decode((string)$offer['external_order_numbers_json'], true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($rows) || !array_is_list($rows)) { throw new RuntimeException('Ungültige Auftragsliste.'); }
            foreach ($rows as $row) {
                if (!is_array($row) || !isset(self::SYSTEMS[$row['system'] ?? '']) || !is_string($row['number'] ?? null)) {
                    throw new RuntimeException('Ungültige Auftragsliste.');
                }
            }
            return $rows;
        }
        $legacy = trim((string)($offer['shippingnet_order_number'] ?? ''));
        return $legacy === '' ? [] : [['system'=>'shippingnet', 'number'=>$legacy]];
    }

    public static function key(array $row): string
    {
        return hash('sha256', $row['system']."\0".$row['number']);
    }

    /** Add/remove one item under a row lock, so simultaneous additions are preserved. */
    public function update(PDO $pdo, int $offerId, array $input): array
    {
        if ($offerId <= 0) { throw new InvalidArgumentException('Angebot fehlt.'); }
        if (!self::ready($pdo)) { throw new RuntimeException('Migration 337_offer_external_order_numbers.sql fehlt.'); }
        $action = (string)($input['order_action'] ?? '');
        if (!in_array($action, ['add', 'remove'], true)) { throw new InvalidArgumentException('Bitte die Auftragsliste neu laden.'); }
        $system = (string)($input['order_system'] ?? '');
        $number = trim((string)($input['order_number'] ?? ''));
        if ($action === 'add' && (!isset(self::SYSTEMS[$system]) || $number === '' || mb_strlen($number) > 100 || preg_match('/[\x00-\x1F\x7F]/u', $number))) {
            throw new InvalidArgumentException('Bitte Shipping.net oder Translogica und eine Auftragsnummer mit 1 bis 100 Zeichen angeben.');
        }
        $key = (string)($input['order_key'] ?? '');
        if ($action === 'remove' && !preg_match('/^[a-f0-9]{64}$/D', $key)) { throw new InvalidArgumentException('Auftragsnummer fehlt.'); }
        $pdo->beginTransaction();
        try {
            $visible = DatabaseSchema::hasColumn($pdo, 'offers', 'hidden_at') ? ' AND hidden_at IS NULL' : '';
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $stmt = $pdo->prepare('SELECT * FROM offers WHERE id=?'.$visible.$lock);
            $stmt->execute([$offerId]);
            $offer = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$offer) { throw new RuntimeException('Angebot nicht gefunden.'); }
            $before = self::rows($offer);
            $after = $before;
            if ($action === 'add') {
                $item = ['system'=>$system, 'number'=>$number];
                if (!in_array($item, $after, true)) {
                    if (count($after) >= 100) { throw new InvalidArgumentException('Pro Angebot sind höchstens 100 Auftragsnummern möglich.'); }
                    $after[] = $item;
                }
            } else {
                $after = array_values(array_filter($after, static fn(array $row): bool => self::key($row) !== $key));
            }
            $values = [json_encode($after, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)];
            $legacySql = '';
            if (array_key_exists('shippingnet_order_number', $offer)) {
                $legacySql = ', shippingnet_order_number=?';
                $shippingnet = array_values(array_filter($after, static fn(array $row): bool => $row['system'] === 'shippingnet'));
                $values[] = $shippingnet[0]['number'] ?? null;
            }
            $values[] = $offerId;
            $pdo->prepare('UPDATE offers SET external_order_numbers_json=?'.$legacySql.', updated_at=CURRENT_TIMESTAMP WHERE id=?')->execute($values);
            $pdo->commit();
            return ['before'=>['external_order_numbers'=>$before], 'after'=>['external_order_numbers'=>$after]];
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $error;
        }
    }
}
