<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';

use App\Services\LeadMailOfferReferenceService as Reference;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE offers (id INTEGER PRIMARY KEY, customer_id INTEGER, offer_number TEXT, title TEXT)');
$pdo->exec("INSERT INTO offers VALUES (11,1,'AN-11','Wien'),(12,2,'AN-12','Graz')");
$parent = ['customer_id'=>1, 'offer_id'=>11];
$draft = ['customer_id'=>1, 'offer_id'=>0];
mailSame(11, Reference::selectedId([], null, $parent, 1), 'New mail inherits parent offer');
mailSame(0, Reference::selectedId([], $draft, $parent, 1), 'Reopened draft preserves removed reference');
$draft['offer_id'] = 11;
mailSame(11, Reference::selectedId([], $draft, null, 1), 'Standalone draft preserves reference');
mailSame(0, Reference::selectedId(['offer_id'=>''], $draft, $parent, 1), 'Explicit removal wins over inherited reference');
mailSame(0, Reference::selectedId([], $draft, $parent, 2), 'Customer change does not inherit old offer');
mailSame(12, Reference::selectedId(['offer_id'=>12], $draft, $parent, 2), 'New selection wins');
mailSame(11, Reference::validatedId($pdo, 1, 11), 'Own offer accepted');
mailSame(null, Reference::validatedId($pdo, 1, 0), 'Reference is optional');
mailThrows(fn()=>Reference::validatedId($pdo, 1, 12), 'gehört nicht');
mailThrows(fn()=>Reference::validatedId($pdo, 1, 999), 'nicht mehr verfügbar');
mailSame(null, Reference::find($pdo, 2, 11), 'Foreign offer label not exposed');
mailSame('AN-11 · Wien', Reference::label(Reference::find($pdo, 1, 11)), 'Number and title shown');
mailSame('Angebot ohne Angebotsnummer', Reference::label(['id'=>658,'offer_number'=>'','title'=>'']), 'Internal ID never replaces missing official number');
$service = file_get_contents(__DIR__.'/../app/Services/LeadExternalMailService.php');
mailSame(2, substr_count($service, "':offer_id' => \$offerId"), 'Insert and update persist validated reference');
mailCheck(str_contains($service, 'LeadMailOfferReferenceService::validatedId'), 'Validation wired into draft persistence');
$view = file_get_contents(__DIR__.'/../app/Views/leads/send-external.php');
mailCheck(str_contains($view, 'name="offer_id"'), 'Reference submitted by mail form');
echo "lead_mail_offer_reference_test: ok\n";
