<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use InvalidArgumentException;
use PDO;

/** Versioned configuration snapshots reusable by tenant creation and a future setup wizard. */
final class TenantSetupTemplates
{
    public function __construct(private PDO $pdo) {}

    public function available(int $actor): array
    {
        (new TenantRegistry($this->pdo))->authorize($actor);
        $s = $this->pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='tenant_setup_templates'");
        if (!(int)$s->fetchColumn()) return [];
        // Grundmandant GM-2 (decision GM2-5, 26.11.2026): templates switched off by migration 552 are no longer offered.
        $offered = \App\Core\DatabaseSchema::hasColumn($this->pdo, 'tenant_setup_templates', 'is_offered') ? ' WHERE is_offered=1' : '';
        $rows = $this->pdo->query('SELECT * FROM tenant_setup_templates'.$offered.' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $row['hash'] = self::hash($row);
            $row['values'] = self::validate($row);
        }
        return $rows;
    }

    public static function hash(array $row): string
    {
        return hash('sha256', $row['schema_version'].'|'.$row['values_json']);
    }

    private static function validate(array $row): array
    {
        if ((int)$row['schema_version'] !== 1) throw new InvalidArgumentException('Nicht unterstützte Einrichtungsvorlage.');
        $values = json_decode($row['values_json'], true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($values) || array_diff(array_keys($values), ['customer_defaults','design','menu'])) throw new InvalidArgumentException('Ungültige Einrichtungsvorlage.');
        foreach (['customer_defaults','design','menu'] as $key) if (!is_array($values[$key] ?? null)) throw new InvalidArgumentException('Unvollständige Einrichtungsvorlage.');
        $defaults = $values['customer_defaults'];
        if (array_diff(array_keys($defaults), TenantCustomerDefaults::KEYS)) throw new InvalidArgumentException('Unbekannte Standardwerte.');
        foreach ($defaults as &$value) {
            if (!is_int($value) && !is_string($value)) throw new InvalidArgumentException('Ungültiger Standardwert.');
            $value = (string)$value;
        }
        unset($value);
        $values['customer_defaults'] = TenantCustomerDefaults::validate($defaults);
        $values['design'] = TenantDesignCatalog::validate($values['design'], true);
        // Menu preferences contain presentation only, never routes or permissions.
        if (count($values['menu']) > 500) throw new InvalidArgumentException('Ungültige Menüvorlage.');
        foreach ($values['menu'] as $id => $item) {
            if (!preg_match('/^[a-f0-9]{64}$/D', (string)$id) || !is_array($item) || array_diff(array_keys($item), ['label','section','order','hidden'])) throw new InvalidArgumentException('Ungültige Menüvorlage.');
            foreach (['label','section'] as $key) if (!is_string($item[$key] ?? null) || !mb_check_encoding($item[$key], 'UTF-8') || mb_strlen($item[$key]) > 100 || preg_match('/[\x00-\x1f\x7f]/u', $item[$key])) throw new InvalidArgumentException('Ungültige Menübezeichnung.');
            if (trim($item['label']) === '' || !is_int($item['order'] ?? null) || $item['order'] < 0 || $item['order'] > 9999 || !in_array($item['hidden'] ?? null, [0,1], true)) throw new InvalidArgumentException('Ungültige Menüvorlage.');
        }
        return $values;
    }

    /** Only called within creation's transaction; never overwrites an existing tenant. */
    public function applyToNewTenant(int $actor, int $tenant, int $template, string $hash): array
    {
        if (!$this->pdo->inTransaction()) throw new DomainException('Die Vorlagenübernahme benötigt eine Anlagetransaktion.');
        (new TenantRegistry($this->pdo))->authorize($actor, true);
        $s = $this->pdo->prepare('SELECT * FROM tenant_setup_templates WHERE id=? FOR UPDATE');
        $s->execute([$template]);
        $row = $s->fetch(PDO::FETCH_ASSOC);
        if (!$row || !hash_equals(self::hash($row), $hash) || (int)($row['is_offered'] ?? 1) !== 1) throw new PermissionConflict('Die Einrichtungsvorlage wurde geändert oder entfernt. Bitte neu laden.');
        $s = $this->pdo->prepare('SELECT access_enabled,revision FROM app_tenants WHERE id=? FOR UPDATE');
        $s->execute([$tenant]);
        $target = $s->fetch(PDO::FETCH_ASSOC);
        $s = $this->pdo->prepare('SELECT COUNT(*) FROM tenant_registry_audit WHERE tenant_id=?');
        $s->execute([$tenant]);
        if (!$target || (int)$target['access_enabled'] !== 0 || (int)$target['revision'] !== 0 || (int)$s->fetchColumn() !== 0) throw new DomainException('Vorlagen sind nur bei der Mandantenanlage zulässig.');
        $values = self::validate($row);
        $json = static fn(array $value): string => json_encode($value, JSON_THROW_ON_ERROR);
        $defaults = $values['customer_defaults'];
        $this->pdo->prepare('INSERT INTO tenant_customer_defaults(tenant_id,payment_terms_days,invoice_cycle_days,revision) VALUES(?,?,?,1)')->execute([$tenant, ...array_values($defaults)]);
        $this->pdo->prepare('INSERT INTO tenant_customer_defaults_audit(tenant_id,actor_id,before_values,after_values) VALUES(?,?,?,?)')->execute([$tenant,$actor,'{}',$json($defaults)]);
        $this->pdo->prepare('INSERT INTO tenant_design_profiles(scope_id,tenant_id,values_json,revision) VALUES(?,?,?,1)')->execute([$tenant,$tenant,$json($values['design'])]);
        $this->pdo->prepare('INSERT INTO tenant_design_history(scope_id,actor_id,before_values,after_values,reason) VALUES(?,?,?,?,?)')->execute([$tenant,$actor,'{}',$json($values['design']),'Einrichtungsvorlage: '.$row['code']]);
        $this->pdo->prepare('INSERT INTO tenant_menu_profiles(tenant_id,values_json,revision) VALUES(?,?,1)')->execute([$tenant,$json($values['menu'])]);
        $this->pdo->prepare('INSERT INTO tenant_menu_history(tenant_id,actor_id,before_values,after_values) VALUES(?,?,?,?)')->execute([$tenant,$actor,'{}',$json($values['menu'])]);
        $this->pdo->prepare('INSERT INTO tenant_setup_template_applications(tenant_id,template_id,actor_id,snapshot_hash) VALUES(?,?,?,?)')->execute([$tenant,$template,$actor,$hash]);
        return ['id'=>$template,'name'=>$row['name'],'hash'=>$hash,'captured_at'=>$row['captured_at']];
    }
}
