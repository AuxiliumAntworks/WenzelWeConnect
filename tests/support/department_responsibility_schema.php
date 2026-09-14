<?php declare(strict_types=1);
require_once __DIR__.'/department_area_lead_schema.php';
function departmentResponsibilityTestSchema(PDO $pdo): void
{
    departmentLeadTestSchema($pdo);
    $sql=file_get_contents(dirname(__DIR__,2).'/_database/migrations/324_department_area_assignment.sql');
    $sql=preg_replace('/^--.*$/m','',$sql);
    $sql=preg_replace('/\) ENGINE=InnoDB[^;]*;/s',');',$sql);
    $pdo->exec($sql);
}
