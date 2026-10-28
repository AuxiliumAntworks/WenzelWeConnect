<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use PDO;
use Throwable;

final class EuropeanHolidayService
{
    public static function tableReady(PDO $pdo): bool
    {
        return \App\Core\DatabaseSchema::tableExists($pdo, 'european_holidays');
    }

    public static function years(PDO $pdo): array
    {
        $years = EuropeanHolidayRefreshService::years();
        if (self::tableReady($pdo)) {
            $years = array_merge($years, array_map('intval', $pdo->query('SELECT DISTINCT holiday_year FROM european_holidays ORDER BY holiday_year')->fetchAll(PDO::FETCH_COLUMN)));
        }
        $years = array_values(array_unique($years)); sort($years); return $years;
    }

    public static function upcoming(PDO $pdo, int $limit = 12, int $daysAhead = 0): array
    {
        if (!self::tableReady($pdo)) {
            return [];
        }
        $limit = max(1, min(50, $limit));
        try {
            $dateWhere = 'holiday_date >= CURDATE()';
            if ($daysAhead > 0) {
                $dateWhere .= ' AND holiday_date <= DATE_ADD(CURDATE(), INTERVAL '.max(1, min(366, $daysAhead)).' DAY)';
            }
            $stmt = $pdo->prepare('SELECT holiday_date, holiday_name, country_code, country_name, COUNT(*) AS country_count,
                    GROUP_CONCAT(country_code ORDER BY country_code SEPARATOR ", ") AS country_codes
                FROM european_holidays
                WHERE is_active=1 AND '.$dateWhere.'
                GROUP BY holiday_date, holiday_name
                ORDER BY holiday_date ASC, holiday_name ASC
                LIMIT '.$limit);
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $sources = self::sources($pdo, $rows);
            foreach ($rows as &$row) {
                $row['_sources'] = array_filter($sources, static fn(array $source): bool => $source['holiday_date']===$row['holiday_date'] && $source['holiday_name']===$row['holiday_name']);
            }
            unset($row);
            return $rows;
        } catch (Throwable) {
            return [];
        }
    }

    public static function countries(PDO $pdo): array
    {
        if (!self::tableReady($pdo)) {
            return self::countryNames();
        }
        try {
            $rows = $pdo->query('SELECT DISTINCT country_code, country_name FROM european_holidays ORDER BY country_name')->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $countries = [];
            foreach ($rows as $row) {
                $countries[(string)$row['country_code']] = (string)$row['country_name'];
            }
            return $countries ?: self::countryNames();
        } catch (Throwable) {
            return self::countryNames();
        }
    }

    public static function list(PDO $pdo, int $year = 0, string $country = '', string $query = ''): array
    {
        if (!self::tableReady($pdo)) {
            return [];
        }
        $where = ['is_active=1'];
        $params = [];
        if ($year >= 1900 && $year <= 9999) {
            $where[] = 'holiday_year=:year';
            $params[':year'] = $year;
        }
        if ($country !== '') {
            $where[] = 'country_code=:country';
            $params[':country'] = strtoupper($country);
        }
        if (trim($query) !== '') {
            $where[] = '(holiday_name LIKE :q_name OR country_name LIKE :q_country OR country_code LIKE :q_code)';
            foreach ([':q_name', ':q_country', ':q_code'] as $key) { $params[$key] = '%'.trim($query).'%'; }
        }
        $stmt = $pdo->prepare('SELECT * FROM european_holidays WHERE '.implode(' AND ', $where).' ORDER BY holiday_date ASC, country_name ASC, holiday_name ASC');
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public static function sources(PDO $pdo, array $rows): array
    {
        if (!$rows || !\App\Core\DatabaseSchema::tableExists($pdo, 'european_holiday_ai_sources')) { return []; }
        $dates = array_values(array_unique(array_column($rows, 'holiday_date')));
        $result = [];
        foreach (array_chunk($dates, 200) as $chunk) {
            $stmt = $pdo->prepare('SELECT h.id,h.holiday_date,h.holiday_name,h.country_code,s.source_url FROM european_holidays h JOIN european_holiday_ai_sources s ON s.holiday_id=h.id WHERE h.is_active=1 AND h.holiday_date IN ('.implode(',', array_fill(0,count($chunk),'?')).')');
            $stmt->execute($chunk);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $source) {
                if (EuropeanHolidayAiService::sourceUrl($source['source_url'])) { $result[(int)$source['id']]=$source; }
            }
        }
        return $result;
    }

    public static function generateRows(int $fromYear, int $toYear): array
    {
        $countries = self::countryNames();
        $rows = [];
        foreach (range($fromYear, $toYear) as $year) {
            foreach (self::rules() as $countryCode => $rules) {
                foreach ($rules as $rule) {
                    $date = self::ruleDate($year, $rule);
                    if (!$date) {
                        continue;
                    }
                    $rows[] = [
                        'holiday_year' => $year,
                        'holiday_date' => $date->format('Y-m-d'),
                        'country_code' => $countryCode,
                        'country_name' => $countries[$countryCode] ?? $countryCode,
                        'holiday_name' => $rule['name'],
                        'holiday_type' => $rule['type'] ?? 'national',
                    ];
                }
            }
        }
        return $rows;
    }

    public static function countryNames(): array
    {
        return [
            'AT'=>'Österreich','BE'=>'Belgien','BG'=>'Bulgarien','CH'=>'Schweiz','CY'=>'Zypern','CZ'=>'Tschechien','DE'=>'Deutschland','DK'=>'Dänemark',
            'EE'=>'Estland','ES'=>'Spanien','FI'=>'Finnland','FR'=>'Frankreich','GB'=>'Vereinigtes Königreich','GR'=>'Griechenland','HR'=>'Kroatien',
            'HU'=>'Ungarn','IE'=>'Irland','IS'=>'Island','IT'=>'Italien','LI'=>'Liechtenstein','LT'=>'Litauen','LU'=>'Luxemburg','LV'=>'Lettland',
            'MT'=>'Malta','NL'=>'Niederlande','NO'=>'Norwegen','PL'=>'Polen','PT'=>'Portugal','RO'=>'Rumänien','SE'=>'Schweden','SI'=>'Slowenien','SK'=>'Slowakei',
        ];
    }

    private static function rules(): array
    {
        $rules = [
            'AT'=>['f:01-01:Neujahr','f:01-06:Heilige Drei Könige','w:1:Ostermontag','f:05-01:Staatsfeiertag','w:39:Christi Himmelfahrt','w:50:Pfingstmontag','f:08-15:Mariä Himmelfahrt','f:10-26:Nationalfeiertag','f:11-01:Allerheiligen','f:12-08:Mariä Empfängnis','f:12-25:Christtag','f:12-26:Stefanitag'],
            'BE'=>['f:01-01:Neujahr','w:1:Ostermontag','f:05-01:Tag der Arbeit','w:39:Christi Himmelfahrt','w:50:Pfingstmontag','f:07-21:Nationalfeiertag','f:08-15:Mariä Himmelfahrt','f:11-01:Allerheiligen','f:11-11:Waffenstillstand','f:12-25:Weihnachten'],
            'BG'=>['f:01-01:Neujahr','f:03-03:Tag der Befreiung','o:-2:Karfreitag','o:0:Ostersonntag','o:1:Ostermontag','f:05-01:Tag der Arbeit','f:05-06:Georgstag','f:05-24:Tag der Bildung und Kultur','f:09-06:Tag der Vereinigung','f:09-22:Unabhängigkeitstag','f:12-24:Heiligabend','f:12-25:Weihnachten','f:12-26:Zweiter Weihnachtsfeiertag'],
            'CH'=>['f:01-01:Neujahr','w:-2:Karfreitag','w:1:Ostermontag','w:39:Christi Himmelfahrt','w:50:Pfingstmontag','f:08-01:Bundesfeiertag','f:12-25:Weihnachten'],
            'CY'=>['f:01-01:Neujahr','f:01-06:Epiphanias','o:-2:Karfreitag','o:0:Ostersonntag','o:1:Ostermontag','f:03-25:Griechischer Nationalfeiertag','f:04-01:Nationalfeiertag Zypern','f:05-01:Tag der Arbeit','o:50:Pfingstmontag','f:08-15:Mariä Himmelfahrt','f:10-01:Unabhängigkeitstag','f:10-28:Ochi-Tag','f:12-24:Heiligabend','f:12-25:Weihnachten','f:12-26:Zweiter Weihnachtsfeiertag'],
            'CZ'=>['f:01-01:Neujahr / Tag der Wiederherstellung','w:-2:Karfreitag','w:1:Ostermontag','f:05-01:Tag der Arbeit','f:05-08:Tag der Befreiung','f:07-05:Kyrill und Method','f:07-06:Jan Hus','f:09-28:Tag der tschechischen Staatlichkeit','f:10-28:Unabhängigkeitstag','f:11-17:Tag der Freiheit und Demokratie','f:12-24:Heiligabend','f:12-25:Erster Weihnachtsfeiertag','f:12-26:Zweiter Weihnachtsfeiertag'],
            'DE'=>['f:01-01:Neujahr','w:-2:Karfreitag','w:1:Ostermontag','f:05-01:Tag der Arbeit','w:39:Christi Himmelfahrt','w:50:Pfingstmontag','f:10-03:Tag der Deutschen Einheit','f:12-25:Erster Weihnachtsfeiertag','f:12-26:Zweiter Weihnachtsfeiertag'],
            'DK'=>['f:01-01:Neujahr','w:-3:Gründonnerstag','w:-2:Karfreitag','w:1:Ostermontag','w:39:Christi Himmelfahrt','w:50:Pfingstmontag','f:06-05:Grundlovsdag','f:12-24:Heiligabend','f:12-25:Weihnachten','f:12-26:Zweiter Weihnachtsfeiertag'],
            'EE'=>['f:01-01:Neujahr','f:02-24:Unabhängigkeitstag','w:-2:Karfreitag','w:0:Ostersonntag','f:05-01:Frühlingstag','f:06-23:Tag des Sieges','f:06-24:Johannistag','f:08-20:Tag der Wiedererlangung der Unabhängigkeit','f:12-24:Heiligabend','f:12-25:Weihnachten','f:12-26:Zweiter Weihnachtsfeiertag'],
            'ES'=>['f:01-01:Neujahr','f:01-06:Heilige Drei Könige','w:-2:Karfreitag','f:05-01:Tag der Arbeit','f:08-15:Mariä Himmelfahrt','f:10-12:Nationalfeiertag','f:11-01:Allerheiligen','f:12-06:Tag der Verfassung','f:12-08:Mariä Empfängnis','f:12-25:Weihnachten'],
            'FI'=>['f:01-01:Neujahr','f:01-06:Epiphanias','w:-2:Karfreitag','w:1:Ostermontag','f:05-01:Tag der Arbeit','w:39:Christi Himmelfahrt','v:midsummer:Mittsommer','v:all_saints:Allerheiligen','f:12-06:Unabhängigkeitstag','f:12-24:Heiligabend','f:12-25:Weihnachten','f:12-26:Zweiter Weihnachtsfeiertag'],
            'FR'=>['f:01-01:Neujahr','w:1:Ostermontag','f:05-01:Tag der Arbeit','f:05-08:Tag des Sieges','w:39:Christi Himmelfahrt','w:50:Pfingstmontag','f:07-14:Nationalfeiertag','f:08-15:Mariä Himmelfahrt','f:11-01:Allerheiligen','f:11-11:Waffenstillstand','f:12-25:Weihnachten'],
            'GB'=>['f:01-01:Neujahr','w:-2:Karfreitag','w:1:Ostermontag','v:first_monday_may:Early May Bank Holiday','v:last_monday_may:Spring Bank Holiday','v:last_monday_august:Summer Bank Holiday','f:12-25:Weihnachten','f:12-26:Boxing Day'],
            'GR'=>['f:01-01:Neujahr','f:01-06:Epiphanias','o:-2:Karfreitag','o:0:Ostersonntag','o:1:Ostermontag','f:03-25:Nationalfeiertag','f:05-01:Tag der Arbeit','o:50:Pfingstmontag','f:08-15:Mariä Himmelfahrt','f:10-28:Ochi-Tag','f:12-25:Weihnachten','f:12-26:Zweiter Weihnachtsfeiertag'],
            'HR'=>['f:01-01:Neujahr','f:01-06:Heilige Drei Könige','w:0:Ostersonntag','w:1:Ostermontag','f:05-01:Tag der Arbeit','f:05-30:Staatlichkeitstag','w:60:Fronleichnam','f:06-22:Tag des antifaschistischen Kampfes','f:08-05:Tag des Sieges','f:08-15:Mariä Himmelfahrt','f:11-01:Allerheiligen','f:11-18:Gedenktag','f:12-25:Weihnachten','f:12-26:Stefanitag'],
            'HU'=>['f:01-01:Neujahr','f:03-15:Nationalfeiertag','w:-2:Karfreitag','w:1:Ostermontag','f:05-01:Tag der Arbeit','w:50:Pfingstmontag','f:08-20:St.-Stephans-Tag','f:10-23:Nationalfeiertag','f:11-01:Allerheiligen','f:12-25:Weihnachten','f:12-26:Zweiter Weihnachtsfeiertag'],
            'IE'=>['f:01-01:Neujahr','v:first_monday_february:St. Brigid’s Day','f:03-17:St. Patrick’s Day','w:1:Ostermontag','v:first_monday_may:May Day','v:first_monday_june:June Bank Holiday','v:first_monday_august:August Bank Holiday','v:last_monday_october:October Bank Holiday','f:12-25:Weihnachten','f:12-26:St. Stephen’s Day'],
            'IS'=>['f:01-01:Neujahr','w:-3:Gründonnerstag','w:-2:Karfreitag','w:1:Ostermontag','v:first_thursday_after_apr18:Erster Sommertag','f:05-01:Tag der Arbeit','w:39:Christi Himmelfahrt','w:50:Pfingstmontag','f:06-17:Nationalfeiertag','f:12-24:Heiligabend','f:12-25:Weihnachten','f:12-26:Zweiter Weihnachtsfeiertag','f:12-31:Silvester'],
            'IT'=>['f:01-01:Neujahr','f:01-06:Epiphanias','w:1:Ostermontag','f:04-25:Tag der Befreiung','f:05-01:Tag der Arbeit','f:06-02:Tag der Republik','f:08-15:Ferragosto','f:11-01:Allerheiligen','f:12-08:Mariä Empfängnis','f:12-25:Weihnachten','f:12-26:Stefanitag'],
            'LI'=>['f:01-01:Neujahr','f:01-06:Heilige Drei Könige','f:03-19:Josefitag','w:1:Ostermontag','f:05-01:Tag der Arbeit','w:39:Christi Himmelfahrt','w:50:Pfingstmontag','w:60:Fronleichnam','f:08-15:Staatsfeiertag','f:09-08:Mariä Geburt','f:11-01:Allerheiligen','f:12-08:Mariä Empfängnis','f:12-25:Weihnachten','f:12-26:Stefanitag'],
            'LT'=>['f:01-01:Neujahr','f:02-16:Tag der Wiederherstellung des Staates','f:03-11:Tag der Unabhängigkeit','w:0:Ostersonntag','w:1:Ostermontag','f:05-01:Tag der Arbeit','f:06-24:Johannistag','f:07-06:Staatlichkeitstag','f:08-15:Mariä Himmelfahrt','f:11-01:Allerheiligen','f:11-02:Allerseelen','f:12-24:Heiligabend','f:12-25:Weihnachten','f:12-26:Zweiter Weihnachtsfeiertag'],
            'LU'=>['f:01-01:Neujahr','w:1:Ostermontag','f:05-01:Tag der Arbeit','f:05-09:Europatag','w:39:Christi Himmelfahrt','w:50:Pfingstmontag','f:06-23:Nationalfeiertag','f:08-15:Mariä Himmelfahrt','f:11-01:Allerheiligen','f:12-25:Weihnachten','f:12-26:Zweiter Weihnachtsfeiertag'],
            'LV'=>['f:01-01:Neujahr','w:-2:Karfreitag','w:0:Ostersonntag','w:1:Ostermontag','f:05-01:Tag der Arbeit','f:05-04:Tag der Wiederherstellung der Unabhängigkeit','f:06-23:Līgo','f:06-24:Jāņi','f:11-18:Unabhängigkeitstag','f:12-24:Heiligabend','f:12-25:Weihnachten','f:12-26:Zweiter Weihnachtsfeiertag','f:12-31:Silvester'],
            'MT'=>['f:01-01:Neujahr','f:02-10:Schiffbruch des hl. Paulus','f:03-19:Josefitag','f:03-31:Tag der Freiheit','w:-2:Karfreitag','f:05-01:Tag der Arbeit','f:06-07:Sette Giugno','f:06-29:Peter und Paul','f:08-15:Mariä Himmelfahrt','f:09-08:Victory Day','f:09-21:Unabhängigkeitstag','f:12-08:Mariä Empfängnis','f:12-13:Republic Day','f:12-25:Weihnachten'],
            'NL'=>['f:01-01:Neujahr','w:-2:Karfreitag','w:0:Ostersonntag','w:1:Ostermontag','f:04-27:Königstag','f:05-05:Befreiungstag','w:39:Christi Himmelfahrt','w:50:Pfingstmontag','f:12-25:Erster Weihnachtsfeiertag','f:12-26:Zweiter Weihnachtsfeiertag'],
            'NO'=>['f:01-01:Neujahr','w:-3:Gründonnerstag','w:-2:Karfreitag','w:1:Ostermontag','f:05-01:Tag der Arbeit','f:05-17:Nationalfeiertag','w:39:Christi Himmelfahrt','w:50:Pfingstmontag','f:12-25:Weihnachten','f:12-26:Zweiter Weihnachtsfeiertag'],
            'PL'=>['f:01-01:Neujahr','f:01-06:Heilige Drei Könige','w:0:Ostersonntag','w:1:Ostermontag','f:05-01:Tag der Arbeit','f:05-03:Tag der Verfassung','w:60:Fronleichnam','f:08-15:Mariä Himmelfahrt','f:11-01:Allerheiligen','f:11-11:Unabhängigkeitstag','f:12-25:Weihnachten','f:12-26:Zweiter Weihnachtsfeiertag'],
            'PT'=>['f:01-01:Neujahr','w:-2:Karfreitag','f:04-25:Tag der Freiheit','f:05-01:Tag der Arbeit','f:06-10:Nationalfeiertag','w:60:Fronleichnam','f:08-15:Mariä Himmelfahrt','f:10-05:Tag der Republik','f:11-01:Allerheiligen','f:12-01:Wiederherstellung der Unabhängigkeit','f:12-08:Mariä Empfängnis','f:12-25:Weihnachten'],
            'RO'=>['f:01-01:Neujahr','f:01-02:Zweiter Neujahrstag','f:01-06:Epiphanias','f:01-07:Johannes der Täufer','f:01-24:Tag der Vereinigung','o:-2:Karfreitag','o:0:Ostersonntag','o:1:Ostermontag','f:05-01:Tag der Arbeit','f:06-01:Kindertag','o:49:Pfingstsonntag','o:50:Pfingstmontag','f:08-15:Mariä Himmelfahrt','f:11-30:Andreas','f:12-01:Nationalfeiertag','f:12-25:Weihnachten','f:12-26:Zweiter Weihnachtsfeiertag'],
            'SE'=>['f:01-01:Neujahr','f:01-06:Epiphanias','w:-2:Karfreitag','w:0:Ostersonntag','w:1:Ostermontag','f:05-01:Tag der Arbeit','w:39:Christi Himmelfahrt','f:06-06:Nationalfeiertag','v:midsummer:Mittsommer','v:all_saints:Allerheiligen','f:12-24:Heiligabend','f:12-25:Weihnachten','f:12-26:Zweiter Weihnachtsfeiertag'],
            'SI'=>['f:01-01:Neujahr','f:01-02:Zweiter Neujahrstag','f:02-08:Prešeren-Tag','w:0:Ostersonntag','w:1:Ostermontag','f:04-27:Tag des Widerstands','f:05-01:Tag der Arbeit','f:05-02:Zweiter Tag der Arbeit','f:06-25:Staatlichkeitstag','f:08-15:Mariä Himmelfahrt','f:10-31:Reformationstag','f:11-01:Allerheiligen','f:12-25:Weihnachten','f:12-26:Unabhängigkeits- und Einheitstag'],
            'SK'=>['f:01-01:Tag der Republik','f:01-06:Heilige Drei Könige','w:-2:Karfreitag','w:1:Ostermontag','f:05-01:Tag der Arbeit','f:05-08:Tag des Sieges','f:07-05:Kyrill und Method','f:08-29:Tag des slowakischen Nationalaufstands','f:09-01:Tag der Verfassung','f:09-15:Schmerzhafte Muttergottes','f:11-01:Allerheiligen','f:11-17:Tag des Kampfes für Freiheit und Demokratie','f:12-24:Heiligabend','f:12-25:Erster Weihnachtsfeiertag','f:12-26:Zweiter Weihnachtsfeiertag'],
        ];

        $parsed = [];
        foreach ($rules as $country => $items) {
            foreach ($items as $item) {
                [$type, $value, $name] = explode(':', $item, 3);
                $parsed[$country][] = ['kind'=>$type, 'value'=>$value, 'name'=>$name, 'type'=>'national'];
            }
        }
        return $parsed;
    }

    private static function ruleDate(int $year, array $rule): ?DateTimeImmutable
    {
        return match ($rule['kind']) {
            'f' => new DateTimeImmutable(sprintf('%04d-%s', $year, $rule['value'])),
            'w' => self::westernEaster($year)->modify(sprintf('%+d days', (int)$rule['value'])),
            'o' => self::orthodoxEaster($year)->modify(sprintf('%+d days', (int)$rule['value'])),
            'v' => self::variableDate($year, (string)$rule['value']),
            default => null,
        };
    }

    private static function westernEaster(int $year): DateTimeImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;
        return new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day));
    }

    private static function orthodoxEaster(int $year): DateTimeImmutable
    {
        $a = $year % 4;
        $b = $year % 7;
        $c = $year % 19;
        $d = (19 * $c + 15) % 30;
        $e = (2 * $a + 4 * $b - $d + 34) % 7;
        $month = intdiv($d + $e + 114, 31);
        $day = (($d + $e + 114) % 31) + 1;
        return (new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day)))->modify('+13 days');
    }

    private static function variableDate(int $year, string $code): ?DateTimeImmutable
    {
        return match ($code) {
            'first_monday_february' => self::nthWeekday($year, 2, 1, 1),
            'first_monday_may' => self::nthWeekday($year, 5, 1, 1),
            'first_monday_june' => self::nthWeekday($year, 6, 1, 1),
            'first_monday_august' => self::nthWeekday($year, 8, 1, 1),
            'last_monday_may' => self::lastWeekday($year, 5, 1),
            'last_monday_august' => self::lastWeekday($year, 8, 1),
            'last_monday_october' => self::lastWeekday($year, 10, 1),
            'midsummer' => self::firstWeekdayOnOrAfter($year, 6, 20, 6),
            'all_saints' => self::firstWeekdayOnOrAfter($year, 10, 31, 6),
            'first_thursday_after_apr18' => self::firstWeekdayOnOrAfter($year, 4, 19, 4),
            default => null,
        };
    }

    private static function nthWeekday(int $year, int $month, int $weekday, int $n): DateTimeImmutable
    {
        $date = self::firstWeekdayOnOrAfter($year, $month, 1, $weekday);
        return $date->modify('+'.($n - 1).' weeks');
    }

    private static function lastWeekday(int $year, int $month, int $weekday): DateTimeImmutable
    {
        $date = (new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month)))->modify('last day of this month');
        while ((int)$date->format('N') !== $weekday) {
            $date = $date->modify('-1 day');
        }
        return $date;
    }

    private static function firstWeekdayOnOrAfter(int $year, int $month, int $day, int $weekday): DateTimeImmutable
    {
        $date = new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day));
        while ((int)$date->format('N') !== $weekday) {
            $date = $date->modify('+1 day');
        }
        return $date;
    }
}
