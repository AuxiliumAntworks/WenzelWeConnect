<?php

declare(strict_types=1);

namespace App\Services;

use App\Auth\SysadminAccess;
use DomainException;
use PDO;
use RuntimeException;

/**
 * Schwellwerte des VIES-Abgleichs im Translogica-Testlauf (Nutzerauftrag 19.11.2026: in den Einstellungen wartbar,
 * Startwerte 92/72 übernommen).
 * - Übereinstimmung ab „same“ (bei gleicher PLZ) → gleiche Adresse.
 * - Ab „review“ bis unter „same“ → Prüffall.
 * - Unter „review“ → verschiedene Adresse.
 * Gespeichert global in offer_settings (gilt für alle Mandanten); wirkt ab dem nächsten Testlauf.
 */
final class TranslogicaViesThresholds
{
    public const KEY = 'translogica_vies_thresholds';
    public const DEFAULT_SAME = 92;
    public const DEFAULT_REVIEW = 72;

    /** @return array{same:int,review:int,set_by:int,set_at:string} */
    public static function load(PDO $pdo): array
    {
        $data = json_decode(OfferSettingStore::get($pdo, self::KEY, ''), true);
        $data = is_array($data) ? $data : [];
        $same = (int)($data['same'] ?? self::DEFAULT_SAME);
        $review = (int)($data['review'] ?? self::DEFAULT_REVIEW);
        if (self::errors($same, $review) !== []) {
            $same = self::DEFAULT_SAME;
            $review = self::DEFAULT_REVIEW;
        }
        return ['same' => $same, 'review' => $review, 'set_by' => (int)($data['set_by'] ?? 0), 'set_at' => (string)($data['set_at'] ?? '')];
    }

    /** @return array<string,string> Feld => Fehlermeldung */
    public static function errors(mixed $same, mixed $review): array
    {
        $errors = [];
        $valid = static fn(mixed $v): bool => is_int($v) || (is_string($v) && preg_match('/^\d{1,3}$/', trim($v)) === 1);
        if (!$valid($same) || (int)$same < 1 || (int)$same > 100) {
            $errors['same'] = 'Bitte eine ganze Zahl von 1 bis 100 eingeben.';
        }
        if (!$valid($review) || (int)$review < 0 || (int)$review > 100) {
            $errors['review'] = 'Bitte eine ganze Zahl von 0 bis 100 eingeben.';
        } elseif (!isset($errors['same']) && (int)$review >= (int)$same) {
            $errors['review'] = 'Muss kleiner sein als „Gleich ab“.';
        }
        return $errors;
    }

    /**
     * @throws DomainException mit JSON der Feldfehler bei ungültigen Werten
     * @throws RuntimeException ohne Sysadmin-Recht
     */
    public static function save(PDO $pdo, int $actor, mixed $same, mixed $review): void
    {
        if (!SysadminAccess::allows($pdo, $actor)) {
            throw new RuntimeException('Nur aktive Sysadmins dürfen die Schwellwerte ändern.');
        }
        $errors = self::errors($same, $review);
        if ($errors !== []) {
            throw new DomainException(json_encode($errors, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        }
        $before = self::load($pdo);
        $value = ['same' => (int)$same, 'review' => (int)$review, 'set_by' => $actor, 'set_at' => date('Y-m-d H:i:s')];
        OfferSettingStore::save($pdo, self::KEY, json_encode($value, JSON_THROW_ON_ERROR), 'json', 'Translogica-Abgleich: VIES-Schwellwerte',
            'Übereinstimmung TL/WeConnect ↔ VIES in Prozent: ab „same“ gleich, ab „review“ Prüffall, darunter verschieden.');
        \App\Core\Audit::log('translogica.vies_thresholds_changed', $actor, 'offer_setting', self::KEY,
            ['before' => ['same' => $before['same'], 'review' => $before['review']], 'after' => ['same' => $value['same'], 'review' => $value['review']]]);
    }
}
