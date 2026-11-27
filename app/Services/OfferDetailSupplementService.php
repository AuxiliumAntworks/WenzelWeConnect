<?php
namespace App\Services;
use PDO;
use Throwable;

final class OfferDetailSupplementService
{
    /** @param int|null $tenant Mandant des Angebots; null = aktueller Arbeitsmandant (Vorlagenfreigabe 26.11.2026). */
    public static function data(PDO $pdo, array $o, ?int $tenant = null): array {
    $offerDocumentCount=0;
    if(\App\Core\DatabaseSchema::cachedTableExists($pdo,'offer_documents')){
        try{$documentCountStmt=$pdo->prepare('SELECT COUNT(*) FROM offer_documents WHERE offer_id=:offer_id');$documentCountStmt->execute([':offer_id'=>(int)$o['id']]);$offerDocumentCount=(int)$documentCountStmt->fetchColumn();}catch(Throwable){}
    }
        try {
                $tpls=$pdo->query('SELECT t.*, (SELECT COUNT(*) FROM offer_block_template_items i WHERE i.template_id=t.id) AS item_count FROM offer_block_template_sets t WHERE t.is_active=1 ORDER BY t.sort_order,t.name')->fetchAll();
        } catch (Throwable) { $tpls=[]; }
        if ($tpls) $tpls=array_values(OfferBlockTemplateTenantRelease::filter($pdo,$tpls,$tenant));
        return compact('offerDocumentCount','tpls');
    }
}
