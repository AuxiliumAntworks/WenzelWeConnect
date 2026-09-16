<?php
declare(strict_types=1);
require __DIR__.'/support/portal_reminder_lead_bootstrap.php';
use App\Services\LeadSalesPotentialService as Potential;
use App\Services\LeadPdfService;
use App\Views\LeadPdfRenderer;

$pdo = domainFixture();
$lead = App\Services\LeadDataService::find($pdo,31);
$labels = App\Services\LeadCatalogService::statuses($pdo,false);
$attendees = [['display_name'=>'Anna Beispiel','email'=>'anna@example.test','attendee_type'=>'external']];
$render = static fn(?array $potential) => LeadPdfRenderer::render($lead,[],[],[],$attendees,$labels,'dejavusans',10,[],$potential)[1];
foreach (['year'=>'pro Jahr','month'=>'pro Monat','week'=>'pro Woche'] as $period=>$label) {
    $summary = Potential::pdfSummary(['expected_revenue'=>'25000.50','expected_revenue_period'=>$period,'offer_types_json'=>'["tenders","daily_prices","offers","offers"]']);
    mailSame('25.000,50 EUR '.$label,$summary['revenue'],'Revenue includes period');
    mailSame('Tagespreise, Angebote, Ausschreibungen',$summary['types'],'All selected types once in catalogue order');
    $html = $render($summary);
    mailCheck(strpos($html,'>Stammdaten<') < strpos($html,'>Potential<') && strpos($html,'>Potential<') < strpos($html,'>Teilnehmer<'),'Section is between master data and participants');
    mailCheck(str_contains($html,'Erwarteter Umsatz im Zeitraum'),'Revenue label');
    mailCheck(str_contains($html,'Art der Angebote'),'Offer type label');
}
foreach ([[],['expected_revenue'=>'100'],['offer_types_json'=>'["offers"]'],['expected_revenue'=>'','offer_types_json'=>'["offers"]'],['expected_revenue'=>'100','offer_types_json'=>'[]'],['expected_revenue'=>'100','offer_types_json'=>'broken'],['expected_revenue'=>'100','offer_types_json'=>'["unknown"]']] as $incomplete) {
    mailSame(null,Potential::pdfSummary($incomplete),'Incomplete/legacy data omits potential');
    mailCheck(!str_contains($render(Potential::pdfSummary($incomplete)),'>Potential<'),'No empty PDF section');
}
mailSame('0,00 EUR pro Jahr',Potential::pdfSummary(['expected_revenue'=>'0','offer_types_json'=>'["offers"]'])['revenue'],'Zero is explicitly defined revenue');
mailCheck(str_contains($render(['revenue'=>'<b>100</b>','types'=>'<script>']), '&lt;script&gt;'),'PDF escapes prepared values');
foreach (['expected_revenue DECIMAL(15,2)','expected_revenue_period VARCHAR(10)','offer_types_json TEXT'] as $column) $pdo->exec('ALTER TABLE leads ADD COLUMN '.$column);
$pdo->exec("UPDATE leads SET expected_revenue=25000.50, expected_revenue_period='month', offer_types_json='[\"daily_prices\",\"offers\",\"tenders\"]' WHERE id=31");
App\Services\LeadCalendarSchemaService::ensure($pdo);
$pdo->exec("INSERT INTO lead_attendees (lead_id,attendee_type,display_name,email,created_at,updated_at) VALUES (31,'external','Anna Beispiel','anna@example.test',NOW(),NOW())");
communicationSetting($pdo,'pdf_font_family','dejavusans');
communicationSetting($pdo,'report_pdf_use_letterhead','0');
[$filename,$binary] = LeadPdfService::create($pdo,31);
mailCheck(str_starts_with($binary,'%PDF-'),'Real PDF with potential');
[$mergedName,$merged] = LeadPdfService::withDocuments($pdo,31);
mailCheck(str_starts_with($merged,'%PDF-'),'Combined report uses potential as well');
$directory = sys_get_temp_dir().'/lead-potential-'.bin2hex(random_bytes(8));
mkdir($directory,0700,true);
try {
    foreach (['normal'=>$binary,'combined'=>$merged] as $kind=>$pdf) {
        $path = $directory.'/'.$kind.'.pdf'; file_put_contents($path,$pdf);
        $process = proc_open([getenv('PDFTOTEXT_BINARY') ?: 'pdftotext','-layout',$path,'-'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
        $text = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $error = stream_get_contents($pipes[2]); fclose($pipes[2]);
        mailSame(0,proc_close($process),'PDF text extraction: '.$error);
        mailCheck(str_contains($text,'Potential') && str_contains($text,'25.000,50 EUR pro Monat') && str_contains($text,'Tagespreise, Angebote, Ausschreibungen'),'Export contains potential: '.$kind);
        mailCheck(strpos($text,'Stammdaten') < strpos($text,'Potential') && strpos($text,'Potential') < strpos($text,'Teilnehmer'),'Rendered PDF section order');
        unlink($path);
    }
    if (isset($argv[1])) file_put_contents($argv[1],$binary);
} finally { foreach (glob($directory.'/*.pdf') ?: [] as $path) unlink($path); rmdir($directory); }
echo "Lead PDF potential formatting, conditional visibility, section order and real exports passed\n";
