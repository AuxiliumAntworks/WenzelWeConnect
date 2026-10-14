<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\SysadminAccess;
use App\Core\DatabaseSchema;
use App\Tenancy\PermissionConflict;
use DomainException;
use PDO;

/** Template presentation administration with current account, owner and role checks. */
final class OfferPdfTemplateSettings
{
    public function __construct(private readonly PDO $pdo) {}
    public function ready(): bool { return DatabaseSchema::cachedHasColumn($this->pdo,'offer_templates','pdf_cover_intro_mode'); }

    public function authorize(int $actor, int $tenant, bool $lock=false): bool
    {
        $suffix=$lock?' FOR UPDATE':'';
        if($lock&&!$this->pdo->inTransaction())throw new \LogicException('Transaktion erforderlich.');
        $q=$this->pdo->prepare('SELECT status FROM users WHERE id=?'.$suffix);$q->execute([$actor]);
        if($q->fetchColumn()!=='active')throw new DomainException('Aktives Benutzerkonto erforderlich.');
        if(SysadminAccess::allows($this->pdo,$actor,$lock))return true;
        $q=$this->pdo->prepare("SELECT ur.role_id FROM user_roles ur JOIN roles r ON r.id=ur.role_id LEFT JOIN role_permissions rp ON rp.role_id=r.id LEFT JOIN permissions p ON p.id=rp.permission_id WHERE ur.user_id=? AND (p.code='offers.blocks' OR LOWER(r.code)='superadmin' OR LOWER(r.name)='superadmin')".$suffix);
        $q->execute([$actor]);if(!$q->fetchColumn())throw new DomainException('Keine Berechtigung zur Vorlagenpflege.');
        $q=$this->pdo->prepare("SELECT t.id FROM app_tenants t JOIN user_tenant_memberships m ON m.tenant_id=t.id AND m.user_id=? AND m.status='active' WHERE t.id=? AND t.access_enabled=1".$suffix);
        $q->execute([$actor,$tenant]);if(!$q->fetchColumn())throw new DomainException('Kein Zugriff auf diesen Mandanten.');
        return false;
    }

    public function contactsReady(): bool { return DatabaseSchema::cachedHasColumn($this->pdo,'offer_templates','pdf_contact_blocks_mode'); }

    public function introReady(): bool { return DatabaseSchema::cachedHasColumn($this->pdo,'offer_templates','pdf_intro_layout_json'); }

    public function coverReady(): bool { return DatabaseSchema::cachedHasColumn($this->pdo,'offer_templates','pdf_cover_layout_json'); }

    public function companyReady(): bool { return DatabaseSchema::cachedHasColumn($this->pdo,'offer_templates','pdf_company_section_enabled'); }

    public static function revision(array $row): string
    {
        $values=[(int)$row['id'],$row['pdf_cover_intro_mode']??null];
        if (($row['pdf_cover_layout_json']??null)!==null) $values[]=$row['pdf_cover_layout_json'];
        if (($row['pdf_intro_layout_json']??null)!==null) $values[]=['intro'=>$row['pdf_intro_layout_json']];
        if (($row['pdf_company_section_enabled']??null)!==null) $values[]=['company'=>(int)$row['pdf_company_section_enabled']];
        if (($row['pdf_contact_blocks_mode']??null)!==null) $values[]=['contacts'=>$row['pdf_contact_blocks_mode']];
        return hash('sha256',json_encode($values,JSON_THROW_ON_ERROR));
    }

