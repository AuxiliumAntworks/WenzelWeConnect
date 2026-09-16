<?php
declare(strict_types=1);
namespace App\Services;

use PDO;
use RuntimeException;

final class MonthlyVatPlanService
{
    public const SETTING = 'monthly_vat_check_plans';

    public static function load(PDO $pdo): array
    {
        $stmt = $pdo->prepare('SELECT setting_value FROM offer_settings WHERE setting_key=? AND is_active=1');
        $stmt->execute([self::SETTING]);
        $value = $stmt->fetchColumn();
        if ($value !== false) return self::normalize(json_decode((string)$value, true, 512, JSON_THROW_ON_ERROR));
        $day = max(1, min(28, (int)OfferSettingStore::get($pdo, 'monthly_vat_check_day', '1')));
        $recipients = json_decode(OfferSettingStore::get($pdo, 'monthly_vat_check_report_user_ids', '[]'), true) ?: [];
        $extra = OfferSettingStore::get($pdo, 'monthly_vat_check_report_extra_emails', '');
        $plans = [];
        foreach (['at'=>['Österreich',['AT']], 'de'=>['Deutschland',['DE']], 'rest_eu'=>['Rest EU',[]]] as $key=>[$name,$countries]) {
            $plans[] = ['key'=>$key, 'name'=>$name, 'countries'=>$countries, 'rest_eu'=>$key==='rest_eu', 'enabled'=>true, 'day'=>$day, 'report_user_ids'=>$recipients, 'extra_emails'=>$extra];
        }
        return self::normalize($plans);
    }

    public static function normalize(mixed $input): array
    {
        if (!is_array($input) || !$input) throw new RuntimeException('Bitte mindestens den Prüfplan Rest EU beibehalten.');
        $plans = []; $keys = []; $restCount = 0;
        foreach ($input as $row) {
            if (!is_array($row)) throw new RuntimeException('Ungültiger Prüfplan.');
            $key = $row['key'] ?? '';
            if (!is_string($key)) throw new RuntimeException('Ungültige Prüfplan-ID.');
            if ($key === '') $key = bin2hex(random_bytes(12));
            if (!preg_match('/^[a-z0-9_-]{1,64}$/D', $key) || isset($keys[$key])) throw new RuntimeException('Ungültige oder doppelte Prüfplan-ID.');
            $keys[$key] = true;
            $name = $row['name'] ?? '';
            if (!is_string($name) || trim($name) === '' || mb_strlen(trim($name)) > 160) throw new RuntimeException('Jeder Prüfplan benötigt einen Namen mit höchstens 160 Zeichen.');
            $day = filter_var($row['day'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>28]]);
            if ($day === false) throw new RuntimeException('Der Prüftag muss zwischen 1 und 28 liegen.');
            $rest = !empty($row['rest_eu']);
            if ($rest) $restCount++;
            $countries = $rest ? [] : MonthlyVatCountryPolicyService::normalize($row['countries'] ?? []);
            if (!$rest && !$countries) throw new RuntimeException('Bitte für „'.trim($name).'“ mindestens ein EU-Land auswählen.');
            foreach ($countries as $country) {
                if (!in_array($country, MonthlyVatCountryPolicyService::EU_COUNTRIES, true)) throw new RuntimeException('Prüfpläne unterstützen EU-Länder; ungültige Auswahl: '.$country);
            }
            $ids = $row['report_user_ids'] ?? [];
            if (!is_array($ids)) throw new RuntimeException('Bitte Berichtsempfänger als Liste auswählen.');
            $recipients = [];
            foreach ($ids as $id) {
                $id = filter_var($id, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
                if ($id === false) throw new RuntimeException('Ungültiger Berichtsempfänger.');
                $recipients[$id] = $id;
            }
            sort($recipients);
            $extra = $row['extra_emails'] ?? '';
            if (!is_string($extra)) throw new RuntimeException('Ungültige zusätzliche Berichtsempfänger.');
            $emails = [];
            foreach (preg_split('/[;,\r\n]+/', $extra, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $email) {
                $email = trim($email);
                if ($email === '') continue;
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Ungültige Berichtsadresse: '.$email);
                $emails[strtolower($email)] = $email;
            }
            $plans[] = ['key'=>$key,'name'=>trim($name),'countries'=>$countries,'rest_eu'=>$rest,'enabled'=>!empty($row['enabled']),
                'day'=>$day,'report_user_ids'=>array_values($recipients),'extra_emails'=>implode("\n",$emails)];
        }
        if ($restCount !== 1) throw new RuntimeException('Es muss genau einen Prüfplan Rest EU geben.');
        return $plans;
    }

    public static function save(PDO $pdo, mixed $input): void
    {
        if (!MonthlyVatScopeService::ready($pdo)) throw new RuntimeException('Bitte zuerst Migration 330 für UID-Prüfpläne ausführen.');
        $plans = self::normalize($input);
        foreach ($plans as $plan) {
            foreach ($plan['report_user_ids'] as $id) {
                $stmt = $pdo->prepare("SELECT email FROM users WHERE id=? AND status='active'");
                $stmt->execute([$id]);
                if (!filter_var((string)$stmt->fetchColumn(), FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Ein Berichtsempfänger ist nicht aktiv oder hat keine gültige E-Mail-Adresse.');
            }
        }
        OfferSettingStore::save($pdo, self::SETTING, json_encode($plans, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'json', 'UID-Prüfpläne', 'Länder, Prüftage und Empfänger je Prüfplan.');
    }

    public static function resolved(array $plans): array
    {
        $assigned = [];
       
        foreach ($plans as $plan) if (!$plan['rest_eu']) $assigned = array_merge($assigned, $plan['countries']);
        foreach ($plans as &$plan) {
            $plan['effective_countries'] = $plan['rest_eu'] ? array_values(array_diff(MonthlyVatCountryPolicyService::EU_COUNTRIES, $assigned)) : $plan['countries'];
            sort($plan['effective_countries']);
        }
        unset($plan);
        return $plans;
    }

    public static function find(PDO $pdo, string $key): array
    {
        foreach (self::resolved(self::load($pdo)) as $plan) if ($plan['key'] === $key) return $plan;
        throw new RuntimeException('UID-Prüfplan wurde nicht gefunden.');
    }

    /** Each plan is due independently; countries may occur in several explicit plans. */
    public static function startDueRuns(PDO $pdo): array
    {
        if (!MonthlyVatScopeService::ready($pdo) || OfferSettingStore::get($pdo, 'monthly_vat_check_enabled', '0') !== '1') return [];
        $ids = [];
        foreach (self::load($pdo) as $plan) {
            if ($plan['enabled'] && (int)date('j') >= $plan['day']) $ids[] = MonthlyVatCheckService::startScheduledRun($pdo, $plan['key']);
        }
        return $ids;
    }

    public static function withRunLock(PDO $pdo, ?string $key, callable $action): mixed
    {
        $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        $name = 'wz_vat_plan_'.substr(hash('sha256', $key ?? 'legacy_all'), 0, 40);
        if ($mysql) {
            $stmt = $pdo->prepare('SELECT GET_LOCK(?,5)');
            $stmt->execute([$name]);
            if ((int)$stmt->fetchColumn() !== 1) throw new RuntimeException('Der Prüfplan wird gerade gestartet. Bitte erneut versuchen.');
        }
        try { return $action(); }
        finally {
            if ($mysql) { $stmt = $pdo->prepare('SELECT RELEASE_LOCK(?)'); $stmt->execute([$name]); }
        }
    }
}
