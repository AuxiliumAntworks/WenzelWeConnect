<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

final class CustomerReconciliationService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly SpreadsheetWorkbookService $workbooks,
        private readonly CompanyMatchingService $matcher,
        private readonly CustomerTagService $tags,
    ) {
    }

    public function createImport(array $file, int $userId): array
    {
        $token = bin2hex(random_bytes(16));
        $stored = $this->workbooks->storeUpload($file, $token);
        $statement = $this->pdo->prepare('INSERT INTO customer_reconciliation_imports (import_token,original_filename,source_path,file_size,sha256,status,uploaded_by,created_at,updated_at) VALUES (:token,:filename,:path,:size,:sha256,\'uploaded\',:user,NOW(),NOW())');
        $statement->execute([':token' => $token, ':filename' => $stored['original_filename'], ':path' => $stored['source_path'], ':size' => $stored['file_size'], ':sha256' => $stored['sha256'], ':user' => $userId]);
        return $this->findByToken($token) ?? throw new RuntimeException('Der Import konnte nicht angelegt werden.');
    }

    public function findByToken(string $token, bool $withRows = false): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
            return null;
        }
        $statement = $this->pdo->prepare('SELECT i.*,t.name tag_name,t.color tag_color FROM customer_reconciliation_imports i LEFT JOIN customer_tags t ON t.id=i.tag_id WHERE i.import_token=:token LIMIT 1');
        $statement->execute([':token' => $token]);
        $import = $statement->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($import) {
            $import['tags'] = [];
            try {
                $tagStatement = $this->pdo->prepare('SELECT t.* FROM customer_tags t JOIN customer_reconciliation_import_tags it ON it.tag_id=t.id WHERE it.import_id=:id ORDER BY t.sort_order,t.name');
                $tagStatement->execute([':id' => $import['id']]);
                $import['tags'] = $tagStatement->fetchAll(PDO::FETCH_ASSOC) ?: [];
            } catch (Throwable) {
                // Abwärtskompatibel, solange Migration 270 noch nicht eingespielt ist.
            }
            if ($import['tags'] === [] && !empty($import['tag_id'])) {
                $legacyTag = $this->tags->get((int)$import['tag_id']);
                $import['tags'] = $legacyTag ? [$legacyTag] : [];
            }
            $import['tag_names'] = implode(', ', array_map(static fn (array $tag): string => (string)$tag['name'], $import['tags']));
        }
        if ($import && $withRows) {
            $rows = $this->pdo->prepare('SELECT r.*,c.main_customer_number,c.name customer_name,c.zip customer_zip,c.city customer_city FROM customer_reconciliation_rows r LEFT JOIN customers c ON c.id=r.customer_id WHERE r.import_id=:id ORDER BY r.source_row_number');
            $rows->execute([':id' => $import['id']]);
            $import['rows'] = $rows->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }
        return $import;
    }

    public function inspect(array $import): array
    {
        return $this->workbooks->inspect($this->workbooks->absolutePath((string)$import['source_path']));
    }

    public function analyze(array $import, int $headerRow, array $mapping, array $tagIds): array
    {
        $tagIds = array_values(array_unique(array_filter(array_map('intval', $tagIds), static fn (int $id): bool => $id > 0)));
        if ($tagIds === []) {
            throw new RuntimeException('Bitte mindestens einen aktiven Tag auswählen.');
        }
        foreach ($tagIds as $tagId) {
            if (!$this->tags->get($tagId, true)) {
                throw new RuntimeException('Mindestens ein gewählter Tag ist nicht mehr aktiv.');
            }
        }
        $nameColumn = (int)($mapping['name'] ?? 0);
        if ($headerRow < 1 || $nameColumn < 1) {
            throw new RuntimeException('Kopfzeile und Spalte „Unternehmen“ sind erforderlich.');
        }
        $inspection = $this->inspect($import);
        $rows = $inspection['rows'];
        if (!isset($rows[$headerRow])) {
            throw new RuntimeException('Die gewählte Kopfzeile ist nicht vorhanden.');
        }
        $customers = $this->customers();
        $summary = ['total' => 0, 'matched' => 0, 'review' => 0, 'ambiguous' => 0, 'unmatched' => 0];
        $this->pdo->beginTransaction();
        try {
            $delete = $this->pdo->prepare('DELETE FROM customer_reconciliation_rows WHERE import_id=:id');
            $delete->execute([':id' => $import['id']]);
            $insert = $this->pdo->prepare('INSERT INTO customer_reconciliation_rows (import_id,source_row_number,source_name,source_customer_number,source_uid,source_zip,source_city,source_country,source_website,source_email,normalized_name,match_status,match_score,match_method,customer_id,candidates_json,raw_json,created_at,updated_at) VALUES (:import,:row,:name,:number,:uid,:zip,:city,:country,:website,:email,:normalized,:status,:score,:method,:customer,:candidates,:raw,NOW(),NOW())');
            foreach ($rows as $rowNumber => $raw) {
                if ((int)$rowNumber <= $headerRow) {
                    continue;
                }
                $source = [];
                foreach (['name', 'customer_number', 'uid', 'zip', 'city', 'country', 'website', 'email'] as $field) {
                    $column = (int)($mapping[$field] ?? 0);
                    $source[$field] = $column > 0 ? trim((string)($raw[$column] ?? '')) : '';
                }
                if (implode('', $source) === '') {
                    continue;
                }
                $match = $this->matcher->match($source, $customers);
                $summary['total']++;
                $summary[$match['status']]++;
                $insert->execute([
                    ':import' => $import['id'], ':row' => $rowNumber, ':name' => $source['name'] ?: null, ':number' => $source['customer_number'] ?: null,
                    ':uid' => $source['uid'] ?: null, ':zip' => $source['zip'] ?: null, ':city' => $source['city'] ?: null, ':country' => $source['country'] ?: null,
                    ':website' => $source['website'] ?: null, ':email' => $source['email'] ?: null, ':normalized' => CompanyMatchingService::normalizeName($source['name']),
                    ':status' => $match['status'], ':score' => $match['score'], ':method' => $match['method'], ':customer' => $match['customer_id'],
                    ':candidates' => json_encode($match['candidates'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ':raw' => json_encode($raw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ]);
            }
            if ($summary['total'] < 1) {
                throw new RuntimeException('Unterhalb der Kopfzeile wurden keine Datensätze gefunden.');
            }
            $deleteTags = $this->pdo->prepare('DELETE FROM customer_reconciliation_import_tags WHERE import_id=:id');
            $deleteTags->execute([':id' => $import['id']]);
            $insertTag = $this->pdo->prepare('INSERT INTO customer_reconciliation_import_tags (import_id,tag_id,created_at) VALUES (:import,:tag,NOW())');
            foreach ($tagIds as $tagId) {
                $insertTag->execute([':import' => $import['id'], ':tag' => $tagId]);
            }
            $update = $this->pdo->prepare("UPDATE customer_reconciliation_imports SET status='analyzed',header_row=:header,mapping_json=:mapping,summary_json=:summary,tag_id=:tag,total_rows=:total,matched_rows=:matched,review_rows=:review,ambiguous_rows=:ambiguous,unmatched_rows=:unmatched,analyzed_at=NOW(),updated_at=NOW() WHERE id=:id");
            $update->execute([':header' => $headerRow, ':mapping' => json_encode($mapping), ':summary' => json_encode($summary), ':tag' => $tagIds[0], ':total' => $summary['total'], ':matched' => $summary['matched'], ':review' => $summary['review'], ':ambiguous' => $summary['ambiguous'], ':unmatched' => $summary['unmatched'], ':id' => $import['id']]);
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
        return $summary;
    }

    public function apply(array $import, array $selections, int $userId): int
    {
        $tags = array_values(array_filter((array)($import['tags'] ?? []), static fn (array $tag): bool => !empty($tag['is_active'])));
        if ($tags === []) {
            throw new RuntimeException('Die gewählten Tags sind nicht mehr aktiv.');
        }
        $rowsStatement = $this->pdo->prepare('SELECT * FROM customer_reconciliation_rows WHERE import_id=:id ORDER BY source_row_number');
        $rowsStatement->execute([':id' => $import['id']]);
        $rows = $rowsStatement->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $tagged = 0;
        $this->pdo->beginTransaction();
        try {
            $updateRow = $this->pdo->prepare('UPDATE customer_reconciliation_rows SET customer_id=:customer,tag_applied=1,decision_by=:user,decided_at=NOW(),updated_at=NOW() WHERE id=:id AND import_id=:import');
            foreach ($rows as &$row) {
                $rowId = (int)$row['id'];
                $customerId = (int)($selections[$rowId] ?? 0);
                if ($customerId < 1) {
                    continue;
                }
                $allowed = array_map(static fn (array $candidate): int => (int)($candidate['customer_id'] ?? 0), json_decode((string)$row['candidates_json'], true) ?: []);
                if (!in_array($customerId, $allowed, true)) {
                    throw new RuntimeException('Eine gewählte Zuordnung ist für diesen Datensatz nicht zulässig.');
                }
                foreach ($tags as $tag) {
                    $this->tags->assign($customerId, (int)$tag['id'], (int)$import['id'], $userId);
                }
                $updateRow->execute([':customer' => $customerId, ':user' => $userId, ':id' => $rowId, ':import' => $import['id']]);
                $row['customer_id'] = $customerId;
                $row['tag_applied'] = 1;
                $tagged++;
            }
            unset($row);
            $outputRelative = 'customer_reconciliation/'.$import['import_token'].'/result.xlsx';
            $this->writeResult($import, $rows, $tags, $outputRelative);
            $update = $this->pdo->prepare("UPDATE customer_reconciliation_imports SET status='completed',output_path=:path,tagged_rows=:tagged,applied_by=:user,applied_at=NOW(),updated_at=NOW() WHERE id=:id");
            $update->execute([':path' => $outputRelative, ':tagged' => $tagged, ':user' => $userId, ':id' => $import['id']]);
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
        return $tagged;
    }

    private function writeResult(array $import, array $rows, array $tags, string $outputRelative): void
    {
        $customerIds = array_values(array_unique(array_filter(array_map(static fn (array $row): int => (int)($row['customer_id'] ?? 0), $rows))));
        $customers = [];
        if ($customerIds !== []) {
            $placeholders = implode(',', array_fill(0, count($customerIds), '?'));
            $statement = $this->pdo->prepare('SELECT id,main_customer_number,name FROM customers WHERE id IN ('.$placeholders.')');
            $statement->execute($customerIds);
            foreach ($statement->fetchAll(PDO::FETCH_ASSOC) ?: [] as $customer) {
                $customers[(int)$customer['id']] = $customer;
            }
        }
        $results = [];
        foreach ($rows as $row) {
            $customer = $customers[(int)($row['customer_id'] ?? 0)] ?? null;
            $confirmed = !empty($row['tag_applied']) && $customer;
            $results[(int)$row['source_row_number']] = [
                $confirmed ? 'Ja' : 'Nein',
                $confirmed ? 'Bestätigt' : $this->statusLabel((string)$row['match_status']),
                $customer['main_customer_number'] ?? '', $customer['name'] ?? '', (string)$row['match_score'].' %', (string)$row['match_method'],
                $confirmed ? implode(', ', array_map(static fn (array $tag): string => (string)$tag['name'], $tags)) : '', $confirmed ? '' : 'Keine Zuordnung bestätigt',
            ];
        }
        $this->workbooks->appendResults($this->workbooks->absolutePath((string)$import['source_path']), $this->workbooks->absolutePath($outputRelative), (int)$import['header_row'], $results);
    }

    private function customers(): array
    {
        $statement = $this->pdo->query("SELECT id,main_customer_number,name,legal_name,uid_number,zip,city,country_code,email,website FROM customers WHERE status<>'archived'");
        return $statement ? ($statement->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    }

    private function statusLabel(string $status): string
    {
        return ['matched' => 'Sicherer Treffer', 'review' => 'Prüfen', 'ambiguous' => 'Mehrdeutig', 'unmatched' => 'Kein Treffer'][$status] ?? $status;
    }
}
