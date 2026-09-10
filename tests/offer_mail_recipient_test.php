<?php
declare(strict_types=1);
require __DIR__.'/support/customer_list_bootstrap.php';

$pdo = new CustomerListTestPdo();
$pdo->exec('CREATE TABLE users(id INTEGER PRIMARY KEY,name TEXT,email TEXT,status TEXT,first_name TEXT,last_name TEXT)');
$pdo->exec("INSERT INTO users VALUES
    (1,'Jörg Müller','joerg@example.test','active','Jörg','Müller'),
    (2,'Anna von der Leyen',' anna@example.test ','active','Anna','von der Leyen'),
    (3,'Inaktiv','inactive@example.test','inactive',NULL,NULL),
    (4,'Ohne Adresse','','active',NULL,NULL),
    (5,'Ungültig','bad-address','active',NULL,NULL),
    (6,'','','active',NULL,NULL)");
$rows = \App\Services\OfferMailRecipientService::users($pdo);
mailSame([1,2],array_column($rows,'id'),'Only active users with valid addresses');
mailSame(['Müller, Jörg','von der Leyen, Anna'],array_column($rows,'name'),'Structured surname and alphabetical order');
mailSame('anna@example.test',$rows[1]['email'],'Address trimmed');
$legacy = new CustomerListTestPdo();
$legacy->exec('CREATE TABLE users(id INTEGER PRIMARY KEY,name TEXT,email TEXT,status TEXT)');
$legacy->exec("INSERT INTO users VALUES(7,'Eva Berger','eva@example.test','active'),(8,'','unnamed@example.test','active')");
mailSame(['Berger, Eva','unnamed@example.test'],array_column(\App\Services\OfferMailRecipientService::users($legacy),'name'),'Legacy names and empty-name fallback');
echo "offer mail recipient tests passed\n";
