<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;

/** Explicit read projection. Does not invoke legacy maintenance, schema seeding or token creation. */
final class TenantOfferDetailReader
{
    public function __construct(private readonly PDO $pdo) {}

    public function find(int $user, int $tenant, int $id): ?array
    {
        if ($id <= 0) { return null; }
        $filter = OfferReadFilter::forUser($user, $tenant);
        $where = implode(' AND ', $filter['where']).' AND o.id=:detail_offer AND o.hidden_at IS NULL';
        $params = $filter['params'] + [':detail_offer'=>$id];
        $statement = $this->pdo->prepare('SELECT o.id,o.offer_number,o.title,o.status,o.project_name,
            o.offer_date,o.valid_until,o.currency,c.name AS customer_name,c.main_customer_number
            FROM offers o JOIN customers c ON c.id=o.customer_id JOIN customer_tenant_relations cr ON cr.customer_id=c.id AND cr.tenant_id=o.tenant_id WHERE '.$where);
        $statement->execute($params);
        $offer = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$offer) { return null; }

        // Recheck the complete boundary while reading the child records, not just the supplied ID.
        $statement = $this->pdo->prepare('SELECT i.id,i.item_type,i.title,i.description,i.quantity,i.unit,
            i.unit_price,i.discount_percent,i.tax_rate,i.net_total,i.is_optional
            FROM offer_items i JOIN offers o ON o.id=i.offer_id WHERE '.$where.' ORDER BY i.sort_order,i.id');
        $statement->execute($params);
        $items = $statement->fetchAll(PDO::FETCH_ASSOC);
        $blockOrder = \App\Core\DatabaseSchema::hasColumn($this->pdo, 'offer_block_instances', 'document_sort_order')
            ? 'b.document_sort_order,b.sort_order,b.id' : 'b.sort_order,b.id';
        // Read instance labels only. Structured block data can contain internal calculation fields.
        $statement = $this->pdo->prepare('SELECT b.id,b.title FROM offer_block_instances b
            JOIN offers o ON o.id=b.offer_id WHERE '.$where.' AND b.is_enabled=1 ORDER BY '.$blockOrder);
        $statement->execute($params);
        $blocks = $statement->fetchAll(PDO::FETCH_ASSOC);

        // No lookup into shared tariff libraries. A referenced block must belong to this offer.
        $statement = $this->pdo->prepare('SELECT f.id,f.route_label,f.from_text,f.to_text,
            f.pallet_count,f.quantity,f.net_price,f.net_total
            FROM offer_freight_tariff_lines f JOIN offers o ON o.id=f.offer_id WHERE '.$where.
            ' AND (f.block_instance_id IS NULL OR EXISTS (SELECT 1 FROM offer_block_instances fb
                WHERE fb.id=f.block_instance_id AND fb.offer_id=o.id AND fb.is_enabled=1))
            ORDER BY f.sort_order,f.id');
        $statement->execute($params);
        $freight = $statement->fetchAll(PDO::FETCH_ASSOC);
        return ['offer'=>$offer, 'items'=>$items, 'blocks'=>$blocks, 'freight'=>$freight];
    }
}
