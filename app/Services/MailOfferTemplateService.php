<?php
declare(strict_types=1);
namespace App\Services;

use PDO;

/** Complete block-set templates; document/layout templates are a separate catalogue. */
final class MailOfferTemplateService
{
    /** @param int|null $tenant Versandmandant; null = bisheriger Weg (Bestandsmandant). Vorlagenfreigabe 26.11.2026. */
    public static function catalog(PDO $pdo,?int $tenant=null): array
    {
        $templates=[];
        $rows=$pdo->query('SELECT * FROM offer_block_template_sets WHERE is_active=1 ORDER BY sort_order,name,id')->fetchAll(PDO::FETCH_ASSOC);
        // null: bisheriger Weg ohne Mandanten-Angebotsmodus → Bestandsmandant (currentTenant).
        $rows=OfferBlockTemplateTenantRelease::filter($pdo,$rows,$tenant);
        foreach($rows as $row){
            $row['blocks']=[];$row['available']=true;$templates[(int)$row['id']]=$row;
        }
        if(!$templates)return [];
        $items=$pdo->query('SELECT i.template_id,b.* FROM offer_block_template_items i LEFT JOIN offer_blocks b ON b.id=i.block_id ORDER BY i.sort_order,b.id');
        foreach($items->fetchAll(PDO::FETCH_ASSOC) as $block){
            $id=(int)$block['template_id'];unset($block['template_id']);
            if(!isset($templates[$id]))continue;
            if(empty($block['id'])||empty($block['is_active'])||!empty($block['deleted_at']))$templates[$id]['available']=false;
            $templates[$id]['blocks'][]=$block;
        }
        foreach($templates as &$row){
            if(!$row['blocks'])$row['available']=false;
            $row['fingerprint']=hash('sha256',json_encode($row['blocks'],JSON_THROW_ON_ERROR));
        }unset($row);
        return $templates;
    }

    public static function selected(PDO $pdo,array $review,?int $tenant=null): array
    {
        $template=self::catalog($pdo,$tenant)[(int)($review['block_template_id']??0)]??null;
        if(!$template||!$template['available'])throw new \InvalidArgumentException('Bitte eine vollständige aktive Angebotsvorlage auf der Prüfseite auswählen.');
        if(($review['template_fingerprint']??'')!==$template['fingerprint'])throw new \InvalidArgumentException('Die Angebotsvorlage wurde inzwischen geändert. Bitte auf der Prüfseite erneut bestätigen.');
        return $template;
    }
}
