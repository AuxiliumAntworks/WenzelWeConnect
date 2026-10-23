<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\SysadminAccess;
use App\Core\DatabaseSchema;
use DomainException;
use PDO;
use Throwable;

/** Global selection catalog. Offer JSON always retains the selected wording. */
final class FreightBulkinessUnitCatalog
{
    public const KEY = 'freight_bulkiness_units';
    public const LIMIT = 100;

    public static function defaults(): array
    {
        return ['ldm'=>['name'=>'ldm','previous'=>[]], 'cbm'=>['name'=>'cbm','previous'=>[]]];
    }

    public static function name(mixed $value): string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) throw new DomainException('Bitte eine gültige Einheit eingeben.', 422);
        $value = trim($value);
        if ($value === '' || mb_strlen($value) > 30 || preg_match('/[\x00-\x1f\x7f<>]/u', $value)) {
            throw new DomainException('Bitte eine Einheit mit 1 bis 30 Zeichen ohne HTML oder Zeilenumbrüche eingeben.', 422);
        }
        return $value;
    }

    private static function decode(string $raw): array
    {
        if ($raw === '') return self::defaults();
        if (strlen($raw) > 1048576) throw new DomainException('Der Einheitenkatalog ist zu groß.');
        $rows = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($rows) || !$rows || count($rows) > self::LIMIT) throw new DomainException('Ungültiger Einheitenkatalog.');
        foreach ($rows as $id=>$row) {
            if (!is_string($id) || !preg_match('/^(?:ldm|cbm|unit_[a-f0-9]{24})$/D', $id) || !is_array($row)
                || !is_array($row['previous'] ?? null) || count($row['previous']) > 100) throw new DomainException('Ungültiger Einheitenkatalog.');
            self::name($row['name'] ?? null);
            foreach ($row['previous'] as $old) self::name($old);
        }
        return $rows;
    }

    public static function current(PDO $pdo): array
    {
        if (!DatabaseSchema::tableExists($pdo, 'offer_settings')) return self::defaults();
        $q = $pdo->prepare('SELECT setting_value FROM offer_settings WHERE setting_key=? AND is_active=1 LIMIT 1');
        $q->execute([self::KEY]);
        return self::decode((string)($q->fetchColumn() ?: ''));
    }

    public static function revision(array $rows): string
    {
        return hash('sha256', json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    public static function choices(array $rows): array
    {
        return array_values(array_column($rows, 'name'));
    }

    /** Earlier spellings remain valid for open forms; they are not newly offered. */
    public static function accepted(array $rows): array
    {
        $names = [];
        foreach ($rows as $row) {
            $names[] = $row['name'];
            array_push($names, ...$row['previous']);
        }
        return array_values(array_unique($names));
    }

    public static function authorize(PDO $pdo, int $actor, ?int $viewRole, bool $lock = false): void
    {
        if ($lock && !$pdo->inTransaction()) throw new \LogicException('Transaktion erforderlich.');
        $suffix = $lock ? ' FOR UPDATE' : '';
        $q = $pdo->prepare('SELECT status FROM users WHERE id=?'.$suffix);
        $q->execute([$actor]);
        if ($q->fetchColumn() !== 'active') throw new DomainException('Aktives Benutzerkonto erforderlich.', 403);
        if ($viewRole !== null) {
            $q = $pdo->prepare("SELECT rp.role_id FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE rp.role_id=? AND p.code='offers.tariffs'".$suffix);
            $q->execute([$viewRole]);
        } else {
            if (SysadminAccess::allows($pdo, $actor, $lock)) return;
            $q = $pdo->prepare("SELECT r.id FROM user_roles ur JOIN roles r ON r.id=ur.role_id LEFT JOIN role_permissions rp ON rp.role_id=r.id LEFT JOIN permissions p ON p.id=rp.permission_id WHERE ur.user_id=? AND (p.code='offers.tariffs' OR LOWER(r.code)='superadmin' OR LOWER(r.name)='superadmin')".$suffix);
            $q->execute([$actor]);
        }
        if (!$q->fetchColumn()) throw new DomainException('Keine Berechtigung zur Tarifpflege.', 403);
    }

    public static function save(PDO $pdo, int $actor, ?int $viewRole, string $id, mixed $name, string $revision): void
    {
        $name = self::name($name);
        $pdo->beginTransaction();
        try {
            self::authorize($pdo, $actor, $viewRole, true);
            $pdo->prepare("INSERT INTO offer_settings (setting_key,setting_value,setting_type,label,description,is_active,created_at,updated_at) VALUES (?,'','json','Sperrigkeitseinheiten','',1,NOW(),NOW()) ON DUPLICATE KEY UPDATE setting_key=setting_key")->execute([self::KEY]);
            $q = $pdo->prepare('SELECT setting_value,is_active FROM offer_settings WHERE setting_key=? FOR UPDATE');
            $q->execute([self::KEY]);
            $stored = $q->fetch(PDO::FETCH_ASSOC);
            $before = self::decode((int)$stored['is_active'] === 1 ? (string)$stored['setting_value'] : '');
            if (!hash_equals(self::revision($before), $revision)) throw new DomainException('Die Einheiten wurden inzwischen geändert. Bitte den aktuellen Stand in einem neuen Tab öffnen und die Änderungen abgleichen.', 409);
            if ($id !== '' && !isset($before[$id])) throw new DomainException('Einheit nicht gefunden.', 409);
            foreach ($before as $key=>$row) {
                if ($key !== $id && mb_strtolower($row['name']) === mb_strtolower($name)) throw new DomainException('Diese Einheit ist bereits vorhanden.', 422);
            }
            $after = $before;
            if ($id === '') {
                if (count($before) >= self::LIMIT) throw new DomainException('Es sind höchstens 100 Sperrigkeitseinheiten möglich.', 422);
                $id = 'unit_'.bin2hex(random_bytes(12));
                $after[$id] = ['name'=>$name, 'previous'=>[]];
            } elseif ($before[$id]['name'] !== $name) {
                $old = array_values(array_unique([...$before[$id]['previous'], $before[$id]['name']]));
                if (count($old) > 100) throw new DomainException('Für diese Einheit sind bereits 100 frühere Bezeichnungen gespeichert.', 422);
                $after[$id] = ['name'=>$name, 'previous'=>$old];
            }
            if ($before !== $after) {
                $pdo->prepare('UPDATE offer_settings SET setting_value=?,is_active=1,updated_at=NOW() WHERE setting_key=?')->execute([json_encode($after, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), self::KEY]);
                $pdo->prepare('INSERT INTO audit_logs (user_id,event_type,entity_type,entity_id,new_data,created_at) VALUES (?,?,?,?,?,NOW())')->execute([$actor, 'settings.bulkiness_units.changed', 'offer_settings', self::KEY, json_encode(['before'=>$before,'after'=>$after], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
            }
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }
}
