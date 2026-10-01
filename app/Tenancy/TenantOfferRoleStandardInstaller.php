<?php
declare(strict_types=1);

namespace App\Tenancy;

use App\Auth\SysadminAccess;
use DomainException;
use LogicException;
use PDO;
use RuntimeException;
use Throwable;

/** Inserts the agreed Wenzel defaults only while both offer gates remain disabled. */
final class TenantOfferRoleStandardInstaller
{
    private const TABLES = ['users','roles','user_roles','app_tenants','tenant_roles',
        'tenant_permission_scopes','tenant_action_policies','tenant_role_permissions',
        'tenant_role_action_permissions','tenant_role_offer_scopes','tenant_permission_audit',
        'tenant_action_permission_audit','tenant_offer_scope_audit','audit_logs',
        'permissions','role_permissions','user_tenant_memberships','tenant_user_roles',
        'tenant_user_permission_overrides','tenant_user_action_overrides'];

    public function __construct(private readonly PDO $pdo, private readonly string $evidenceParent, private readonly ?string $projectRoot = null) {}

    public function inspect(string $externalMode): array
    {
        $this->requireTransactionalTables();
        return (new TenantOfferRoleStandardPreview($this->pdo))->run($externalMode);
    }

    public function apply(int $actor, string $externalMode, string $expectedSnapshot): array
    {
        if ($this->pdo->inTransaction()) throw new LogicException('Eigene Transaktion erforderlich.');
        if (!preg_match('/^[a-f0-9]{64}$/D', $expectedSnapshot)) throw new DomainException('Geprüften Vorschau-Hash angeben.');
        if (!SysadminAccess::allows($this->pdo, $actor)) throw new DomainException('Aktiver globaler Sysadmin als protokollierter CLI-Akteur erforderlich.');
        $preview = $this->inspect($externalMode);
        $this->requirePlan($preview, $expectedSnapshot);
        $evidence = null; $committed = false;
        $counts = ['scopes'=>0,'policies'=>0,'data_levels'=>0,'action_values'=>0,'object_scopes'=>0];
        $oldWait = (int)$this->pdo->query('SELECT @@SESSION.innodb_lock_wait_timeout')->fetchColumn();
        $this->pdo->exec('SET SESSION innodb_lock_wait_timeout=5');
        try {
            $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
            $this->pdo->beginTransaction();
            $tenant = (int)$preview['tenant']['id'];
            $this->lockTarget($tenant);
            if (!SysadminAccess::allows($this->pdo, $actor, true)) throw new DomainException('Sysadmin-Berechtigung inzwischen entzogen.');
            $reader = new TenantOfferRoleStandardPreview($this->pdo);
            $before = $reader->readInTransaction($externalMode);
            $this->requirePlan($before, $expectedSnapshot);
            $needsChange = array_sum($before['missing']) > 0
                || $before['activation']['offer_scope_enabled'] === null
                || $before['activation']['offer_action_policy_enabled'] === null;
            if (!$needsChange) {
                $this->pdo->commit();
                return ['mode'=>'already_prepared','inserted'=>$counts,'audit_events'=>0,'after'=>$before,'evidence_directory'=>null];
            }
            $evidence = $this->createEvidenceDirectory();
            $this->writeJson($evidence.'/before.json', $before);
            $insertedKeys = [];
            if ($before['activation']['offer_scope_enabled'] === null) {
                $this->execute("INSERT INTO tenant_permission_scopes(tenant_id,scope_code,is_enabled) VALUES(?,'offers',0)", [$tenant]);
                $counts['scopes']++;
            }
            if ($before['activation']['offer_action_policy_enabled'] === null) {
                $this->execute("INSERT INTO tenant_action_policies(tenant_id,scope_code,is_enabled) VALUES(?,'offers',0)", [$tenant]);
                $counts['policies']++;
            }
            foreach ($before['roles'] as $code => $role) {
                $roleId = (int)$role['role_id'];
                if ($role['data_level']['current'] === null) {
                    $level = $role['data_level']['standard'];
                    $this->execute("INSERT INTO tenant_role_permissions(tenant_id,role_id,scope_code,access_level) VALUES(?,?,'offers',?)", [$tenant,$roleId,$level]);
                    $this->execute("INSERT INTO tenant_permission_audit(actor_id,tenant_id,scope_code,change_type,subject_id,before_level,after_level,occurred_at) VALUES(?,?,'offers','role_default',?,NULL,?,UTC_TIMESTAMP(6))", [$actor,$tenant,$roleId,$level]);
                    $counts['data_levels']++;
                    $insertedKeys['data_levels'][] = ['role_id'=>$roleId,'access_level'=>$level];
                }
                if ($role['object_scope']['current'] === null) {
                    $mode = $role['object_scope']['standard'];
                    $this->execute('INSERT INTO tenant_role_offer_scopes(tenant_id,role_id,scope_mode,revision) VALUES(?,?,?,1)', [$tenant,$roleId,$mode]);
                    $this->execute("INSERT INTO tenant_offer_scope_audit(tenant_id,role_id,actor_id,before_mode,after_mode,revision,occurred_at) VALUES(?,?,?,'unset',?,1,UTC_TIMESTAMP(6))", [$tenant,$roleId,$actor,$mode]);
                    $counts['object_scopes']++;
                    $insertedKeys['object_scopes'][] = ['role_id'=>$roleId,'scope_mode'=>$mode,'revision'=>1];
                }
                $oldDecisions = []; $newDecisions = []; $changed = false;
                foreach ($role['actions'] as $action => $value) {
                    $key = substr($action, strlen('action.offers.'));
                    $oldDecisions[$key] = $value['current'] === null ? 'inherit' : ($value['current'] === 1 ? 'allow' : 'deny');
                    $newDecisions[$key] = $value['standard'] === 1 ? 'allow' : 'deny';
                    if ($value['current'] !== null) continue;
                    $this->execute("INSERT INTO tenant_role_action_permissions(tenant_id,role_id,scope_code,action_code,is_allowed) VALUES(?,?,'offers',?,?)", [$tenant,$roleId,$action,$value['standard']]);
                    $changed = true; $counts['action_values']++;
                    $insertedKeys['action_values'][] = ['role_id'=>$roleId,'action_code'=>$action,'is_allowed'=>$value['standard']];
                }
                if ($changed) {
                    $this->execute("INSERT INTO tenant_action_permission_audit(tenant_id,subject_type,subject_id,actor_id,before_decisions,after_decisions,occurred_at) VALUES(?,'role',?,?,?,?,UTC_TIMESTAMP(6))", [$tenant,$roleId,$actor,$this->json($oldDecisions),$this->json($newDecisions)]);
                }
            }
            $after = $reader->readInTransaction($externalMode);
            if (!$after['inactive_preparation_possible'] || array_sum($after['missing']) !== 0
                || $after['activation'] !== ['offer_scope_enabled'=>0,'offer_action_policy_enabled'=>0]) {
                throw new RuntimeException('Vollständigkeit oder ausgeschaltete Betriebsfreigaben nicht bestätigt.');
            }
            foreach (['tenant','legacy_roles','user_cohorts','personal_overrides'] as $key) {
                if ($after[$key] !== $before[$key]) throw new RuntimeException('Unzulässige Nebenänderung: '.$key);
            }
            $auditData = ['source'=>'CLI; explicitly supplied active Sysadmin actor','external_scope'=>$externalMode,
                'snapshot_before'=>$before['snapshot_sha256'],'snapshot_after'=>$after['snapshot_sha256'],
                'inserted'=>$counts,'activation'=>$after['activation'],'evidence_directory'=>basename($evidence)];
            // Strict audit on the same connection: failure must roll back all inserted defaults.
            $this->execute("INSERT INTO audit_logs(user_id,event_type,entity_type,entity_id,message,new_data,created_at) VALUES(?,'tenant.offers.role_standards.prepared','tenant',?,'Inaktive Angebots-Rollenstandards vorbereitet',?,UTC_TIMESTAMP())", [$actor,(string)$tenant,$this->json($auditData)]);
            $this->writeJson($evidence.'/after-before-commit.json', $after);
            $this->writeJson($evidence.'/inserted-keys.json', ['tenant_id'=>$tenant,'counts'=>$counts,'keys'=>$insertedKeys]);
            $this->writeJson($evidence.'/audit.json', $auditData);
            $this->writeFile($evidence.'/RECOVERY.txt', "No database restore. Both offer gates remain disabled. Only rows listed in inserted-keys.json were added. Keep all audit history. Before any selective removal, inspect current values, revisions, later audits and references. Never delete existing roles, assignments, overrides or records from another scope. Prefer correcting configuration forward. A prepared defaults set does not activate the offer workflow.\n");
            $this->writeManifest($evidence);
            $this->pdo->commit(); $committed = true;
            $post = $this->inspect($externalMode);
            $this->writeJson($evidence.'/post-check.json', $post);
            $this->writeManifest($evidence);
            if (!$post['inactive_preparation_possible'] || array_sum($post['missing']) !== 0
                || $post['activation'] !== ['offer_scope_enabled'=>0,'offer_action_policy_enabled'=>0]) {
                throw new RuntimeException('Commit erfolgt; Nachprüfung meldet einen abweichenden aktuellen Stand. Nicht ungeprüft wiederholen.');
            }
            return ['mode'=>'prepared_inactive','inserted'=>$counts,'after'=>$post,'evidence_directory'=>$evidence];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            if ($evidence !== null) {
                try { $this->writeJson($evidence.'/failure.json', ['committed'=>$committed,'message'=>$e->getMessage()]); $this->writeManifest($evidence); } catch (Throwable) {}
            }
            throw $e;
        } finally {
            $this->pdo->exec('SET SESSION innodb_lock_wait_timeout='.$oldWait);
        }
    }

