<?php
declare(strict_types=1);

require dirname(__DIR__).'/app/Services/UploadFilename.php';

use App\Services\UploadFilename;

$cases = [
    ['Größe für Österreich.pdf', 'Groesse_fuer_Oesterreich.pdf'],
    ['äöüÄÖÜßẞ.txt', 'aeoeueAeOeUessSS.txt'],
    ["Gro\u{0308}ße fu\u{0308}r O\u{0308}sterreich.pdf", 'Groesse_fuer_Oesterreich.pdf'],
    ["A\u{0308}O\u{0308}U\u{0308}.xlsx", 'AeOeUe.xlsx'],
    ['C:\\fakepath\\Müller & Söhne.PDF', 'Mueller_Soehne.PDF'],
    ['../../Änderung.docx', 'Aenderung.docx'],
    ["\"Größe\"\r\n2026.pdf", 'Groesse_2026.pdf'],
    ['Bericht-2026_v1.2.pdf', 'Bericht-2026_v1.2.pdf'],
    ['0', '0'],
    ['', 'dokument'],
    ['...___---', 'dokument'],
    ["\xFF\xFE", 'dokument'],
];
foreach ($cases as [$input, $expected]) {
    $actual = UploadFilename::normalize($input);
    if ($actual !== $expected) { throw new RuntimeException('Unexpected filename: '.$actual.'; expected '.$expected); }
    if (UploadFilename::normalize($actual) !== $actual) { throw new RuntimeException('Normalization must be idempotent.'); }
}
foreach ([120, 200] as $limit) {
    $actual = UploadFilename::normalize(str_repeat('Änderung_', 50).'.xlsx', 'dokument', $limit);
    if (strlen($actual) > $limit || !str_starts_with($actual, 'Aenderung_') || !str_ends_with($actual, '.xlsx')) {
        throw new RuntimeException('Long filename must retain its beginning and extension within the storage limit.');
    }
}
if (UploadFilename::normalize('', 'Änhang.pdf') !== 'Aenhang.pdf') { throw new RuntimeException('Fallback is normalized too.'); }
echo "upload filename tests passed\n";
