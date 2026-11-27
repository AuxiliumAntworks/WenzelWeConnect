<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use App\Services\TenantMailTemplateStore;
use DomainException;
use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Konzept Grundmandant, Paket GM-2 (26.11.2026, G3, GM2-1..GM2-5): the source of the start values is the neutral base tenant
 * (TenantBaseValues, migration 552), no longer the legacy owner. Copied: offer templates, text templates, warehouse catalog and
 * cooperation intro. Mail templates and offer PDF design are inherited from their base sets and no longer copied (GM2-4);
 * annual/daily templates are no longer granted and letterheads never copied (G3). Existing copies stay unchanged.
 *
 * History – start values of further tenants (user decisions C13/C14, S1–S8, 2026-11-04): a one-time copy of the legacy owner's
 * offer templates (annual/daily PDF templates granted, decision S9), text templates, mail templates, offer PDF design parameters, warehouse catalog (without locations)
 * and cooperation intro into the tenant's own records. Only missing values are added; existing tenant values are never
 * overwritten. Shared catalogs (services, blocks, zone models) and tariff sets are not copied. Texts naming the legacy
 * owner are copied unchanged and listed for review.
 */
final class TenantStartValues
{
    /** S8: offer PDF design parameters; no media, no letterhead switch (C14.2). */
    public const DESIGN_KEYS = [
        'pdf_line_01_color','pdf_line_01_width_mm','pdf_line_02_color','pdf_line_02_width_mm',
        'pdf_margin_left_mm','pdf_margin_right_mm','pdf_margin_top_mm','pdf_margin_bottom_mm',
        'pdf_font_family','pdf_font_size_base','pdf_font_size_heading','pdf_engine','pdf_footer_enabled',
        'pdf_footer_left_template','pdf_footer_accent_color','pdf_footer_dark_color','pdf_font_size_footer',
        'pdf_font_size_description','pdf_font_size_offer_terms','pdf_list_icon_size_mm','pdf_terms_list_icon_size_mm',
        'pdf_freight_matrix_row_padding_mm','pdf_freight_matrix_large_row_padding_mm','pdf_freight_matrix_row_spacing_tiers',
        'pdf_customer_logo_max_width_mm','pdf_customer_logo_max_height_mm','pdf_destination_pickup_icon',
        'pdf_destination_delivery_icon','pdf_toc_enabled',
    ];
    /** S3: warehouse catalog content without own or external locations. */
    public const WAREHOUSE_KEYS = ['services_json','module_types_text','unit_options_text','storage_types_text'];
    /**
     * User decision 05.11.2026 (S10): own copies of offer templates ("Standardangebot") and text templates follow with
     * C-II together with their tenant-specific maintenance. Decision T3 (06.11.2026): switched on after C-II-c1/c2 –
     * tenant maintenance, own annual/daily templates (T2) and the previous path's filters are live. Copies are made per
     * tenant through "Startwerte übernehmen"; the annual/daily grants stay for existing offers.
     */
    public const OWN_TEMPLATE_COPIES = true;

    public function __construct(private readonly PDO $pdo) {}

    public static function ready(PDO $pdo): bool
    {
        return DatabaseSchema::tableExists($pdo,'tenant_start_value_copies');
    }

