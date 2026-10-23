<?php
declare(strict_types=1);
namespace App\Services;

use DomainException;

/** Stable typed keys; no executable formulas and no changes to historical ENUM values. */
final class OfferServiceCustomParameter
{
    public const LIMIT = 100;
    public static function kind(string $key): ?string
    {
        return preg_match('/^custom_(eur|percent)_[a-f0-9]{24}$/D', $key, $match) ? $match[1] : null;
    }
    public static function definition(string $key, mixed $row): array
    {
        $kind = self::kind($key);
        if ($kind === null || !is_array($row)) throw new DomainException('Ungültiger eigener Leistungsparameter.');
        $clean = [];
        foreach (['label','unit'] as $field) {
            $value = $row[$field] ?? null;
            if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) throw new DomainException('Ungültiger Parametertext.');
            $value = trim($value);
            if ($value === '' || mb_strlen($value) > 180 || preg_match('/[\\x00-\\x1f\\x7f<>{}]/u', $value)) {
                throw new DomainException('Bezeichnung und Einheit benötigen 1–180 Zeichen ohne HTML, Variablen oder Zeilenumbrüche.');
            }
            $clean[$field] = $value;
        }
        return ['label'=>$clean['label'], 'text'=>($kind === 'eur' ? '€ {betrag} ' : '{betrag} % ').$clean['unit'], 'unit'=>$clean['unit']];
    }
    public static function assertCurrentForm(\PDO $pdo, int $id, bool $current): void
    {
        if ($current || $id <= 0) return;
        if (!$pdo->inTransaction()) throw new \LogicException('Transaktion erforderlich.');
        $previous = $pdo->prepare('SELECT custom_price_mode FROM offer_service_options WHERE id=? FOR UPDATE');
        $previous->execute([$id]);
        if ((string)$previous->fetchColumn() !== '') throw new DomainException('Dieser Leistungsparameter wurde inzwischen erweitert. Bitte das Formular neu öffnen.');
    }
    public static function catalogRow(array $row, array $texts): array
    {
        $key = (string)($row['custom_price_mode'] ?? '');
        if ($key !== '') {
            if (self::kind($key) === null || !isset($texts[$key])) throw new DomainException('Der eigene Leistungsparameter ist nicht verfügbar.');
            $row['price_mode'] = $key;
            $row['price_texts'] = $texts;
        }
        return $row;
    }
}
