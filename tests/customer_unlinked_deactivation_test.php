<?php
declare(strict_types=1);

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE customers (id INTEGER PRIMARY KEY, status TEXT, updated_at TEXT, name TEXT)');
$relations = ['offers', 'leads', 'tenders', 'customer_contacts'];
foreach ($relations as $table) {
    $pdo->exec("CREATE TABLE $table (customer_id INTEGER, status TEXT, deleted_at TEXT, hidden_at TEXT)");
    // Unzugeordnete Datensätze dürfen die Bereinigung nicht verhindern.
    $pdo->exec("INSERT INTO $table VALUES (NULL, 'active', NULL, NULL)");
}
$insert = $pdo->prepare('INSERT INTO customers VALUES (?, ?, ?, ?)');
foreach (['active', 'inactive', 'blocked', 'archived'] as $statusIndex => $status) {
    for ($mask = 0; $mask < 16; ++$mask) {
        $id = $statusIndex * 16 + $mask + 1;
        $insert->execute([$id, $status, '2020-01-01 00:00:00', 'Customer '.$id]);
        foreach ($relations as $bit => $table) {
            if ($mask & (1 << $bit)) {
                // Auch archivierte/gelöschte/ausgeblendete Verknüpfungen schützen.
                $pdo->exec("INSERT INTO $table VALUES ($id, 'archived', '2020-01-01', '2020-01-01')");
            }
        }
    }
}
$before = $pdo->query('SELECT * FROM customers ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$sql = file_get_contents(__DIR__.'/../_database/migrations/328_deactivate_unlinked_customers.sql');
$pdo->exec($sql);
$after = $pdo->query('SELECT * FROM customers ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
foreach ($before as $index => $row) {
    if ($row['id'] === 1) {
        if ($after[$index]['status'] !== 'inactive' || $after[$index]['updated_at'] === $row['updated_at'] || $after[$index]['name'] !== $row['name']) {
            throw new RuntimeException('Unverknüpfter aktiver Kunde wurde nicht korrekt deaktiviert.');
        }
    } elseif ($after[$index] !== $row) {
        throw new RuntimeException('Geschützter Kunde wurde verändert: '.$row['id']);
    }
}
$pdo->exec($sql);
if ($pdo->query('SELECT * FROM customers ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) !== $after) {
    throw new RuntimeException('Wiederholter Lauf verändert den bereinigten Bestand.');
}
echo "OK: 64 Status-/Verknüpfungskombinationen, NULL-Zuordnungen und Wiederholung.\n";