    /** @return array{available:bool,source:int,source_name:string,items:list<array{key:string,label:string,done:int,total:int}>,complete:bool,version:string,review:list<array{area:string,item:string,url:string}>} */
    public function state(int $tenant, bool $lock = false): array
    {
        if (!self::ready($this->pdo) || !TenantBaseValues::ready($this->pdo)) return ['available'=>false,'source'=>0,'source_name'=>'','items'=>[],'complete'=>true,'version'=>'','review'=>[]];
        $name = 'Grundmandant';
        // The legacy owner keeps its own values until its own derivation (GM-3/GM-5); it receives no start values.
        if ($tenant === TenantLegacyOwner::id($this->pdo)) return ['available'=>false,'source'=>0,'source_name'=>$name,'items'=>[],'complete'=>true,'version'=>'','review'=>[]];
        $base = new TenantBaseValues($this->pdo);
        $items = [];
        foreach ([['template','offer_templates','Angebotsvorlagen'],['text_template','text_templates','Textvorlagen']] as [$kind,$area,$label]) {
            $rows = $base->rows($area,$lock);$done = 0;
            foreach ($rows as $row) if ($this->copiedTarget($tenant,$kind,(int)$row['source_id'],$lock) !== null) $done++;
            $items[] = ['key'=>$kind,'label'=>$label,'done'=>$done,'total'=>count($rows)];
        }
        [$warehouseDone,$warehouseTotal] = $this->warehouseCounts($base,$tenant,$lock);
        $items[] = ['key'=>'warehouse','label'=>'Lagerlogistik','done'=>$warehouseDone,'total'=>$warehouseTotal];
        $introTotal = $this->hasTable('tenant_cooperation_intro_settings') && $this->baseIntro($base,$lock) !== '' ? 1 : 0;
        $items[] = ['key'=>'intro','label'=>'KV-Einleitung','done'=>$introTotal && $this->introStored($tenant,$lock) ? 1 : 0,'total'=>$introTotal];
        $complete = true;
        foreach ($items as $item) if ($item['done'] < $item['total']) $complete = false;
        return ['available'=>true,'source'=>0,'source_name'=>$name,'review_term'=>mb_convert_case(TenantLegacyOwner::code($this->pdo),MB_CASE_TITLE,'UTF-8'),'items'=>$items,'complete'=>$complete,
            'version'=>hash('sha256',json_encode(['base',$items],JSON_THROW_ON_ERROR)),'review'=>$this->review($tenant)];
    }

    /** S1: explicit action for existing tenants on "Mandantenfreigaben". */
    public function apply(int $actor, int $tenant, string $reason, string $expected): array
    {
        $reason = trim(preg_replace('/\s+/u',' ',$reason) ?? '');
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) throw new InvalidArgumentException('Bitte eine Begründung mit 5 bis 255 Zeichen angeben.');
        $this->pdo->beginTransaction();
        try {
            if (!(new TenantAdministrationAuthority($this->pdo))->isSysadmin($actor,true)) throw new DomainException('Die Startwerte sind globalen Sysadmins vorbehalten.');
            $before = $this->state($tenant,true);
            if (!$before['available']) throw new DomainException('Für diesen Mandanten gibt es keine Startwerte.');
            if (!hash_equals($before['version'],$expected)) throw new PermissionConflict('Die Startwerte wurden inzwischen geändert. Bitte neu laden.');
            if ($before['complete']) throw new PermissionConflict('Die Startwerte sind bereits vollständig übernommen.');
            $copied = $this->copy($actor,$tenant,$reason);
            $this->audit($actor,$tenant,$reason,$before['items'],$copied);
            $this->pdo->commit();
            return $copied;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }

    /** S1: automatic copy inside the creation transaction of a new tenant (TenantRegistry). */
    public function copyForNewTenant(int $actor, int $tenant): array
    {
        if (!$this->pdo->inTransaction()) throw new DomainException('Die Startwerte benötigen eine Anlagetransaktion.');
        // Without migration 482 (deployment window) the creation is not blocked; the registry audit records the skip
        // and "Startwerte übernehmen" on "Mandantenfreigaben" catches up afterwards (decision S1).
        if (!self::ready($this->pdo)) return ['skipped'=>'Startwerte übersprungen: Migration 482 fehlt'];
        if (!TenantBaseValues::ready($this->pdo)) return ['skipped'=>'Startwerte übersprungen: Migration 552 fehlt'];
        $before = $this->state($tenant,true);
        if (!$before['available']) return [];
        $copied = $this->copy($actor,$tenant,'Neuer Mandant: Startwerte übernommen');
        $this->audit($actor,$tenant,'Neuer Mandant: Startwerte übernommen',$before['items'],$copied);
        return $copied;
    }

