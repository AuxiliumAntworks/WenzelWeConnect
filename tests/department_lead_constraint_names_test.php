<?php declare(strict_types=1);
// SQLite accepts repeated FK names across tables; check MySQL's schema-wide namespace separately.
$names=array_fill_keys(['fk_wadls_area','fk_wadls_department','fk_wadl_scope','fk_wadl_contact'], 'previous area/department migration');
foreach (['323_department_area_leaders.sql','324_department_area_assignment.sql'] as $file) {
    $sql=file_get_contents(dirname(__DIR__).'/_database/migrations/'.$file);
    preg_match_all('/\bCONSTRAINT\s+([a-z_][a-z0-9_]*)\s+FOREIGN\s+KEY/i',$sql,$matches);
    if (!$matches[1]) throw new RuntimeException('Foreign keys missing: '.$file);
    foreach ($matches[1] as $name) {
        $name=strtolower($name);
        if (strlen($name)>64) throw new RuntimeException('MySQL identifier too long: '.$name);
        if (isset($names[$name])) throw new RuntimeException('MySQL errno 121: '.$name.' already used by '.$names[$name]);
        $names[$name]=$file;
    }
}
echo "Department migrations use schema-wide unique foreign key names alongside legacy tables\n";
