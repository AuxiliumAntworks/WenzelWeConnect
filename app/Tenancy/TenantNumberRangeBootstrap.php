<?php
declare(strict_types=1);

namespace App\Tenancy;

use DomainException;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/** Registers the evidenced legacy Wenzel counters without changing source counters or activating a workspace. */
final class TenantNumberRangeBootstrap
{
    private const LOCK_NAME = 'weconnect_tenant_number_range_bootstrap';

    public function __construct(private readonly PDO $pdo) {}

    /** @return array<string,mixed> */
    public function inspect(string $tenantCode = 'wenzel'): array
    {
        return $this->snapshot($this->tenantId($tenantCode), $tenantCode);
    }

    /** @return array<string,mixed> */
    public function apply(string $tenantCode = 'wenzel'): array
    {
        $lock = $this->pdo->prepare('SELECT GET_LOCK(?,0)');
        $lock->execute([self::LOCK_NAME]);
        if ((int)$lock->fetchColumn() !== 1) throw new RuntimeException('Eine andere Nummernkreisübernahme läuft bereits.');
        try {
            $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
            $this->pdo->beginTransaction();
            $tenantId = $this->tenantId($tenantCode);
            $before = $this->snapshot($tenantId, $tenantCode);
            if (!$before['can_apply']) throw new DomainException('Nummernkreisübernahme wegen Konflikten oder aktivem Arbeitsbereich abgebrochen.');

            $primary = 0;
            if ($before['primary']['missing']) {
                $statement = $this->pdo->prepare('INSERT INTO tenant_operation_primary(id,tenant_id) VALUES(1,?)');
                $statement->execute([$tenantId]);
                $primary = $statement->rowCount();
            }
            $ranges = 0;
            foreach ($before['ranges'] as $kind => $range) {
                if (!$range['missing']) continue;
                $statement = $this->pdo->prepare('INSERT INTO tenant_number_ranges(tenant_id,kind,prefix,format,next_value) VALUES(?,?,?,?,?)');
                $statement->execute([$tenantId,$kind,$range['proposed']['prefix'],$range['proposed']['format'],$range['proposed']['next_value']]);
                $ranges += $statement->rowCount();
            }

            $after = $this->snapshot($tenantId, $tenantCode);
            if (!$after['can_apply'] || $after['primary']['missing'] || $after['summary']['missing'] !== 0 || $after['summary']['conflicts'] !== 0) {
                throw new RuntimeException('Nummernkreisübernahme konnte nicht vollständig verifiziert werden.');
            }
            $this->pdo->commit();
            return ['mode'=>'apply','tenant'=>$after['tenant'],'inserted'=>['primary'=>(int)$primary,'number_ranges'=>(int)$ranges,'total'=>(int)$primary+(int)$ranges],'before'=>$before,'after'=>$after];
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        } finally {
            $release = $this->pdo->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([self::LOCK_NAME]);
        }
    }

    private function tenantId(string $code): int
    {
        $statement = $this->pdo->prepare('SELECT id FROM app_tenants WHERE code=?');
        $statement->execute([$code]);
        $ids = $statement->fetchAll(PDO::FETCH_COLUMN);
        if (count($ids) !== 1 || (int)$ids[0] <= 0) throw new RuntimeException('Mandantencode ist nicht eindeutig vorhanden: '.$code);
        return (int)$ids[0];
    }

    private function setting(string $key, string $default = ''): string
    {
        $statement = $this->pdo->prepare('SELECT setting_value FROM offer_settings WHERE setting_key=? AND is_active=1 LIMIT 1');
        $statement->execute([$key]);
        $value = $statement->fetchColumn();
        return $value === false || $value === null || (string)$value === '' ? $default : trim((string)$value);
    }

