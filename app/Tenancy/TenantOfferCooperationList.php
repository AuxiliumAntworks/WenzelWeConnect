<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\PaginationService;
use DomainException;
use LogicException;
use PDO;
use Throwable;

/** Existing cooperation overview projection from one authorized, read-only tenant snapshot. */
final class TenantOfferCooperationList
{
    public function __construct(private readonly PDO $pdo) {}

    /** @return array{q:string,total:int,pagination:array,agreements:array} */
    public function data(int $actor, int $tenant, array $input): array
    {
        if (!OfferReadMode::enabled() || !TenantWorkspace::enabled()) {
            throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.');
        }
        if ($actor < 1 || $tenant < 1) throw new DomainException('Arbeitsmandant nicht verfügbar.');
        if ($this->pdo->inTransaction()) throw new LogicException('Kooperationsübersicht benötigt eine eigene Lesemomentaufnahme.');
        $rawQuery = $input['q'] ?? '';
        $q = is_scalar($rawQuery) ? trim((string)$rawQuery) : '';
        $this->pdo->exec('SET TRANSACTION READ ONLY');
        $this->pdo->beginTransaction();
        try {
            $access = new TenantOfferAccess($this->pdo);
            $access->requireAction($actor, $tenant, 'view');
            $access->requireAction($actor, $tenant, 'cooperation.open');
            $view = OfferReadFilter::forUser($actor, $tenant);
            $open = OfferReadFilter::forAction($actor, $tenant, 'action.offers.cooperation.open', 'open_');
            $where = array_merge($view['where'], $open['where'], ['o.hidden_at IS NULL']);
            $params = $view['params'] + $open['params'];
            if ($q !== '') {
                $where[] = '(ca.agreement_number LIKE :q_agreement OR ca.original_offer_number LIKE :q_offer
                    OR o.offer_number LIKE :q_offer_current OR o.title LIKE :q_title
                    OR c.name LIKE :q_customer OR c.main_customer_number LIKE :q_customer_number)';
                foreach ([':q_agreement',':q_offer',':q_offer_current',':q_title',':q_customer',':q_customer_number'] as $key) {
                    $params[$key] = '%'.$q.'%';
                }
            }
            $from = ' FROM cooperation_agreements ca JOIN offers o ON o.id=ca.offer_id
                JOIN customers c ON c.id=o.customer_id LEFT JOIN users u ON u.id=ca.created_by
                WHERE '.implode(' AND ', $where);
            $count = $this->pdo->prepare('SELECT COUNT(*)'.$from);
            $count->execute($params);
            $total = (int)$count->fetchColumn();
            $pagination = PaginationService::state($input, $total, 25);
            $sql = 'SELECT ca.*,o.offer_number,o.title AS offer_title,o.status AS offer_status,
                c.name AS customer_name,c.main_customer_number,u.name AS created_by_name'.$from.
                ' ORDER BY ca.created_at DESC,ca.id DESC LIMIT '.(int)$pagination['per_page'].' OFFSET '.(int)$pagination['offset'];
            $page = $this->pdo->prepare($sql);
            $page->execute($params);
            $agreements = $page->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $objectPermission = new OfferObjectPermission($this->pdo);
            foreach ($agreements as &$agreement) {
                $agreement['can_delete'] = $objectPermission->permits($actor, $tenant,
                    (int)$agreement['offer_id'], 'action.offers.cooperation.delete');
            }
            unset($agreement);
            $this->pdo->commit();
            return compact('q','total','pagination','agreements');
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }
}
