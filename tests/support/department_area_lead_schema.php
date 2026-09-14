<?php
declare(strict_types=1);
function departmentLeadTestSchema(PDO $pdo): void
{
    foreach (['created_at','updated_at'] as $column) if (!\App\Core\DatabaseSchema::hasColumn($pdo,'wenzel_contact_areas',$column)) $pdo->query('ALTER TABLE wenzel_contact_areas ADD COLUMN '.$column.' TEXT');
    $sql = file_get_contents(dirname(__DIR__,2).'/_database/migrations/323_department_area_leaders.sql');
    $sql = preg_replace('/^--.*$/m','',$sql);
    $sql = preg_replace('/\) ENGINE=InnoDB[^;]*;/s',');',$sql);
    $sql = preg_replace('/^\s*KEY idx_wadl_contact \(contact_id\),\s*$/m','',$sql);
    $pdo->exec($sql);
}
