<?php
declare(strict_types=1);
namespace App\Services;
use App\External\MssqlContacts;
use PDO;
use Throwable;

final class MssqlContactsPageService
{
    public static function data(PDO $pdo, array $query): array
    {
        $data = ['cfg'=>MssqlContacts::config()];
        if (isset($query['test'])) { $data['res'] = MssqlContacts::test(); }
        if (isset($query['address_test'])) {
            MssqlAddressJobService::ensureSchema($pdo);
            $id = (int)($query['job_id'] ?? 0);
            $data['selectedAddressJob'] = $id > 0 ? MssqlAddressJobService::find($pdo, $id) : null;
            $data['latestAddressComparisonJob'] = MssqlAddressJobService::latestCompletedComparison($pdo);
            $data['recentAddressJobs'] = MssqlAddressJobService::recent($pdo, 10);
            $data['pendingAddressJobs'] = MssqlAddressJobService::pendingCount($pdo);
            $data['addressNumberErrors'] = MssqlContacts::recentAddressNumberErrors($pdo, 100);
        }
        if (isset($query['schema'])) {
            $data['schemaError'] = '';
            $data['structureError'] = '';
            try {
                $data['overview'] = MssqlContacts::schemaOverview(trim((string)($query['schema_q'] ?? '')));
                $data['referenceAnalysis'] = MssqlContacts::referenceAnalysis();
                $schema = trim((string)($query['object_schema'] ?? ''));
                $object = trim((string)($query['object'] ?? ''));
                if ($schema !== '' && $object !== '') {
                    try { $data['structure'] = MssqlContacts::objectStructure($schema, $object); }
                    catch (Throwable $e) { $data['structureError'] = $e->getMessage(); }
                }
            } catch (Throwable $e) { $data['schemaError'] = $e->getMessage(); }
        }
        if (isset($query['preview'])) {
            $data['previewError'] = '';
            try { $data['rows'] = MssqlContacts::contacts((int)$data['cfg']['limit'], trim((string)($query['q'] ?? ''))); }
            catch (Throwable $e) { $data['previewError'] = $e->getMessage(); }
        }
        return $data;
    }
}
