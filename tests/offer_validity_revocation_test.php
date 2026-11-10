<?php
declare(strict_types=1);
// Angebotsgültigkeit „bis auf Widerruf“ (Nutzerauftrag 06.11.2026): Service, Einstellungen, Formular und
// PDF-Ausgabe ausschließlich bei der Jahresofferte. Nur die vorhandene In-Memory-SQLite-Fixture.
require __DIR__.'/support/offer_pdf_generation_bootstrap.php';

use App\Services\OfferValidityRevocation as Revocation;

$fail = static function(string $message): never { fwrite(STDERR, 'FAIL: '.$message.PHP_EOL); exit(1); };
$assert = static function(bool $ok, string $message) use ($fail): void { if (!$ok) $fail($message); };
$root = dirname(__DIR__);

// 1. Migration additiv und wiederholbar.
$migration = (string)file_get_contents($root.'/_database/migrations/489_offer_validity_revocable.sql');
$assert(substr_count($migration, 'ADD COLUMN IF NOT EXISTS') === 5 && !preg_match('/\b(UPDATE|DELETE|DROP)\b/i', preg_replace('/^--.*$/m', '', $migration)), 'Migration ist nicht rein additiv');

// 2. Fixture: Spalten fehlen zuerst -> Funktion aus, keine Fehler.
$hasCompanies = App\Core\DatabaseSchema::tableExists($contactPdo, 'offer_companies');
if (!$hasCompanies) $contactPdo->exec('CREATE TABLE offer_companies(id INTEGER PRIMARY KEY,name TEXT,number_prefix TEXT,is_active INTEGER DEFAULT 1)');
App\Core\DatabaseSchema::forget($contactPdo);
$assert(!Revocation::companyReady($contactPdo), 'Firmenspalten vor Migration als vorhanden erkannt');
$assert(Revocation::pdfRow($contactPdo, ['valid_until_revocable'=>1,'offer_company_id'=>1], 'annual') === ['Gültigkeit','bis auf Widerruf'], 'Standardtext ohne Firmenspalten fehlt');
foreach (['validity_revocable_enabled INTEGER NOT NULL DEFAULT 0','validity_revocable_default INTEGER NOT NULL DEFAULT 0','validity_revocable_label TEXT','validity_revocable_text TEXT'] as $column) {
    $contactPdo->query('ALTER TABLE offer_companies ADD COLUMN '.$column);
}
if (!App\Core\DatabaseSchema::hasColumn($contactPdo, 'offers', 'valid_until_revocable')) $contactPdo->query('ALTER TABLE offers ADD COLUMN valid_until_revocable INTEGER NOT NULL DEFAULT 0');
App\Core\DatabaseSchema::forget($contactPdo);
$assert(Revocation::companyReady($contactPdo) && Revocation::offerReady($contactPdo), 'Spalten nach Migration nicht erkannt');
$contactPdo->exec("DELETE FROM offer_companies WHERE id IN (901,902,903)");
$contactPdo->exec("INSERT INTO offer_companies(id,name,number_prefix,validity_revocable_enabled,validity_revocable_default,validity_revocable_label,validity_revocable_text) VALUES
    (901,'Firma frei','FA',1,1,NULL,NULL),(902,'Firma eigener Text','FB',1,0,'Widerruf','Widerruf bei veränderter Marktlage vorbehalten'),(903,'Firma aus','FC',0,0,NULL,NULL)");

// 3. Service-Logik.
$assert(Revocation::pdfRow($contactPdo, ['valid_until_revocable'=>1,'offer_company_id'=>901], 'annual') === ['Gültigkeit','bis auf Widerruf'], 'Standardzeile Jahresofferte');
$assert(Revocation::pdfRow($contactPdo, ['valid_until_revocable'=>1,'offer_company_id'=>902], 'annual') === ['Widerruf','Widerruf bei veränderter Marktlage vorbehalten'], 'Eigene Bezeichnung/Text');
$assert(Revocation::pdfRow($contactPdo, ['valid_until_revocable'=>1,'offer_company_id'=>901], 'daily') === null, 'Tagespreisofferte darf keine Zeile erhalten');
$assert(Revocation::pdfRow($contactPdo, ['valid_until_revocable'=>1,'offer_company_id'=>901], null) === null, 'Vorlage ohne PDF-Layoutschlüssel darf keine Zeile erhalten');
$assert(Revocation::pdfRow($contactPdo, ['valid_until_revocable'=>0,'offer_company_id'=>901], 'annual') === null, 'Nicht gesetzter Vorbehalt ausgegeben');
$assert(Revocation::text($contactPdo, ['offer_company_id'=>901]) === '', 'Text ohne Kennzeichen');
$assert(Revocation::groupedText(['Gültigkeit','bis auf Widerruf']) === 'bis auf Widerruf' && Revocation::groupedText(['Widerruf','x']) === 'Widerruf: x', 'Gruppierte Ausgabe');
$texts = Revocation::listTexts($contactPdo, [['id'=>1,'offer_company_id'=>901,'valid_until_revocable'=>1],['id'=>2,'offer_company_id'=>902,'valid_until_revocable'=>1],['id'=>3,'offer_company_id'=>901,'valid_until_revocable'=>0],['id'=>4,'offer_company_id'=>903]]);
$assert($texts === [1=>'bis auf Widerruf',2=>'Widerruf bei veränderter Marktlage vorbehalten'], 'Listentexte: '.json_encode($texts, JSON_UNESCAPED_UNICODE));
$assert(Revocation::listTexts($contactPdo, [['id'=>3,'offer_company_id'=>901]]) === [], 'Liste ohne Kennzeichen fragt Firmen ab');

$company = static fn(int $id): array => $contactPdo->query('SELECT * FROM offer_companies WHERE id='.$id)->fetch(PDO::FETCH_ASSOC);
$assert(Revocation::postedValue([], [], $company(901)) === null, 'Andere Speicherwege dürfen den Wert nicht ändern');
$assert(Revocation::postedValue(['valid_until_revocable_present'=>'1','valid_until_revocable'=>'1'], [], $company(901)) === 1, 'Setzen bei freigeschalteter Firma');
$assert(Revocation::postedValue(['valid_until_revocable_present'=>'1'], ['valid_until_revocable'=>1], $company(901)) === 0, 'Entfernen');
$assert(Revocation::postedValue(['valid_until_revocable_present'=>'1','valid_until_revocable'=>'1'], [], $company(903)) === 0, 'Nicht freigeschaltete Firma darf nicht neu setzen');
$assert(Revocation::postedValue(['valid_until_revocable_present'=>'1','valid_until_revocable'=>'1'], ['valid_until_revocable'=>1], $company(903)) === 1, 'Bestehender Vorbehalt bleibt bei abgeschalteter Firma erhalten');

// 4. Einstellungsvalidierung.
$clean = Revocation::cleanCompanyInput(['present'=>'1','enabled'=>'1','label'=>'  ','text'=>' bis auf Widerruf ']);
$assert($clean === ['validity_revocable_enabled'=>1,'validity_revocable_default'=>0,'validity_revocable_label'=>null,'validity_revocable_text'=>'bis auf Widerruf'], 'Bereinigung: '.json_encode($clean, JSON_UNESCAPED_UNICODE));
foreach ([['unknown'=>'1'], ['label'=>str_repeat('x', 101)], ['text'=>str_repeat('x', 256)], ['text'=>"a\nb"], ['label'=>['x']], 'kein Array'] as $bad) {
    try { Revocation::cleanCompanyInput($bad); $fail('Ungültige Einstellung angenommen: '.json_encode($bad)); } catch (InvalidArgumentException) {}
}

// 5. Verdrahtung Formular, Speichern, Kopieren, Einstellungen, Variablen, Listen.
$read = static fn(string $path): string => (string)file_get_contents($root.'/'.$path);
$checks = [
    'app/Views/offers/form.php' => ['name="valid_until_revocable"', 'valid_until_revocable_present', 'data-validity-revocable-default', 'wc-check__control'],
    'app/Services/OfferFormSaveService.php' => ['OfferValidityRevocation::postedValue($post,$offer,$offerCompany)', "\$validityRevocable=OfferValidityRevocation::postedValue"],
    'app/Services/OfferFormDataService.php' => ["'validityRevocationEnabled'=>OfferValidityRevocation::offerReady"], // auch Mandanten-Angebotspfad (Nutzerauftrag 09.11.2026)
    'app/Services/OfferCloneService.php' => ["'valid_until_revocable'"],
    'app/Services/OfferCreationTemplatePostback.php' => ['valid_until_revocable_present'],
    'app/Tenancy/TenantCompanyContacts.php' => ['cleanCompanyInput', 'UPDATE offer_companies SET validity_revocable_enabled=?', 'Anbietendes Unternehmen gehört nicht zum Mandanten.'],
    'app/Http/Controller/TenantCompanyContactController.php' => ["'company_validity'", 'validityRevocationReady'],
    'app/Views/settings/company-contact.php' => ['company_validity[', '[present]', 'Bei neuen Angeboten vorbelegen'],
    'app/Services/OfferTextVariableService.php' => ['{offer.valid_until_revocable}', '{{offer.valid_until_revocable}}'],
    'app/Services/OfferMailVariableMap.php' => ['{offer.valid_until_revocable}'],
    'app/Services/EditorVariableCatalogService.php' => ['offer.valid_until_revocable'],
    'app/Services/OfferListRowService.php' => ['OfferValidityRevocation::listTexts'],
    'app/Views/offers/list-table.php' => ["\$offer['validity_revocation_text']"],
    'app/Services/OfferShowDataService.php' => ['OfferValidityRevocation::text($pdo,$offer)'],
    'app/Views/offers/show.php' => ["\$o['validity_revocation_text']"],
];
foreach ($checks as $path => $needles) foreach ($needles as $needle) $assert(str_contains($read($path), $needle), $path.' enthält nicht: '.$needle);
$assert(!str_contains($read('app/Tenancy/TenantOfferPdfText.php'), 'valid_until_revocable'), 'Mandanten-PDF-Pfad unbeabsichtigt geändert');

// 6. Echte PDF-Ausgabe (mPDF): Deckblatt (Standardlayout) und Einleitung (Metadaten, inline/gruppiert/Zahlung).
$pdftotext = trim((string)shell_exec('command -v pdftotext'));
if ($pdftotext === '') $fail('pdftotext fehlt für die PDF-Textprüfung');
if (!App\Core\DatabaseSchema::tableExists($contactPdo, 'offer_templates')) $contactPdo->exec('CREATE TABLE offer_templates(id INTEGER PRIMARY KEY,pdf_layout_key TEXT,pdf_cover_intro_mode TEXT,pdf_cover_layout_json TEXT,pdf_intro_layout_json TEXT)');
App\Core\DatabaseSchema::forget($contactPdo);
$contactPdo->exec('DELETE FROM offer_templates WHERE id IN (801,802)');
$templateInsert = $contactPdo->prepare('INSERT INTO offer_templates(id,pdf_layout_key,pdf_cover_intro_mode,pdf_cover_layout_json,pdf_intro_layout_json) VALUES(?,?,?,?,?)');
$templateInsert->execute([801,'annual','separate',null,null]);
$templateInsert->execute([802,'daily','separate',null,null]);
contactTestSettings(['pdf_toc_enabled'=>'0']);
$settings = ['font_family'=>'Helvetica','font_size_base'=>10,'font_size_heading'=>16];
$pdfText = static function(array $offer) use ($contactPdo, $settings, $pdftotext): string {
    $file = tempnam(sys_get_temp_dir(), 'wc-revocation-').'.pdf';
    file_put_contents($file, App\Services\OfferPdfGenerationService::render($contactPdo, $offer, pdfGenerationTestRows(), $settings, null, null));
    $text = (string)shell_exec(escapeshellarg($pdftotext).' -layout '.escapeshellarg($file).' - 2>/dev/null');
    @unlink($file);
    return preg_replace('/\s+/u', ' ', $text);
};
$base = pdfGenerationTestOffer(['valid_from'=>'2027-01-01','valid_until'=>'2027-12-31','offer_company_id'=>901]);
$annualFlagged = $pdfText($base + ['template_id'=>801,'valid_until_revocable'=>1]);
$assert(str_contains($annualFlagged, 'Gültigkeit: bis auf Widerruf'), 'Jahresofferte Deckblatt ohne Widerrufszeile: '.mb_substr($annualFlagged, 0, 600));
$assert(str_contains($annualFlagged, '2027-12-31') || str_contains($annualFlagged, '31.12.2027'), 'Datum „Gültig bis“ fehlt neben dem Vorbehalt');
$assert(!str_contains($pdfText($base + ['template_id'=>801,'valid_until_revocable'=>0]), 'bis auf Widerruf'), 'Jahresofferte ohne Kennzeichen zeigt Vorbehalt');
$assert(!str_contains($pdfText($base + ['template_id'=>802,'valid_until_revocable'=>1]), 'bis auf Widerruf'), 'Tagespreisofferte zeigt Vorbehalt');
$custom = $pdfText(['offer_company_id'=>902] + $base + ['template_id'=>801,'valid_until_revocable'=>1]);
$assert(str_contains($custom, 'Widerruf: Widerruf bei veränderter Marktlage vorbehalten'), 'Eigener Text fehlt im PDF');

$intro = App\Services\OfferPdfIntroLayout::values(['layout'=>'metadata']);
$cover = App\Services\OfferPdfCoverLayout::values(['layout'=>'stacked']);
foreach (['inline'=>['contact_layout'=>'inline'], 'grouped'=>['contact_layout'=>'grouped']] as $case => $introValues) {
    $contactPdo->prepare('UPDATE offer_templates SET pdf_cover_layout_json=?,pdf_intro_layout_json=? WHERE id IN (801,802)')->execute([json_encode($cover), json_encode(App\Services\OfferPdfIntroLayout::values(['layout'=>'metadata'] + $introValues))]);
    $text = $pdfText($base + ['template_id'=>801,'valid_until_revocable'=>1]);
    $assert(substr_count($text, 'bis auf Widerruf') === 1, $case.': Vorbehalt nicht genau einmal in der Einleitung: '.mb_substr($text, 0, 600));
    $assert(!str_contains($pdfText($base + ['template_id'=>802,'valid_until_revocable'=>1]), 'bis auf Widerruf'), $case.': Tagespreisofferte zeigt Vorbehalt');
}

// 7. Gruppierte HTML-Bausteine direkt (inkl. Escaping).
$views = new App\Views\ViewRenderer();
$grouped = $views->render('offers/pdf/introduction-contacts', ['dateRows'=>[['Gültig von:','01.01.2027'],['Gültig bis:','31.12.2027']],'contactGroups'=>[],'layout'=>$intro,'skipDates'=>false,'revocationGroupedText'=>'bis <auf> Widerruf']);
$assert(str_contains($grouped, 'bis:</td>') && str_contains($grouped, 'bis &lt;auf&gt; Widerruf</td>') && substr_count($grouped, '<tr>') === 3, 'Gruppierte Gültigkeit');
$payment = $views->render('offers/pdf/introduction-payment', ['dateRows'=>[['Gültig von:','01.01.2027'],['Gültig bis:','31.12.2027']],'paymentTerms'=>'30 Tage','revocationGroupedText'=>'']);
$assert(!str_contains($payment, 'Widerruf') && substr_count($payment, '<tr>') === 3, 'Zahlungslayout ohne Vorbehalt verändert');

echo "offer_validity_revocation_test: OK\n";
