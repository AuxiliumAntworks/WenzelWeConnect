<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\{WorkspaceEntityService,WorkspacePinService};
function pinCheck(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE customers(id INTEGER PRIMARY KEY,name TEXT,main_customer_number TEXT);
CREATE TABLE offers(id INTEGER PRIMARY KEY,customer_id INTEGER);
CREATE TABLE spot_price_requests(id INTEGER PRIMARY KEY,customer_id INTEGER,offer_id INTEGER,title TEXT,status_code TEXT);
INSERT INTO customers VALUES(1,\'Direktkunde\',\'D\'),(2,\'Angebotskunde\',\'A\');
INSERT INTO offers VALUES(5,2);
INSERT INTO spot_price_requests VALUES(19,1,5,\'FTL Tagespreis\',\'submitted\'),(20,NULL,5,\'Über Angebot\',\'answered\'),(21,NULL,NULL,\'Freie Anfrage\',\'submitted\');');
$entities = new WorkspaceEntityService($pdo,['id'=>1],null,['offers.view'=>true]);
$item = $entities->rows('price_request',id:19)[0];
pinCheck($item['url']==='/system/offers/price-requests/show?id=19' && $item['label']==='Preisanfrage', 'Correct type and destination');
pinCheck($item['meta']==='D · Direktkunde', 'Direct customer wins');
pinCheck($entities->rows('price_request',id:20)[0]['meta']==='A · Angebotskunde', 'Offer customer fallback');
pinCheck(count($entities->rows('price_request',id:21))===1, 'Standalone requests can be pinned');
pinCheck($entities->rows('price_request',id:999)===[], 'Missing requests are unavailable');
pinCheck($entities->rows('price_request')===[] && $entities->rows('price_request',id:19,today:true)===[], 'Pin support does not change search or agenda');
foreach ([[['id'=>1],1,['offers.view'=>true]],[['id'=>1],null,[]],[['id'=>0],null,['offers.view'=>true]]] as [$user,$tenant,$permissions]) {
    pinCheck((new WorkspaceEntityService($pdo,$user,$tenant,$permissions))->rows('price_request',id:19)===[], 'Tenant, permission and login boundaries');
}
$pin=['type'=>'price_request','id'=>19];
pinCheck(WorkspacePinService::validate([$pin,$pin])===[$pin], 'Pin references supported and deduplicated');
$pdo->exec("UPDATE spot_price_requests SET title='Aktueller Titel' WHERE id=19");
pinCheck($entities->rows('price_request',id:19)[0]['title']==='Aktueller Titel', 'Resolve current labels');
$pdo->exec('DELETE FROM spot_price_requests WHERE id=19');
pinCheck($entities->rows('price_request',id:19)===[], 'Deleted pins no longer resolve');
echo "Price request workspace permissions, references and projections passed.\n";