    private function requirePlan(array $plan, string $expected): void
    {
        if (!hash_equals($plan['snapshot_sha256'], $expected)) throw new PermissionConflict('Prüfstand veraltet; neue Vorschau erforderlich.');
        if (!$plan['inactive_preparation_possible']) throw new DomainException('Aktivierter Bereich, fehlende Rolle oder abweichende gespeicherte Werte; keine Übernahme.');
        if (count($plan['roles']) !== 5 || count(OfferActionCatalog::LABELS) !== 39) throw new DomainException('Bestätigter Umfang des Rollenstandards hat sich geändert.');
    }

    private function lockTarget(int $tenant): void
    {
        $queries = [
            'SELECT id FROM app_tenants WHERE id=? FOR UPDATE',
            'SELECT id FROM tenant_roles WHERE tenant_id=? ORDER BY id FOR UPDATE',
            "SELECT scope_code FROM tenant_permission_scopes WHERE tenant_id=? AND scope_code='offers' FOR UPDATE",
            "SELECT scope_code FROM tenant_action_policies WHERE tenant_id=? AND scope_code='offers' FOR UPDATE",
            "SELECT role_id FROM tenant_role_permissions WHERE tenant_id=? AND scope_code='offers' ORDER BY role_id FOR UPDATE",
            "SELECT role_id,action_code FROM tenant_role_action_permissions WHERE tenant_id=? AND scope_code='offers' ORDER BY role_id,action_code FOR UPDATE",
            'SELECT role_id FROM tenant_role_offer_scopes WHERE tenant_id=? ORDER BY role_id FOR UPDATE',
        ];
        foreach ($queries as $sql) { $s=$this->pdo->prepare($sql); $s->execute([$tenant]); $s->fetchAll(); }
    }

