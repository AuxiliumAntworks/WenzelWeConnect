<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\SysadminAccess;
use DomainException;
use PDO;
use Throwable;

/** Global labels only. No tariff, quantity or price calculation belongs here. */
final class FreightPriceUnitCatalog
{
    public const KEY = 'freight_price_units_json';

    public static function defaults(): array
    {
        $rows = [];
        foreach (['load_unit'=>'je Lademittel','shipment'=>'je Sendung','package'=>'je Paket',
            'kg'=>'je kg','kg_shipment'=>'je kg je Sendung','loading_meter_shipment'=>'je Lademeter je Sendung'] as $code=>$label) {
            $rows[$code] = ['label'=>$label,'active'=>1,'order'=>(count($rows)+1)*10];
        }
        return self::validate($rows);
    }

    public static function revision(array $rows): string
    {
        return hash('sha256', json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    public static function read(PDO $pdo): array
    {
        $q = $pdo->prepare('SELECT setting_value FROM offer_settings WHERE setting_key=? AND is_active=1 LIMIT 1');
        $q->execute([self::KEY]);
        $json = $q->fetchColumn();
        return $json === false || $json === '' ? self::defaults() : self::validate(json_decode((string)$json, true));
    }

    public static function validate(mixed $input): array
    {
        if (!is_array($input) || count($input) > 100) throw new DomainException('Bitte höchstens 100 Preiseinheiten übermitteln.');
        $rows = []; $labels = [];
        foreach ($input as $code=>$row) {
            if (!is_string($code) || !preg_match('/^[a-z][a-z0-9_]{0,60}$/D', $code) || !is_array($row)) {
                throw new DomainException('Ungültige Preiseinheit.');
            }
            $label = is_string($row['label'] ?? null) ? trim($row['label']) : '';
            if ($label === '' || mb_strlen($label) > 120 || preg_match('/[\x00-\x1f\x7f<>]/u', $label)) {
                throw new DomainException('Bitte eine Bezeichnung mit 1 bis 120 Zeichen ohne HTML eingeben.');
            }
            $folded = mb_strtolower($label);
            if (isset($labels[$folded])) throw new DomainException('Jede Preiseinheit benötigt eine eindeutige Bezeichnung.');
            $order = filter_var($row['order'] ?? null, FILTER_VALIDATE_INT);
            if ($order === false || $order < 0 || $order > 9999) throw new DomainException('Bitte eine Reihenfolge zwischen 0 und 9999 eingeben.');
            $rows[$code] = ['label'=>$label,'active'=>in_array($row['active'] ?? 0, [1,'1'], true) ? 1 : 0,'order'=>$order];
            $labels[$folded] = true;
        }
        // Canonical order also makes revision checks independent of submitted field order.
        ksort($rows);
        return $rows;
    }

    public static function options(array $rows): array
    {
        $rows = array_filter($rows, static fn(array $row): bool => (bool)$row['active']);
        uasort($rows, static fn(array $a,array $b): int => ($a['order'] <=> $b['order']) ?: strcmp($a['label'],$b['label']));
        return array_map(static fn(array $row): string => $row['label'], $rows);
    }

    public static function authorize(PDO $pdo, int $actor, ?int $viewRole, bool $lock = false): void
    {
        if ($lock && !$pdo->inTransaction()) throw new \LogicException('Transaktion erforderlich.');
        $suffix = $lock ? ' FOR UPDATE' : '';
        $q = $pdo->prepare('SELECT status FROM users WHERE id=?'.$suffix);
        $q->execute([$actor]);
        if ($q->fetchColumn() !== 'active') throw new DomainException('Aktives Benutzerkonto erforderlich.');
        if ($viewRole !== null) {
            $q = $pdo->prepare("SELECT rp.role_id FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE rp.role_id=? AND p.code='offers.tariffs'".$suffix);
            $q->execute([$viewRole]);
        } else {
            if (SysadminAccess::allows($pdo,$actor,$lock)) return;
            $q = $pdo->prepare("SELECT r.id FROM user_roles ur JOIN roles r ON r.id=ur.role_id LEFT JOIN role_permissions rp ON rp.role_id=r.id LEFT JOIN permissions p ON p.id=rp.permission_id WHERE ur.user_id=? AND (p.code='offers.tariffs' OR LOWER(r.code)='superadmin' OR LOWER(r.name)='superadmin')".$suffix);
            $q->execute([$actor]);
        }
        if (!$q->fetchColumn()) throw new DomainException('Keine Berechtigung zur Pflege von Tarifstammdaten.');
    }

    public static function save(PDO $pdo, int $actor, ?int $viewRole, array $post): void
    {
        $rows = self::validate($post['units'] ?? null);
        $new = $post['new_label'] ?? '';
        if (!is_string($new)) throw new DomainException('Ungültige neue Bezeichnung.');
        $pdo->beginTransaction();
        try {
            self::authorize($pdo,$actor,$viewRole,true);
            $pdo->prepare("INSERT INTO offer_settings (setting_key,setting_value,setting_type,label,description,is_active,created_at,updated_at) VALUES (?,'','json','Preiseinheiten','',1,NOW(),NOW()) ON DUPLICATE KEY UPDATE setting_key=setting_key")->execute([self::KEY]);
            $q = $pdo->prepare('SELECT setting_value,is_active FROM offer_settings WHERE setting_key=? FOR UPDATE');
            $q->execute([self::KEY]); $stored = $q->fetch(PDO::FETCH_ASSOC);
            $before = $stored['setting_value'] !== '' && (int)$stored['is_active'] === 1
                ? self::validate(json_decode($stored['setting_value'],true)) : self::validate(self::defaults());
            if (!is_string($post['revision'] ?? null) || !hash_equals(self::revision($before),$post['revision'])) {
                throw new DomainException('Die Preiseinheiten wurden inzwischen geändert. Bitte neu laden und die Änderungen abgleichen.');
            }
            if (array_diff_key($before,$rows) || array_diff_key($rows,$before)) throw new DomainException('Vorhandene Einträge bitte erhalten und bei Bedarf deaktivieren.');
            if (trim($new) !== '') {
                $rows['custom_'.bin2hex(random_bytes(12))] = ['label'=>$new,'active'=>1,'order'=>100];
                $rows = self::validate($rows);
            }
            if ($before !== $rows) {
                $pdo->prepare('UPDATE offer_settings SET setting_value=?,is_active=1,updated_at=NOW() WHERE setting_key=?')->execute([json_encode($rows,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),self::KEY]);
                $pdo->prepare('INSERT INTO audit_logs(user_id,event_type,entity_type,entity_id,new_data,created_at) VALUES(?,?,?,?,?,NOW())')
                    ->execute([$actor,'settings.freight_price_units.changed','offer_settings',self::KEY,json_encode(['before'=>$before,'after'=>$rows],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }
}
