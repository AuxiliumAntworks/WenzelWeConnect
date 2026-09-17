<?php
declare(strict_types=1);

/** Build a synthetic empty schema; this is not a restore or migration baseline. */
final class LocalSchemaFixture
{
    public static function identifier(string $value): string {
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D',$value)) { throw new RuntimeException('Invalid schema identifier'); }
        return '`'.$value.'`';
    }
    public static function statements(array $schema, array $extras): array {
        $q = self::identifier(...);
        $detail = [];
        foreach ($extras['column'] as $c) { $detail[$c['table']][$c['column']] = $c; }
        if (count($extras['column'])!==count($schema['column'])) { throw new RuntimeException('Incomplete column supplement'); }
        $tables = [];
        foreach ($schema['table'] as $t) { if (!str_starts_with($t['table'],'zz_cleanup_')) { $tables[$t['table']]=$t; } }
        $columns = $indexes = $checks = $foreign = [];
        foreach ($schema['column'] as $c) { if (isset($tables[$c['table']])) { $columns[$c['table']][]=$c; } }
        foreach ($schema['index'] as $i) { if (isset($tables[$i['table']])) { $indexes[$i['table']][$i['name']][]=$i; } }
        foreach ($extras['check'] as $c) { if (isset($tables[$c['table']])) { $checks[$c['table']][]=$c; } }
        foreach ($schema['foreign_key'] as $f) { if (isset($tables[$f['table']])) { $foreign[$f['table']][$f['name']][]=$f; } }
        $statements = [];
        foreach ($tables as $table=>$t) {
            if ($t['engine']!=='InnoDB') { throw new RuntimeException('Unexpected storage engine'); }
            $parts=[];
            usort($columns[$table],static fn($a,$b)=>$a['position']<=>$b['position']);
            foreach ($columns[$table] as $c) {
                $d = $detail[$table][$c['column']] ?? throw new RuntimeException('Missing column definition');
                if (!empty($d['generation'])) { throw new RuntimeException('Generated columns need explicit fixture support'); }
                $part=$q($c['column']).' '.$c['type'];
                if ($c['collation']!==null) { $part.=' CHARACTER SET '.$q(explode('_',$c['collation'])[0]).' COLLATE '.$q($c['collation']); }
                $part.=$c['nullable']==='YES' ? ' NULL' : ' NOT NULL';
                if ($d['default']!==null) { $part.=' DEFAULT '.$d['default']; }
                if ($c['extra']!=='') { $part.=' '.$c['extra']; }
                $parts[]=$part;
            }
            foreach ($indexes[$table] ?? [] as $name=>$rows) {
                usort($rows,static fn($a,$b)=>$a['position']<=>$b['position']);
                $cols=array_map(static fn($r)=>$q($r['column']).($r['prefix']!==null ? '('.(int)$r['prefix'].')':''),$rows);
                $prefix=$name==='PRIMARY' ? 'PRIMARY KEY' : ($rows[0]['type']==='FULLTEXT' ? 'FULLTEXT KEY '.$q($name) : ((int)$rows[0]['non_unique']===0?'UNIQUE KEY ':'KEY ').$q($name));
                $parts[]=$prefix.' ('.implode(',',$cols).')';
            }
            foreach ($checks[$table] ?? [] as $check) { $parts[]='CONSTRAINT '.$q($check['name']).' CHECK ('.$check['expression'].')'; }
            $statements[]='CREATE TABLE '.$q($table).' ('.implode(",\n",$parts).') ENGINE=InnoDB DEFAULT CHARSET='.$q(explode('_',$t['collation'])[0]).' COLLATE='.$q($t['collation']);
        }
        foreach ($foreign as $table=>$constraints) {
            foreach ($constraints as $name=>$rows) {
                usort($rows,static fn($a,$b)=>$a['position']<=>$b['position']);
                $first=$rows[0];
                if (!isset($tables[$first['target_table']]) || $first['target_schema']!==$schema['schema']) { throw new RuntimeException('Cross-schema foreign key'); }
                foreach (['on_delete','on_update'] as $rule) { if (!in_array($first[$rule],['CASCADE','RESTRICT','SET NULL','NO ACTION'],true)) { throw new RuntimeException('Unknown FK action'); } }
                $statements[]='ALTER TABLE '.$q($table).' ADD CONSTRAINT '.$q($name).' FOREIGN KEY ('.implode(',',array_map(static fn($r)=>$q($r['column']),$rows)).') REFERENCES '.$q($first['target_table']).' ('.implode(',',array_map(static fn($r)=>$q($r['target_column']),$rows)).') ON DELETE '.$first['on_delete'].' ON UPDATE '.$first['on_update'];
            }
        }
        return $statements;
    }
}