    private function copy(int $actor, int $tenant, string $reason): array
    {
        $s = $this->pdo->prepare('SELECT id FROM app_tenants WHERE id=? FOR UPDATE');$s->execute([$tenant]);
        if (!$s->fetchColumn()) throw new DomainException('Mandant nicht gefunden.');
        if ($tenant === TenantLegacyOwner::id($this->pdo)) throw new DomainException('Der Bestandsmandant erhält keine Startwerte.');
        $base = new TenantBaseValues($this->pdo);
        return [
            'template'=>$this->copyRows($actor,$tenant,$base,'offer_templates','template','offer_templates'),
            'text_template'=>$this->copyRows($actor,$tenant,$base,'text_templates','text_template','offer_text_templates'),
            'warehouse'=>$this->copyWarehouse($actor,$base,$tenant),
            'intro'=>$this->copyIntro($actor,$base,$tenant),
        ];
    }

    /** Own copies of the base rows (templates without letterhead, text templates), registered per base source_id. */
    private function copyRows(int $actor, int $tenant, TenantBaseValues $base, string $area, string $kind, string $table): int
    {
        $copied = 0;
        foreach ($base->rows($area,true) as $row) {
            $source = (int)$row['source_id'];
            if ($this->copiedTarget($tenant,$kind,$source) !== null) continue;
            unset($row['source_id'],$row['id']);
            $row['created_by'] = $actor;$row['updated_by'] = $actor;$row['created_at'] = date('Y-m-d H:i:s');$row['updated_at'] = $row['created_at'];
            $target = $this->insertRow($table,$row);
            $this->register($tenant,$kind,$source,$target,$actor);
            $copied++;
        }
        return $copied;
    }

