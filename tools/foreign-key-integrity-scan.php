<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Dieses Script ist nur fuer die CLI gedacht.\n");
}

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';

use App\Core\Database;
use App\Core\Env;

Env::load($root . '/.env');

$remote = in_array('--remote', $argv, true);
$json = in_array('--json', $argv, true);
$strict = in_array('--strict', $argv, true);

// Bewusst kuratierte Kandidatenliste: Jede Beziehung wird fachlich bewertet,
// bevor eine eigene Constraint-Migration dafür angelegt wird.
$relations = [
    ['child'=>'offers', 'column'=>'customer_id', 'parent'=>'customers', 'parent_column'=>'id', 'on_delete'=>'RESTRICT', 'constraint'=>'fk_offers_customer'],
    ['child'=>'customer_contacts', 'column'=>'customer_id', 'parent'=>'customers', 'parent_column'=>'id', 'on_delete'=>'CASCADE', 'constraint'=>'fk_customer_contacts_customer'],
    ['child'=>'customer_addresses', 'column'=>'customer_id', 'parent'=>'customers', 'parent_column'=>'id', 'on_delete'=>'CASCADE', 'constraint'=>'fk_customer_addresses_customer'],
    ['child'=>'customer_system_numbers', 'column'=>'customer_id', 'parent'=>'customers', 'parent_column'=>'id', 'on_delete'=>'CASCADE', 'constraint'=>'fk_customer_system_numbers_customer'],
    ['child'=>'leads', 'column'=>'customer_id', 'parent'=>'customers', 'parent_column'=>'id', 'on_delete'=>'RESTRICT', 'constraint'=>'fk_leads_customer'],
    ['child'=>'leads', 'column'=>'customer_contact_id', 'parent'=>'customer_contacts', 'parent_column'=>'id', 'on_delete'=>'SET NULL', 'constraint'=>'fk_leads_customer_contact'],
    ['child'=>'leads', 'column'=>'offer_id', 'parent'=>'offers', 'parent_column'=>'id', 'on_delete'=>'SET NULL', 'constraint'=>'fk_leads_offer'],
    ['child'=>'leads', 'column'=>'responsible_user_id', 'parent'=>'users', 'parent_column'=>'id', 'on_delete'=>'RESTRICT', 'constraint'=>'fk_leads_responsible_user'],
    ['child'=>'lead_entries', 'column'=>'lead_id', 'parent'=>'leads', 'parent_column'=>'id', 'on_delete'=>'CASCADE', 'constraint'=>'fk_lead_entries_lead'],
    ['child'=>'lead_entries', 'column'=>'user_id', 'parent'=>'users', 'parent_column'=>'id', 'on_delete'=>'SET NULL', 'constraint'=>'fk_lead_entries_user'],
];