    public function rows(int $actor,int $tenant): array
    {
        $global=$this->authorize($actor,$tenant);
        $q=$this->pdo->prepare("SELECT t.id,t.name,t.is_active,t.pdf_layout_key,t.pdf_cover_intro_mode,".($this->coverReady()?'t.pdf_cover_layout_json':'NULL AS pdf_cover_layout_json').",".($this->introReady()?'t.pdf_intro_layout_json':'NULL AS pdf_intro_layout_json').",".($this->contactsReady()?'t.pdf_contact_blocks_mode':'NULL AS pdf_contact_blocks_mode').",".($this->companyReady()?'t.pdf_company_section_enabled':'NULL AS pdf_company_section_enabled').",r.owner_tenant_id,a.name owner_name FROM offer_templates t LEFT JOIN tenant_offer_resources r ON r.resource_kind='template' AND r.resource_id=t.id LEFT JOIN app_tenants a ON a.id=r.owner_tenant_id WHERE t.pdf_layout_key IS NOT NULL".($global?'':' AND r.owner_tenant_id=?')." ORDER BY t.is_default DESC,t.id");
        $q->execute($global?[]:[$tenant]);return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public function save(int $actor,int $tenant,int $id,string $mode,string $revision, ?int $blockId=null, ?array $cover=null, ?array $intro=null, ?int $company=null, ?string $contacts=null): array
    {
        if(!array_key_exists($mode,OfferPdfTemplateLayout::OPTIONS))throw new \InvalidArgumentException('Bitte eine gültige Darstellung wählen.');
        if($contacts!==null) { OfferPdfContactVisibility::mode(['pdf_contact_blocks_mode'=>$contacts]); if(!$this->contactsReady()) throw new DomainException('Migration 429_offer_pdf_contact_visibility.sql erforderlich.'); }
        if($cover!==null && array_diff(['layout',...array_keys(OfferPdfCoverLayout::FIELDS)],array_keys($cover))) throw new \InvalidArgumentException('Bitte alle Deckblattwerte übermitteln.');
        if($intro!==null && array_diff(['layout','text_gap_mm'],array_keys($intro))) throw new \InvalidArgumentException('Bitte alle Einleitungswerte übermitteln.');
        $introJson=$intro===null?null:json_encode(OfferPdfIntroLayout::values($intro),JSON_THROW_ON_ERROR);
        if($intro!==null&&!$this->introReady())throw new \DomainException('Migration 420_offer_intro_layout_validity.sql erforderlich.');
        $coverJson=$cover===null?null:json_encode(OfferPdfCoverLayout::values($cover),JSON_THROW_ON_ERROR);
        if ($cover!==null && !$this->coverReady()) throw new \DomainException('Migration 419_offer_cover_position_layout.sql erforderlich.');
        if($company!==null&&!in_array($company,[0,1],true))throw new \InvalidArgumentException('Ungültige Unternehmensabschnitt-Einstellung.');
        if($company!==null&&!$this->companyReady())throw new \DomainException('Migration 428_daily_offer_company_section.sql erforderlich.');
        $this->pdo->beginTransaction();
        try{
            $global=$this->authorize($actor,$tenant,true);
            if($blockId!==null){$q=$this->pdo->prepare('SELECT * FROM offer_blocks WHERE id=? FOR UPDATE');$q->execute([$blockId]);if(!OfferBlockPdfTemplatePanel::supports($q->fetch(PDO::FETCH_ASSOC)?:null))throw new DomainException('Baustein mit PDF-Vorlageneinstellungen nicht gefunden.');}
            $q=$this->pdo->prepare('SELECT id,pdf_layout_key,pdf_cover_intro_mode'.($this->coverReady()?',pdf_cover_layout_json':'').($this->introReady()?',pdf_intro_layout_json':'').($this->contactsReady()?',pdf_contact_blocks_mode':'').($this->companyReady()?',pdf_company_section_enabled':'').' FROM offer_templates WHERE id=? AND pdf_layout_key IS NOT NULL FOR UPDATE');$q->execute([$id]);$before=$q->fetch(PDO::FETCH_ASSOC);
            if(!$before)throw new DomainException('PDF-Vorlage nicht gefunden.');
            if(($before['pdf_layout_key']??null)!=='daily' && ($cover['title_presentation']??'legacy')!=='legacy')throw new \InvalidArgumentException('Die Titelausrichtung gilt nur für die Tagespreisofferte.');
            if(($before['pdf_layout_key']??null)!=='annual' && ($cover['repeat_heading_pages']??null)==='all_pages')throw new \InvalidArgumentException('Die Wiederholung gilt nur für die Jahresofferte.');
            if(!$global){$q=$this->pdo->prepare("SELECT owner_tenant_id FROM tenant_offer_resources WHERE resource_kind='template' AND resource_id=? FOR UPDATE");$q->execute([$id]);if((int)$q->fetchColumn()!==$tenant)throw new DomainException('Nur eigene PDF-Vorlagen können hier geändert werden.');}
            if(!hash_equals(self::revision($before),$revision))throw new PermissionConflict('Die PDF-Vorlage wurde inzwischen geändert. Bitte den aktuellen Stand neu laden.');
            if ($coverJson===null) $coverJson=$before['pdf_cover_layout_json']??null;
            elseif ($cover!==null) {
                // An already-open geometry form must not erase newly stored typography.
                $previous=OfferPdfCoverLayout::values($before['pdf_cover_layout_json']??null);
                foreach([...OfferPdfCoverLayout::TYPOGRAPHY_KEYS,...OfferPdfCoverCompany::KEYS] as $key) if(!array_key_exists($key,$cover)&&array_key_exists($key,$previous)) $cover[$key]=$previous[$key];
                if(!array_key_exists('repeat_heading_pages',$cover)&&array_key_exists('repeat_heading_pages',$previous)) $cover['repeat_heading_pages']=$previous['repeat_heading_pages'];
                $coverJson=json_encode(OfferPdfCoverLayout::values($cover),JSON_THROW_ON_ERROR);
            }
            if ($introJson===null) $introJson=$before['pdf_intro_layout_json']??null;
            $company ??= isset($before['pdf_company_section_enabled'])?(int)$before['pdf_company_section_enabled']:null;
            if($contacts===null) $contacts=$before['pdf_contact_blocks_mode']??null;
            if((isset($before['pdf_company_section_enabled'])?(int)$before['pdf_company_section_enabled']:null)!==$company || ($before['pdf_cover_intro_mode']??null)!==$mode || ($before['pdf_cover_layout_json']??null)!==$coverJson || ($before['pdf_intro_layout_json']??null)!==$introJson || ($before['pdf_contact_blocks_mode']??null)!==$contacts){
                $sql='UPDATE offer_templates SET pdf_cover_intro_mode=?';$args=[$mode];
                if($this->coverReady()){$sql.=',pdf_cover_layout_json=?';$args[]=$coverJson;}
                if($this->introReady()){$sql.=',pdf_intro_layout_json=?';$args[]=$introJson;}
                if($this->contactsReady()){$sql.=',pdf_contact_blocks_mode=?';$args[]=$contacts;}
                if($this->companyReady()){$sql.=',pdf_company_section_enabled=?';$args[]=$company;}
                $args[]=$id;$this->pdo->prepare($sql.',updated_at=NOW() WHERE id=?')->execute($args);
                $data=json_encode(['before'=>$before['pdf_cover_intro_mode'],'after'=>$mode,'cover_before'=>$before['pdf_cover_layout_json']??null,'cover_after'=>$coverJson,'intro_before'=>$before['pdf_intro_layout_json']??null,'intro_after'=>$introJson,'contacts_before'=>$before['pdf_contact_blocks_mode']??null,'contacts_after'=>$contacts,'company_before'=>$before['pdf_company_section_enabled']??null,'company_after'=>$company,'tenant_id'=>$tenant],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
                $this->pdo->prepare('INSERT INTO audit_logs(user_id,event_type,entity_type,entity_id,new_data,created_at) VALUES(?,?,?,?,?,NOW())')->execute([$actor,'settings.pdf_template.changed','offer_templates',(string)$id,$data]);
            }
            $this->pdo->commit();
            return ['id'=>$id,'pdf_cover_intro_mode'=>$mode,'pdf_cover_layout_json'=>$coverJson,'pdf_intro_layout_json'=>$introJson,'pdf_contact_blocks_mode'=>$contacts,'pdf_company_section_enabled'=>$company];
        }catch(\Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
}
