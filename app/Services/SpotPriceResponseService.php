<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/** Personal prices are kept in the recipient's snapshot, never in the shared request. */
final class SpotPriceResponseService
{
    public static function requestedMode(array $post): string
    {
        $mode = self::text($post['spot_request_price_mode'] ?? '');
        if (!in_array($mode, ['positions', 'total'], true)) {
            throw new InvalidArgumentException('Bitte die gewünschte Preisart wählen: Positionspreise oder Gesamtpreis.');
        }
        return $mode;
    }

    public static function requestedLabel(array $payload): string
    {
        return match ($payload['requested_price_mode'] ?? '') {
            'positions' => 'Positionspreise',
            'total' => 'Gesamtpreis',
            default => 'Noch nicht festgelegt',
        };
    }

    public static function payload(array $source): array
    {
        $source['type'] = SpotPriceRequestService::typeNormalize((string)($source['type'] ?? 'ltl'));
        $relations = SpotPriceRequestService::formRelations($source, $source['type']);
        foreach ($relations as &$relation) {
            $relation['price'] = '';
            if ($source['type'] === 'ftl') {
                $relation['quantity'] = (string)($relation['quantity'] ?? $source['quantity'] ?? '1');
            } else {
                $relation['positions'] = array_values(array_filter((array)($relation['positions'] ?? []), 'is_array')) ?: [['quantity'=>'1']];
                foreach ($relation['positions'] as &$position) { $position['price'] = ''; }
                unset($position);
            }
        }
        unset($relation);
        $source['relations'] = $relations;
        unset($source['price'], $source['positions'], $source['response_price_mode']);
        return $source;
    }