    private function copyWarehouse(int $actor, TenantBaseValues $base, int $tenant): int
    {
        if (!$this->hasTable('tenant_warehouse_catalogs')) return 0;
        $from = $base->get('warehouse_catalog',true);
        if ($from === null) return 0;
        $before = $this->warehouseValues($tenant,true);
        $after = $before ?? ['locations_json'=>'[]','services_json'=>'[]','module_types_text'=>'','unit_options_text'=>'','storage_types_text'=>''];
        $added = 0;
        foreach (self::WAREHOUSE_KEYS as $key) {
            if (!self::emptyValue($after[$key] ?? '') || self::emptyValue($from[$key] ?? '')) continue;
            $after[$key] = (string)$from[$key];$added++;
        }
        if ($added === 0) return 0;
        $json = json_encode($after,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        if ($before === null) $this->pdo->prepare('INSERT INTO tenant_warehouse_catalogs(tenant_id,values_json,revision) VALUES(?,?,1)')->execute([$tenant,$json]);
        else $this->pdo->prepare('UPDATE tenant_warehouse_catalogs SET values_json=?,revision=revision+1 WHERE tenant_id=?')->execute([$json,$tenant]);
        $this->pdo->prepare('INSERT INTO tenant_warehouse_catalog_audit(tenant_id,actor_id,before_values,after_values) VALUES(?,?,?,?)')
            ->execute([$tenant,$actor,$before === null ? null : json_encode($before,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$json]);
        return $added;
    }

    private function copyIntro(int $actor, TenantBaseValues $base, int $tenant): int
    {
        if (!$this->hasTable('tenant_cooperation_intro_settings')) return 0;
        if ($this->introStored($tenant,true)) return 0;
        $text = $this->baseIntro($base,true);
        if ($text === '') return 0;
        return (new TenantCooperationIntroSettings($this->pdo))->copyWithin($actor,$tenant,$text) ? 1 : 0;
    }

    private function baseIntro(TenantBaseValues $base, bool $lock): string
    {
        $text = (string)(($base->get('cooperation_intro',$lock) ?? [])['template_text'] ?? '');
        return trim($text) === '' ? '' : $text;
    }

    /** S2/S7: the tenant's own texts that name the legacy owner, determined live. @return list<array{area:string,item:string,url:string}> */
    private function review(int $tenant): array
    {
        $needle = TenantLegacyOwner::code($this->pdo);
        $names = static fn(?string $text): bool => $text !== null && $needle !== '' && mb_stripos($text,$needle) !== false;
        $hits = [];
        $s = $this->pdo->prepare("SELECT t.id,t.name,CONCAT_WS(' ',t.intro_text,t.footer_text,t.terms_text,t.pdf_intro_content) txt FROM tenant_offer_resources r JOIN offer_templates t ON t.id=r.resource_id WHERE r.resource_kind='template' AND r.owner_tenant_id=? ORDER BY t.id");
        $s->execute([$tenant]);
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) if ($names($r['txt'])) $hits[] = ['area'=>'Angebotsvorlage','item'=>(string)$r['name'],'url'=>'/system/settings/blocks'];
        $s = $this->pdo->prepare("SELECT t.id,t.title,CONCAT_WS(' ',t.title,t.content) txt FROM tenant_offer_resources r JOIN offer_text_templates t ON t.id=r.resource_id WHERE r.resource_kind='text_template' AND r.owner_tenant_id=? ORDER BY t.id");
        $s->execute([$tenant]);
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) if ($names($r['txt'])) $hits[] = ['area'=>'Textvorlage','item'=>(string)$r['title'],'url'=>'/system/settings/text-templates'];
        if ($this->hasTable('tenant_mail_templates')) {
            $catalog = TenantMailTemplateStore::catalog();
            foreach (TenantMailTemplateStore::set($this->pdo,$tenant)['values'] as $key => $value) {
                if (is_string($value) && $names($value)) $hits[] = ['area'=>'Mailvorlage','item'=>(string)($catalog[$key]['label'] ?? $key),'url'=>'/system/settings/mail-templates?tenant='.$tenant];
            }
        }
        if ($this->hasTable('tenant_design_parameter_profiles')) {
            foreach ($this->designValues($tenant,false) as $key => $value) {
                if (in_array($key,self::DESIGN_KEYS,true) && is_string($value) && $names($value)) $hits[] = ['area'=>'PDF-Design','item'=>$key,'url'=>'/system/settings/tenant-design'];
            }
        }
        $warehouse = $this->hasTable('tenant_warehouse_catalogs') ? $this->warehouseValues($tenant,false) : null;
        if ($warehouse !== null) foreach (self::WAREHOUSE_KEYS as $key) if ($names((string)($warehouse[$key] ?? ''))) $hits[] = ['area'=>'Lagerlogistik','item'=>$key,'url'=>'/system/settings/warehouse-logistics'];
        if ($this->hasTable('tenant_cooperation_intro_settings')) {
            $s = $this->pdo->prepare('SELECT template_text FROM tenant_cooperation_intro_settings WHERE tenant_id=?');$s->execute([$tenant]);
            $text = $s->fetchColumn();
            if (is_string($text) && $names($text)) $hits[] = ['area'=>'KV-Einleitung','item'=>'Einleitungstext','url'=>'/system/settings/blocks'];
        }
        return array_slice($hits,0,200);
    }

    private static function emptyValue(mixed $value): bool
    {
        $value = trim((string)$value);
        return $value === '' || $value === '[]' || $value === '{}';
    }

    private function copiedTarget(int $tenant, string $kind, int $source, bool $lock = true): ?int
    {
        $s = $this->pdo->prepare('SELECT target_id FROM tenant_start_value_copies WHERE tenant_id=? AND kind=? AND source_id=?'.($lock?' FOR UPDATE':''));
        $s->execute([$tenant,$kind,$source]);
        $id = $s->fetchColumn();
        return $id === false ? null : (int)$id;
    }

    private function register(int $tenant, string $kind, int $source, int $target, int $actor): void
    {
        $this->pdo->prepare('INSERT INTO tenant_offer_resources(resource_kind,resource_id,owner_tenant_id) VALUES(?,?,?)')->execute([$kind,$target,$tenant]);
        $this->pdo->prepare('INSERT INTO tenant_start_value_copies(tenant_id,kind,source_id,target_id,created_by) VALUES(?,?,?,?,?)')->execute([$tenant,$kind,$source,$target,$actor]);
    }

