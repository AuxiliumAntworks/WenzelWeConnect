<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
final class MonthlyVatReportPageService
{
    public static function data(PDO $pdo, array $query): array
    {
    $runId=(int)($query['id']??0);
    $run=MonthlyVatCheckService::runData($pdo,$runId);
    if (!$run) { throw new \RuntimeException('Prüfbericht nicht gefunden.', 404); }
    $correctionReady=MonthlyVatCheckService::correctionSchemaReady($pdo);
    $filter=trim((string)($query['filter']??($correctionReady?'correction':'all')));
    $page=max(1,(int)($query['page']??1));
    $paged=MonthlyVatCheckService::rowsPage($pdo,$runId,$filter,$page,30);
    $rows=$paged['rows'];
    $filter=(string)$paged['filter'];
    $page=(int)$paged['page'];

        $countryLabels = CountryCatalogService::options($pdo, false);
        return compact('countryLabels', 'query', 'runId', 'run', 'correctionReady', 'filter', 'page', 'paged', 'rows');
    }
}