try {
    $pdo = $remote ? task021RemotePdo() : Database::pdo();
    $database = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
    if ($database === '') {
        throw new RuntimeException('Keine Datenbank ausgewaehlt.');
    }

    $results = [];
    $hasOrphans = false;
    $hasMissingConstraint = false;
    foreach ($relations as $relation) {
        $result = task021InspectRelation($pdo, $database, $relation);
        $results[] = $result;
        $hasOrphans = $hasOrphans || (($result['orphan_count'] ?? 0) > 0);
        $hasMissingConstraint = $hasMissingConstraint || (($result['status'] ?? '') === 'missing_constraint');
    }

    if ($json) {
        fwrite(STDOUT, json_encode(['database'=>$database, 'relations'=>$results], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    } else {
        foreach ($results as $result) {
            $relation = $result['child'] . '.' . $result['column'] . ' -> ' . $result['parent'] . '.' . $result['parent_column'];
            fwrite(STDOUT, sprintf(
                "%-62s %-20s Waisen: %d%s\n",
                $relation,
                $result['status'],
                (int)($result['orphan_count'] ?? 0),
                isset($result['constraint_name']) ? ' · FK: ' . $result['constraint_name'] : ''
            ));
        }
        fwrite(STDOUT, 'Es wurden ausschließlich Zählwerte und Metadaten gelesen; keine Datensätze wurden verändert.' . "\n");
    }

    exit($hasOrphans || ($strict && $hasMissingConstraint) ? 2 : 0);
} catch (Throwable $exception) {
    fwrite(STDERR, 'FK-Prüfung fehlgeschlagen: ' . $exception->getMessage() . "\n");
    exit(1);
}

function task021RemotePdo(): PDO
{
    $host = trim((string)Env::get('DB_HOST_REMOTE', ''));
    $port = trim((string)Env::get('DB_PORT_REMOTE', '3306')) ?: '3306';
    $database = trim((string)Env::get('DB_DATABASE_REMOTE', ''));
    $username = trim((string)Env::get('DB_USERNAME_REMOTE', ''));
    if ($host === '' || $database === '' || $username === '') {
        throw new RuntimeException('Remote-DB-Konfiguration ist unvollständig.');
    }
    return new PDO(
        "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
        $username,
        (string)Env::get('DB_PASSWORD_REMOTE', ''),
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]
    );
}

function task021InspectRelation(PDO $pdo, string $database, array $relation): array
{
    $result = $relation;
    $columnStatement = $pdo->prepare(
        'SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE FROM information_schema.COLUMNS '
        . 'WHERE TABLE_SCHEMA=:database AND ((TABLE_NAME=:child AND COLUMN_NAME=:column) '
        . 'OR (TABLE_NAME=:parent AND COLUMN_NAME=:parent_column))'
    );
    $columnStatement->execute([
        ':database'=>$database,
        ':child'=>$relation['child'],
        ':column'=>$relation['column'],
        ':parent'=>$relation['parent'],
        ':parent_column'=>$relation['parent_column'],
    ]);
    $columns = [];
    foreach ($columnStatement->fetchAll() ?: [] as $column) {
        $columns[$column['TABLE_NAME'] . '.' . $column['COLUMN_NAME']] = $column;
    }
    $childKey = $relation['child'] . '.' . $relation['column'];
    $parentKey = $relation['parent'] . '.' . $relation['parent_column'];
    if (!isset($columns[$childKey], $columns[$parentKey])) {
        return $result + ['status'=>'missing_table_or_column', 'orphan_count'=>0];
    }
    if (strtolower((string)$columns[$childKey]['COLUMN_TYPE']) !== strtolower((string)$columns[$parentKey]['COLUMN_TYPE'])) {
        return $result + [
            'status'=>'incompatible_column_types',
            'orphan_count'=>0,
            'child_type'=>$columns[$childKey]['COLUMN_TYPE'],
            'parent_type'=>$columns[$parentKey]['COLUMN_TYPE'],
        ];
    }

    // Identifiers originate exclusively from the fixed list above.
    $child = '`' . str_replace('`', '``', $relation['child']) . '`';
    $column = '`' . str_replace('`', '``', $relation['column']) . '`';
    $parent = '`' . str_replace('`', '``', $relation['parent']) . '`';
    $parentColumn = '`' . str_replace('`', '``', $relation['parent_column']) . '`';
    $orphanSql = "SELECT COUNT(*) FROM {$child} c LEFT JOIN {$parent} p ON p.{$parentColumn}=c.{$column} WHERE c.{$column} IS NOT NULL AND p.{$parentColumn} IS NULL";
    $orphanCount = (int)$pdo->query($orphanSql)->fetchColumn();

    $fkStatement = $pdo->prepare(
        'SELECT k.CONSTRAINT_NAME,r.DELETE_RULE FROM information_schema.KEY_COLUMN_USAGE k '
        . 'JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME '
        . 'WHERE k.CONSTRAINT_SCHEMA=:database AND k.TABLE_NAME=:child AND k.COLUMN_NAME=:column '
        . 'AND k.REFERENCED_TABLE_NAME=:parent AND k.REFERENCED_COLUMN_NAME=:parent_column LIMIT 1'
    );
    $fkStatement->execute([
        ':database'=>$database,
        ':child'=>$relation['child'],
        ':column'=>$relation['column'],
        ':parent'=>$relation['parent'],
        ':parent_column'=>$relation['parent_column'],
    ]);
    $foreignKey = $fkStatement->fetch() ?: null;
    $status = $orphanCount > 0 ? 'orphans_found' : ($foreignKey ? 'protected' : 'missing_constraint');
    return $result + [
        'status'=>$status,
        'orphan_count'=>$orphanCount,
        'constraint_name'=>$foreignKey['CONSTRAINT_NAME'] ?? null,
        'actual_on_delete'=>$foreignKey['DELETE_RULE'] ?? null,
    ];
}
