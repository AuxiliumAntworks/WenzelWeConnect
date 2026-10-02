<?php
declare(strict_types=1);

namespace App\Services {
    // Isolate schema/activity dependencies and the HTTP upload boundary. MIME
    // detection, filesystem storage and document SQL use their real implementations.
    final class TenderSchemaService {
        public static function schemaEnsure(\PDO $pdo): void {}
    }
    final class TenderRepository {
        public static array $events = [];
        public static function activity(\PDO $pdo, int $id, string $event, string $message, array $context): void {
            self::$events[] = [$id, $event, $context];
        }
    }
    function current_user_id(): int { return 7; }
    function is_uploaded_file(string $path): bool {
        return isset($GLOBALS['tenderTestUploads'][$path]) && \is_file($path);
    }
    function move_uploaded_file(string $source, string $target): bool {
        return is_uploaded_file($source) && \rename($source, $target);
    }
}

namespace {
    use App\Services\TenderDocumentService;
    use App\Services\TenderRepository;

    require dirname(__DIR__).'/app/Services/UploadFilename.php';
    require dirname(__DIR__).'/app/Services/TenderDocumentService.php';
    require dirname(__DIR__).'/app/Services/TenderDocumentContentGuard.php';

    function tenderUploadAssert(bool $condition, string $message): void {
        if (!$condition) { throw new RuntimeException($message); }
    }
    $pdoClass = class_exists(\Pdo\Sqlite::class) ? \Pdo\Sqlite::class : PDO::class;
    $pdo = new $pdoClass('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $createFunction = method_exists($pdo, 'createFunction') ? 'createFunction' : 'sqliteCreateFunction';
    $pdo->$createFunction('NOW', static fn(): string => '2026-09-09 12:00:00');
    $pdo->exec('CREATE TABLE tender_documents (id INTEGER PRIMARY KEY, tender_id INTEGER, document_group TEXT, original_name TEXT, storage_path TEXT, mime_type TEXT, size_bytes INTEGER, version_no INTEGER, note TEXT, uploaded_by INTEGER, created_at TEXT)');
    $id = random_int(1000000000, 2000000000);
    $pdo->exec('CREATE TABLE tenders(id INTEGER PRIMARY KEY)');
    $pdo->exec('INSERT INTO tenders VALUES('.$id.')');
    $root = dirname(__DIR__).'/storage';
    $temporaryFiles = [];
    $upload = static function (string $name, string $bytes) use (&$temporaryFiles): array {
        $path = tempnam(sys_get_temp_dir(), 'tender-upload-');
        file_put_contents($path, $bytes);
        $temporaryFiles[] = $path;
        $GLOBALS['tenderTestUploads'][$path] = true;
        return ['name'=>[$name], 'tmp_name'=>[$path], 'error'=>[UPLOAD_ERR_OK], 'size'=>[strlen($bytes)]];
    };
    try {
        $bytes = "%PDF-1.4\n% Ausschreibung für Österreich\n%%EOF\n";
        $result = TenderDocumentService::storeDocuments($pdo, $id, 'original', $upload('Ausschreibung Österreich.pdf', $bytes), 'Prüfung');
        tenderUploadAssert($result === ['count'=>1, 'errors'=>[]], 'PDF upload must succeed.');
        $row = $pdo->query('SELECT * FROM tender_documents')->fetch(PDO::FETCH_ASSOC);
        tenderUploadAssert($row['mime_type'] === 'application/pdf', 'Use real fileinfo MIME detection.');
        tenderUploadAssert($row['original_name'] === 'Ausschreibung_Oesterreich.pdf' && $row['note'] === 'Prüfung', 'Transliterate filename; preserve umlauts in document notes.');
        tenderUploadAssert((int)$row['tender_id'] === $id && (int)$row['uploaded_by'] === 7, 'Preserve document ownership.');
        tenderUploadAssert(file_get_contents($root.'/tender_documents/'.$row['storage_path']) === $bytes, 'Preserve uploaded bytes.');
        tenderUploadAssert(str_ends_with($row['storage_path'], '_Ausschreibung_Oesterreich.pdf'), 'Stored filename retains transliterated umlauts.');
        tenderUploadAssert(count(TenderRepository::$events) === 1, 'Record successful upload activity.');

        // A misleading extension must not bypass the actual MIME check, in
        // either document or chat uploads. Both paths instantiate native finfo.
        foreach (['documents', 'chat'] as $kind) {
            $files = $upload('scheinbar.pdf', '<?php echo "not a PDF";');
            $result = $kind === 'documents'
                ? TenderDocumentService::storeDocuments($pdo, $id, 'original', $files)
                : TenderDocumentService::storeMessageAttachments($pdo, $id, 1, 1, $files);
            tenderUploadAssert($result['count'] === 0 && count($result['errors']) === 1, $kind.': reject forbidden MIME.');
            tenderUploadAssert(str_contains($result['errors'][0], 'Dateityp nicht erlaubt'), $kind.': explain rejection.');
        }
        tenderUploadAssert((int)$pdo->query('SELECT COUNT(*) FROM tender_documents')->fetchColumn() === 1, 'Rejected files must not create documents.');
        $duplicate=TenderDocumentService::storeDocuments($pdo,$id,'final',$upload('Ganz anderer Name.pdf',$bytes));
        tenderUploadAssert($duplicate['count']===0&&str_contains($duplicate['errors'][0], 'denselben Dateiinhalt'),'Renamed original accepted as result');
        tenderUploadAssert((int)$pdo->query('SELECT COUNT(*) FROM tender_documents')->fetchColumn()===1,'Duplicate left a row');
        $changed=TenderDocumentService::storeDocuments($pdo,$id,'final',$upload('Ausschreibung Österreich.pdf',$bytes.'Changed'));
        tenderUploadAssert($changed===['count'=>1,'errors'=>[]],'Same filename with changed bytes rejected');
        $reverse=TenderDocumentService::storeDocuments($pdo,$id,'original',$upload('Anderes Original.pdf',$bytes.'Changed'));
        tenderUploadAssert($reverse['count']===0&&str_contains($reverse['errors'][0],'denselben Dateiinhalt'),'Result accepted as original');
        $working=TenderDocumentService::storeDocuments($pdo,$id,'working',$upload('Bearbeitung.pdf',$bytes));
        tenderUploadAssert($working===['count'=>1,'errors'=>[]],'Intermediate copies disallowed');
        tenderUploadAssert(count(glob($root.'/tender_documents/'.$id.'/*'))===3&&!$pdo->inTransaction(),'Rejected duplicate left file or transaction');
        echo "tender document upload tests passed\n";
    } finally {
        foreach ($temporaryFiles as $file) { if (is_file($file)) { unlink($file); } }
        foreach (glob($root.'/tender_documents/'.$id.'/*') ?: [] as $file) { unlink($file); }
        foreach ([$root.'/tender_documents/'.$id, $root.'/tender_message_attachments/'.$id.'/1', $root.'/tender_message_attachments/'.$id] as $directory) {
            if (is_dir($directory)) { rmdir($directory); }
        }
    }
}
