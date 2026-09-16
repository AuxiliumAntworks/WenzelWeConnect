<?php
declare(strict_types=1);

namespace App\Services {
    // Isolate the HTTP upload and company-schema boundaries; use real storage,
    // fileinfo, SQL, filename normalization and document retrieval below.
    function is_uploaded_file(string $path): bool { return isset($GLOBALS['filenameUploads'][$path]) && is_file($path); }
    function move_uploaded_file(string $source, string $target): bool { return is_uploaded_file($source) && rename($source, $target); }
    final class OfferCompanyService {
        public static function ensureSchema(\PDO $pdo): void {}
        public static function defaultId(\PDO $pdo): int { return 0; }
    }
}

namespace {
    require dirname(__DIR__).'/vendor/autoload.php';

    use App\Services\CustomerDocumentService;
    use App\Services\NewsletterService;

    function db_table_exists(PDO $pdo, string $table): bool {
        $statement = $pdo->prepare('SELECT 1 FROM sqlite_master WHERE type="table" AND name=:name');
        $statement->execute([':name'=>$table]);
        return (bool)$statement->fetchColumn();
    }
    function db_has_column(PDO $pdo, string $table, string $column): bool {
        return in_array($column, array_column($pdo->query('PRAGMA table_info('.$table.')')->fetchAll(), 'name'), true);
    }
    function db_column_exists(string $table, string $column): bool { return db_has_column($GLOBALS['filenamePdo'], $table, $column); }
    function filenameCheck(bool $condition, string $message): void { if (!$condition) { throw new RuntimeException($message); } }

