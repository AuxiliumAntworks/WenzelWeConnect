<?php
namespace App\Services;
use PDO;
use Throwable;
use App\Core\Env;
use App\Core\Database;
use App\Admin\Layout;

final class OfferCountryChoiceService
{
    public static function options(PDO $pdo): array {
    try {
        if (is_callable('App\\Core\\DatabaseSchema::cachedTableExists') && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_countries')) {
            $rows = $pdo->query('SELECT country_code, name FROM freight_countries WHERE is_active=1 ORDER BY sort_order,name,country_code')->fetchAll();
            $out = [];
            foreach ($rows as $row) {
                $code = strtoupper(trim((string)($row['country_code'] ?? '')));
                if ($code === '') { continue; }
                $name = trim((string)($row['name'] ?? ''));
                $out[$code] = $name !== '' ? $name . ' (' . $code . ')' : $code;
            }
            if ($out) { return $out; }
        }
    } catch (Throwable) {}
    return [
        'AT' => 'Österreich (AT)',
        'DE' => 'Deutschland (DE)',
        'CH' => 'Schweiz (CH)',
        'IT' => 'Italien (IT)',
        'SI' => 'Slowenien (SI)',
        'HU' => 'Ungarn (HU)',
        'CZ' => 'Tschechien (CZ)',
        'SK' => 'Slowakei (SK)',
        'HR' => 'Kroatien (HR)',
        'PL' => 'Polen (PL)',
        'NL' => 'Niederlande (NL)',
        'BE' => 'Belgien (BE)',
        'FR' => 'Frankreich (FR)',
    ];
}

}
