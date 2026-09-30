<?php
declare(strict_types=1);
namespace App\Services;

use InvalidArgumentException;

/** Transfers an explicitly selected personal answer without changing shared request data. */
final class SpotPriceOfferTransferService
{
    public static function answers(array $request): array
    {
        $source = (array)($request['payload'] ?? json_decode((string)($request['data_json'] ?? ''), true) ?? []);
        $answers = [];
        foreach ((array)($request['dispatchers'] ?? []) as $answer) {
            $payload = json_decode((string)($answer['response_data_json'] ?? ''), true);
            if (($answer['response_status'] ?? '') !== 'answered' || trim((string)($answer['response_price'] ?? '')) === '' || !is_array($payload)) continue;
            if (!in_array($payload['response_price_mode'] ?? '', ['positions', 'total'], true)) continue;
            if (SpotPriceResponseService::fingerprint($source) !== SpotPriceResponseService::fingerprint($payload)) continue;
            $answers[(int)$answer['user_id']] = $answer;
        }
        return $answers;
    }

    public static function select(array $request, int $userId): array
    {
        $answer = self::answers($request)[$userId] ?? null;
        if (!$answer) throw new InvalidArgumentException('Die Preisantwort ist nicht mehr übernehmbar.');
        $request['payload'] = json_decode($answer['response_data_json'], true);
        $request['dispatcher_price'] = $answer['response_price'];
        $request['responded_by'] = $userId;
        return $request;
    }

    public static function packageRows(array $rows, array $request): array
    {
        $payload = (array)($request['payload'] ?? []);
        if (($payload['response_price_mode'] ?? '') !== 'total' || !$rows) return $rows;
        $raw = trim((string)($request['dispatcher_price'] ?? ''));
        if ($raw === '') return $rows;
        $quantity = array_sum(array_map([OfferFreightSpotService::class, 'rowQuantity'], $rows));
        $unit = rtrim(rtrim(number_format(OfferFreightSpotService::priceFloat($raw) / max($quantity, 1), 8, '.', ''), '0'), '.').' '.SpotPriceRequestService::priceCurrency($raw);
        $package = bin2hex(random_bytes(12));
        foreach ($rows as &$row) {
            $row['price_package'] = $package;
            $row['price'] = $unit;
            $row['relation_uid'] = $package.'-'.($row['relation_uid'] ?? '');
        }
        unset($row);
        return $rows;
    }
}
