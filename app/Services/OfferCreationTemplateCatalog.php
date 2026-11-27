<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use App\Core\Env;
use DomainException;
use PDO;

/** PDF template choice in the existing offers.template_id field. No block presets. */
final class OfferCreationTemplateCatalog
{
    public const LABELS = ['annual'=>'Jahresofferte', 'daily'=>'Tagespreisofferte'];

    public static function enabled(PDO $pdo): bool
    {
        // Migration 414 activates the corrected, content-neutral choice. The superseded
        // OFFER_CREATION_TEMPLATES flag never enables block preset application again.
        return Env::get('OFFER_PDF_TEMPLATES', '1') === '1'
            && DatabaseSchema::hasColumn($pdo,'offer_templates','pdf_layout_key')
            && DatabaseSchema::tableExists($pdo,'offer_pdf_template_events')
            // Decision T2: several tenants may own an annual/daily template; both layout keys must exist.
            && (int)$pdo->query("SELECT COUNT(DISTINCT pdf_layout_key) FROM offer_templates WHERE pdf_layout_key IN ('annual','daily')")->fetchColumn() === 2;
    }

    public static function choices(PDO $pdo, ?int $tenant=null, int $current=0): array
    {
        // Decision T2: one annual and one daily template per context (own copy preferred); the current template of an
        // existing offer stays selectable as before.
        $rows=\App\Tenancy\TenantPdfTemplates::rows($pdo,$tenant,'t.name,t.is_active');
        if($current>0&&!in_array($current,array_map(static fn(array $row):int=>(int)$row['id'],$rows),true)){
            $s=$pdo->prepare('SELECT id,name,pdf_layout_key,is_active FROM offer_templates WHERE id=?');$s->execute([$current]);$extra=$s->fetchAll(PDO::FETCH_ASSOC);
            if($tenant!==null)$extra=(new \App\Tenancy\TenantOfferResources($pdo))->filter($tenant,'template',$extra);
            $rows=array_merge($rows,$extra);
        }
        return array_map(static fn(array $row):array=>$row+['label'=>self::LABELS[$row['pdf_layout_key']??'']??$row['name']],$rows);
    }

    public static function selection(PDO $pdo,int $id,?int $tenant): array
    {
        if(!$pdo->inTransaction())throw new \LogicException('Transaktion erforderlich.');
        // Previous path: a template owned by another tenant is not selectable (decision T2).
        $s=$pdo->prepare("SELECT * FROM offer_templates WHERE id=? AND pdf_layout_key IN ('annual','daily') AND is_active=1".($tenant===null?\App\Tenancy\LegacyOfferResourceFilter::condition($pdo,'template','offer_templates'):'')." FOR UPDATE");
        $s->execute([$id]);$template=$s->fetch(PDO::FETCH_ASSOC);
        if(!$template)throw new DomainException('Bitte eine PDF-Vorlage auswählen: Jahresofferte oder Tagespreisofferte.');
        if($tenant!==null)(new \App\Tenancy\TenantOfferResources($pdo))->require($tenant,'template',$id);
        return $template;
    }

    /** Migration 413 remains additive; its unused NULL column must not invalidate old approvals. */
    public static function snapshotOffer(array $offer): array
    {
        if(empty($offer[OfferServiceSections::KEY]))unset($offer[OfferServiceSections::KEY]);
        if(($offer['valid_from']??null)===null)unset($offer['valid_from']);
        if(empty($offer['creation_template_id']))unset($offer['creation_template_id']);
        // Migration 495: unchanged defaults keep fingerprints of forms opened before the migration valid.
        if(array_key_exists('payment_override_mode',$offer)&&(string)$offer['payment_override_mode']==='customer'
            &&($offer['payment_override_net_days']??null)===null&&($offer['payment_override_invoice_cycle']??null)===null&&($offer['payment_override_tiers_json']??null)===null){
            unset($offer['payment_override_mode'],$offer['payment_override_net_days'],$offer['payment_override_invoice_cycle'],$offer['payment_override_tiers_json']);
        }
        // Migration 549: dasselbe für den Zusatztext.
        if(OfferPaymentNoteOverride::isDefault($offer))unset($offer['payment_note_mode'],$offer['payment_note_text']);
        return $offer;
    }
}