    public static function fingerprint(array $payload): string
    {
        return hash('sha256', (string)json_encode(self::payload($payload), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public static function rows(array $payload): array
    {
        $rows = [];
        $ftl = ($payload['type'] ?? '') === 'ftl';
        foreach ($payload['relations'] as $ri => $relation) {
            $sender = SpotPriceRequestService::stopsCompactLabel(SpotPriceRequestService::relationStops($relation, 'sender'), []);
            $recipient = SpotPriceRequestService::stopsCompactLabel(SpotPriceRequestService::relationStops($relation, 'recipient'), []);
            $route = ($sender !== '' || $recipient !== '') ? ($sender ?: '—').' → '.($recipient ?: '—') : '';
            foreach ($ftl ? [$relation] : $relation['positions'] as $pi => $position) {
                $quantity = SpotPriceRequestService::parseMoneyAmount((string)($position['quantity'] ?? '1'));
                if ($quantity === null || $quantity <= 0 || !is_finite($quantity)) { $quantity = 1.0; }
                $rows[] = [
                    'key'=>$ri.'.'.$pi, 'relation'=>$ri, 'position'=>$pi,
                    'label'=>$ftl ? 'Komplettladung-Relation '.($ri + 1) : 'Position '.($ri + 1).'.'.($pi + 1),
                    'route'=>$route, 'quantity'=>$quantity,
                    'unit'=>$ftl ? 'Transport' : (string)($position['loading_unit_label'] ?? $position['loading_unit_code'] ?? 'Lademittel'),
                    'price'=>(string)($position['price'] ?? ''),
                ];
            }
        }
        return $rows;
    }

    public static function formData(array $request, array $own, ?array $post = null): array
    {
        $payload = self::payload((array)($request['payload'] ?? []));
        $saved = json_decode((string)($own['response_data_json'] ?? ''), true);
        $defaultMode = trim((string)($own['response_price'] ?? '')) === '' && ($payload['requested_price_mode'] ?? '') === 'positions' ? 'positions' : 'total';
        $mode = is_array($saved) ? (string)($saved['response_price_mode'] ?? $defaultMode) : $defaultMode;
        if (is_array($saved) && isset($saved['response_price_mode']) && self::fingerprint($saved) === self::fingerprint($payload)) {
            $payload = $saved;
        }
        $rows = self::rows($payload);
        if ($post !== null) {
            foreach ($rows as &$row) { $row['price'] = self::text(((array)($post['response_position_prices'] ?? []))[$row['key']] ?? ''); }
            unset($row);
        }
        return [
            'rows'=>$rows, 'fingerprint'=>self::fingerprint($payload),
            'mode'=>$post !== null ? self::text($post['response_price_mode'] ?? 'total') : $mode,
            'price'=>self::text($post['response_price'] ?? $own['response_price'] ?? ''),
            'status'=>self::text($post['response_status'] ?? $own['response_status'] ?? 'pending'),
            'note'=>self::text($post['response_note'] ?? $own['response_note'] ?? ''),
        ];
    }

    public static function prepare(array $source, array $post): array
    {
        $payload = self::payload($source);
        if (isset($post['response_fingerprint']) && !hash_equals(self::fingerprint($payload), self::text($post['response_fingerprint']))) {
            throw new InvalidArgumentException('Die Anfragedaten wurden inzwischen geändert. Bitte die Preisanfrage neu öffnen und die Preise prüfen.');
        }
        $mode = self::text($post['response_price_mode'] ?? 'total');
        if (!in_array($mode, ['positions', 'total'], true)) { throw new InvalidArgumentException('Bitte Positionspreise oder Gesamtpreis wählen.'); }
        $prices = (array)($post['response_position_prices'] ?? []);
        $rows = self::rows($payload);
        $sum = 0.0; $currency = null; $filled = 0;
        foreach ($rows as $row) {
            $raw = self::text($prices[$row['key']] ?? '');
            if ($raw !== '') {
                $amount = self::amount($raw);
                $itemCurrency = SpotPriceRequestService::priceCurrency($raw);
                if ($currency !== null && $currency !== $itemCurrency) { throw new InvalidArgumentException('Die Positionspreise müssen dieselbe Währung verwenden.'); }
                $currency = $itemCurrency;
                $sum += $amount * $row['quantity'];
                $filled++;
            }
            if ($payload['type'] === 'ftl') { $payload['relations'][$row['relation']]['price'] = $raw; }
            else { $payload['relations'][$row['relation']]['positions'][$row['position']]['price'] = $raw; }
        }
        if (!is_finite($sum)) { throw new InvalidArgumentException('Die Preissumme ist zu groß.'); }
        $price = '';
        if ($mode === 'total' && self::text($post['response_price'] ?? '') !== '') {
            $rawTotal = self::text($post['response_price']);
            $total = self::amount($rawTotal);
            $totalCurrency = SpotPriceRequestService::priceCurrency($rawTotal);
            $price = number_format($total, 2, ',', '.').' '.$totalCurrency;
            // The explicit total is binding; position values are internal allocations.
            if ($rows && ($filled !== count($rows) || abs($sum - $total) > 0.005 || $currency !== $totalCurrency)) {
                $unit = rtrim(rtrim(number_format($total / array_sum(array_column($rows, 'quantity')), 8, '.', ''), '0'), '.').' '.$totalCurrency;
                foreach ($rows as $row) {
                    if ($payload['type'] === 'ftl') { $payload['relations'][$row['relation']]['price'] = $unit; }
                    else { $payload['relations'][$row['relation']]['positions'][$row['position']]['price'] = $unit; }
                }
            }
        } elseif ($filled > 0 && ($mode === 'total' || $filled === count($rows))) {
            $price = number_format($sum, 2, ',', '.').' '.($currency ?? 'EUR');
        } elseif ($mode === 'total') {
            $price = self::text($post['response_price'] ?? '');
            if ($price !== '') { $price = number_format(self::amount($price), 2, ',', '.').' '.SpotPriceRequestService::priceCurrency($price); }
        }
        $status = self::text($post['response_status'] ?? 'pending');
        $note = self::text($post['response_note'] ?? '');
        if ($mode === 'positions' && $filled < count($rows) && $status === 'answered') {
            throw new InvalidArgumentException('Für die Abgabe von Positionspreisen bitte alle Positionen bepreisen. Unvollständige Preise können mit Status „Offen“ zwischengespeichert werden.');
        }
        $payload['response_price_mode'] = $mode;
        return ['payload'=>$payload, 'price'=>$price, 'status'=>$status, 'note'=>$note];
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string)$value) : '';
    }

    private static function amount(string $raw): float
    {
        $numeric = trim(str_ireplace(['EUR', 'USD', 'CHF', '€', '$'], '', $raw));
        $amount = SpotPriceRequestService::parseMoneyAmount($numeric);
        if (!preg_match('/^[0-9.,\s]+$/u', $numeric) || $amount === null || !is_finite($amount) || $amount < 0) {
            throw new InvalidArgumentException('Bitte gültige, nicht negative Preise in EUR, USD oder CHF eingeben.');
        }
        return $amount;
    }
}
