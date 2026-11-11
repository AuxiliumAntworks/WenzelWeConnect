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

    public function contactDefaultsReady(): bool { return DatabaseSchema::cachedHasColumn($this->pdo,'offer_templates','pdf_contact_defaults_json'); }

    public function salesMailReady(): bool { return DatabaseSchema::cachedHasColumn($this->pdo,'offer_templates','pdf_sales_order_mail_default') && DatabaseSchema::cachedHasColumn($this->pdo,'offer_templates','pdf_sales_order_mail_position'); }

    public function contactsReady(): bool { return DatabaseSchema::cachedHasColumn($this->pdo,'offer_templates','pdf_contact_blocks_mode'); }

    public function introReady(): bool { return DatabaseSchema::cachedHasColumn($this->pdo,'offer_templates','pdf_intro_layout_json'); }

    public function introContentReady(): bool { return DatabaseSchema::cachedHasColumn($this->pdo,'offer_templates','pdf_intro_content'); }

    public function coverReady(): bool { return DatabaseSchema::cachedHasColumn($this->pdo,'offer_templates','pdf_cover_layout_json'); }

    public function companyReady(): bool { return DatabaseSchema::cachedHasColumn($this->pdo,'offer_templates','pdf_company_section_enabled'); }

    public function interleafReady(): bool { return DatabaseSchema::cachedHasColumn($this->pdo,'offer_templates',OfferPdfInterleafLayout::COLUMN); }

    public static function revision(array $row): string
    {
        $values=[(int)$row['id'],$row['pdf_cover_intro_mode']??null];
        if (($row['pdf_cover_layout_json']??null)!==null) $values[]=$row['pdf_cover_layout_json'];
        if (($row['pdf_intro_layout_json']??null)!==null) $values[]=['intro'=>$row['pdf_intro_layout_json']];
        if (($row['pdf_intro_content']??null)!==null) $values[]=['intro_content'=>$row['pdf_intro_content']];
        if (($row['pdf_company_section_enabled']??null)!==null) $values[]=['company'=>(int)$row['pdf_company_section_enabled']];
        if (($row['pdf_contact_blocks_mode']??null)!==null) $values[]=['contacts'=>$row['pdf_contact_blocks_mode']];
        if (($row['pdf_sales_order_mail_default']??null)!==null) $values[]=['sales_mail'=>(int)$row['pdf_sales_order_mail_default']];
        if (($row['pdf_sales_order_mail_position']??null)!==null) $values[]=['sales_mail_position'=>$row['pdf_sales_order_mail_position']];
        if (($row['pdf_contact_defaults_json']??null)!==null) $values[]=['contact_defaults'=>$row['pdf_contact_defaults_json']];
        if (($row[OfferPdfInterleafLayout::COLUMN]??null)!==null) $values[]=['interleaf_title_size'=>number_format((float)$row[OfferPdfInterleafLayout::COLUMN],1,'.','')];
        return hash('sha256',json_encode($values,JSON_THROW_ON_ERROR));
    }

    /**
     * Templates of the selected tenant. Decision T2 (06.11.2026): a sysadmin sees the tenant's own templates as well;
     * for the legacy owner the previous rule applies (templates owned by another tenant stay hidden).
     */
    public function rows(int $actor,int $tenant): array
    {
        $global=$this->authorize($actor,$tenant);
        $q=$this->pdo->prepare("SELECT t.id,t.name,t.is_active,t.pdf_layout_key,t.pdf_cover_intro_mode,".($this->contactDefaultsReady()?'t.pdf_contact_defaults_json':'NULL AS pdf_contact_defaults_json').",".($this->salesMailReady()?'t.pdf_sales_order_mail_default,t.pdf_sales_order_mail_position':'NULL AS pdf_sales_order_mail_default,NULL AS pdf_sales_order_mail_position').",".($this->coverReady()?'t.pdf_cover_layout_json':'NULL AS pdf_cover_layout_json').",".($this->introReady()?'t.pdf_intro_layout_json':'NULL AS pdf_intro_layout_json').",".($this->introContentReady()?'t.pdf_intro_content':'NULL AS pdf_intro_content').",".($this->contactsReady()?'t.pdf_contact_blocks_mode':'NULL AS pdf_contact_blocks_mode').",".($this->companyReady()?'t.pdf_company_section_enabled':'NULL AS pdf_company_section_enabled').",".($this->interleafReady()?'t.'.OfferPdfInterleafLayout::COLUMN:'NULL AS '.OfferPdfInterleafLayout::COLUMN).",r.owner_tenant_id,a.name owner_name FROM offer_templates t LEFT JOIN tenant_offer_resources r ON r.resource_kind='template' AND r.resource_id=t.id LEFT JOIN app_tenants a ON a.id=r.owner_tenant_id WHERE t.pdf_layout_key IS NOT NULL".($global?($tenant===\App\Tenancy\TenantLegacyOwner::id($this->pdo)?\App\Tenancy\LegacyOfferResourceFilter::condition($this->pdo,'template','t'):' AND r.owner_tenant_id='.(int)$tenant):' AND r.owner_tenant_id=?')." ORDER BY t.is_default DESC,t.id");
        $q->execute($global?[]:[$tenant]);return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public function save(int $actor,int $tenant,int $id,string $mode,string $revision, ?int $blockId=null, ?array $cover=null, ?array $intro=null, ?int $company=null, ?string $contacts=null, ?int $salesMail=null, ?string $salesPosition=null, ?array $contactDefaults=null, ?string $introContent=null, ?float $interleafTitleSize=null): array
    {
        if($interleafTitleSize!==null && !$this->interleafReady())throw new DomainException('Migration 498_offer_pdf_interleaf_title_size.sql erforderlich.');
        if($interleafTitleSize!==null && (!is_finite($interleafTitleSize) || round($interleafTitleSize,1)!==$interleafTitleSize || $interleafTitleSize<OfferPdfInterleafLayout::MIN_TITLE_SIZE || $interleafTitleSize>OfferPdfInterleafLayout::MAX_TITLE_SIZE))
            throw new \InvalidArgumentException('Bitte eine Schriftgröße zwischen 12 und 72 pt angeben.');
        if(!array_key_exists($mode,OfferPdfTemplateLayout::OPTIONS))throw new \InvalidArgumentException('Bitte eine gültige Darstellung wählen.');
        $defaultsJson=$contactDefaults===null?null:json_encode(OfferContactPdfDefaults::values($contactDefaults),JSON_THROW_ON_ERROR);
        if($contactDefaults!==null && !$this->contactDefaultsReady()) throw new DomainException('Migration 433_offer_contact_pdf_defaults.sql erforderlich.');
        if($salesPosition!==null && !array_key_exists($salesPosition,OfferSalesOrderMailService::POSITIONS)) throw new \InvalidArgumentException('Ungültige Auftragsmail-Position.');
        if($salesPosition!==null && !$this->salesMailReady()) throw new DomainException('Migration 432_offer_sales_order_mail_default.sql erforderlich.');
        if($salesMail!==null && !in_array($salesMail,[0,1],true)) throw new \InvalidArgumentException('Ungültige Auftragsmail-Vorauswahl.');
        if($salesMail!==null && !$this->salesMailReady()) throw new DomainException('Migration 432_offer_sales_order_mail_default.sql erforderlich.');
        if($contacts!==null) { OfferPdfContactVisibility::mode(['pdf_contact_blocks_mode'=>$contacts]); if(!$this->contactsReady()) throw new DomainException('Migration 429_offer_pdf_contact_visibility.sql erforderlich.'); }
        if($cover!==null && array_diff(['layout',...array_keys(OfferPdfCoverLayout::FIELDS)],array_keys($cover))) throw new \InvalidArgumentException('Bitte alle Deckblattwerte übermitteln.');
        if($intro!==null && array_diff(['layout','text_gap_mm'],array_keys($intro))) throw new \InvalidArgumentException('Bitte alle Einleitungswerte übermitteln.');
        $introJson=$intro===null?null:json_encode(OfferPdfIntroLayout::values($intro),JSON_THROW_ON_ERROR);
        if($intro!==null&&!$this->introReady())throw new \DomainException('Migration 420_offer_intro_layout_validity.sql erforderlich.');
        if($introContent!==null && !$this->introContentReady())throw new DomainException('Migration 435_offer_pdf_intro_content.sql erforderlich.');
        if($introContent!==null && strlen($introContent)>1000000)throw new \InvalidArgumentException('Der Einleitungstext ist zu lang.');
        $coverJson=$cover===null?null:json_encode(OfferPdfCoverLayout::values($cover),JSON_THROW_ON_ERROR);
        if ($cover!==null && !$this->coverReady()) throw new \DomainException('Migration 419_offer_cover_position_layout.sql erforderlich.');
        if($company!==null&&!in_array($company,[0,1],true))throw new \InvalidArgumentException('Ungültige Unternehmensabschnitt-Einstellung.');
        if($company!==null&&!$this->companyReady())throw new \DomainException('Migration 428_daily_offer_company_section.sql erforderlich.');
        $this->pdo->beginTransaction();
        try{
            $global=$this->authorize($actor,$tenant,true);
            if($blockId!==null){$q=$this->pdo->prepare('SELECT * FROM offer_blocks WHERE id=? FOR UPDATE');$q->execute([$blockId]);$block=$q->fetch(PDO::FETCH_ASSOC)?:null;if(!OfferBlockPdfTemplatePanel::supports($block))throw new DomainException('Baustein mit PDF-Vorlageneinstellungen nicht gefunden.');if($introContent!==null && !OfferPdfDocumentService::isIntroBlock($block))throw new DomainException('Einleitungstext nur im Einleitungsbaustein pflegbar.');if($interleafTitleSize!==null && !OfferBlockEditorRegistry::isInterleaf($block))throw new DomainException('Die Zwischenblatt-Einstellung ist nur im Zwischenblatt-Baustein pflegbar.');}
            elseif($introContent!==null)throw new DomainException('Einleitungsbaustein erforderlich.');
            elseif($interleafTitleSize!==null)throw new DomainException('Zwischenblatt-Baustein erforderlich.');
            $q=$this->pdo->prepare('SELECT id,pdf_layout_key,pdf_cover_intro_mode'.($this->contactDefaultsReady()?',pdf_contact_defaults_json':'').($this->salesMailReady()?',pdf_sales_order_mail_default,pdf_sales_order_mail_position':'').($this->coverReady()?',pdf_cover_layout_json':'').($this->introReady()?',pdf_intro_layout_json':'').($this->introContentReady()?',pdf_intro_content':'').($this->contactsReady()?',pdf_contact_blocks_mode':'').($this->companyReady()?',pdf_company_section_enabled':'').($this->interleafReady()?','.OfferPdfInterleafLayout::COLUMN:'').' FROM offer_templates WHERE id=? AND pdf_layout_key IS NOT NULL FOR UPDATE');$q->execute([$id]);$before=$q->fetch(PDO::FETCH_ASSOC);
            if(!$before)throw new DomainException('PDF-Vorlage nicht gefunden.');
            if(($before['pdf_layout_key']??null)!=='annual' && array_key_exists('customer_logo_gap_mm',$cover??[]))throw new \InvalidArgumentException('Der Kundenlogo-Abstand gilt nur für die Jahresofferte.');
            if(($before['pdf_layout_key']??null)!=='annual' && ($cover['section_style']??'legacy')!=='legacy')throw new \InvalidArgumentException('Die Deckblattgliederung gilt nur für die Jahresofferte.');
            if(($before['pdf_layout_key']??null)!=='annual' && array_intersect(OfferPdfCoverArrangement::KEYS,array_keys($cover??[])))throw new \InvalidArgumentException('Die abweichende Deckblattanordnung gilt nur für die Jahresofferte.');
            if(($before['pdf_layout_key']??null)!=='daily' && ($cover['validity_display']??'legacy')!=='legacy')throw new \InvalidArgumentException('Die Gültigkeitszeile gilt nur für die Tagespreisofferte.');
            if(($before['pdf_layout_key']??null)!=='daily' && ($cover['title_presentation']??'legacy')!=='legacy')throw new \InvalidArgumentException('Die Titelausrichtung gilt nur für die Tagespreisofferte.');
            if (($before['pdf_layout_key']??null)!=='daily' && ($cover['metadata_line_style']??'legacy')!=='legacy') throw new \InvalidArgumentException('Die Kundendaten-Linienzuordnung gilt nur für die Tagespreisofferte.');
            if(($before['pdf_layout_key']??null)!=='daily' && ($cover['colli_layout']??'legacy')!=='legacy')throw new \InvalidArgumentException('Die kompakte Colliaufstellung gilt nur für die Tagespreisofferte.');
            if(($cover['repeat_heading_pages']??null)==='all_pages'
                && ($before['pdf_layout_key']??null)!=='annual'
                && !(($before['pdf_layout_key']??null)==='daily' && ($cover['layout']??null)==='heading_top'))
                throw new \InvalidArgumentException('Die Wiederholung gilt nur für die Jahresofferte oder die Tagespreisofferte mit Angebot und Nummer oben.');
            if(!$global){$q=$this->pdo->prepare("SELECT owner_tenant_id FROM tenant_offer_resources WHERE resource_kind='template' AND resource_id=? FOR UPDATE");$q->execute([$id]);if((int)$q->fetchColumn()!==$tenant)throw new DomainException('Nur eigene PDF-Vorlagen können hier geändert werden.');}
            if(!hash_equals(self::revision($before),$revision))throw new PermissionConflict('Die PDF-Vorlage wurde inzwischen geändert. Bitte den aktuellen Stand neu laden.');
            if ($coverJson===null) $coverJson=$before['pdf_cover_layout_json']??null;
            elseif ($cover!==null) {
                // An already-open geometry form must not erase newly stored typography.
                $previous=OfferPdfCoverLayout::values($before['pdf_cover_layout_json']??null);
                foreach([...array_keys(OfferPdfCoverLayout::OPTIONAL_FIELDS),...OfferPdfCoverLayout::TYPOGRAPHY_KEYS,...OfferPdfCoverCompany::KEYS,...OfferPdfCoverArrangement::KEYS,'colli_layout'] as $key) if(!array_key_exists($key,$cover)&&array_key_exists($key,$previous)) $cover[$key]=$previous[$key];
                if(!array_key_exists('repeat_heading_pages',$cover)&&array_key_exists('repeat_heading_pages',$previous)) $cover['repeat_heading_pages']=$previous['repeat_heading_pages'];
                if(($before['pdf_layout_key']??null)==='daily' && ($cover['repeat_heading_pages']??null)==='all_pages' && ($cover['layout']??null)!=='heading_top')
                    throw new \InvalidArgumentException('Die Wiederholung der Tagespreisofferte erfordert „Angebot und Nummer oben“.');
                $coverJson=json_encode(OfferPdfCoverLayout::values($cover),JSON_THROW_ON_ERROR);
            }
            if ($introJson===null) $introJson=$before['pdf_intro_layout_json']??null;
            elseif ($intro!==null) {
                $previous=OfferPdfIntroLayout::values($before['pdf_intro_layout_json']??null);
                foreach(['contact_layout','contact_link_color','title_display','text_divider','sales_contact_display','payment_terms_position'] as $key)if(!array_key_exists($key,$intro))$intro[$key]=$previous[$key];
                $introJson=json_encode(OfferPdfIntroLayout::values($intro),JSON_THROW_ON_ERROR);
            }
            if (($before['pdf_layout_key']??null)!=='annual' && OfferPdfIntroLayout::values($introJson)['contact_layout']!=='inline')
                throw new \InvalidArgumentException('Die gruppierte Kontaktanordnung gilt nur für die Jahresofferte.');
            $introValues=OfferPdfIntroLayout::values($introJson);
            if (($before['pdf_layout_key']??null)!=='annual' && ($introValues['sales_contact_display']!=='show'||$introValues['title_display']!=='show'||$introValues['text_divider']!=='none'||$introValues['payment_terms_position']!=='none'))
                throw new \InvalidArgumentException('Titelanzeige, Kundenbetreuer, Trennlinie und Zahlungsbedingungen der Einleitung gelten nur für die Jahresofferte.');
            $introContent ??= $before['pdf_intro_content']??null;
            $company ??= isset($before['pdf_company_section_enabled'])?(int)$before['pdf_company_section_enabled']:null;
            // Forms opened before a label field existed preserve its stored value.
            if ($contactDefaults!==null) {
                $previousDefaults=OfferContactPdfDefaults::values($before['pdf_contact_defaults_json']??null);
                foreach (['processor_label','cover_processor_label'] as $labelKey) {
                    if (!array_key_exists($labelKey,$contactDefaults) && array_key_exists($labelKey,$previousDefaults)) {
                        $contactDefaults[$labelKey]=$previousDefaults[$labelKey];
                    }
                }
                $defaultsJson=json_encode(OfferContactPdfDefaults::values($contactDefaults),JSON_THROW_ON_ERROR);
            }
            $defaultsJson ??= $before['pdf_contact_defaults_json']??null;
            $salesPosition ??= $before['pdf_sales_order_mail_position']??null;
            $salesMail ??= isset($before['pdf_sales_order_mail_default'])?(int)$before['pdf_sales_order_mail_default']:null;
            if($contacts===null) $contacts=$before['pdf_contact_blocks_mode']??null;
            $interleafBefore=isset($before[OfferPdfInterleafLayout::COLUMN])?number_format((float)$before[OfferPdfInterleafLayout::COLUMN],1,'.',''):null;
            $interleafAfter=$interleafTitleSize===null?$interleafBefore:number_format($interleafTitleSize,1,'.','');
            if($interleafBefore!==$interleafAfter || ($before['pdf_contact_defaults_json']??null)!==$defaultsJson || ($before['pdf_intro_content']??null)!==$introContent || ($before['pdf_sales_order_mail_position']??null)!==$salesPosition || (isset($before['pdf_sales_order_mail_default'])?(int)$before['pdf_sales_order_mail_default']:null)!==$salesMail || (isset($before['pdf_company_section_enabled'])?(int)$before['pdf_company_section_enabled']:null)!==$company || ($before['pdf_cover_intro_mode']??null)!==$mode || ($before['pdf_cover_layout_json']??null)!==$coverJson || ($before['pdf_intro_layout_json']??null)!==$introJson || ($before['pdf_contact_blocks_mode']??null)!==$contacts){
                $sql='UPDATE offer_templates SET pdf_cover_intro_mode=?';$args=[$mode];
                if($this->coverReady()){$sql.=',pdf_cover_layout_json=?';$args[]=$coverJson;}
                if($this->introReady()){$sql.=',pdf_intro_layout_json=?';$args[]=$introJson;}
                if($this->introContentReady()){$sql.=',pdf_intro_content=?';$args[]=$introContent;}
                if($this->contactsReady()){$sql.=',pdf_contact_blocks_mode=?';$args[]=$contacts;}
                if($this->companyReady()){$sql.=',pdf_company_section_enabled=?';$args[]=$company;}
                if($this->contactDefaultsReady()){$sql.=',pdf_contact_defaults_json=?';$args[]=$defaultsJson;}
                if($this->salesMailReady()){$sql.=',pdf_sales_order_mail_default=?,pdf_sales_order_mail_position=?';$args[]=$salesMail;$args[]=$salesPosition;}
                if($this->interleafReady()){$sql.=','.OfferPdfInterleafLayout::COLUMN.'=?';$args[]=$interleafAfter;}
                $args[]=$id;$this->pdo->prepare($sql.',updated_at=NOW() WHERE id=?')->execute($args);
                $data=json_encode(['contact_defaults_before'=>$before['pdf_contact_defaults_json']??null,'contact_defaults_after'=>$defaultsJson,'before'=>$before['pdf_cover_intro_mode'],'after'=>$mode,'cover_before'=>$before['pdf_cover_layout_json']??null,'cover_after'=>$coverJson,'intro_before'=>$before['pdf_intro_layout_json']??null,'intro_after'=>$introJson,'intro_content_before_hash'=>isset($before['pdf_intro_content'])?hash('sha256',$before['pdf_intro_content']):null,'intro_content_after_hash'=>$introContent!==null?hash('sha256',$introContent):null,'contacts_before'=>$before['pdf_contact_blocks_mode']??null,'contacts_after'=>$contacts,'company_before'=>$before['pdf_company_section_enabled']??null,'company_after'=>$company,'sales_position_before'=>$before['pdf_sales_order_mail_position']??null,'sales_position_after'=>$salesPosition,'sales_mail_before'=>$before['pdf_sales_order_mail_default']??null,'sales_mail_after'=>$salesMail,'interleaf_title_size_before'=>$interleafBefore,'interleaf_title_size_after'=>$interleafAfter,'tenant_id'=>$tenant],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
                $this->pdo->prepare('INSERT INTO audit_logs(user_id,event_type,entity_type,entity_id,new_data,created_at) VALUES(?,?,?,?,?,NOW())')->execute([$actor,'settings.pdf_template.changed','offer_templates',(string)$id,$data]);
            }
            $this->pdo->commit();
            return ['pdf_contact_defaults_json'=>$defaultsJson,'pdf_sales_order_mail_position'=>$salesPosition,'pdf_sales_order_mail_default'=>$salesMail,'id'=>$id,'pdf_cover_intro_mode'=>$mode,'pdf_cover_layout_json'=>$coverJson,'pdf_intro_layout_json'=>$introJson,'pdf_intro_content'=>$introContent,'pdf_contact_blocks_mode'=>$contacts,'pdf_company_section_enabled'=>$company,OfferPdfInterleafLayout::COLUMN=>$interleafAfter];
        }catch(\Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
}
