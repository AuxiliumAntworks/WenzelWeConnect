<?php

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use PDO;
use Throwable;

final class LeadStatusController extends AbstractController
{
    public function index(): string
    {
        \require_login();
        Auth::requirePermission('offers.templates');
        \App\Http\OfferModuleAccess::requireReady();

        $pdo = Database::pdo();
        $schemaReady = \App\Services\LeadSchemaService::ensure($pdo);
        $error = '';

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && !$schemaReady) {
            $error = 'Die Leadstati können erst gespeichert werden, wenn die Lead-Datenbankstruktur vollständig verfügbar ist.';
        } elseif (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            try {
                $this->save($pdo);
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = 'Die Leadstati konnten nicht gespeichert werden: '.$exception->getMessage();
            }
        }

        $rows = [];
        if ($schemaReady) {
            try {
                $statement = $pdo->query('SELECT * FROM lead_statuses ORDER BY sort_order,name');
                $rows = $statement ? ($statement->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
            } catch (Throwable $exception) {
                $error = $error !== '' ? $error : 'Die Leadstati konnten nicht geladen werden: '.$exception->getMessage();
            }
        }

        return $this->render('settings/lead-statuses', [
            'rows' => $rows,
            'schemaReady' => $schemaReady,
            'error' => $error,
        ]);
    }

    private function save(PDO $pdo): never
    {
        $codes = (array)($_POST['code'] ?? []);
        $names = (array)($_POST['name'] ?? []);
        $sorts = (array)($_POST['sort_order'] ?? []);
        $closed = (array)($_POST['is_closed'] ?? []);
        $active = (array)($_POST['is_active'] ?? []);
        $rowCount = max(count($codes), count($names));

        $statement = $pdo->prepare(
            'INSERT INTO lead_statuses (code,name,sort_order,is_closed,is_active,created_at,updated_at) '
            .'VALUES (:code,:name,:sort_order,:is_closed,:is_active,NOW(),NOW()) '
            .'ON DUPLICATE KEY UPDATE name=VALUES(name),sort_order=VALUES(sort_order),is_closed=VALUES(is_closed),is_active=VALUES(is_active),updated_at=NOW()'
        );

        $savedRows = 0;
        $pdo->beginTransaction();
        for ($index = 0; $index < $rowCount; $index++) {
            $name = trim((string)($names[$index] ?? ''));
            $code = \App\Services\LeadCatalogService::statusKey((string)($codes[$index] ?? ''));
            if ($code === '' && $name !== '') {
                $code = \App\Services\LeadCatalogService::statusKey($name);
            }
            if ($code === '' || $name === '') {
                continue;
            }

            $statement->execute([
                ':code' => $code,
                ':name' => $name,
                ':sort_order' => max(0, (int)($sorts[$index] ?? (($index + 1) * 10))),
                ':is_closed' => isset($closed[$index]) ? 1 : 0,
                ':is_active' => isset($active[$index]) ? 1 : 0,
            ]);
            $savedRows++;
        }
        $pdo->commit();

        Audit::log('lead_statuses.updated', \current_user_id(), 'settings', 'lead_statuses', ['rows' => $savedRows]);
        $this->redirect('/system/settings/lead-statuses?saved=1');
    }
}
