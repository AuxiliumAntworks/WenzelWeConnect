<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

use App\Services\OfferAddressScheduleService;

function checkLoadingNote(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE customers (id INTEGER PRIMARY KEY, default_loading_note TEXT NULL)');
$pdo->exec('CREATE TABLE customer_addresses (id INTEGER PRIMARY KEY, customer_id INTEGER, default_loading_note TEXT NULL, default_loading_schedule_json TEXT NULL)');
$pdo->exec("INSERT INTO customers VALUES (1, '  Nur nach Voranmeldung  '), (2, 'Fremder Kunde')");
$pdo->exec("INSERT INTO customer_addresses VALUES (11, 1, 'Tor 2', NULL), (12, 1, NULL, NULL), (21, 2, 'Fremde Adresse', NULL)");
$hints = OfferAddressScheduleService::hints($pdo, 1, [['id'=>11], ['id'=>12], ['id'=>21]]);
checkLoadingNote($hints === [0=>'Nur nach Voranmeldung',11=>'Tor 2',12=>''], 'Notiz fehlt oder fremde Adresse gelangt in Hinweise.');
checkLoadingNote(OfferAddressScheduleService::hints($pdo, 0, [['id'=>11]]) === [], 'Hinweise ohne Kunde.');
checkLoadingNote(OfferAddressScheduleService::hints($pdo, 1, []) === [0=>'Nur nach Voranmeldung'], 'Nicht freigegebene Zusatzadressen ausgegeben.');
$note = "Anmeldung telefonisch\n<script>alert(1)</script> & Tor 3";
$statement = $pdo->prepare('UPDATE customer_addresses SET default_loading_note=? WHERE id=11');
$statement->execute([$note]);
checkLoadingNote(OfferAddressScheduleService::hints($pdo, 1, [['id'=>11]])[11] === $note, 'Mehrzeiliger Freitext verändert.');
checkLoadingNote(OfferAddressScheduleService::summary(['default_loading_note'=>'  ']) === '', 'Leere Notiz erscheint als Ladezeit.');
$editorNote = '{"time":1790584218729,"blocks":[{"id":"DAbVsg3Tbl","type":"paragraph","data":{"text":"Test"}}],"version":"2.31.6"}';
$pdo->prepare('UPDATE customers SET default_loading_note=? WHERE id=1')->execute([$editorNote]);
$statement->execute([$editorNote]);
checkLoadingNote(OfferAddressScheduleService::hints($pdo, 1, [['id'=>11]]) === [0=>'Test',11=>'Test'], 'Editor-JSON wird für Haupt- oder Zusatzadresse unverarbeitet ausgegeben.');
$formattedNote = json_encode(['blocks'=>[
    ['type'=>'paragraph','data'=>['text'=>'<b>Anmeldung</b><br>Tor 2 &amp; 3']],
    ['type'=>'list','data'=>['style'=>'unordered','items'=>['Ausweis mitbringen','Anrufen']]],
]], JSON_THROW_ON_ERROR);
checkLoadingNote(OfferAddressScheduleService::summary(['default_loading_note'=>$formattedNote]) === "Anmeldung\nTor 2 & 3\n\n• Ausweis mitbringen\n• Anrufen", 'Formatierter Hinweis verliert Text oder Zeilenumbrüche.');
checkLoadingNote(OfferAddressScheduleService::summary(['default_loading_note'=>'{"blocks":[]}']) === '', 'Leerer Editor erscheint als Hinweis.');
checkLoadingNote(OfferAddressScheduleService::summary(['default_loading_schedule_json'=>'{"mon":[{"from":"08:00","to":"12:00"}]}','default_loading_note'=>'Tor 2']) === "Montag: 08:00–12:00 Uhr\nTor 2", 'Notiz ergänzt Zeitfenster nicht.');

// Schema ohne neue Spalte bleibt für die Angebotserstellung lesbar.
$legacy = new PDO('sqlite::memory:');
$legacy->exec('CREATE TABLE customers (id INTEGER PRIMARY KEY, default_loading_time_from TEXT, default_loading_time_to TEXT)');
$legacy->exec("INSERT INTO customers VALUES (1, '08:00', '12:00')");
checkLoadingNote(str_contains(OfferAddressScheduleService::hints($legacy, 1, [])[0], '08:00–12:00'), 'Altschema nicht kompatibel.');

// Die beiden vorhandenen Schreibpfade und Formulare müssen das neue Feld erhalten.
$root = dirname(__DIR__);
foreach (['CustomerFormService'=>'$input', 'CustomerAddressEditService'=>'$_POST'] as $service=>$input) {
    $source = file_get_contents($root.'/app/Services/'.$service.'.php');
    checkLoadingNote(str_contains($source, "trim((string)(".$input."['default_loading_note'] ?? ''))"), 'Schreibpfad fehlt: '.$service);
}
$source = file_get_contents($root.'/app/Services/CustomerAddressEditService.php');
checkLoadingNote(str_contains($source, 'default_loading_note=:default_loading_note'), 'UPDATE speichert Hinweis nicht.');
checkLoadingNote(str_contains($source, 'default_loading_schedule_json,default_loading_note,note') && str_contains($source, ':default_loading_schedule_json,:default_loading_note,:note'), 'INSERT speichert Hinweis nicht.');
foreach (['customers/form.php','customer-addresses/edit.php'] as $view) {
    $source = file_get_contents($root.'/app/Views/'.$view);
    preg_match('/echo .*<label for="default-loading-note".*;/', $source, $match);
    checkLoadingNote(!empty($match), 'Freitextfeld fehlt: '.$view);
    $customer = $addressData = ['default_loading_note'=>$note];
    ob_start(); eval($match[0]); $html = ob_get_clean();
    checkLoadingNote(str_contains($html, 'name="default_loading_note"') && str_contains($html, e($note)) && !str_contains($html, '<script>'), 'Formular verliert oder escaped Freitext nicht: '.$view);
}
echo "customer loading note test passed\n";
