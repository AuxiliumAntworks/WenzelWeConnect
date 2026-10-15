<?php
declare(strict_types=1);

use App\Services\CustomerDocumentService;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

require dirname(__DIR__).'/vendor/autoload.php';

$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$generated = [];
$tempRoot = '/private/tmp/weconnect-letterhead-test-'.bin2hex(random_bytes(6));
if (!mkdir($tempRoot, 0700)) throw new RuntimeException('Testverzeichnis konnte nicht erstellt werden.');

$createPdf = static function (string $name, string $marker) use ($tempRoot): string {
    $path = $tempRoot.'/'.$name.'.pdf';
    $pdf = new Mpdf(['tempDir'=>$tempRoot, 'format'=>'A4']);
    $pdf->WriteHTML('<div style="font-size:28pt">'.htmlspecialchars($marker, ENT_QUOTES, 'UTF-8').'</div>');
    $pdf->Output($path, Destination::FILE);
    return $path;
};
$check = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};

try {
    $pdo->beginTransaction(); // Prevent OfferCompanyService from changing the synthetic schema.
    $pdo->exec('CREATE TABLE offer_companies (
        id INTEGER PRIMARY KEY, name TEXT, number_prefix TEXT,
        is_default INTEGER, is_active INTEGER, sort_order INTEGER,
        letterhead_path TEXT, document_letterhead_path TEXT,
        document_following_letterhead_path TEXT
    )');
    $pdo->exec('CREATE TABLE offer_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT, is_active INTEGER)');
    $globalFirst = $createPdf('global-first', 'LETTER FIRST A');
    $globalFollowing = $createPdf('global-following', 'LETTER FOLLOWING');
    $offer = $createPdf('offer', 'OFFER LETTERHEAD');
    $companyFirst = $createPdf('company-first', 'COMPANY LETTER');
    $companyFollowing = $createPdf('company-following', 'COMPANY FOLLOWING');
    $stmt = $pdo->prepare('INSERT INTO offer_companies VALUES (?,?,?,?,?,?,?,?,?)');
    $stmt->execute([1, 'Standard', 'ST', 1, 1, 10, $offer, null, null]);
    $stmt->execute([2, 'Andere Firma', 'AF', 0, 1, 20, $offer, null, null]);
    $stmt = $pdo->prepare('INSERT INTO offer_settings VALUES (?,?,1)');
    $stmt->execute(['customer_document_letterhead_path', $globalFirst]);
    $stmt->execute(['customer_document_following_letterhead_path', $globalFollowing]);
    $standard = ['offer_company_id'=>1];
    $other = ['offer_company_id'=>2];
    $check(CustomerDocumentService::letterheadPath($pdo, $standard) === realpath($globalFirst),
        'Standardfirma verwendet nicht das eigene Anschreiben-Briefpapier.');
    $check(CustomerDocumentService::followingPageLetterheadPath($pdo, $standard) === realpath($globalFollowing),
        'Standardfirma verwendet nicht die Anschreiben-Folgeseite.');
    $check(CustomerDocumentService::letterheadPath($pdo, $other) === $offer,
        'Andere Firma hat ihren bisherigen Angebotsbriefpapier-Fallback verloren.');
    $check(CustomerDocumentService::followingPageLetterheadPath($pdo, $other) === null,
        'Andere Firma übernimmt fremdes Folgeseiten-Briefpapier.');

    $pdo->exec('UPDATE offer_companies SET document_letterhead_path='.$pdo->quote($companyFirst).',
        document_following_letterhead_path='.$pdo->quote($companyFollowing).' WHERE id=1');
    $check(CustomerDocumentService::letterheadPath($pdo, $standard) === $companyFirst,
        'Firmeneigenes Anschreiben-Briefpapier wurde übergangen.');
    $check(CustomerDocumentService::followingPageLetterheadPath($pdo, $standard) === $companyFollowing,
        'Firmeneigene Anschreiben-Folgeseite wurde übergangen.');
    $pdo->exec('UPDATE offer_companies SET document_letterhead_path=NULL, document_following_letterhead_path=NULL WHERE id=1');

    $firstCombined = CustomerDocumentService::documentLetterheadTemplatePath($pdo, $standard);
    $generated[] = $firstCombined;
    $check(is_file($firstCombined), 'Kombiniertes Briefpapier fehlt.');
    $firstMtime = filemtime($globalFirst);
    $replacement = $createPdf('replacement', 'LETTER FIRST B');
    $check(copy($replacement, $globalFirst), 'Ersatzvorlage konnte nicht kopiert werden.');
    touch($globalFirst, $firstMtime);
    clearstatcache(true, $globalFirst);
    $secondCombined = CustomerDocumentService::documentLetterheadTemplatePath($pdo, $standard);
    $generated[] = $secondCombined;
    $check($secondCombined !== $firstCombined, 'Geänderte PDF-Bytes mit älterem Zeitstempel verwenden den alten Cache.');
    $pages = (new Mpdf(['tempDir'=>$tempRoot]))->setSourceFile($secondCombined);
    $check($pages === 2, 'Kombiniertes Briefpapier hat nicht zwei Seiten.');
    if (isset($argv[1])) {
        $letter = new Mpdf(['tempDir'=>$tempRoot, 'format'=>'A4', 'margin_top'=>60]);
        $letter->SetDocTemplate($secondCombined, true);
        $letter->WriteHTML('ANSCHREIBEN SEITE EINS<pagebreak />ANSCHREIBEN SEITE ZWEI');
        $letter->Output($argv[1], Destination::FILE);
    }
    echo "customer_document_letterhead_selection_test: ok\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
    foreach (array_unique($generated) as $file) {
        if (is_file($file)) unlink($file);
    }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($tempRoot, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $entry) {
        $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($tempRoot);
}
