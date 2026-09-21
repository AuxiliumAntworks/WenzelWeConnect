<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;

/** Reads only original offer-comment lead descriptions. No general lead access or schema writes. */
final class TenantOfferCommentReader
{
    public function __construct(private readonly PDO $pdo) {}

    public function read(int $user, int $tenant, int $offer): array
    {
        $permission=new OfferObjectPermission($this->pdo);
        if (!$permission->permits($user,$tenant,$offer,'action.offers.view')
            || !$permission->permits($user,$tenant,$offer,'action.offers.comments.view')) {
            return ['allowed'=>false,'rows'=>[],'more'=>false];
        }
        $view=OfferReadFilter::forUser($user,$tenant);
        $comments=OfferReadFilter::forAction($user,$tenant,'action.offers.comments.view','comment_');
        $where=implode(' AND ',array_merge($view['where'],$comments['where']));
        $statement=$this->pdo->prepare("SELECT l.id,l.description,l.created_at,l.created_by
            FROM leads l JOIN offers o ON o.id=l.offer_id AND o.customer_id=l.customer_id
            WHERE $where AND o.id=:comment_offer AND o.hidden_at IS NULL
              AND l.source='offer_comment' AND l.lead_type_code='comment' AND l.deleted_at IS NULL
            ORDER BY l.created_at DESC,l.id DESC LIMIT 51");
        $statement->execute($view['params']+$comments['params']+[':comment_offer'=>$offer]);
        $rows=$statement->fetchAll(PDO::FETCH_ASSOC);

        foreach($rows as &$row) {
            $row['text']=\App\Services\OfferCommentService::plainText($row['description']);
            unset($row['description']);
        }
        unset($row);
        if(TenantOfferComment::enabled()){
            $statement=$this->pdo->prepare("SELECT l.id,l.body AS text,l.created_at,l.created_by FROM tenant_offer_comments l JOIN offers o ON o.id=l.offer_id AND o.tenant_id=l.tenant_id WHERE $where AND o.id=:comment_offer AND o.hidden_at IS NULL ORDER BY l.created_at DESC,l.id DESC LIMIT 51");
            $statement->execute($view['params']+$comments['params']+[':comment_offer'=>$offer]);
            $rows=array_merge($rows,$statement->fetchAll(PDO::FETCH_ASSOC));
            usort($rows,static fn($a,$b)=>strcmp($b['created_at'],$a['created_at'])?:((int)$b['id']<=>(int)$a['id']));
        }
        $more=count($rows)>50;$rows=array_slice($rows,0,50);
        return ['allowed'=>true,'rows'=>$rows,'more'=>$more];
    }
}
