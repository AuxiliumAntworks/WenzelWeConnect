<?php
declare(strict_types=1);
namespace App\Services;

/** Configurable source URLs inside the reviewed, country-specific official host registry. */
final class EuropeanHolidaySourceSettings
{
    public const LIMIT = 8;

    public static function defaults(): array
    {
        $sources = [];
        foreach (EuropeanHolidayService::countryNames() as $country=>$name) {
            $sources[$country] = array_map(static fn(string $host): string=>'https://'.$host.'/', EuropeanHolidayVerificationService::domains($country));
        }
        return $sources;
    }

    public static function validate(mixed $input): array
    {
        $valid = []; $errors = [];
        foreach (EuropeanHolidayService::countryNames() as $country=>$name) {
            $rows = is_array($input) ? ($input[$country] ?? null) : null;
            if (!is_array($rows) || !array_is_list($rows) || count($rows)>self::LIMIT) {
                $errors[$country][0] = 'Die Quellen für '.$name.' wurden nicht vollständig oder nicht gültig übermittelt.';
                continue;
            }
            $valid[$country] = [];
            foreach ($rows as $index=>$url) {
                if (!is_string($url)) { $errors[$country][$index] = 'Bitte eine HTTPS-Adresse eingeben.'; continue; }
                $url = trim($url);
                if ($url === '') { continue; }
                if (!EuropeanHolidayVerificationService::officialUrl($country,$url) || isset(parse_url($url)['fragment'])) {
                    $errors[$country][$index] = 'Bitte eine HTTPS-Adresse auf einer der für dieses Land freigegebenen amtlichen Domains eingeben (ohne Fragment, Zugangsdaten oder Port).';
                    continue;
                }
                if (!self::safePath((string)parse_url($url,PHP_URL_PATH))) {
                    $errors[$country][$index] = 'Die Quellenadresse darf keine übergeordneten Pfadsegmente enthalten.'; continue;
                }
                $valid[$country][] = $url;
            }
            $valid[$country] = array_values(array_unique($valid[$country]));
        }
        if (is_array($input) && array_diff(array_keys($input),array_keys(EuropeanHolidayService::countryNames()))) { $errors['AT'][0]='Unbekanntes Quellenland übermittelt.'; }
        if ($errors) { throw new EuropeanHolidaySourceValidationException($errors); }
        return $valid;
    }

    public static function country(array $profile, string $country): array
    {
        $sources = $profile['official_sources'] ?? self::defaults();
        return is_array($sources[$country] ?? null) ? $sources[$country] : [];
    }

    public static function hosts(array $profile, string $country): array
    {
        return array_values(array_unique(array_map(static fn(string $url):string=>(string)parse_url($url,PHP_URL_HOST), self::country($profile,$country))));
    }

    public static function allows(array $sources, string $country, string $url): bool
    {
        if (!EuropeanHolidayVerificationService::officialUrl($country,$url)) { return false; }
        $candidate = parse_url($url);
        if (!self::safePath($candidate['path'] ?? '')) { return false; }
        foreach ($sources[$country] ?? [] as $source) {
            if (!EuropeanHolidayVerificationService::officialUrl($country,$source)) { continue; }
            $allowed = parse_url($source); $host=strtolower($candidate['host']); $root=strtolower($allowed['host']);
            if ($host!==$root && !str_ends_with($host,'.'.$root)) { continue; }
            $path=rtrim($allowed['path']??'', '/'); $actual=$candidate['path']??'';
            if (!self::safePath($path)) { continue; }
            if ($path!=='' && $actual!==$path && !str_starts_with($actual,$path.'/')) { continue; }
            if (isset($allowed['query']) && ($candidate['query']??'')!==$allowed['query']) { continue; }
            return true;
        }
        return false;
    }

    private static function safePath(string $path): bool
    {
        // Refuse ambiguous encoded separators/dot segments before HTTP clients normalize them.
        return !preg_match('/(?:%25|%2f|%5c|\\\\)/i', $path) && !str_contains(rawurldecode($path), '..');
    }

    /** Preserve submitted public URLs for correction, without rendering arbitrary input structure. */
    public static function formValues(array $existing, mixed $input): array
    {
        foreach (EuropeanHolidayService::countryNames() as $country=>$name) {
            if (!is_array($input) || !is_array($input[$country]??null)) { continue; }
            $existing[$country]=array_map(static fn($value):string=>is_string($value)?mb_substr($value,0,2000):'', array_slice(array_values($input[$country]),0,self::LIMIT));
        }
        return $existing;
    }
}