    $pdoClass = class_exists(\Pdo\Sqlite::class) ? \Pdo\Sqlite::class : PDO::class;
    $pdo = new $pdoClass('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $GLOBALS['filenamePdo'] = $pdo;
    (new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
    $createFunction = method_exists($pdo, 'createFunction') ? 'createFunction' : 'sqliteCreateFunction';
    $pdo->$createFunction('NOW', static fn(): string => '2026-09-10 12:00:00');
    $pdo->$createFunction('IF', static fn($condition, $yes, $no) => $condition ? $yes : $no);
    foreach ([
        'newsletter_attachment_categories (id INTEGER PRIMARY KEY, name TEXT, sort_order INTEGER, is_active INTEGER, archived_at TEXT)',
        'newsletter_global_attachments (id INTEGER PRIMARY KEY, category_id INTEGER, display_name TEXT, original_name TEXT, storage_path TEXT, public_token TEXT, mime_type TEXT, size_bytes INTEGER, is_active INTEGER, archived_at TEXT, created_by INTEGER, updated_by INTEGER, created_at TEXT, updated_at TEXT)',
        'newsletter_campaign_global_attachments (campaign_id INTEGER, attachment_id INTEGER)',
        'newsletter_campaign_attachments (id INTEGER PRIMARY KEY, campaign_id INTEGER, original_name TEXT, storage_path TEXT, public_token TEXT, mime_type TEXT, size_bytes INTEGER, created_by INTEGER, created_at TEXT)',
        'newsletter_campaigns (id INTEGER PRIMARY KEY, list_id INTEGER, status TEXT, content_json TEXT, attachments_as_links INTEGER)',
        'newsletter_recipient_lists (id INTEGER PRIMARY KEY, name TEXT, recipient_count INTEGER)',
        'customers (id INTEGER PRIMARY KEY, name TEXT)',
        'offers (id INTEGER PRIMARY KEY, customer_id INTEGER)',
        'customer_documents (id INTEGER PRIMARY KEY, customer_id INTEGER, customer_contact_id INTEGER, offer_id INTEGER, offer_company_id INTEGER, document_date TEXT, document_type TEXT, title TEXT, original_name TEXT, stored_name TEXT, mime_type TEXT, file_size INTEGER, storage_path TEXT, status TEXT, public_token TEXT, created_by INTEGER, updated_by INTEGER, created_at TEXT, updated_at TEXT)',
        'customer_document_attachments (id INTEGER)',
        'customer_document_approvals (id INTEGER)',
        'customer_document_access_log (id INTEGER)',
        'customer_document_events (id INTEGER PRIMARY KEY, document_id INTEGER, event_type TEXT, user_id INTEGER, recipient_email TEXT, comment TEXT, metadata_json TEXT, created_at TEXT)',
    ] as $table) { $pdo->exec('CREATE TABLE '.$table); }
    $id = random_int(1000000000, 2000000000);
    $pdo->exec("INSERT INTO newsletter_attachment_categories VALUES (1,'Präsentationen',1,1,NULL)");
    $pdo->exec("INSERT INTO newsletter_campaigns VALUES ($id,NULL,'draft','[]',1)");
    $pdo->exec("INSERT INTO customers VALUES ($id,'Müller & Söhne')");
    $pdo->exec("INSERT INTO offers VALUES (1,$id)");
    $root = dirname(__DIR__).'/storage';
    $temporaryFiles = [];
    $storedFiles = [];
    $bytes = "%PDF-1.4\n% Größe für Österreich\n%%EOF\n";
    $upload = static function (string $name) use (&$temporaryFiles, $bytes): array {
        $path = tempnam(sys_get_temp_dir(), 'filename-upload-');
        file_put_contents($path, $bytes);
        $temporaryFiles[] = $path;
        $GLOBALS['filenameUploads'][$path] = true;
        return ['name'=>$name, 'tmp_name'=>$path, 'error'=>UPLOAD_ERR_OK, 'size'=>strlen($bytes)];
    };
    try {
        $service = new NewsletterService($pdo);
        $name = "Gro\u{0308}ße fu\u{0308}r O\u{0308}sterreich.pdf";
        $expected = 'Groesse_fuer_Oesterreich.pdf';
        $global = $service->saveGlobalAttachment($upload($name), 'Präsentation für Österreich', 1, 7);
        $storedFiles[] = $root.'/'.$global['storage_path'];
        filenameCheck($global['original_name'] === $expected, 'Global attachment filename must transliterate decomposed umlauts.');
        filenameCheck($global['display_name'] === 'Präsentation für Österreich', 'The display label retains its umlauts.');
        $download = $service->publicAttachment($global['public_token']);
        filenameCheck($download !== null && $download['original_name'] === $expected, 'Download must use the filename with its extension, not the display label.');
        filenameCheck(file_get_contents($download['absolute_path']) === $bytes, 'Global upload bytes remain unchanged.');
        $duplicate = $service->saveGlobalAttachment($upload($expected), 'Zweite Präsentation', 1, 7);
        filenameCheck($duplicate['original_name'] === $expected && $duplicate['storage_path'] !== $global['storage_path'], 'Names that normalize identically must not overwrite each other.');

        $pdo->prepare('INSERT INTO newsletter_campaign_global_attachments VALUES (:campaign,:attachment)')->execute([':campaign'=>$id, ':attachment'=>$global['id']]);
        $service->saveAttachments($id, $upload('Änderung der Größe.pdf'), [], 7);
        $campaignFile = $pdo->query('SELECT * FROM newsletter_campaign_attachments')->fetch();
        $storedFiles[] = $root.'/'.$campaignFile['storage_path'];
        filenameCheck($campaignFile['original_name'] === 'Aenderung_der_Groesse.pdf', 'Campaign upload uses the same filename rule.');
        $mailFiles = (new ReflectionMethod(NewsletterService::class, 'mailAttachments'))->invoke($service, $id);
        filenameCheck(array_column($mailFiles, 'name') === ['Aenderung_der_Groesse.pdf', $expected], 'Mail attachments retain normalized filenames and extensions.');
        filenameCheck(array_column($mailFiles, 'content') === [$bytes, $bytes], 'Prepared mail attachments retain uploaded bytes; no mail is sent.');

        $documentId = CustomerDocumentService::storeUpload($pdo, $id, null, 1, $upload($name), 7);
        $importId = CustomerDocumentService::storeExternalBytes($pdo, $id, 'Müller Straße.pdf', 'application/pdf', $bytes, 7);
        $rows = $pdo->query('SELECT * FROM customer_documents ORDER BY id')->fetchAll();
        foreach ($rows as $row) { $storedFiles[] = $root.'/customer_documents/'.$row['storage_path']; }
        filenameCheck(array_column($rows, 'original_name') === [$expected, 'Mueller_Strasse.pdf'], 'Customer/offer uploads and imported attachments normalize filenames.');
        filenameCheck((int)$rows[0]['id'] === $documentId && (int)$rows[0]['offer_id'] === 1 && (int)$rows[1]['id'] === $importId, 'Document and offer assignments remain intact.');
        foreach ($rows as $row) {
            filenameCheck(str_ends_with($row['stored_name'], '_'.$row['original_name']), 'Stored filename contains normalized document name.');
            filenameCheck(file_get_contents(CustomerDocumentService::absoluteStoredPath($row)) === $bytes, 'Customer document bytes remain intact.');
        }
        echo "document filename upload tests passed\n";
    } finally {
        // Clean up only paths created by this test, including files saved before a failed assertion.
        foreach (['newsletter_global_attachments', 'newsletter_campaign_attachments'] as $table) {
            foreach ($pdo->query('SELECT storage_path FROM '.$table)->fetchAll(PDO::FETCH_COLUMN) as $path) { $storedFiles[] = $root.'/'.$path; }
        }
        foreach ($pdo->query('SELECT storage_path FROM customer_documents')->fetchAll(PDO::FETCH_COLUMN) as $path) { $storedFiles[] = $root.'/customer_documents/'.$path; }
        foreach (array_unique(array_merge($temporaryFiles, $storedFiles)) as $file) { if (is_file($file)) { unlink($file); } }
        foreach ([$root.'/newsletters/'.$id, $root.'/customer_documents/'.$id] as $directory) { if (is_dir($directory)) { rmdir($directory); } }
    }
}
