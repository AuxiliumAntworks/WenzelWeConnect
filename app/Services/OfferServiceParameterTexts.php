<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Database;
use DomainException;
use PDO;

/** Global wording only. Stable mode keys and calculation rules remain in code. */
final class OfferServiceParameterTexts
{
    public const KEY = 'offer_service_parameter_texts';
    public const OPTIONAL_LEGACY_MODES = ['per_sms', 'percent_collection', 'absolute_collection'];

    public static function defaults(): array
    {
        $labels = OfferServiceOptionsService::defaultPriceModes();
        $templates = [
            'absolute'=>'€ {betrag} je Lieferung', 'per_booking'=>'€ {betrag} je Buchung',
            'per_aviso'=>'€ {betrag} je Aviso', 'per_time_slot_booking'=>'€ {betrag} je Zeitfensterbuchung',
            'per_sms'=>'€ {betrag} je SMS',
            'percent'=>'{betrag} % je Lieferung', 'percent_freight'=>'{betrag} % der Frachtkosten',
            'percent_freight_surcharge'=>'{betrag} % Aufschlag auf die Frachtkosten',
            'percent_collection'=>'{betrag} % des einzuhebenden Betrags',
            'absolute_collection'=>'€ {betrag} des einzuhebenden Betrags',
            'man_15'=>'€ {betrag} pro Mann und angefangenen 15 Minuten',
            'man_30'=>'€ {betrag} pro Mann und angefangenen 30 Minuten',
            'man_hour'=>'€ {betrag} pro Mann und angefangener Stunde', 'on_request'=>'auf Anfrage möglich',
        ];
        $result = [];
        foreach ($labels as $mode=>$label) $result[$mode] = ['label'=>$label, 'text'=>$templates[$mode]];
        return $result;
    }

    public static function validate(mixed $input): array
    {
        $defaults = self::defaults();
        // Extend older settings, snapshots and open forms without changing existing texts.
        foreach (self::OPTIONAL_LEGACY_MODES as $mode) {
            if (is_array($input) && !array_key_exists($mode, $input)) {
                $input[$mode] = $defaults[$mode];
            }
        }
        if (!is_array($input) || count($input) !== count($defaults) || array_diff_key($input, $defaults)) {
            throw new DomainException('Bitte alle vorhandenen Parameter übermitteln.');
        }
        $clean = [];
        foreach ($defaults as $mode=>$default) {
            foreach (['label','text'] as $field) {
                $value = $input[$mode][$field] ?? null;
                if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) throw new DomainException('Ungültiger Parametertext.');
                $value = trim($value);
                if ($value === '' || mb_strlen($value) > 240 || preg_match('/[\x00-\x1f\x7f<>]/u', $value)) {
                    throw new DomainException('Parametertexte müssen 1–240 Zeichen lang sein, ohne HTML oder Zeilenumbrüche.');
                }
                if ($field === 'text') {
                    $required = $mode === 'on_request' ? 0 : 1;
                    if (substr_count($value, '{betrag}') !== $required || strpbrk(str_replace('{betrag}', '', $value), '{}') !== false) {
                        throw new DomainException('Der Ausgabetext benötigt genau einmal {betrag}; „Auf Anfrage“ enthält keinen Betrag.');
                    }
                } elseif (strpbrk($value, '{}') !== false) {
                    throw new DomainException('Die Auswahlbezeichnung enthält keine Variablen.');
                }
                $clean[$mode][$field] = $value;
            }
        }
        return $clean;
    }

    public static function current(?PDO $pdo = null): array
    {
        // Optional infrastructure must retain the historical wording before first save.
        $pdo ??= Database::optionalPdo();
        if (!$pdo) return self::defaults();
        $raw = OfferSettingStore::get($pdo, self::KEY);
        if ($raw === '') return self::defaults();
        return self::validate(json_decode($raw, true));
    }

    public static function revision(array $values): string
    {
        return hash('sha256', json_encode($values, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /** Missing snapshots are historical: never replace them with today's settings. */
    public static function snapshot(mixed $raw): array
    {
        if ($raw === null || $raw === '') return self::defaults();
        if (is_string($raw)) {
            if (strlen($raw) > 20000) throw new DomainException('Parametertextstand ist zu groß.');
            $raw = json_decode($raw, true);
        }
        return self::validate($raw);
    }

    public static function forBlock(array $block): array
    {
        $data = json_decode((string)($block['data_json'] ?? ''), true);
        return self::snapshot(is_array($data) ? ($data['service_parameter_texts'] ?? null) : null);
    }

    public static function capture(array $item, ?array $values = null): array
    {
        $item['price_texts'] = $values ?? self::current();
        return $item;
    }
}
