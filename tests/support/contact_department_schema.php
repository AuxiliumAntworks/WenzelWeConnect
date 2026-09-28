<?php declare(strict_types=1);
require_once __DIR__.'/department_responsibility_schema.php';
function contactDepartmentTestSchema(PDO $pdo): void
{
    departmentResponsibilityTestSchema($pdo);
    $sql=file_get_contents(dirname(__DIR__,2).'/_database/migrations/352_contact_department_roles.sql');
    $sql=preg_replace('/^--.*$/m','',$sql);
    $sql=preg_replace('/\) ENGINE=InnoDB[^;]*;/s',');',$sql);
    [$create]=explode('ALTER TABLE',$sql);
    $pdo->exec($create);
    $pdo->query('ALTER TABLE offer_contact_assignments ADD COLUMN department_id INTEGER');
    $pdo->exec("UPDATE offer_contact_assignments SET department_id=(SELECT department_id FROM wenzel_contacts WHERE id=offer_contact_assignments.contact_id) WHERE assignment_role IN ('dispatcher','processor')");
}
