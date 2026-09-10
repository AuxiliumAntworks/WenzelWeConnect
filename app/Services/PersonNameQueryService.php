<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

/** Optional structured names for existing person queries, including older schemas. */
final class PersonNameQueryService
{
    public static function columns(PDO $pdo, string $table, string $alias = ''): string
    {
        if (!in_array($table, ['users', 'wenzel_contacts', 'customer_contacts'], true)
            || ($alias !== '' && !preg_match('/^[a-z][a-z0-9_]*$/iD', $alias))) {
            throw new \InvalidArgumentException('Invalid person query source.');
        }
        $prefix = $alias !== '' ? $alias.'.' : '';
        $columns = [];
        $available = DatabaseSchema::columns($pdo, $table);
        foreach (['first_name', 'last_name'] as $column) {
            $columns[] = (isset($available[$column]) ? $prefix.$column : 'NULL').' AS '.$column;
        }
        return implode(',', $columns);
    }
}
