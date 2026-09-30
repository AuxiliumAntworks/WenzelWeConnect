<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

function snapshotReviewDisplayAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE customers(id INTEGER PRIMARY KEY,name TEXT NOT NULL)');
$pdo->exec('CREATE TABLE offers(id INTEGER PRIMARY KEY,customer_id INTEGER,offer_number TEXT,title TEXT,status TEXT,offer_date TEXT)');
$pdo->exec("INSERT INTO customers VALUES(1,'Alpha GmbH'),(2,'Beta AG')");
$pdo->exec("INSERT INTO offers VALUES(12,1,'WEL26-00012','Linienverkehr','sent','2026-09-15'),(13,2,'WEL26-00013','Lagerlogistik','draft','2026-09-20'),(99,1,'WEL26-00099','Nicht betroffen','accepted','2026-09-01')");

$details = (new App\Services\OfferFreightSnapshotReviewDisplayService($pdo))->detailsForReport([
    'repair_groups'=>[
        ['offer_id'=>13],
        ['offer_id'=>0],
    ],
    'review_groups'=>[
        ['offer_id'=>12],
        ['offer_id'=>12],
        ['offer_id'=>0],
    ],
]);

snapshotReviewDisplayAssert(array_keys($details) === [12,13], 'Die Anzeige lädt nicht ausschließlich Angebote mit Reparatur- oder Prüfbedarf.');
snapshotReviewDisplayAssert($details[12]['offer_number'] === 'WEL26-00012', 'Die Angebotsnummer fehlt.');
snapshotReviewDisplayAssert($details[12]['customer_name'] === 'Alpha GmbH', 'Das Unternehmen fehlt.');
snapshotReviewDisplayAssert($details[13]['title'] === 'Lagerlogistik', 'Der Angebotstitel fehlt.');
snapshotReviewDisplayAssert($details[12]['status'] === 'sent'&&$details[12]['offer_date'] === '2026-09-15', 'Status oder Angebotsdatum fehlen.');
snapshotReviewDisplayAssert((new App\Services\OfferFreightSnapshotReviewDisplayService($pdo))->detailsForReport([]) === [], 'Ein leerer Bericht löst eine unnötige Abfrage aus.');

echo "Offer freight snapshot review display: affected offers, numbers, companies and titles passed.\n";
