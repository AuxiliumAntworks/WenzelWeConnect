<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\CommercialStatusAnalysisService;
use InvalidArgumentException;

final class CommercialStatusAnalysisController extends AbstractController
{
    public function offers(): string { return $this->show('offers'); }
    public function tenders(): string { return $this->show('tenders'); }

    public function exportTenderCustomers(): void { $this->exportTenders(true); }
    public function exportTenderCategories(): void { $this->exportTenders(false); }

    private function exportTenders(bool $customers): void
    {
        \require_login();
        Auth::requirePermission('tenders.view');
        Auth::requirePermission('tenders.analytics');
        try {
            $path = \App\Services\TenderCategoryExportService::create(Database::pdo(), $_GET, $customers);
        } catch (InvalidArgumentException $error) {
            http_response_code(422);
            header('Content-Type: text/plain; charset=utf-8');
            header('Cache-Control: private, no-store');
            echo $error->getMessage();
            return;
        }
        try {
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="ausschreibungen-'.($customers ? 'kunden' : 'kategorien').'.xlsx"');
            header('Content-Length: '.filesize($path));
            header('Cache-Control: private, no-store');
            header('X-Content-Type-Options: nosniff');
            readfile($path);
        } finally { unlink($path); }
    }

    private function show(string $kind): string
    {
        \require_login();
        Auth::requirePermission($kind.'.view');
        Auth::requirePermission($kind.'.analytics');
        $config = CommercialStatusAnalysisService::configuration($kind);
        $salesOptions = \App\Services\PersonNameService::sorted(\App\Services\CustomerListService::salesOptions(Database::pdo()));
        $report = null;
        $error = '';
        try {
            $selection = CommercialStatusAnalysisService::selection($kind, $_GET);
            $report = CommercialStatusAnalysisService::report(Database::pdo(), $kind, $selection);
        } catch (InvalidArgumentException $e) {
            http_response_code(422);
            $error = $e->getMessage();
            $selection = CommercialStatusAnalysisService::selection($kind, []);
        }
        return $this->render('reports/commercial-status', compact('kind', 'config', 'selection', 'report', 'error', 'salesOptions'));
    }
}
