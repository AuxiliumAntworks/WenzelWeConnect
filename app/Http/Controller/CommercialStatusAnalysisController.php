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
