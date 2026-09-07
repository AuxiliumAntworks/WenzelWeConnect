<?php
declare(strict_types=1);
require __DIR__.'/support/offer_trash_bootstrap.php';

use App\Core\Audit;
use App\Services\OfferTrashService as Trash;

// Neither the actor nor metadata may be taken from ambient application state.
function current_user_id(): int { throw new RuntimeException('Ambient user read'); }
function db_column_exists(string $table, string $column): bool { throw new RuntimeException('Ambient metadata read'); }

$pdo = trashFixture(); $related = trashRelated($pdo); $other = trashOffer($pdo, 12);
Trash::hide($pdo, 11, 7, '  Größe & Süd – Straße  ');
$offer = trashOffer($pdo);
trashSame(['2026-09-06 12:34:56',7,'Größe & Süd – Straße','2026-09-06 12:34:56',9,'draft'], [$offer['hidden_at'],$offer['hidden_by'],$offer['hidden_reason'],$offer['updated_at'],$offer['updated_by'],$offer['status']], 'Hide stamps visibility without changing ownership/status');
trashSame([['event'=>'offer.hidden','userId'=>7,'entity'=>'offer','id'=>'11','data'=>['offer_number'=>'A-Ö-001','customer_id'=>1,'reason'=>'Größe & Süd – Straße']]], Audit::$events, 'Exact hide audit payload');
$pdo->now = '2026-09-07 11:22:33';
Trash::hide($pdo, 11, 9, 'Andere Begründung');
trashSame($offer, trashOffer($pdo), 'Repeated hide leaves original actor, reason and time');
trashSame(1, count(Audit::$events), 'Repeated hide emits no additional audit');
Trash::restore($pdo, 11, 9);
$restored = trashOffer($pdo);
trashSame([null,null,null,'2026-09-07 11:22:33',9,'2026-09-07 11:22:33'], [$restored['hidden_at'],$restored['hidden_by'],$restored['hidden_reason'],$restored['restored_at'],$restored['restored_by'],$restored['updated_at']], 'Restore clears hiding metadata and stamps restoration');
trashSame(['event'=>'offer.restored','userId'=>9,'entity'=>'offer','id'=>'11','data'=>['offer_number'=>'A-Ö-001','customer_id'=>1]], Audit::$events[1], 'Exact restore audit payload');
$pdo->now = '2026-09-08 01:02:03';
Trash::restore($pdo, 11, 7);
trashSame($restored, trashOffer($pdo), 'Repeated restore is a no-op');
trashSame(2, count(Audit::$events), 'Repeated restore emits no additional audit');
Trash::hide($pdo, 11, 0, ' ' . str_repeat('Ö', 250));
$offer = trashOffer($pdo);
trashSame(str_repeat('Ö', 249), $offer['hidden_reason'], 'Truncate before trim, by Unicode characters');
trashSame(null, $offer['hidden_by'], 'Explicit unknown actor is stored as NULL');
trashSame(null, Audit::$events[2]['userId'], 'Unknown actor audit');
trashSame($restored['restored_at'], $offer['restored_at'], 'Hiding again preserves previous restoration stamp');
Trash::restore($pdo, 11, 0);
trashSame(null, trashOffer($pdo)['restored_by'], 'Unknown restoring actor');
Trash::hide($pdo, 11, 7, " \n\t ");
trashSame(null, trashOffer($pdo)['hidden_reason'], 'Blank reason is NULL');
trashSame('', Audit::$events[4]['data']['reason'], 'Audit keeps blank reason as empty string');
trashSame($related, trashRelated($pdo), 'Blocks, documents, mail, leads, notes and spot references survive');
trashSame($other, trashOffer($pdo, 12), 'Other offers untouched');
trashSame(false, $pdo->inTransaction(), 'Action does not open a transaction');

foreach (['hide','restore'] as $action) {
    $pdo = trashFixture();
    if ($action === 'restore') { $pdo->exec("UPDATE offers SET hidden_at='2026-01-01 00:00:00' WHERE id=11"); }
    $before = trashOffer($pdo);
    trashThrows(fn() => Trash::$action($pdo, 0, 7), 'Keine gültige Angebots-ID übergeben.');
    trashThrows(fn() => Trash::$action($pdo, 999, 7), 'Angebot wurde nicht gefunden.');
    $pdo->failure = 'UPDATE offers SET';
    trashThrows(fn() => Trash::$action($pdo, 11, 7), 'Test database failure');
    $pdo->failure = '';
    trashSame($before, trashOffer($pdo), 'Failed '.$action.' preserves row');
    trashSame([], Audit::$events, 'Failed '.$action.' emits no success audit');
}
echo "offer trash storage test passed\n";
