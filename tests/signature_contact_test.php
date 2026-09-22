<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';

use App\Services\SignatureContactService;
use App\Services\ContactVCardService;
use App\Http\Controller\SignatureContactController;
use App\Views\ViewRenderer;

function signatureCheck(bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
}
set_error_handler(static function(int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) { return false; }
    throw new ErrorException($message, 0, $severity, $file, $line);
});
signatureCheck(ContactVCardService::filename(['last_name'=>'Moritz','first_name'=>'Werner']) === 'MoritzWerner.vcf', 'Download uses surname then given name');
signatureCheck(ContactVCardService::filename(['last_name'=>'Weiß','first_name'=>'Jörg']) === 'WeißJörg.vcf', 'Unicode filename');
signatureCheck(ContactVCardService::filename(['name'=>'Jörg Test']) === 'TestJörg.vcf', 'Legacy display-name fallback');
signatureCheck(ContactVCardService::filename([]) === 'Kontakt.vcf', 'Empty-name fallback');
signatureCheck(ContactVCardService::filename(['last_name'=>"../A\r\n",'first_name'=>'B/"']) === 'AB.vcf', 'Unsafe filename characters removed');
signatureCheck(str_contains(ContactVCardService::downloadDisposition(['last_name'=>'Weiß','first_name'=>'Jörg']), "filename*=UTF-8''Wei%C3%9FJ%C3%B6rg.vcf"), 'UTF-8 download header');
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE wenzel_contacts (id INTEGER PRIMARY KEY, name TEXT, first_name TEXT, last_name TEXT, salutation TEXT, email TEXT, phone TEXT, mobile TEXT, role_title TEXT, function_title TEXT, department_id INTEGER, area_id INTEGER, role_id INTEGER, photo_path TEXT, signature_svg_path TEXT, is_active INTEGER, deleted_at TEXT)');
$pdo->exec('CREATE TABLE offer_settings (setting_key TEXT, setting_value TEXT, is_active INTEGER)');
foreach (['departments','areas','roles'] as $table) {
    $pdo->exec('CREATE TABLE wenzel_contact_'.$table.' (id INTEGER PRIMARY KEY, name TEXT)');
}
$pdo->exec("INSERT INTO wenzel_contact_departments VALUES (1,'Logistik'); INSERT INTO wenzel_contact_areas VALUES (2,'Europa'); INSERT INTO wenzel_contact_roles VALUES (3,'Vertrieb')");
$stmt = $pdo->prepare('INSERT INTO wenzel_contacts (id,name,first_name,last_name,salutation,email,phone,mobile,role_title,function_title,department_id,area_id,role_id,photo_path,signature_svg_path,is_active,deleted_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
$stmt->execute([1,'Jörg Weiß','Jörg','Weiß','herr','j.weiss@example.test','+43 123','+43 456','Leitung','Spedition',1,2,3,'','PRIVATE-SIGNATURE',1,null]);
$stmt->execute([2,'Inactive','','','','inactive@example.test','','','','',null,null,null,'','',0,null]);
$stmt->execute([3,'Deleted','','','','deleted@example.test','','','','',null,null,null,'','',1,'2026-01-01']);
$pdo->prepare('INSERT INTO offer_settings VALUES (?,?,1)')->execute(['wenzel_company_contact_central_json',json_encode(['company_name'=>'Wenzel Test GmbH','street'=>'Straße 1','zip'=>'1234','city'=>'Wien','country'=>'Österreich','website'=>'www.example.test'])]);
$service = new SignatureContactService($pdo);
$contact = $service->find('J.WEISS@EXAMPLE.TEST');
signatureCheck($contact !== null && $contact['name'] === 'Jörg Weiß', 'Exact case-insensitive lookup resolves contact');
signatureCheck($contact['salutation'] === 'Herr', 'Lowercase salutation is capitalized');
signatureCheck(!array_key_exists('signature_svg_path',$contact), 'No handwritten signature is projected');
signatureCheck($contact['website'] === 'https://www.example.test', 'Website gets an HTTPS scheme');
foreach (['unknown@example.test','inactive@example.test','deleted@example.test',"x' OR 1=1 --"] as $email) {
    signatureCheck($service->find($email) === null, 'Unknown, inactive, deleted and injected addresses are not exposed');
}
$pdo->exec("INSERT INTO wenzel_contacts (id,email,is_active) VALUES (4,'j.weiss@example.test',1)");
signatureCheck($service->find('j.weiss@example.test') === null, 'Ambiguous addresses fail closed');
$pdo->exec('DELETE FROM wenzel_contacts WHERE id=4');
signatureCheck(SignatureContactService::emailFromPath('/j.weiss%40example.test?download=1') === 'j.weiss@example.test', 'Encoded email resolves');
signatureCheck(SignatureContactService::emailFromPath('/a+b@example.test') === 'a+b@example.test', 'Plus is not decoded as space');
foreach (['/','/system/login','/a%2Fb@example.test','/a%0d%0a@example.test','/j.weiss@example.test/','//example.test','/j\\.weiss\\@example.test'] as $uri) {
    signatureCheck(SignatureContactService::emailFromPath($uri) === null, 'Invalid path rejected: '.$uri);
}
foreach (['javascript:alert(1)','data:text/html,x','https://example.test/"'] as $url) {
    signatureCheck(SignatureContactService::website($url) === '', 'Unsafe website rejected');
}
// Portrait access: use temporary files, never actual employee data.
$root = sys_get_temp_dir().'/signature-contact-test-'.bin2hex(random_bytes(6));
mkdir($root.'/storage/contacts/photo',0700,true);
mkdir($root.'/storage/contacts-other',0700,true);
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=');
file_put_contents($root.'/storage/contacts/photo/test.png',$png);
file_put_contents($root.'/storage/contacts-other/test.png',$png);
file_put_contents($root.'/storage/contacts/photo/bad.png','not an image');
symlink($root.'/storage/contacts-other/test.png',$root.'/storage/contacts/photo/link.png');
$portrait = SignatureContactService::portrait(['photo_path'=>'storage/contacts/photo/test.png'],$root);
signatureCheck($portrait !== null && $portrait['bytes'] === $png, 'Local PNG is available');
file_put_contents($root.'/storage/contacts/photo/test.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><rect width="10" height="10"/></svg>');
$svgPortrait = SignatureContactService::portrait(['photo_path'=>'storage/contacts/photo/test.svg'],$root);
signatureCheck($svgPortrait !== null && $svgPortrait['mime'] === 'image/svg+xml', 'Sanitized SVG portrait can be displayed');
unlink($root.'/storage/contacts/photo/test.svg');
if (function_exists('imagewebp') && function_exists('imagecreatefromwebp')) {
    $testImage = imagecreatetruecolor(2,2);
    imagewebp($testImage, $root.'/storage/contacts/photo/test.webp');
    $webpPortrait = SignatureContactService::portrait(['photo_path'=>'storage/contacts/photo/test.webp'],$root);
    signatureCheck($webpPortrait !== null && $webpPortrait['mime'] === 'image/png', 'WebP becomes importer-compatible PNG');
    signatureCheck(str_contains(ContactVCardService::render($contact,$webpPortrait),'PHOTO;ENCODING=b;TYPE=PNG:'), 'Converted WebP included in vCard');
    unlink($root.'/storage/contacts/photo/test.webp');
}
foreach (['storage/contacts-other/test.png','storage/contacts/photo/link.png','storage/contacts/photo/bad.png','../../.env','https://example.test/a.png',''] as $path) {
    signatureCheck(SignatureContactService::portrait(['photo_path'=>$path],$root) === null, 'Outside, invalid and remote files rejected');
}
foreach (['department','area','role','department_id','area_id','role_id'] as $key) {
    signatureCheck(!array_key_exists($key, $contact), 'Removed organizational field is not projected: '.$key);
}
$vcf = ContactVCardService::render($contact + ['department'=>'Logistik','area'=>'Europa','role'=>'Vertrieb'],$portrait);
foreach (['Logistik','Europa','Vertrieb'] as $value) {
    signatureCheck(!str_contains($vcf, $value), 'Removed organizational data is not exported');
}
$unfold = preg_replace('/\r\n[ \t]/','',$vcf);
foreach (['BEGIN:VCARD', 'VERSION:3.0', 'N:Weiß;Jörg;;;','FN:Jörg Weiß','NOTE:Anrede: Herr','ORG:Wenzel Test GmbH','EMAIL;TYPE=INTERNET,WORK:j.weiss@example.test','TEL;TYPE=CELL,VOICE:+43 456','ADR;TYPE=WORK:;;Straße 1;Wien;;1234;Österreich','PHOTO;ENCODING=b;TYPE=PNG:'.base64_encode($png)] as $value) {
    signatureCheck(str_contains($unfold,$value), 'vCard field: '.$value);
}
signatureCheck(!preg_match('/(?<!\r)\n/', $vcf), 'Only CRLF newlines');
$malicious = $contact;
$malicious['name'] = str_repeat('Ä',90).",;\\\r\nEMAIL:injected";
$escaped = ContactVCardService::render($malicious);
foreach (explode("\r\n",$escaped) as $line) {
    signatureCheck(strlen($line) <= 75 && mb_check_encoding($line,'UTF-8'), 'UTF-8-safe line folding at 75 bytes');
}
signatureCheck(!str_contains($escaped,"\r\nEMAIL:injected"), 'No vCard property injection');
$controller = new SignatureContactController($pdo);
foreach ([['/index.php','/j.weiss@example.test',''], ['/signatur/index.php','/signatur/j.weiss@example.test','/signatur']] as [$script,$request,$base]) {
    $server = ['SCRIPT_NAME'=>$script, 'REQUEST_URI'=>$request];
    signatureCheck(App\Http\SignatureContactRequest::basePath($server) === $base, 'Correct mount base');
    signatureCheck(App\Http\SignatureContactRequest::path($server) === '/j.weiss@example.test', 'Contact path independent of mount');
}
signatureCheck(App\Http\SignatureContactRequest::path(['SCRIPT_NAME'=>'/signatur/index.php','REQUEST_URI'=>'/signatur']) === '/', 'Mount without trailing slash');
signatureCheck(App\Http\SignatureContactRequest::path(['SCRIPT_NAME'=>'/signatur/index.php','REQUEST_URI'=>'/signatur-other/a@example.test']) === '/signatur-other/a@example.test', 'Only exact mount prefix is removed');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/';
$_GET = [];
$html = $controller->show();
signatureCheck(http_response_code() === 200 && str_contains($html,'Der Pfad ist nicht vollständig.') && str_contains($html,'src="/logo.svg"'), 'Landing page with logo and missing-path notice');
signatureCheck(str_contains($html, 'https://www.example.test') && str_contains($html, 'Kontakttool v1.2.1'), 'Footer website and version also available without contact');
$_SERVER['REQUEST_URI'] = '/j.weiss@example.test';
$html = $controller->show();
signatureCheck(substr_count($html, 'download="WeißJörg.vcf"') === 2, 'Both buttons use contact filename');
$profile = new DOMDocument();
@$profile->loadHTML('<?xml encoding="UTF-8">'.$html);
$profileXPath = new DOMXPath($profile);
signatureCheck($profileXPath->query('//footer//a[@href="https://www.example.test"]')->length === 1, 'Footer links configured tenant website');
signatureCheck(str_contains($profileXPath->query('//footer')->item(0)->textContent, 'Kontakttool v'.SignatureContactService::TOOL_VERSION), 'Footer shows tool version');
$qrImages = $profileXPath->query('//section[@class="identity"]//figure[@class="contact-qr"]//img');
signatureCheck($qrImages->length === 1, 'QR code appears in first column');
$expectedUrl = 'https://signatur.wenzel-logistics.eu/j.weiss@example.test';
signatureCheck(SignatureContactService::publicUrl('j.weiss@example.test') === $expectedUrl, 'Canonical contact URL');
signatureCheck(SignatureContactService::publicUrl('a+b@example.test') === 'https://signatur.wenzel-logistics.eu/a%2Bb@example.test', 'QR target safely encodes special characters');
signatureCheck($qrImages->item(0)->getAttribute('src') === App\Views\QrCodeRenderer::dataUri($expectedUrl, 200), 'SVG QR encodes this contact URL');
$svg = new DOMDocument();
signatureCheck($svg->loadXML(base64_decode(substr($qrImages->item(0)->getAttribute('src'), strlen('data:image/svg+xml;base64,')))) && $svg->documentElement->localName === 'svg', 'Actual SVG output');

$labels = [];
foreach ($profileXPath->query('//dl[@class="profile-fields"]/div/dt') as $label) { $labels[] = $label->textContent; }
signatureCheck($labels === ['Anrede','Vorname','Nachname','Funktion','Position','Unternehmen','Adresse','Webseite'], 'Profile field order matches requested rows');

foreach (['Herr','Jörg Weiß','Spedition','Leitung','+43 456','Straße 1','Kontakt speichern','&amp;download=1'] as $value) {
    signatureCheck(str_contains($html,$value),'Page field: '.$value);
}
foreach (['Abteilung','Bereich','Rolle','Logistik','Europa','Vertrieb'] as $value) {
    signatureCheck(!str_contains($html, $value), 'Removed organizational data is not displayed');
}
$_GET = ['download'=>'1'];
signatureCheck(str_starts_with($controller->show(),"BEGIN:VCARD\r\n"),'Controller returns actual vCard download');
$_SERVER['REQUEST_URI'] = '/index.php?contact=j.weiss%40example.test&download=1';
$_GET = ['contact'=>'j.weiss@example.test','download'=>'1'];
signatureCheck(str_starts_with($controller->show(), 'BEGIN:VCARD'), 'Direct PHP download resolves contact without rewrite');
$_GET = ['contact'=>['invalid'],'download'=>'1'];
signatureCheck(!str_starts_with($controller->show(), 'BEGIN:VCARD'), 'Array contact query is not accepted');
$_GET = ['download'=>'1'];
$_SERVER['REQUEST_URI'] = '/j.weiss@example.test';
$_SERVER['REQUEST_METHOD'] = 'HEAD';
signatureCheck($controller->show() === '', 'HEAD has no body');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/unknown@example.test';
signatureCheck(str_contains($controller->show(),'nicht verfügbar') && http_response_code() === 404, 'Unknown download is HTML 404');
$badPdo = new PDO('sqlite::memory:');
$_SERVER['REQUEST_URI'] = '/j.weiss@example.test';
signatureCheck(str_contains((new SignatureContactController($badPdo))->show(),'gerade nicht geladen') && http_response_code() === 503, 'Unavailable database schema gives a neutral 503');
$contact['name'] = '<script>alert(1)</script>';
$html = (new ViewRenderer())->render('signature-contact/page',['contact'=>$contact,'portrait'=>$portrait,'message'=>'','detail'=>'']);
signatureCheck(!str_contains($html,'<script>') && str_contains($html,'&lt;script&gt;') && str_contains($html,'data:image/png;base64,'), 'HTML escaping and portrait render');
$routeSurface = 'signature-contact';
$router = require dirname(__DIR__).'/app/Http/routes.php';
$routes = (new ReflectionClass($router))->getProperty('routes')->getValue($router);
signatureCheck(array_keys($routes['GET']) === ['/logo','/robots.txt','/','/*'] && !isset($routes['POST']), 'Signature host exposes only its dedicated GET routes');
foreach ($routes['GET'] as $route) { signatureCheck($route['access'] === App\Http\Router::PUBLIC,'Explicit public access'); }
unset($routeSurface);
$router = require dirname(__DIR__).'/app/Http/routes.php';
$routes = (new ReflectionClass($router))->getProperty('routes')->getValue($router);
signatureCheck(!isset($routes['GET']['/*']) && isset($routes['GET']['/system']), 'Main application remains isolated');
signatureCheck(($routes['GET']['/signatur/*']['access'] ?? '') === App\Http\Router::PUBLIC, 'Main-router signature fallback is explicitly public');
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_URI'] = '/signatur/j.weiss@example.test';
$_GET = [];
$html = $controller->showMounted();
signatureCheck(http_response_code() === 200 && str_contains($html, 'Jörg Weiß') && str_contains($html, '/signatur/index.php?contact=j.weiss%40example.test&amp;download=1'), 'Main entry point preserves mount and resolves contact');
$_GET = ['download'=>'1'];
signatureCheck(str_starts_with($controller->showMounted(), 'BEGIN:VCARD'), 'Main entry point downloads vCard');
foreach (['storage/contacts/photo/test.png','storage/contacts/photo/bad.png','storage/contacts/photo/link.png','storage/contacts-other/test.png'] as $file) { unlink($root.'/'.$file); }
rmdir($root.'/storage/contacts/photo');rmdir($root.'/storage/contacts');rmdir($root.'/storage/contacts-other');rmdir($root.'/storage');rmdir($root);
echo "signature contact tests passed\n";
