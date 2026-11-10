<?php
declare(strict_types=1);
// Nutzerauftrag 09.11.2026: „bis auf Widerruf“ auch im Mandanten-PDF (z. B. WeCombi), wie im Wenzel-PDF nur Jahresofferte,
// ausschließlich aus dem erfassten Stand (Angebotskennzeichen + Firmeneinstellung), ohne Livezugriff.
require __DIR__.'/tenant_offer_pdf_intro_parity_test.php';
$pdo = $contactPdo;
$out = sys_get_temp_dir().'/weconnect-tenant-revocation';
if (!is_dir($out)) mkdir($out, 0700, true);
use App\Services\OfferValidityRevocation as Revocation;

$compose = static fn(array $stand): string => (new App\Tenancy\TenantOfferPdfDocument())->compose($stand)['body_html'];
$annual = $stand;
$annual['content']['offer']['template_id'] = 202;
$annual['catalogs']['template'][202] = ['id'=>202,'pdf_layout_key'=>'annual'];
unset($annual['sha256']);
$companyId = (int)($annual['content']['offer']['offer_company_id'] ?? 0) ?: 2;
$annual['content']['offer']['offer_company_id'] = $companyId;
$annual['parties']['company']['id'] = $companyId;
$text = 'und bis auf Widerruf';

$plain = $compose($annual);
contactRoleAssert(!str_contains($plain, $text), 'Ohne Kennzeichen erscheint der Vorbehalt');

$flagged = $annual;
$flagged['content']['offer']['valid_until_revocable'] = 1;
$flagged['parties']['company'] += ['validity_revocable_enabled'=>1,'validity_revocable_default'=>1,'validity_revocable_label'=>null,'validity_revocable_text'=>$text];
contactRoleAssert(Revocation::pdfRowFromStand($flagged) === ['Gültigkeit', $text], 'Zeile aus Stand: '.json_encode(Revocation::pdfRowFromStand($flagged), JSON_UNESCAPED_UNICODE));
$count = $pdo->queryCount;
$html = $compose($flagged);
contactRoleAssert($count === $pdo->queryCount, 'Vorbehalt wurde live aus der Datenbank gelesen');
contactRoleAssert(substr_count($html, $text) === 1, 'Vorbehalt nicht genau einmal im Mandanten-PDF');
contactRoleAssert(str_contains($html, 'Gültigkeit:</th><td>'.$text) || str_contains($html, 'Gültigkeit:'), 'Bezeichnung fehlt');

// Ohne erfasste Firmeneinstellung (älterer Stand): Standardtext wie im Wenzel-PDF.
$old = $flagged; foreach (Revocation::COMPANY_COLUMNS as $c) unset($old['parties']['company'][$c]);
contactRoleAssert(str_contains($compose($old), Revocation::DEFAULT_TEXT), 'Standardtext ohne Firmeneinstellung fehlt');

// Eigene Bezeichnung, fremde Firma im Stand und Tagespreisofferte.
$label = $flagged; $label['parties']['company']['validity_revocable_label'] = 'Widerruf';
contactRoleAssert(str_contains($compose($label), 'Widerruf:'), 'Eigene Bezeichnung fehlt');
$foreign = $flagged; $foreign['parties']['company']['id'] = $companyId + 999;
contactRoleAssert(Revocation::pdfRowFromStand($foreign) === ['Gültigkeit', Revocation::DEFAULT_TEXT], 'Fremde Firmeneinstellung übernommen');
$daily = $flagged; $daily['catalogs']['template'][202]['pdf_layout_key'] = 'daily';
contactRoleAssert(!str_contains($compose($daily), $text), 'Tagespreisofferte zeigt Vorbehalt');
$none = $flagged; unset($none['catalogs']['template'][202]['pdf_layout_key']);
contactRoleAssert(!str_contains($compose($none), $text), 'Vorlage ohne Layoutschlüssel zeigt Vorbehalt');

// Echte PDF-Ausgabe.
$flagged['sha256'] = hash('sha256', json_encode($flagged, JSON_THROW_ON_ERROR));
$pdfFile = $out.'/tenant-validity-revocation.pdf';
file_put_contents($pdfFile, (new App\Tenancy\TenantOfferPdfRenderer($out.'/mpdf'))->render($flagged));
$pdftotext = trim((string)shell_exec('command -v pdftotext'));
if ($pdftotext !== '') {
    $pdfText = (string)shell_exec(escapeshellarg($pdftotext).' -layout '.escapeshellarg($pdfFile).' -');
    contactRoleAssert(str_contains($pdfText, $text), 'Vorbehalt fehlt im gerenderten Mandanten-PDF');
} else {
    echo "Hinweis: pdftotext nicht verfügbar, Textprüfung des PDFs übersprungen.\n";
}
echo "PASS: tenant PDF shows revocation row for annual only, from captured stand, default/custom label, foreign company, daily/no key unchanged.\n";
