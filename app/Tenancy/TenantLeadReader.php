<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;

final class TenantLeadReader
{
    public function __construct(private PDO $pdo) {}

    public function page(int $actor,int $tenant,string $query='',string $status='',int $after=0): array
    {
        if(mb_strlen($query)>120||$after<0||($status!==''&&!preg_match('/^[a-z][a-z0-9_-]{0,39}$/D',$status))) {
            throw new \InvalidArgumentException('Ungültiger Suchfilter.');
        }
        $filter=LeadReadFilter::forUser($actor,$tenant);
        $where=$filter['where'];$params=$filter['params'];
        if(trim($query)!=='') {
            $needle='%'.strtr(trim($query),['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
            $where.=" AND (l.subject LIKE :subject ESCAPE '!' OR c.name LIKE :name ESCAPE '!' OR c.main_customer_number LIKE :number ESCAPE '!')";
            $params+=[':subject'=>$needle,':name'=>$needle,':number'=>$needle];
        }
        if($status!==''){$where.=' AND l.status_code=:status';$params[':status']=$status;}
        $from=' FROM leads l JOIN customers c ON c.id=l.customer_id WHERE ';
        $statement=$this->pdo->prepare('SELECT COUNT(*)'.$from.$where);
        $statement->execute($params);$count=(int)$statement->fetchColumn();
        if($after){$where.=' AND l.id<:after';$params[':after']=$after;}
        $statement=$this->pdo->prepare('SELECT l.id,l.subject,l.status_code,l.lead_type_code,
            COALESCE(l.start_at,l.created_at) AS activity_at,c.name AS customer_name,c.main_customer_number'
            .$from.$where.' ORDER BY l.id DESC LIMIT 51');
        $statement->execute($params);$rows=$statement->fetchAll(PDO::FETCH_ASSOC);
        $more=count($rows)>50;if($more)array_pop($rows);
        return ['count'=>$count,'rows'=>$rows,'more'=>$more,'next'=>$more?(int)$rows[array_key_last($rows)]['id']:null];
    }

    public function entries(int $actor,int $tenant,int $id): array
    {
        $filter=LeadReadFilter::forUser($actor,$tenant);
        $statement=$this->pdo->prepare('SELECT en.id,en.entry_text,en.created_at,en.follow_up_at,u.name AS author FROM lead_entries en JOIN leads l ON l.id=en.lead_id LEFT JOIN users u ON u.id=en.user_id WHERE l.id=:lead_id AND '.$filter['where'].' ORDER BY en.id DESC');
        $statement->execute($filter['params']+[':lead_id'=>$id]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function find(int $actor, int $tenant, int $id): ?array
    {
        $filter = LeadReadFilter::forUser($actor, $tenant);
        $offer = LeadReadFilter::offerReference($actor, $tenant);
        $tender = LeadReadFilter::tenderReference($actor, $tenant);
        $statement = $this->pdo->prepare(
            'SELECT l.id,l.customer_id,'. $offer['sql'].' AS offer_id,'. $tender['sql'].' AS tender_id,l.subject,l.description,l.status_code,
                    l.start_at,l.end_at,l.follow_up_at,l.completed_at,l.location,l.result_text,
                    l.lead_type_code,COALESCE(l.start_at,l.created_at) AS activity_at
             FROM leads l WHERE l.id=:lead_id AND '.$filter['where'].' LIMIT 1'
        );
        $statement->execute($filter['params'] + $offer['params'] + $tender['params'] + [':lead_id'=>$id]);
        return $statement->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}
