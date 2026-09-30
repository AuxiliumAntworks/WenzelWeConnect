<?php
declare(strict_types=1);

function conversationFixture(): PDO
{
    $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('PRAGMA foreign_keys=ON');
    $pdo->exec('CREATE TABLE spot_price_requests (id INTEGER PRIMARY KEY, status_code TEXT, data_json TEXT, created_by INTEGER)');
    $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, email TEXT)');
    $pdo->exec('CREATE TABLE spot_price_request_dispatchers (request_id INTEGER, user_id INTEGER)');
    $pdo->exec('CREATE TABLE spot_price_request_messages (id INTEGER PRIMARY KEY AUTOINCREMENT,
        request_id INTEGER NOT NULL REFERENCES spot_price_requests(id) ON DELETE CASCADE,
        user_id INTEGER NOT NULL, author_name TEXT NOT NULL, message_text TEXT NOT NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)');
    $pdo->exec('CREATE TABLE spot_price_request_conversation_completion (
        request_id INTEGER PRIMARY KEY REFERENCES spot_price_requests(id) ON DELETE CASCADE,
        completed_by INTEGER NOT NULL, completed_by_name TEXT NOT NULL,
        completed_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, completed_message_id INTEGER NOT NULL)');
    $pdo->exec("INSERT INTO spot_price_requests VALUES (18,'answered','{\"price\":100}',1),(19,'submitted','{}',1)");
    $pdo->exec("INSERT INTO users VALUES (1,'Innendienst Test','office@example.test'),(2,'Disposition Test','dispatch@example.test')");
    $pdo->exec('INSERT INTO spot_price_request_dispatchers VALUES (18,2),(19,2)');
    return $pdo;
}
