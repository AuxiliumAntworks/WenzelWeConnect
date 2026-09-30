<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Database;
use App\Core\DatabaseSchema;
use InvalidArgumentException;
use PDO;
use WeakMap;

final class CustomerTypeService
{
    public const TYPES = ['company'=>'Unternehmen', 'association'=>'Verein', 'private_person'=>'Privatperson'];
    private static ?WeakMap $cache = null;

    public static function installed(PDO $pdo): bool
    {
        return DatabaseSchema::cachedTableExists($pdo, 'customer_types');
    }

    public static function rows(?PDO $pdo = null, bool $refresh = false): array
    {
        $pdo ??= Database::optionalPdo();
        if (!$pdo || !self::installed($pdo)) {
            $rows=[];
            foreach (self::TYPES as $code=>$name) { $rows[]=['code'=>$code,'name'=>$name,'sort_order'=>10*(count($rows)+1),'is_active'=>1]; }
            return $rows;
        }
        self::$cache ??= new WeakMap();
        if ($refresh || !isset(self::$cache[$pdo])) {
            self::$cache[$pdo]=$pdo->query('SELECT code,name,sort_order,is_active FROM customer_types ORDER BY sort_order,name,code')->fetchAll(PDO::FETCH_ASSOC);
        }
        return self::$cache[$pdo];
    }

    public static function labels(?PDO $pdo = null): array
    {
        return array_column(self::rows($pdo),'name','code');
    }

    public static function options(?string $current = null, ?PDO $pdo = null): array
    {
        $options=[];
        foreach (self::rows($pdo) as $row) {
            if ((int)$row['is_active'] === 1 || $row['code'] === $current) {
                $options[$row['code']]=$row['name'].((int)$row['is_active'] === 1 ? '' : ' (inaktiv)');
            }
        }
        return $options;
    }

    public static function validate(mixed $value, ?PDO $pdo = null): ?string
    {
        if ($value === null || $value === '') { return null; }
        if (!is_string($value) || !isset(self::labels($pdo)[$value])) {
            throw new InvalidArgumentException('Bitte eine gültige Kundenart auswählen.');
        }
        return $value;
    }

    public static function assignment(mixed $value, ?string $current, PDO $pdo): ?string
    {
        $value=self::validate($value,$pdo);
        if ($value !== null && !isset(self::options($current,$pdo)[$value])) {
            throw new InvalidArgumentException('Diese Kundenart ist inaktiv. Bitte eine aktive Kundenart auswählen.');
        }
        return $value;
    }

    public static function save(PDO $pdo, array $input): string
    {
        if (!self::installed($pdo)) { throw new InvalidArgumentException('Bitte zuerst Datenbankmigration 363 für die Kundenartenverwaltung ausführen.'); }
        $code=$input['code'] ?? '';
        $name=$input['name'] ?? '';
        $sort=$input['sort_order'] ?? '100';
        $active=$input['is_active'] ?? '0';
        if (!is_string($code) || ($code !== '' && !isset(self::labels($pdo)[$code]))) { throw new InvalidArgumentException('Kundenart nicht gefunden.'); }
        if (!is_string($name) || trim($name)==='' || mb_strlen(trim($name))>160) { throw new InvalidArgumentException('Bitte eine Bezeichnung mit 1 bis 160 Zeichen eingeben.'); }
        $sort=is_scalar($sort) ? filter_var($sort,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>10000]]) : false;
        if ($sort===false || !in_array($active,['0','1',0,1],true)) { throw new InvalidArgumentException('Bitte eine gültige Sortierung und Aktivierung angeben.'); }
        $name=trim($name);
        foreach (self::rows($pdo,true) as $row) {
            if ($row['code']!==$code && mb_strtolower($row['name'])===mb_strtolower($name)) { throw new InvalidArgumentException('Diese Bezeichnung ist bereits vorhanden.'); }
        }
        $params=[':name'=>$name,':sort'=>$sort,':active'=>(int)$active];
        if ($code === '') {
            $code='type_'.bin2hex(random_bytes(8));
            $sql='INSERT INTO customer_types(code,name,sort_order,is_active) VALUES(:code,:name,:sort,:active)';
        } else {
            $sql='UPDATE customer_types SET name=:name,sort_order=:sort,is_active=:active WHERE code=:code';
        }
        $pdo->prepare($sql)->execute($params+[':code'=>$code]);
        self::rows($pdo,true);
        return $code;
    }

    public static function requireSchema(PDO $pdo): void
    {
        if (!self::installed($pdo) || !DatabaseSchema::hasColumn($pdo, 'customers', 'customer_type_code')) {
            throw new InvalidArgumentException('Bitte zuerst Datenbankmigration 363 für die Kundenarten ausführen. Es wurden keine Änderungen gespeichert.');
        }
    }

    public static function label(?string $value, ?PDO $pdo = null): string
    {
        return self::labels($pdo)[$value ?? ''] ?? 'Nicht zugeordnet';
    }
}
