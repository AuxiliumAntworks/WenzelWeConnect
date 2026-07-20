<?php

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;

final class OfferController extends AbstractController
{
    public function create(): void
    {
        \wenzel_offer_form_dispatch('/admin/offers/create');
    }

    public function index(): string
    {
        \require_login();
        Auth::requirePermission('offers.view');
        \require_offers_ready();
        $pdo = Database::pdo();
        \wenzel_offer_visibility_schema_ensure($pdo);
        \wenzel_offer_approval_schema_ensure($pdo);

        $q = trim((string)($_GET['q'] ?? ''));
        $status = trim((string)($_GET['status'] ?? ''));
        $scope = trim((string)($_GET['scope'] ?? ''));
        if ($scope === 'all') { $scope = ''; }
        if (!in_array($scope, ['', 'mine', 'approvals'], true)) { $scope = ''; }

        $statusOptions = \wenzel_offer_status_options($pdo);
        $approvalScopeActive = $scope === 'approvals';
        $approvalSchemaReady = \db_column_exists('offers', 'approval_status') && \db_column_exists('offers', 'approval_responsible_contact_id');
        $approvalContactIds = [];
        $approvalContactLabels = [];
        $offerListScope = null;
        $where = [];
        $params = [];

        if (\db_column_exists('offers', 'hidden_at')) { $where[] = 'o.hidden_at IS NULL'; }
        if ($scope === 'mine') {
            $offerListScope = \dashboard_offer_scope($pdo, Auth::user() ?: [], 'o');
            $where[] = '('.implode(' OR ', $offerListScope['where']).')';
            $params = array_merge($params, $offerListScope['params']);
        } elseif ($approvalScopeActive) {
            $approvalContactIds = \wenzel_offer_current_user_approval_contact_ids($pdo, Auth::user() ?: []);
            $approvalContactLabels = \wenzel_offer_contact_labels($pdo, $approvalContactIds);
            if ($approvalSchemaReady && $approvalContactIds) {
                $placeholders = [];
                foreach ($approvalContactIds as $index => $contactId) {
                    $key = ':approval_contact_'.$index;
                    $placeholders[] = $key;
                    $params[$key] = $contactId;
                }
                $where[] = "COALESCE(o.approval_status,'not_requested') = 'requested'";
                $where[] = 'o.approval_responsible_contact_id IN ('.implode(',', $placeholders).')';
            } else {
                $where[] = '1=0';
            }
        }
        if ($q !== '') {
            $where[] = '(o.offer_number LIKE :q_offer OR o.title LIKE :q_title OR o.project_name LIKE :q_project OR c.name LIKE :q_customer OR c.main_customer_number LIKE :q_number)';
            $like = '%'.$q.'%';
            foreach ([':q_offer', ':q_title', ':q_project', ':q_customer', ':q_number'] as $key) { $params[$key] = $like; }
        }
        if ($status !== '') { $where[] = 'o.status=:status'; $params[':status'] = $status; }

        $whereSql = $where ? ' WHERE '.implode(' AND ', $where) : '';
        $countStmt = $pdo->prepare('SELECT COUNT(*) FROM offers o JOIN customers c ON c.id=o.customer_id'.$whereSql);
        $countStmt->execute($params);
        $total = (int)($countStmt->fetchColumn() ?: 0);
        $pagination = \wenzel_admin_pagination_state($total, 25);
        $stmt = $pdo->prepare('SELECT o.*,c.name customer_name,c.main_customer_number FROM offers o JOIN customers c ON c.id=o.customer_id'.$whereSql.' ORDER BY o.created_at DESC LIMIT '.(int)$pagination['per_page'].' OFFSET '.(int)$pagination['offset']);
        $stmt->execute($params);

        $title = 'Angebote';
        $subtitle = 'Vorbereitung für Angebots- und Kalkulationsprozesse mit Kundenverknüpfung, Status und Angebotsnummern.';
        if ($scope === 'mine' && $offerListScope) {
            $title = 'Meine Angebote';
            $subtitle = 'Vorgefiltert auf den angemeldeten Benutzer: '.(string)($offerListScope['label'] ?? 'Benutzerbezug').'.';
        } elseif ($approvalScopeActive) {
            $title = 'Meine Freigaben';
            $subtitle = 'Alle Angebote, die vom angemeldeten Benutzer freigegeben werden sollen.';
        }

        return $this->render('offers/index', [
            'q'=>$q, 'status'=>$status, 'scope'=>$scope, 'statusOptions'=>$statusOptions,
            'approvalScopeActive'=>$approvalScopeActive, 'approvalSchemaReady'=>$approvalSchemaReady,
            'approvalContactIds'=>$approvalContactIds, 'approvalContactLabels'=>$approvalContactLabels,
            'offerListScope'=>$offerListScope, 'offers'=>$stmt->fetchAll() ?: [], 'total'=>$total,
            'pagination'=>$pagination, 'title'=>$title, 'subtitle'=>$subtitle,
        ]);
    }

    public function cooperations(): string
    {
        \require_login();
        Auth::requirePermission('offers.view');
        \require_offers_ready();
        $pdo = Database::pdo();
        \wenzel_cooperation_schema_ensure($pdo);

        $q = trim((string)($_GET['q'] ?? ''));
        $params = [];
        $whereSql = '';
        if ($q !== '') {
            $like = '%'.$q.'%';
            $whereSql = ' WHERE (ca.agreement_number LIKE :q_agreement OR ca.original_offer_number LIKE :q_offer OR o.offer_number LIKE :q_offer_current OR o.title LIKE :q_title OR c.name LIKE :q_customer OR c.main_customer_number LIKE :q_customer_number)';
            foreach ([':q_agreement', ':q_offer', ':q_offer_current', ':q_title', ':q_customer', ':q_customer_number'] as $key) { $params[$key] = $like; }
        }
        $fromSql = ' FROM cooperation_agreements ca JOIN offers o ON o.id=ca.offer_id JOIN customers c ON c.id=o.customer_id LEFT JOIN users u ON u.id=ca.created_by';
        $countStmt = $pdo->prepare('SELECT COUNT(*)'.$fromSql.$whereSql);
        $countStmt->execute($params);
        $total = (int)($countStmt->fetchColumn() ?: 0);
        $pagination = \wenzel_admin_pagination_state($total, 25);
        $stmt = $pdo->prepare('SELECT ca.*, o.offer_number, o.title AS offer_title, o.status AS offer_status, c.name AS customer_name, c.main_customer_number, u.name AS created_by_name'.$fromSql.$whereSql.' ORDER BY ca.created_at DESC, ca.id DESC LIMIT '.(int)$pagination['per_page'].' OFFSET '.(int)$pagination['offset']);
        $stmt->execute($params);

        return $this->render('offers/cooperations', [
            'q' => $q,
            'agreements' => $stmt->fetchAll() ?: [],
            'total' => $total,
            'pagination' => $pagination,
            'canDeleteCooperations' => Auth::can('offers.edit'),
        ]);
    }
}
