<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

final class CustomerReconciliationQueueService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly SpreadsheetWorkbookService $workbooks,
        private readonly CompanyMatchingService $matcher,
        private readonly CustomerTagService $tags,
    ) {
    }

    public function enqueue(array $import, int $headerRow, array $mapping, array $tagIds): array
    {
        if (!$this->tableExists('customer_reconciliation_import_tags') || !$this->tableExists('customer_reconciliation_jobs')) {
            throw new RuntimeException('Die Queue-Migrationen 270 und 271 müssen zuerst eingespielt werden.');
        }
        $tagIds = array_values(array_unique(array_filter(array_map('intval', $tagIds), static fn (int $id): bool => $id > 0)));
        if ($tagIds === []) {
            throw new RuntimeException('Bitte mindestens einen aktiven Tag auswählen.');
        }
        foreach ($tagIds as $tagId) {
            if (!$this->tags->get($tagId, true)) {
                throw new RuntimeException('Mindestens ein gewählter Tag ist nicht mehr aktiv.');
            }
        }
        if ($headerRow < 1 || (int)($mapping['name'] ?? 0) < 1) {
            throw new RuntimeException('Kopfzeile und Spalte „Unternehmen“ sind erforderlich.');
        }
        $inspection = $this->workbooks->inspect($this->workbooks->absolutePath((string)$import['source_path']));
        if (!isset($inspection['rows'][$headerRow])) {
            throw new RuntimeException('Die gewählte Kopfzeile ist nicht vorhanden.');
        }
        $total = 0;
        foreach ($inspection['rows'] as $rowNumber => $row) {
            if ((int)$rowNumber > $headerRow && $this->sourceFromRow($row, $mapping) !== null) {
                $total++;
            }
        }
        if ($total < 1) {
            throw new RuntimeException('Unterhalb der Kopfzeile wurden keine Datensätze gefunden.');
        }

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('DELETE FROM customer_reconciliation_rows WHERE import_id=:id')->execute([':id' => $import['id']]);
            $this->pdo->prepare('DELETE FROM customer_reconciliation_import_tags WHERE import_id=:id')->execute([':id' => $import['id']]);
            $insertTag = $this->pdo->prepare('INSERT INTO customer_reconciliation_import_tags (import_id,tag_id,created_at) VALUES (:import,:tag,NOW())');
            foreach ($tagIds as $tagId) {
                $insertTag->execute([':import' => $import['id'], ':tag' => $tagId]);
            }
            $updateImport = $this->pdo->prepare("UPDATE customer_reconciliation_imports SET status='queued',header_row=:header,mapping_json=:mapping,tag_id=:tag,total_rows=:total,matched_rows=0,review_rows=0,ambiguous_rows=0,unmatched_rows=0,tagged_rows=0,summary_json=NULL,analyzed_at=NULL,updated_at=NOW() WHERE id=:id");
            $updateImport->execute([':header' => $headerRow, ':mapping' => json_encode($mapping), ':tag' => $tagIds[0], ':total' => $total, ':id' => $import['id']]);
            $job = $this->pdo->prepare("INSERT INTO customer_reconciliation_jobs (import_id,status,total_rows,processed_rows,last_source_row,error_message,created_at,updated_at) VALUES (:import,'queued',:total,0,:header,NULL,NOW(),NOW()) ON DUPLICATE KEY UPDATE status='queued',total_rows=VALUES(total_rows),processed_rows=0,last_source_row=VALUES(last_source_row),error_message=NULL,started_at=NULL,finished_at=NULL,updated_at=NOW()");
            $job->execute([':import' => $import['id'], ':total' => $total, ':header' => $headerRow]);
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $exception;
        }
        return $this->status((int)$import['id']);
    }

    public function processBatch(array $import, int $batchSize = 15): array
    {
        $batchSize = max(1, min(50, $batchSize));
        $job = $this->status((int)$import['id']);
        if (in_array((string)$job['status'], ['completed', 'failed'], true)) {
            return $job;
        }
        try {
            $mapping = json_decode((string)$import['mapping_json'], true) ?: [];
            $inspection = $this->workbooks->inspect($this->workbooks->absolutePath((string)$import['source_path']));
            $pending = [];
            foreach ($inspection['rows'] as $rowNumber => $raw) {
                if ((int)$rowNumber <= (int)$job['last_source_row']) continue;
                $source = $this->sourceFromRow($raw, $mapping);
                if ($source === null) continue;
                $pending[] = ['row_number' => (int)$rowNumber, 'raw' => $raw, 'source' => $source];
                if (count($pending) > $batchSize) break;
            }
            $hasMore = count($pending) > $batchSize;
            $pending = array_slice($pending, 0, $batchSize);
            $customers = $this->customers();
            $this->pdo->beginTransaction();
            $insert = $this->pdo->prepare('INSERT INTO customer_reconciliation_rows (import_id,source_row_number,source_name,source_customer_number,source_uid,source_zip,source_city,source_country,source_website,source_email,normalized_name,match_status,match_score,match_method,customer_id,candidates_json,raw_json,created_at,updated_at) VALUES (:import,:row,:name,:number,:uid,:zip,:city,:country,:website,:email,:normalized,:status,:score,:method,:customer,:candidates,:raw,NOW(),NOW())');
            $lastRow = (int)$job['last_source_row'];
            foreach ($pending as $item) {
                $source = $item['source'];
                $match = $this->matcher->match($source, $customers);
                $insert->execute([':import'=>$import['id'],':row'=>$item['row_number'],':name'=>$source['name'] ?: null,':number'=>$source['customer_number'] ?: null,':uid'=>$source['uid'] ?: null,':zip'=>$source['zip'] ?: null,':city'=>$source['city'] ?: null,':country'=>$source['country'] ?: null,':website'=>$source['website'] ?: null,':email'=>$source['email'] ?: null,':normalized'=>CompanyMatchingService::normalizeName($source['name']),':status'=>$match['status'],':score'=>$match['score'],':method'=>$match['method'],':customer'=>$match['customer_id'],':candidates'=>json_encode($match['candidates'], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),':raw'=>json_encode($item['raw'], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);
                $lastRow = $item['row_number'];
            }
            $processed = min((int)$job['total_rows'], (int)$job['processed_rows'] + count($pending));
            $complete = !$hasMore;
            $updateJob = $this->pdo->prepare("UPDATE customer_reconciliation_jobs SET status=:status,processed_rows=:processed,last_source_row=:last,error_message=NULL,started_at=COALESCE(started_at,NOW()),finished_at=".($complete ? 'NOW()' : 'NULL').",updated_at=NOW() WHERE import_id=:import");
            $updateJob->execute([':status'=>$complete?'completed':'running',':processed'=>$processed,':last'=>$lastRow,':import'=>$import['id']]);
            if ($complete) {
                $counts = $this->pdo->prepare('SELECT match_status,COUNT(*) count_rows FROM customer_reconciliation_rows WHERE import_id=:id GROUP BY match_status');
                $counts->execute([':id'=>$import['id']]);
                $summary = ['total'=>$processed,'matched'=>0,'review'=>0,'ambiguous'=>0,'unmatched'=>0];
                foreach ($counts->fetchAll(PDO::FETCH_ASSOC) ?: [] as $count) $summary[(string)$count['match_status']] = (int)$count['count_rows'];
                $updateImport = $this->pdo->prepare("UPDATE customer_reconciliation_imports SET status='analyzed',summary_json=:summary,total_rows=:total,matched_rows=:matched,review_rows=:review,ambiguous_rows=:ambiguous,unmatched_rows=:unmatched,analyzed_at=NOW(),updated_at=NOW() WHERE id=:id");
                $updateImport->execute([':summary'=>json_encode($summary),':total'=>$summary['total'],':matched'=>$summary['matched'],':review'=>$summary['review'],':ambiguous'=>$summary['ambiguous'],':unmatched'=>$summary['unmatched'],':id'=>$import['id']]);
            } else {
                $this->pdo->prepare("UPDATE customer_reconciliation_imports SET status='processing',updated_at=NOW() WHERE id=:id")->execute([':id'=>$import['id']]);
            }
            $this->pdo->commit();
            return $this->status((int)$import['id']);
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            $message = mb_substr($exception->getMessage(), 0, 1000);
            $this->pdo->prepare("UPDATE customer_reconciliation_jobs SET status='failed',error_message=:error,finished_at=NOW(),updated_at=NOW() WHERE import_id=:import")->execute([':error'=>$message,':import'=>$import['id']]);
            $this->pdo->prepare("UPDATE customer_reconciliation_imports SET status='failed',updated_at=NOW() WHERE id=:id")->execute([':id'=>$import['id']]);
            return $this->status((int)$import['id']);
        }
    }

    public function status(int $importId): array
    {
        $statement = $this->pdo->prepare('SELECT * FROM customer_reconciliation_jobs WHERE import_id=:import LIMIT 1');
        $statement->execute([':import' => $importId]);
        return $statement->fetch(PDO::FETCH_ASSOC) ?: throw new RuntimeException('Der Analyseauftrag wurde nicht gefunden.');
    }

    private function sourceFromRow(array $raw, array $mapping): ?array
    {
        $source = [];
        foreach (['name','customer_number','uid','zip','city','country','website','email'] as $field) {
            $column = (int)($mapping[$field] ?? 0);
            $source[$field] = $column > 0 ? trim((string)($raw[$column] ?? '')) : '';
        }
        return implode('', $source) === '' ? null : $source;
    }

    private function customers(): array
    {
        $statement = $this->pdo->query("SELECT id,main_customer_number,name,legal_name,uid_number,zip,city,country_code,email,website FROM customers WHERE status<>'archived'");
        return $statement ? ($statement->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    }

    private function tableExists(string $table): bool
    {
        try {
            $this->pdo->query('SELECT 1 FROM `'.str_replace('`', '``', $table).'` LIMIT 1');
            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
