<?php
declare(strict_types=1);
require __DIR__.'/support/portal_reminder_lead_bootstrap.php';
use App\Services\{OfferPortalNotificationService, SystemMailTemplateService};
$pdo = domainFixture();
$pdo->exec('CREATE TABLE wenzel_contact_departments (id INTEGER PRIMARY KEY,name TEXT)');
$pdo->exec('ALTER TABLE users ADD COLUMN status TEXT DEFAULT "active"');
communicationSetting($pdo, 'system_mail_template_enabled', '1');
communicationSetting($pdo, 'system_mail_template_logo_url', 'https://example.test/logo.png');
$offer = communicationOffer($pdo);
$offer['offer_number'] = 'WEL26-00584';
$offer['title'] = '3925 Arbesbach, Austria -> 8740 Zeltweg';
$offer['customer_name'] = 'voestalpine Turnout Technology Zeltweg GmbH';
$send = static function(string $action, array $data) use ($pdo) {
    $transport = new RecordingOfferTransport();
    OfferPortalNotificationService::notify($pdo, $data, $action, 'Bitte wie vereinbart liefern.', 'Testkunde', 'kunde@example.test', $transport);
    mailSame(1, count($transport->messages), 'One existing sales recipient');
    return $transport->messages[0];
};
$message = $send('accepted', $offer);
mailSame('Angebot angenommen: WEL26-00584 · '.$offer['title'].' · '.$offer['customer_name'], $message->subject, 'Subject unchanged');
mailCheck(str_contains($message->body, '>Angebot angenommen</div>'), 'Acceptance badge replaces brand badge');
mailCheck((bool)preg_match('~<h1[^>]*>WEL26-00584<br>3925 Arbesbach, Austria -&gt; 8740 Zeltweg<br>voestalpine Turnout Technology Zeltweg GmbH</h1>~', $message->body), 'Three separate heading lines in requested order');
mailSame(1, substr_count($message->body, '<h1 '), 'Delivery does not double wrap');
mailCheck(str_contains($message->body, '/angebot/download?token='), 'PDF link retained');
mailCheck(str_contains($message->body, '/system/offers/show?id=21'), 'Offer link retained');
mailSame('kunde@example.test', $message->replyTo, 'Reply-to retained');
$dom = new DOMDocument();
@$dom->loadHTML('<?xml encoding="utf-8" ?>'.$message->body);
$xpath = new DOMXPath($dom);
$links = $xpath->query('//a');
mailSame('Angebots-PDF öffnen', trim($links->item(0)->textContent), 'PDF button label');
mailCheck(str_contains($links->item(0)->getAttribute('href'), '/angebot/download?token='), 'PDF button retains download target');
mailSame('Angebot in WeConnect öffnen', trim($links->item(1)->textContent), 'Internal offer button label');
mailCheck(str_ends_with($links->item(1)->getAttribute('href'), '/system/offers/show?id=21'), 'Offer button retains target');
mailCheck(!str_contains($dom->textContent, 'http://localhost/'), 'Raw action URLs are no longer visible');
mailCheck(str_contains($dom->textContent, 'Ohne WeConnect-Anmeldung'), 'PDF access hint retained');
$withoutPdf = \App\Views\SystemMailRenderer::offerPortalActions('', 'https://example.test/show?id=1&x=2', '#82BC21', '');
mailCheck(!str_contains($withoutPdf, 'Angebots-PDF öffnen'), 'Unavailable PDF has no empty button');
mailCheck(str_contains($withoutPdf, 'id=1&amp;x=2'), 'Action URL is escaped');
$preview = getenv('MAIL_PREVIEW_DIR');
if ($preview) {
    file_put_contents($preview.'/after.html', '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'.$message->body);
}
foreach (['rejected','change_requested'] as $action) {
    $other = $send($action, $offer);
    mailCheck(str_contains($other->body, '>WENZEL WeConnect</div>'), 'Other portal badges preserved');
    mailCheck(str_contains($other->body, e($other->subject).'</h1>'), 'Other portal headings preserved');
}
$special = $offer;
$special['title'] = 'Auftrag <West> & Ost';
$special['customer_name'] = 'Firma <Test> & Partner';
$escaped = $send('accepted', $special)->body;
mailCheck(str_contains($escaped, 'Auftrag &lt;West&gt; &amp; Ost<br>Firma &lt;Test&gt; &amp; Partner</h1>'), 'Heading values escaped');
mailCheck(!str_contains($escaped, '<West>') && !str_contains($escaped, '<Test>'), 'Body values remain text');
$empty = $offer;
$empty['title'] = '';
$emptyBody = $send('accepted', $empty)->body;
mailCheck(str_contains($emptyBody, 'WEL26-00584<br>voestalpine Turnout Technology Zeltweg GmbH</h1>'), 'Missing title creates no empty heading line');
communicationSetting($pdo, 'system_mail_template_enabled', '0');
$plain = $send('accepted', $offer);
mailCheck(!str_contains($plain->body, '<!--') && !str_contains($plain->body, '<h1'), 'Disabled frame retains plain mail');
mailCheck(str_contains($plain->body, 'Angebotstitel: '.$offer['title']), 'Plain text retains title');
echo "offer acceptance mail heading test passed\n";