    private function insertRow(string $table, array $row): int
    {
        // DatabaseSchema::columns() returns array<string,true>: copy only columns present in the target schema.
        $row = array_intersect_key($row,DatabaseSchema::columns($this->pdo,$table));
        if (!$row) throw new DomainException('Zieltabelle '.$table.' ist nicht lesbar.');
        $keys = array_keys($row);
        $this->pdo->prepare('INSERT INTO `'.$table.'` (`'.implode('`,`',$keys).'`) VALUES ('.implode(',',array_fill(0,count($keys),'?')).')')->execute(array_values($row));
        // AuditedPDO writes its own audit row after the insert; take the id of this table's insert.
        $id = $this->pdo instanceof \App\Core\AuditedPDO && $this->pdo->auditEnabled() ? $this->pdo->lastInsertIdForTable($table) : $this->pdo->lastInsertId();
        if ($id === false || (int)$id < 1) throw new DomainException('Neue Zeile in '.$table.' nicht ermittelbar.');
        return (int)$id;
    }

    /** @return array{0:int,1:int} */
    private function warehouseCounts(TenantBaseValues $base, int $tenant, bool $lock): array
    {
        if (!$this->hasTable('tenant_warehouse_catalogs')) return [0,0];
        $from = $base->get('warehouse_catalog',$lock);
        if ($from === null) return [0,0];
        $own = $this->warehouseValues($tenant,$lock) ?? [];
        $total = 0;$done = 0;
        foreach (self::WAREHOUSE_KEYS as $key) {
            if (self::emptyValue($from[$key] ?? '')) continue;
            $total++;
            if (!self::emptyValue($own[$key] ?? '')) $done++;
        }
        return [$done,$total];
    }

    private function designValues(int $scope, bool $lock): array
    {
        $s = $this->pdo->prepare('SELECT values_json FROM tenant_design_parameter_profiles WHERE scope_id=?'.($lock?' FOR UPDATE':''));
        $s->execute([$scope]);
        $raw = $s->fetchColumn();
        if ($raw === false) return [];
        $values = json_decode((string)$raw,true,512,JSON_THROW_ON_ERROR);
        if (!is_array($values)) throw new DomainException('Ungültiges Designprofil.');
        return $values;
    }

    private function warehouseValues(int $tenant, bool $lock): ?array
    {
        $s = $this->pdo->prepare('SELECT values_json FROM tenant_warehouse_catalogs WHERE tenant_id=?'.($lock?' FOR UPDATE':''));
        $s->execute([$tenant]);
        $raw = $s->fetchColumn();
        if ($raw === false) return null;
        $values = json_decode((string)$raw,true,16,JSON_THROW_ON_ERROR);
        if (!is_array($values)) throw new DomainException('Ungültiger Lagerlogistik-Katalog.');
        return $values;
    }

    private function introStored(int $tenant, bool $lock): bool
    {
        $s = $this->pdo->prepare('SELECT 1 FROM tenant_cooperation_intro_settings WHERE tenant_id=?'.($lock?' FOR UPDATE':''));
        $s->execute([$tenant]);
        return (bool)$s->fetchColumn();
    }

    private function hasTable(string $table): bool
    {
        return DatabaseSchema::tableExists($this->pdo,$table);
    }

    private function audit(int $actor, int $tenant, string $reason, array $before, array $copied): void
    {
        $this->pdo->prepare("INSERT INTO tenant_area_release_audit(tenant_id,area,actor_id,action,reason,before_json,after_json) VALUES(?,'startvalues',?,'start',?,?,?)")
            ->execute([$tenant,$actor,$reason,json_encode($before,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),json_encode(['copied'=>$copied],JSON_THROW_ON_ERROR)]);
    }
}
