<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
use App\Services\WenzelContactEmailService;
use App\Services\SignatureContactService;
use App\Services\ContactVCardService;
function secondaryCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE wenzel_contacts (id INTEGER PRIMARY KEY, name TEXT, email TEXT, is_active INTEGER, deleted_at TEXT)');
WenzelContactEmailService::ensureSchema($pdo);
WenzelContactEmailService::ensureSchema($pdo);
$normalized = WenzelContactEmailService::normalize(['email'=>' sales@example.test ', 'email_secondary'=>' anja@example.test ']);
secondaryCheck($normalized === ['email'=>'sales@example.test', 'email_secondary'=>'anja@example.test'], 'Both addresses trimmed');
secondaryCheck(WenzelContactEmailService::normalize([]) === ['email'=>'','email_secondary'=>''], 'Second address optional');
foreach (['not-an-email',"a@example.test\r\nBcc: x@example.test",['array'],str_repeat('a',181).'@example.test'] as $invalid) {
    foreach (['email','email_secondary'] as $key) {
        try { WenzelContactEmailService::normalize([$key=>$invalid]); throw new RuntimeException('Invalid email accepted'); }
        catch (InvalidArgumentException) {}
    }
}
$pdo->prepare('INSERT INTO wenzel_contacts (id,name,email,email_secondary,is_active) VALUES (1,\'Anja\',:email,:email_secondary,1)')->execute($normalized);
$pdo->exec("INSERT INTO wenzel_contacts VALUES (2,'Justyna','sales@example.test',1,NULL,'justyna@example.test'),(3,'Deleted','deleted@example.test',1,'2026-01-01','old@example.test'),(4,'Inactive','inactive@example.test',0,NULL,'inactive.personal@example.test')");
$service = new SignatureContactService($pdo);
$anja = $service->find('ANJA@EXAMPLE.TEST');
secondaryCheck($anja !== null && (int)$anja['id'] === 1, 'Personal address selects Anja');
secondaryCheck((int)$service->find('justyna@example.test')['id'] === 2, 'Personal address selects Justyna');
secondaryCheck($service->find('sales@example.test') === null, 'Shared primary address never selects arbitrary person');
secondaryCheck($service->find('old@example.test') === null && $service->find('inactive.personal@example.test') === null, 'Secondary lookup honors inactive and deleted state');
secondaryCheck(SignatureContactService::linkEmail($anja) === 'anja@example.test', 'Personal email preferred for public link');
$vcf = ContactVCardService::render($anja);
secondaryCheck(substr_count($vcf, 'EMAIL;TYPE=INTERNET,WORK:') === 2, 'Both emails exported');
$pdo->exec("UPDATE wenzel_contacts SET email='anja@example.test' WHERE id=1");
$anja = $service->find('anja@example.test');
secondaryCheck($anja !== null, 'Same address in both fields is one contact');
secondaryCheck(substr_count(ContactVCardService::render($anja), 'EMAIL;TYPE=INTERNET,WORK:') === 1, 'Duplicate email is exported once');
$pdo->exec("UPDATE wenzel_contacts SET email='anja@example.test' WHERE id=2");
secondaryCheck($service->find('anja@example.test') === null, 'Cross-field collision fails closed');
$pdo->exec("UPDATE wenzel_contacts SET email='sales@example.test' WHERE id=2");
$cleared = WenzelContactEmailService::normalize(['email'=>'anja@example.test','email_secondary'=>'']);
$pdo->prepare('UPDATE wenzel_contacts SET email=:email,email_secondary=:email_secondary WHERE id=1')->execute($cleared);
secondaryCheck($service->find('anja@example.test')['email_secondary'] === '', 'Second address can be removed');
// Render the actual admin form with the existing isolated contact fixture.
$command = escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/support/contact_settings_page.php').' '.escapeshellarg('edit=contact');
exec($command, $lines, $exitCode);
secondaryCheck($exitCode === 0, 'Contact editor renders');
$html = implode("\n", $lines);
secondaryCheck(str_contains($html,'name="email_secondary"') && str_contains($html,'Zweite E-Mail-Adresse'), 'Second address input present in real contact editor');
$controller = file_get_contents(dirname(__DIR__).'/app/Http/Controller/ContactSettingsController.php');
secondaryCheck(str_contains($controller,"':email_secondary'=>'email_secondary'") && str_contains($controller, 'WenzelContactEmailService::normalize($_POST)'), 'Generic insert and update map includes validated second address');
echo "contact secondary email tests passed\n";
