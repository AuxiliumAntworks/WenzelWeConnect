<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use App\Core\CompactChangeLog;
use App\Services\OfferExternalOrderService;
use DomainException;
use InvalidArgumentException;
use LogicException;
use PDO;
use RuntimeException;
use Throwable;

/** Existing operational order-number mutation within the current offer workspace. */
final class TenantOfferOperationalData
{
    public function __construct(private readonly PDO $pdo) {}

    /** @return array{before:array<string,mixed>,after:array<string,mixed>} */
    public function update(int $actor, int $tenant, int $offerId, array $input): array
    {
        if (!OfferReadMode::enabled() || !TenantWorkspace::enabled()) {
            throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.');
        }
        if ($actor < 1 || $tenant < 1 || $offerId < 1) {
            throw new InvalidArgumentException('Angebot fehlt.');
        }
        if ($this->pdo->inTransaction()) {
            throw new LogicException('Operative Auftragsdaten benötigen eine eigene Schreibtransaktion.');
        }

        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
        $this->pdo->beginTransaction();
        try {
            $access = new TenantOfferAccess($this->pdo);
            $access->offer($actor, $tenant, $offerId, 'view');
            // Operative Nummern haben ein eigenes Aktionsrecht und bleiben nach Annahme änderbar.
            $offer = $access->offer($actor, $tenant, $offerId, 'operational_data.edit', true);
            if (array_key_exists('order_action', $input)) {
                $change = $this->updateList($offer, $tenant, $offerId, $input);
            } else {
                $change = $this->updateLegacyField($tenant, $offerId, $offer, $input);
            }
            $field = array_key_exists('external_order_numbers', $change['before'])
                ? 'external_order_numbers' : 'shippingnet_order_number';
            CompactChangeLog::write($this->pdo, 'offer', (string)$offerId, $actor,
                'offer.operational_data.updated', ['table_name'=>'offers', 'record_id'=>$offerId],
                $change['before'] === $change['after'] ? [] : [$field]);
            $this->pdo->commit();
            return $change;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }

    /** @return array{before:array<string,mixed>,after:array<string,mixed>} */
    private function updateList(array $offer, int $tenant, int $offerId, array $input): array
    {
        if (!OfferExternalOrderService::ready($this->pdo)) {
            throw new RuntimeException('Migration 337_offer_external_order_numbers.sql fehlt.');
        }
        $action = $input['order_action'] ?? null;
        if (!is_string($action) || !in_array($action, ['add','remove'], true)) {
            throw new InvalidArgumentException('Bitte die Auftragsliste neu laden.');
        }
        $system = $input['order_system'] ?? '';
        $number = $input['order_number'] ?? '';
        $key = $input['order_key'] ?? '';
        if (!is_string($system) || !is_string($number) || !is_string($key)) {
            throw new InvalidArgumentException('Ungültige Auftragsnummer.');
        }
        $number = trim($number);
        if ($action === 'add' && (!isset(OfferExternalOrderService::SYSTEMS[$system]) || $number === ''
            || mb_strlen($number) > 100 || preg_match('/[\x00-\x1F\x7F]/u', $number))) {
            throw new InvalidArgumentException('Bitte Shipping.net oder Translogica und eine Auftragsnummer mit 1 bis 100 Zeichen angeben.');
        }
        if ($action === 'remove' && !preg_match('/^[a-f0-9]{64}$/D', $key)) {
            throw new InvalidArgumentException('Auftragsnummer fehlt.');
        }
        $before = OfferExternalOrderService::rows($offer);
        $after = $before;
        if ($action === 'add') {
            $item = ['system'=>$system, 'number'=>$number];
            if (!in_array($item, $after, true)) {
                if (count($after) >= 100) {
                    throw new InvalidArgumentException('Pro Angebot sind höchstens 100 Auftragsnummern möglich.');
                }
                $after[] = $item;
            }
        } else {
            $after = array_values(array_filter($after,
                static fn(array $row): bool => OfferExternalOrderService::key($row) !== $key));
        }
        $values = [json_encode($after, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)];
        $legacySql = '';
        if (array_key_exists('shippingnet_order_number', $offer)) {
            $legacySql = ', shippingnet_order_number=?';
            $shippingnet = array_values(array_filter($after,
                static fn(array $row): bool => $row['system'] === 'shippingnet'));
            $values[] = $shippingnet[0]['number'] ?? null;
        }
        $values[] = $offerId;
        $values[] = $tenant;
        $this->pdo->prepare('UPDATE offers SET external_order_numbers_json=?'.$legacySql.
            ', updated_at=CURRENT_TIMESTAMP WHERE id=? AND tenant_id=? AND hidden_at IS NULL')->execute($values);
        return ['before'=>['external_order_numbers'=>$before], 'after'=>['external_order_numbers'=>$after]];
    }

    /** @return array{before:array<string,string>,after:array<string,string>} */
    private function updateLegacyField(int $tenant, int $offerId, array $offer, array $input): array
    {
        if (!DatabaseSchema::hasColumn($this->pdo, 'offers', 'shippingnet_order_number')) {
            throw new RuntimeException('Migration 303_offer_shippingnet_order_number.sql fehlt.');
        }
        if (DatabaseSchema::hasColumn($this->pdo, 'offers', 'external_order_numbers_json')) {
            throw new InvalidArgumentException('Bitte die Angebotsseite neu laden und die Auftragsliste verwenden.');
        }
        $number = $input['shippingnet_order_number'] ?? '';
        if (!is_string($number)) throw new InvalidArgumentException('Ungültige Shipping.net-Auftragsnummer.');
        $number = trim((string)preg_replace('/[\x00-\x1F\x7F]/u', '', $number));
        if (mb_strlen($number) > 100) {
            throw new InvalidArgumentException('Die Shipping.net-Auftragsnummer darf höchstens 100 Zeichen enthalten.');
        }
        $before = trim((string)($offer['shippingnet_order_number'] ?? ''));
        $this->pdo->prepare('UPDATE offers SET shippingnet_order_number=?, updated_at=NOW() WHERE id=? AND tenant_id=? AND hidden_at IS NULL')
            ->execute([$number !== '' ? $number : null, $offerId, $tenant]);
        return ['before'=>['shippingnet_order_number'=>$before], 'after'=>['shippingnet_order_number'=>$number]];
    }
}
