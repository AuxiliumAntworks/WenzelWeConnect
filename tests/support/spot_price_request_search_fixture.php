<?php
declare(strict_types=1);

function spotSearchFixture(): PDO
{
    $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT);
        CREATE TABLE offers (id INTEGER PRIMARY KEY, customer_id INTEGER, offer_number TEXT, title TEXT);
        CREATE TABLE spot_price_requests (id INTEGER PRIMARY KEY, customer_id INTEGER, offer_id INTEGER, status_code TEXT, dispatcher_price TEXT, responded_at TEXT, updated_at TEXT, created_at TEXT, title TEXT, data_json TEXT, request_type TEXT)');
    $pdo->exec("INSERT INTO customers VALUES (1,'Müller & Partner'),(2,'Andere Firma'),(3,'Ohne Treffer');
        INSERT INTO offers VALUES (331,1,'A331','Spot'),(332,1,'A332','Älteres Angebot'),(333,2,'A333','Anderes Unternehmen'),(334,NULL,'A334','Ohne Kunde'),(335,3,'A335','Leer');
        INSERT INTO spot_price_requests VALUES
        (1,1,NULL,'answered','120',NULL,NULL,NULL,'Direkter Treffer','{}','ltl'),
        (2,NULL,332,'submitted','',NULL,NULL,NULL,'Historischer Treffer','{}','ltl'),
        (3,2,NULL,'submitted','',NULL,NULL,NULL,'Andere Anfrage','{}','ftl'),
        (4,NULL,NULL,'submitted','',NULL,NULL,NULL,'Freie Anfrage','{}','ltl'),
        (5,1,331,'cancelled','',NULL,NULL,NULL,'Storniert','{}','ltl'),
        (6,2,331,'submitted','',NULL,NULL,NULL,'Direkter Kunde hat Vorrang','{}','ltl'),
        (7,1,333,'submitted','',NULL,NULL,NULL,'Direkt zugeordnet','{}','ltl')");
    $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT); CREATE TABLE spot_price_request_dispatchers (request_id INTEGER, user_id INTEGER, response_status TEXT, response_price TEXT, response_data_json TEXT)');
    $payload = ['type'=>'ltl', 'relations'=>[['sender_zip'=>'1010','recipient_zip'=>'80331','positions'=>[['quantity'=>'2','loading_unit_code'=>'EUR']]]]];
    $response = \App\Services\SpotPriceResponseService::prepare($payload, ['response_price_mode'=>'total','response_price'=>'850','response_status'=>'answered']);
    $pdo->prepare('UPDATE spot_price_requests SET data_json=? WHERE id=1')->execute([json_encode($payload)]);
    $pdo->exec("INSERT INTO users VALUES (7,'Test Disposition')");
    $pdo->prepare('INSERT INTO spot_price_request_dispatchers VALUES (1,7,?,?,?)')->execute(['answered',$response['price'],json_encode($response['payload'])]);
    return $pdo;
}