    private function requireTransactionalTables(): void
    {
        $s=$this->pdo->prepare('SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('.implode(',',array_fill(0,count(self::TABLES),'?')).')');
        $s->execute(self::TABLES); $engines=$s->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach (self::TABLES as $table) {
            if (strcasecmp((string)($engines[$table]??''),'InnoDB')!==0) throw new DomainException('Transaktionsfähige Tabelle fehlt: '.$table);
        }
    }

    private function execute(string $sql, array $params): void
    {
        $s=$this->pdo->prepare($sql); $s->execute($params);
        if ($s->rowCount() !== 1) throw new RuntimeException('Einfügung nicht eindeutig bestätigt.');
    }

    private function createEvidenceDirectory(): string
    {
        $parent=realpath($this->evidenceParent); $root=realpath($this->projectRoot ?? dirname(__DIR__,2));
        if ($root===false || $parent===false || !is_dir($parent) || is_link($this->evidenceParent) || !is_writable($parent)
            || $parent===$root || str_starts_with($parent,$root.DIRECTORY_SEPARATOR)) {
            throw new DomainException('Privates Nachweisverzeichnis außerhalb des Projekt-/Webverzeichnisses erforderlich.');
        }
        $path=$parent.'/offer-role-standards-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(6));
        if (!mkdir($path,0700)) throw new RuntimeException('Nachweisverzeichnis nicht erstellt.');
        return $path;
    }

    private function json(array $value): string { return json_encode($value,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR); }
    private function writeJson(string $path,array $value):void { $this->writeFile($path,json_encode($value,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL); }
    private function writeFile(string $path,string $contents):void
    {
        if (file_put_contents($path,$contents,LOCK_EX)!==strlen($contents)||!chmod($path,0600)) throw new RuntimeException('Nachweis nicht vollständig gespeichert.');
    }
    private function writeManifest(string $dir):void
    {
        $files=glob($dir.'/*')?:[];sort($files);$lines=[];
        foreach($files as $file)if(is_file($file)&&basename($file)!=='manifest.sha256')$lines[]=hash_file('sha256',$file).'  '.basename($file);
        $this->writeFile($dir.'/manifest.sha256',implode(PHP_EOL,$lines).PHP_EOL);
    }
}