    /** @return array{prefix:string,format:string,next_value:int} */
    private function legacyRange(string $kind, int $tenantId): array
    {
        [$legacy,$defaultPrefix,$defaultFormat] = match ($kind) {
            'offers'=>['offer','AN','AN{yy}-{number:5}'],
            'customers'=>['customer','K','K{number:5}'],
            'cooperations'=>['cooperation','KV','KV{yy}-{number:5}'],
            default=>throw new InvalidArgumentException('Unbekannter Nummernkreis.'),
        };
        $legacyPrefix = $this->setting($legacy.'_number_prefix', $defaultPrefix);
        $format = $this->setting($legacy.'_number_format', $defaultFormat);
        $next = max(1, (int)$this->setting($legacy.'_number_next', '1'));
        $prefix = $legacyPrefix;

        if ($kind === 'offers') {
            $statement = $this->pdo->prepare('SELECT DISTINCT companies.number_prefix FROM offers JOIN offer_companies companies ON companies.id=offers.offer_company_id WHERE offers.tenant_id=? AND companies.number_prefix<>\'\' ORDER BY companies.number_prefix');
            $statement->execute([$tenantId]);
            $issuerPrefixes = array_values(array_unique(array_map('strval',$statement->fetchAll(PDO::FETCH_COLUMN))));
            if (count($issuerPrefixes) > 1) throw new DomainException('Bestehende Wenzel-Angebote verwenden mehrere aktuelle Ausstellerpräfixe; ein einzelner Mandantennummernkreis wäre nicht eindeutig.');
            if ($issuerPrefixes !== []) $prefix = $issuerPrefixes[0];
        }

        if (!str_contains($format,'{prefix}')) {
            $literal = '';
            if ($legacyPrefix !== '' && str_starts_with($format,$legacyPrefix)) $literal = $legacyPrefix;
            elseif (preg_match('/^([A-Za-z][A-Za-z0-9_-]*)(?=\{)/D',$format,$match)) $literal = $match[1];
            if ($literal === '') throw new DomainException('Legacy-Nummernformat kann keinem Präfix eindeutig zugeordnet werden: '.$kind);
            $format = '{prefix}'.substr($format,strlen($literal));
            if ($prefix === '') $prefix = $literal;
        }
        [$prefix,$format] = TenantNumberService::validate($prefix,$format);
        TenantNumberService::preview($prefix,$format,$next);
        return compact('prefix','format')+['next_value'=>$next];
    }

    /** @return array<string,mixed> */
    private function snapshot(int $tenantId, string $tenantCode): array
    {
        $ready = (int)$this->pdo->query('SELECT COUNT(*) FROM tenant_workspace_releases WHERE is_ready=1')->fetchColumn();
        $primaryTenant = $this->pdo->query('SELECT tenant_id FROM tenant_operation_primary WHERE id=1')->fetchColumn();
        $primaryMissing = $primaryTenant === false;
        $primaryConflict = !$primaryMissing && (int)$primaryTenant !== $tenantId;
        $ranges = [];
        $missing = 0;
        $conflicts = 0;
        foreach (array_keys(TenantNumberService::KINDS) as $kind) {
            $proposed = $this->legacyRange($kind,$tenantId);
            $statement = $this->pdo->prepare('SELECT prefix,format,next_value FROM tenant_number_ranges WHERE tenant_id=? AND kind=?');
            $statement->execute([$tenantId,$kind]);
            $existing = $statement->fetch(PDO::FETCH_ASSOC) ?: null;
            $isMissing = $existing === null;
            $matches = $existing !== null && (string)$existing['prefix']===$proposed['prefix'] && (string)$existing['format']===$proposed['format'] && (int)$existing['next_value']===$proposed['next_value'];
            $conflict = $existing !== null && !$matches;
            $missing += $isMissing ? 1 : 0;
            $conflicts += $conflict ? 1 : 0;
            $ranges[$kind] = ['proposed'=>$proposed,'existing'=>$existing,'missing'=>$isMissing,'matches'=>$matches,'conflict'=>$conflict];
        }
        return [
            'mode'=>'check',
            'tenant'=>['id'=>$tenantId,'code'=>$tenantCode],
            'primary'=>['tenant_id'=>$primaryMissing?null:(int)$primaryTenant,'missing'=>$primaryMissing,'conflict'=>$primaryConflict],
            'ranges'=>$ranges,
            'summary'=>['missing'=>$missing,'matching'=>count($ranges)-$missing-$conflicts,'conflicts'=>$conflicts],
            'ready_workspaces'=>$ready,
            'can_apply'=>$ready===0 && !$primaryConflict && $conflicts===0,
        ];
    }
}
