<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\Database;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

final class LeadLinkSearchService
{
    public function search(): void
    {
        require_login();
        Auth::requirePermission('customers.view');
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        try {
            echo json_encode($this->results(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable $exception) {
            http_response_code($exception instanceof InvalidArgumentException ? 400 : 500);
            echo json_encode(['ok' => false, 'error' => $exception->getMessage()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        exit;
    }

    private function results(): array
    {
        $pdo = Database::pdo();
        \App\Services\LeadSchemaService::ensure($pdo);
        if (!\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'leads', 'parent_lead_id')) {
            throw new RuntimeException('Die Lead-Verknüpfung ist auf diesem System noch nicht installiert.');
        }
        $currentLeadId = (int) ($_GET['current_id'] ?? 0);
        $mode = (string) ($_GET['mode'] ?? 'parent');
        if (!in_array($mode, ['parent', 'child'], true)) {
            $mode = 'parent';
        }
        $query = trim((string) ($_GET['q'] ?? ''));
        if (mb_strlen($query, 'UTF-8') > 120) {
            $query = mb_substr($query, 0, 120, 'UTF-8');
        }
        if ($currentLeadId < 1) {
            throw new InvalidArgumentException('Aktueller Lead fehlt.');
        }
        $access=\App\Tenancy\LeadRequestContext::access($pdo);
        $access?->requireRecord($currentLeadId);
        $scope=$access?->filter() ?? ['where'=>'1=1','params'=>[]];
        $statement = $pdo->prepare('SELECT id,customer_id,parent_lead_id,subject FROM leads WHERE id=:id LIMIT 1');
        $statement->execute([':id' => $currentLeadId]);
        $currentLead = $statement->fetch();
        if (!$currentLead) {
            throw new RuntimeException('Aktueller Lead wurde nicht gefunden.');
        }
        $customerId = (int) ($currentLead['customer_id'] ?? 0);
        if ($customerId < 1) {
            return ['ok' => true, 'results' => [], 'message' => 'Bitte dem Lead zuerst ein Unternehmen zuordnen.'];
        }

        $activeSql = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'leads', 'deleted_at') ? ' AND deleted_at IS NULL' : '';
        $mapStatement = $pdo->prepare('SELECT l.id,l.parent_lead_id FROM leads l WHERE l.customer_id=:customer_id AND '.$scope['where'].$activeSql);
        $mapStatement->execute([':customer_id' => $customerId]+$scope['params']);
        $parentMap = [];
        $childrenMap = [];
        foreach ($mapStatement->fetchAll() ?: [] as $row) {
            $id = (int) $row['id'];
            $parentId = (int) ($row['parent_lead_id'] ?? 0);
            $parentMap[$id] = $parentId;
            if ($parentId > 0) {
                $childrenMap[$parentId][] = $id;
            }
        }
        $ancestors = [];
        $cursor = (int) ($parentMap[$currentLeadId] ?? 0);
        $guard = 0;
        while ($cursor > 0 && !isset($ancestors[$cursor]) && $guard++ < 500) {
            $ancestors[$cursor] = true;
            $cursor = (int) ($parentMap[$cursor] ?? 0);
        }
        $descendants = [];
        $queue = $childrenMap[$currentLeadId] ?? [];
        $guard = 0;
        while ($queue && $guard++ < 5000) {
            $candidateId = (int) array_shift($queue);
            if ($candidateId < 1 || isset($descendants[$candidateId])) {
                continue;
            }
            $descendants[$candidateId] = true;
            foreach ($childrenMap[$candidateId] ?? [] as $nestedId) {
                $queue[] = (int) $nestedId;
            }
        }

        $where = ['l.customer_id=:customer_id', 'l.id<>:current_id',$scope['where']];
        $params = [':customer_id' => $customerId, ':current_id' => $currentLeadId]+$scope['params'];
        if (\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'leads', 'deleted_at')) {
            $where[] = 'l.deleted_at IS NULL';
        }
        if ($query !== '') {
            $needle = '%'.$query.'%';
            $searchParts = ['l.subject LIKE :search_subject', "COALESCE(u.name,'') LIKE :search_user", "COALESCE(c.name,'') LIKE :search_customer", "COALESCE(l.lead_type_code,'') LIKE :search_type", "COALESCE(l.status_code,'') LIKE :search_status"];
            foreach (['subject', 'user', 'customer', 'type', 'status'] as $field) {
                $params[':search_'.$field] = $needle;
            }
            $idNeedle = ltrim($query, "# \t\n\r\0\x0B");
            if ($idNeedle !== '' && ctype_digit($idNeedle)) {
                $searchParts[] = 'l.id=:exact_id';
                $params[':exact_id'] = (int) $idNeedle;
            }
            $where[] = '('.implode(' OR ', $searchParts).')';
        }
        $sql = 'SELECT l.id,l.subject,l.lead_type_code,l.status_code,l.start_at,l.created_at,l.parent_lead_id,u.name user_name,c.name customer_name,p.subject parent_subject FROM leads l LEFT JOIN users u ON u.id=l.responsible_user_id LEFT JOIN customers c ON c.id=l.customer_id LEFT JOIN leads p ON p.id=l.parent_lead_id'.($access?' AND p.tenant_id=l.tenant_id':'').' WHERE '.implode(' AND ', $where).' ORDER BY '.($query !== '' && isset($params[':exact_id']) ? 'CASE WHEN l.id=:order_exact_id THEN 0 ELSE 1 END,' : '').'COALESCE(l.start_at,l.created_at) DESC,l.id DESC LIMIT 30';
        if (isset($params[':exact_id'])) {
            $params[':order_exact_id'] = $params[':exact_id'];
        }
        $search = $pdo->prepare($sql);
        $search->execute($params);
        $results = [];
        foreach ($search->fetchAll() ?: [] as $row) {
            $candidateId = (int) $row['id'];
            $disabledReason = '';
            if ($mode === 'parent' && isset($descendants[$candidateId])) {
                $disabledReason = 'Dieser Lead ist bereits ein nachgelagerter Lead. Die Auswahl würde eine Kreisverknüpfung erzeugen.';
            } elseif ($mode === 'child' && isset($ancestors[$candidateId])) {
                $disabledReason = 'Dieser Lead ist ein voriger Lead der aktuellen Kette. Die Auswahl würde eine Kreisverknüpfung erzeugen.';
            }
            $candidateParentId = (int) ($row['parent_lead_id'] ?? 0);
            $results[] = ['id' => $candidateId, 'subject' => (string) ($row['subject'] ?? ''), 'type' => \App\Services\LeadCatalogService::typeLabel((string) ($row['lead_type_code'] ?? '')), 'status' => \App\Services\LeadCatalogService::statusLabel(\App\Core\Database::pdo(), (string) ($row['status_code'] ?? '')), 'date' => !empty($row['start_at']) ? date('d.m.Y H:i', strtotime((string) $row['start_at'])) : (!empty($row['created_at']) ? date('d.m.Y H:i', strtotime((string) $row['created_at'])) : '—'), 'user' => (string) ($row['user_name'] ?? ''), 'parent_id' => $candidateParentId, 'parent_subject' => (string) ($row['parent_subject'] ?? ''), 'already_linked' => $mode === 'parent' ? ((int) ($currentLead['parent_lead_id'] ?? 0) === $candidateId) : ($candidateParentId === $currentLeadId), 'will_reassign' => $mode === 'child' && $candidateParentId > 0 && $candidateParentId !== $currentLeadId, 'disabled' => $disabledReason !== '', 'disabled_reason' => $disabledReason];
        }
        return ['ok' => true, 'results' => $results, 'mode' => $mode, 'customer_id' => $customerId];
    }
}
