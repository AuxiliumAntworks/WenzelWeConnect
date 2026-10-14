<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Services\ExcelComparisonService;
use App\Services\TabularXlsxExportService;
use InvalidArgumentException;
use Throwable;

final class ExcelComparisonController extends AbstractController
{
    public function index(): string
    {
        \require_login();
        header('Cache-Control: no-store, private');
        return $this->render('tools/excel-compare', ['report'=>null, 'error'=>'']);
    }

    public function compare(): string
    {
        \require_login();
        \verify_csrf();
        header('Cache-Control: no-store, private');
        $report = null; $error = '';
        try {
            $report = (new ExcelComparisonService())->uploads(
                is_array($_FILES['old_file'] ?? null) ? $_FILES['old_file'] : [],
                is_array($_FILES['new_file'] ?? null) ? $_FILES['new_file'] : []
            );
            // The login policy is live; recheck before disclosing a long-running comparison.
            \require_login();
            if (($_POST['output'] ?? '') === 'xlsx') {
                $this->download($report);
                return '';
            }
        } catch (InvalidArgumentException $exception) {
            http_response_code(422); $error = $exception->getMessage();
        } catch (Throwable $exception) {
            http_response_code(500);
            error_log('excel_compare.failed: '.get_class($exception));
            $error = 'Der Excel-Vergleich konnte nicht abgeschlossen werden. Bitte später erneut versuchen.';
        }
        if (($_POST['output'] ?? '') === 'preview') {
            header('Content-Type: application/json; charset=utf-8');
            return json_encode(['html'=>$this->render('tools/excel-compare-report', compact('report', 'error'))], JSON_THROW_ON_ERROR);
        }
        return $this->render('tools/excel-compare', compact('report', 'error'));
    }

    private function download(array $report): void
    {
        $rows = (static function () use ($report): \Generator {
            foreach ($report['changes'] as $change) { yield array_values($change); }
        })();
        $path = TabularXlsxExportService::create('Unterschiede', 'Excel-Vergleich', [
            'Alte Datei: '.$report['old_name'].' | Neue Datei: '.$report['new_name'],
            ExcelComparisonService::SCOPE,
            count($report['changes']).' Unterschiede; Zellen: '.$report['counts']['added'].' hinzugefügt, '.$report['counts']['removed'].' entfernt, '.$report['counts']['changed'].' geändert; Blätter: '.$report['counts']['sheets_added'].' hinzugefügt, '.$report['counts']['sheets_removed'].' entfernt.',
        ], ['Tabellenblatt', 'Zelle / Bereich', 'Unterschied', 'Alter Inhalt', 'Neuer Inhalt'], [25, 20, 23, 65, 65], $rows);
        try {
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="Excel-Vergleich.xlsx"');
            header('X-Content-Type-Options: nosniff');
            header('Content-Length: '.filesize($path));
            readfile($path);
        } finally { unlink($path); }
    }
}
