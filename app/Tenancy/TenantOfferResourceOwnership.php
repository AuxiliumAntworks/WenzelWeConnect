<?php
declare(strict_types=1);

namespace App\Tenancy;

use DomainException;
use PDO;
use RuntimeException;
use Throwable;

/** Assigns previously unregistered offer resources without creating cross-tenant grants. */
final class TenantOfferResourceOwnership
{
    private const LOCK_NAME = 'weconnect_tenant_offer_resource_ownership';

    public function __construct(private readonly PDO $pdo) {}

    /** @return array<string,mixed> */
    public function inspect(string $tenantCode = 'wenzel'): array
    {
        return $this->snapshot($this->tenantId($tenantCode), $tenantCode);
    }

    /** @return array<string,mixed> */
    public function apply(string $tenantCode = 'wenzel'): array
    {
        if ((int)$this->pdo->query("SELECT GET_LOCK('".self::LOCK_NAME."',0)")->fetchColumn() !== 1) {
            throw new RuntimeException('Eine andere Ressourcenübernahme läuft bereits.');
        }

        try {
            $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
            $this->pdo->beginTransaction();
            $tenantId = $this->tenantId($tenantCode);
            $before = $this->snapshot($tenantId, $tenantCode);
            if (!$before['can_apply']) {
                throw new DomainException('Ressourcenübernahme wegen Konflikten oder aktivem Arbeitsbereich abgebrochen.');
            }

            $inserted = [];
            foreach (TenantOfferResources::TABLES as $kind => $table) {
                if (TenantOfferResources::isGlobal($kind)) { continue; }
                $sql = 'INSERT INTO tenant_offer_resources(resource_kind,resource_id,owner_tenant_id) '
                    .'SELECT '.$this->pdo->quote($kind).',source.id,'.$tenantId.' FROM `'.$table.'` source '
                    .'LEFT JOIN tenant_offer_resources registry ON registry.resource_kind='.$this->pdo->quote($kind).' AND registry.resource_id=source.id '
                    .'WHERE registry.resource_id IS NULL';
                $inserted[$kind] = $this->pdo->exec($sql);
            }

            $after = $this->snapshot($tenantId, $tenantCode);
            if (!$after['can_apply'] || $after['totals']['missing'] !== 0 || $after['totals']['owned_by_target'] !== $after['totals']['source']) {
                throw new RuntimeException('Ressourcenübernahme konnte nicht vollständig verifiziert werden.');
            }
            $this->pdo->commit();

            return [
                'mode' => 'apply',
                'tenant' => $after['tenant'],
                'inserted' => ['by_kind'=>$inserted, 'total'=>array_sum($inserted)],
                'before' => $before,
                'after' => $after,
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        } finally {
            $statement = $this->pdo->prepare('SELECT RELEASE_LOCK(?)');
            $statement->execute([self::LOCK_NAME]);
        }
    }

    private function tenantId(string $code): int
    {
        $statement = $this->pdo->prepare('SELECT id FROM app_tenants WHERE code=?');
        $statement->execute([$code]);
        $ids = $statement->fetchAll(PDO::FETCH_COLUMN);
        if (count($ids) !== 1 || (int)$ids[0] <= 0) {
            throw new RuntimeException('Mandantencode ist nicht eindeutig vorhanden: '.$code);
        }
        return (int)$ids[0];
    }

    /** @return array<string,mixed> */
    private function snapshot(int $tenantId, string $tenantCode): array
    {
        $kinds = array_keys(TenantOfferResources::TABLES);
        $placeholders = implode(',', array_fill(0, count($kinds), '?'));
        $unknown = $this->pdo->prepare('SELECT COUNT(*) FROM tenant_offer_resources WHERE resource_kind NOT IN ('.$placeholders.')');
        $unknown->execute($kinds);
        $unknownCount = (int)$unknown->fetchColumn();
        $ready = (int)$this->pdo->query('SELECT COUNT(*) FROM tenant_workspace_releases WHERE is_ready=1')->fetchColumn();
        $grants = (int)$this->pdo->query('SELECT COUNT(*) FROM tenant_offer_resource_grants')->fetchColumn();

        $rows = [];
        $globalCatalogs = [];
        $totals = ['source'=>0, 'registered'=>0, 'owned_by_target'=>0, 'owned_by_other'=>0, 'orphaned'=>0, 'missing'=>0];
        foreach (TenantOfferResources::TABLES as $kind => $table) {
            if (TenantOfferResources::isGlobal($kind)) {
                $globalCatalogs[$kind] = ['table'=>$table,'source'=>(int)$this->pdo->query('SELECT COUNT(*) FROM `'.$table.'`')->fetchColumn()];
                continue;
            }
            $quotedKind = $this->pdo->quote($kind);
            $source = (int)$this->pdo->query('SELECT COUNT(*) FROM `'.$table.'`')->fetchColumn();
            $registered = (int)$this->pdo->query('SELECT COUNT(*) FROM tenant_offer_resources WHERE resource_kind='.$quotedKind)->fetchColumn();
            $owned = (int)$this->pdo->query('SELECT COUNT(*) FROM tenant_offer_resources WHERE resource_kind='.$quotedKind.' AND owner_tenant_id='.$tenantId)->fetchColumn();
            $foreign = $registered - $owned;
            $orphaned = (int)$this->pdo->query('SELECT COUNT(*) FROM tenant_offer_resources registry LEFT JOIN `'.$table.'` source ON source.id=registry.resource_id WHERE registry.resource_kind='.$quotedKind.' AND source.id IS NULL')->fetchColumn();
            $missing = (int)$this->pdo->query('SELECT COUNT(*) FROM `'.$table.'` source LEFT JOIN tenant_offer_resources registry ON registry.resource_kind='.$quotedKind.' AND registry.resource_id=source.id WHERE registry.resource_id IS NULL')->fetchColumn();
            $rows[$kind] = [
                'table'=>$table,
                'source'=>$source,
                'registered'=>$registered,
                'owned_by_target'=>$owned,
                'owned_by_other'=>$foreign,
                'orphaned'=>$orphaned,
                'missing'=>$missing,
            ];
            foreach ($totals as $key => $_) $totals[$key] += $rows[$kind][$key];
        }

        return [
            'mode'=>'check',
            'tenant'=>['id'=>$tenantId, 'code'=>$tenantCode],
            'resources'=>$rows,
            'global_catalogs'=>$globalCatalogs,
            'totals'=>$totals,
            'unknown_resource_kinds'=>$unknownCount,
            'existing_grants'=>$grants,
            'ready_workspaces'=>$ready,
            'can_apply'=>$unknownCount === 0 && $totals['owned_by_other'] === 0 && $totals['orphaned'] === 0 && $ready === 0,
        ];
    }
}
