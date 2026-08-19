<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Services\CompanyMatchingService;
use App\Services\CustomerReconciliationService;
use App\Services\CustomerTagService;
use App\Services\SpreadsheetWorkbookService;
use RuntimeException;
use Throwable;

final class CustomerReconciliationController extends AbstractController
{
    public function index(): string
    {
        $this->authorize('customer_reconciliation.view');
        $statement = Database::pdo()->query('SELECT i.*,t.name tag_name FROM customer_reconciliation_imports i LEFT JOIN customer_tags t ON t.id=i.tag_id ORDER BY i.id DESC LIMIT 20');
        return $this->render('customer-reconciliation/index', [
            'imports' => $statement ? ($statement->fetchAll() ?: []) : [],
            'tags' => $this->tags()->all(true),
            'canManageTags' => Auth::can('customer_tags.manage'),
            'flash' => $this->flash(),
        ]);
    }

    public function upload(): never
    {
        $this->authorize('customer_reconciliation.run');
        \verify_csrf();
        try {
            $import = $this->service()->createImport($_FILES['workbook'] ?? [], $this->userId());
            Audit::log('customer_reconciliation.uploaded', $this->userId(), 'customer_reconciliation_import', (string)$import['id'], ['filename' => $import['original_filename']]);
            $this->redirect('/admin/tools/customer-reconciliation/map?token='.$import['import_token']);
        } catch (Throwable $exception) {
            $this->setFlash('danger', $exception->getMessage());
            $this->redirect('/admin/tools/customer-reconciliation');
        }
    }

    public function map(): string
    {
        $this->authorize('customer_reconciliation.run');
        $import = $this->import();
        return $this->render('customer-reconciliation/map', [
            'import' => $import,
            'inspection' => $this->service()->inspect($import),
            'tags' => $this->tags()->all(true),
            'flash' => $this->flash(),
        ]);
    }

    public function analyze(): never
    {
        $this->authorize('customer_reconciliation.run');
        \verify_csrf();
        $import = $this->import((string)($_POST['token'] ?? ''));
        try {
            $mapping = [];
            foreach (['name', 'customer_number', 'uid', 'zip', 'city', 'country', 'website', 'email'] as $field) {
                $mapping[$field] = max(0, (int)($_POST['column_'.$field] ?? 0));
            }
            $summary = $this->service()->analyze($import, (int)($_POST['header_row'] ?? 0), $mapping, (int)($_POST['tag_id'] ?? 0));
            Audit::log('customer_reconciliation.analyzed', $this->userId(), 'customer_reconciliation_import', (string)$import['id'], $summary);
            $this->redirect('/admin/tools/customer-reconciliation/review?token='.$import['import_token']);
        } catch (Throwable $exception) {
            $this->setFlash('danger', $exception->getMessage());
            $this->redirect('/admin/tools/customer-reconciliation/map?token='.$import['import_token']);
        }
    }

    public function review(): string
    {
        $this->authorize('customer_reconciliation.view');
        $import = $this->import('', true);
        if (!in_array((string)$import['status'], ['analyzed', 'completed'], true)) {
            $this->redirect('/admin/tools/customer-reconciliation/map?token='.$import['import_token']);
        }
        foreach ($import['rows'] as &$row) {
            $row['candidates'] = json_decode((string)$row['candidates_json'], true) ?: [];
        }
        unset($row);
        return $this->render('customer-reconciliation/review', ['import' => $import, 'flash' => $this->flash()]);
    }

    public function apply(): never
    {
        $this->authorize('customer_reconciliation.run');
        \verify_csrf();
        $import = $this->import((string)($_POST['token'] ?? ''));
        try {
            if ((string)$import['status'] === 'completed') {
                throw new RuntimeException('Dieser Abgleich wurde bereits abgeschlossen.');
            }
            $selections = [];
            foreach ((array)($_POST['customer_id'] ?? []) as $rowId => $customerId) {
                $selections[(int)$rowId] = (int)$customerId;
            }
            $tagged = $this->service()->apply($import, $selections, $this->userId());
            Audit::log('customer_reconciliation.applied', $this->userId(), 'customer_reconciliation_import', (string)$import['id'], ['tagged_rows' => $tagged, 'tag_id' => (int)$import['tag_id']]);
            $this->setFlash('success', $tagged.' Unternehmen wurden bestätigt und mit dem Tag versehen.');
            $this->redirect('/admin/tools/customer-reconciliation/review?token='.$import['import_token']);
        } catch (Throwable $exception) {
            $this->setFlash('danger', $exception->getMessage());
            $this->redirect('/admin/tools/customer-reconciliation/review?token='.$import['import_token']);
        }
    }

    public function download(): never
    {
        $this->authorize('customer_reconciliation.view');
        $import = $this->import();
        if (empty($import['output_path'])) {
            throw new RuntimeException('Für diesen Abgleich liegt noch keine Ergebnisdatei vor.');
        }
        $path = (new SpreadsheetWorkbookService())->absolutePath((string)$import['output_path']);
        if (!is_file($path)) {
            throw new RuntimeException('Die Ergebnisdatei wurde nicht gefunden.');
        }
        $base = pathinfo((string)$import['original_filename'], PATHINFO_FILENAME);
        $filename = preg_replace('/[^\pL\pN._ -]+/u', '_', $base) ?: 'Abgleich';
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="'.rawurlencode($filename.'_WeConnect-Abgleich.xlsx').'"');
        header('Content-Length: '.filesize($path));
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }

    private function service(): CustomerReconciliationService
    {
        $pdo = Database::pdo();
        $tags = new CustomerTagService($pdo);
        return new CustomerReconciliationService($pdo, new SpreadsheetWorkbookService(), new CompanyMatchingService(), $tags);
    }

    private function tags(): CustomerTagService
    {
        return new CustomerTagService(Database::pdo());
    }

    private function import(string $token = '', bool $withRows = false): array
    {
        $token = $token !== '' ? $token : (string)($_GET['token'] ?? '');
        return $this->service()->findByToken($token, $withRows) ?? throw new RuntimeException('Der Abgleich wurde nicht gefunden.');
    }

    private function authorize(string $permission): void
    {
        \require_login();
        Auth::requirePermission($permission);
    }

    private function userId(): int
    {
        return (int)($_SESSION['user_id'] ?? 0);
    }

    private function setFlash(string $type, string $message): void
    {
        $_SESSION['customer_reconciliation_flash'] = ['type' => $type, 'message' => $message];
    }

    private function flash(): ?array
    {
        $flash = $_SESSION['customer_reconciliation_flash'] ?? null;
        unset($_SESSION['customer_reconciliation_flash']);
        return is_array($flash) ? $flash : null;
    }
}
