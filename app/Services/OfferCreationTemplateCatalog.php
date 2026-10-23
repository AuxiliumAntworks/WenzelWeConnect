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
            && (int)$pdo->query("SELECT COUNT(*) FROM offer_templates WHERE pdf_layout_key IN ('annual','daily')")->fetchColumn() === 2;
    }

    public static function choices(PDO $pdo, ?int $tenant=null, int $current=0): array
    {
        $s=$pdo->prepare("SELECT id,name,pdf_layout_key,is_active FROM offer_templates WHERE pdf_layout_key IN ('annual','daily') OR id=? ORDER BY FIELD(pdf_layout_key,'annual','daily'),id");
        $s->execute([$current]);$rows=$s->fetchAll(PDO::FETCH_ASSOC);
        if($tenant!==null)$rows=(new \App\Tenancy\TenantOfferResources($pdo))->filter($tenant,'template',$rows);
        return array_map(static fn(array $row):array=>$row+['label'=>self::LABELS[$row['pdf_layout_key']??'']??$row['name']],$rows);
    }

    public static function selection(PDO $pdo,int $id,?int $tenant): array
    {
        if(!$pdo->inTransaction())throw new \LogicException('Transaktion erforderlich.');
        $s=$pdo->prepare("SELECT * FROM offer_templates WHERE id=? AND pdf_layout_key IN ('annual','daily') AND is_active=1 FOR UPDATE");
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
        return $offer;
    }
}
