<?php
declare(strict_types=1);

namespace App\Services {
    final class CustomerActivityNotificationService {
        public static function notify(\PDO $pdo, string $event, int $id, int $userId): void {}
    }
}
namespace {
require __DIR__.'/../app/Services/NewsletterService.php';
$assert = static function (bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } };
foreach (['','contacts','invalid','no-template','denied'] as $mode) {
    $html = shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/support/customer_presentation_page.php').' '.escapeshellarg('mode='.$mode));
    $dom = new DOMDocument(); @$dom->loadHTML($html);
    $xpath = new DOMXPath($dom);
    $select = '//select[@id="customerPresentationContact"]';
    if (in_array($mode, ['invalid','no-template','denied'], true)) {
        $assert($xpath->query($select)->length === 0, 'Unavailable recipients/templates or missing permission must not produce a send form');
        continue;
    }
    $assert($xpath->query($select.'/option[@value=""]')->length === 1, 'Empty selection must differ from company recipient 0');
    $assert($xpath->query($select.'/option[@value="0"]')->length === 1, 'Company email must remain a recipient');
    $expected = $mode === 'contacts' ? '2' : '0';
    $assert($xpath->query($select.'/option[@selected]')->item(0)?->getAttribute('value') === $expected, 'Existing recipient default must be retained');
}

$pdo = PDO::connect('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->createFunction('NOW', static fn(): string => '2026-09-30 12:00:00');
$pdo->exec('CREATE TABLE customers (id INTEGER PRIMARY KEY,name TEXT,email TEXT,main_customer_number TEXT,city TEXT,country_code TEXT,language_code TEXT)');
$pdo->exec('CREATE TABLE customer_contacts (id INTEGER PRIMARY KEY,customer_id INTEGER,salutation TEXT,title TEXT,first_name TEXT,last_name TEXT,email TEXT)');
$pdo->exec('CREATE TABLE leads (id INTEGER PRIMARY KEY,customer_id INTEGER,customer_contact_id INTEGER,offer_id INTEGER,responsible_user_id INTEGER,created_by INTEGER,updated_by INTEGER,lead_type_code TEXT,status_code TEXT,subject TEXT,description TEXT,result_text TEXT,start_at TEXT,end_at TEXT,follow_up_at TEXT,completed_at TEXT,source TEXT,source_reference TEXT,metadata_json TEXT,created_at TEXT,updated_at TEXT)');
$pdo->exec('CREATE TABLE lead_entries (id INTEGER PRIMARY KEY,lead_id INTEGER,user_id INTEGER,entry_text TEXT,result_code TEXT,follow_up_at TEXT,created_at TEXT,updated_at TEXT)');
$pdo->exec("INSERT INTO customers VALUES (1,'Muster GmbH','office@example.test','K1','Wien','AT','de'),(2,'Ohne Mail','invalid','K2','Wien','AT','de')");
$pdo->exec("INSERT INTO customer_contacts VALUES (3,2,'Frau','','Erika','Muster','erika@example.test')");
$service = new App\Services\NewsletterService($pdo);
$preset = $service->companyPresentationRecipientPreset(1, 0);
$assert((int)$pdo->query('SELECT COUNT(*) FROM leads')->fetchColumn() === 0, 'Preparing general introduction must not create a lead');
$assert($preset['recipient_line'] === 'office@example.test', 'Editor recipient must be the company email');
$assert($preset['salutation_formal'] === 'Sehr geehrte Damen und Herren', 'General salutation must be preserved');
$assert($preset['recipient_context']['custom_fields']['briefanrede'] === $preset['salutation_formal'], 'Editor personalization must use general salutation');
foreach ([[2,0],[1,3]] as [$customerId,$contactId]) {
    try { $service->companyPresentationRecipientPreset($customerId,$contactId); throw new LogicException('Invalid recipient accepted'); }
    catch (RuntimeException $error) { $assert(!($error instanceof LogicException), $error->getMessage()); }
}
$assert((int)$pdo->query('SELECT COUNT(*) FROM leads')->fetchColumn() === 0, 'Invalid recipients must not create leads');
$html=shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/support/newsletter_presentation_editor_page.php'));
$dom=new DOMDocument(); @$dom->loadHTML($html); $xpath=new DOMXPath($dom);
$assert($xpath->query('//form[@id="newsletterCampaignForm"]/input[@name="preset" and @value="company_presentation"]')->length===1,'Editor must submit presentation workflow');
$assert($xpath->query('//input[@name="presentation_template_id" and @value="1"]')->length===1,'Editor must submit template for server validation');
$assert($xpath->query('//input[@name="system_lead_id" and @value="0"]')->length===1,'New editor must not reference a lead');
$assert($xpath->query('//a[contains(@href,"/leads/show")]')->length===0,'No lead link before queuing');
foreach(['contacts','no-template']as$mode){
    $html=shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/support/customer_presentation_page.php').' '.escapeshellarg('tenant=2&mode='.$mode));
    $dom=new DOMDocument();@$dom->loadHTML($html);$xpath=new DOMXPath($dom);
    if($mode==='contacts'){
        foreach(['_lead_tenant','_lead_context','_lead_signature']as$name)$assert($xpath->query('//form//input[@name="'.$name.'"]')->length===1,'Customer presentation lost signed field '.$name);
        $assert($xpath->query('//form//input[@name="_lead_tenant" and @value="2"]')->length===1,'Customer presentation followed wrong workspace');
    }else $assert($xpath->query('//a[contains(@href,"templates/create") and contains(@href,"tenant=2")]')->length===1,'Create-template link lost customer workspace');
}
echo "customer presentation recipient tests passed\n";
}
