<?php
declare(strict_types=1);
require dirname(__DIR__).'/tools/local-test/SchemaFixture.php';
$schema=['schema'=>'source_db','table'=>[['table'=>'example','engine'=>'InnoDB','collation'=>'utf8mb3_general_ci']],'column'=>[['table'=>'example','column'=>'id','position'=>1,'type'=>'int(10) unsigned','nullable'=>'NO','extra'=>'auto_increment','collation'=>null],['table'=>'example','column'=>'name','position'=>2,'type'=>'varchar(50)','nullable'=>'YES','extra'=>'','collation'=>'utf8mb4_unicode_ci']],'index'=>[['table'=>'example','name'=>'PRIMARY','position'=>1,'column'=>'id','prefix'=>null,'non_unique'=>0,'type'=>'BTREE']],'foreign_key'=>[]];
$extras=['column'=>[['table'=>'example','column'=>'id','default'=>null,'generation'=>''],['table'=>'example','column'=>'name','default'=>"'synthetic'",'generation'=>'']],'check'=>[]];
$sql=LocalSchemaFixture::statements($schema,$extras)[0];
foreach (['DEFAULT CHARSET=`utf8mb3`','CHARACTER SET `utf8mb4`',"DEFAULT 'synthetic'",'PRIMARY KEY (`id`)','NOT NULL auto_increment'] as $expected) {
    if (!str_contains($sql,$expected)) { throw new RuntimeException('Missing fixture definition: '.$expected); }
}
$extras['column'][1]['generation']='id+1';
try { LocalSchemaFixture::statements($schema,$extras); throw new LogicException('Unsupported generated column accepted'); } catch (RuntimeException $e) { if ($e instanceof LogicException) { throw $e; } }
try { LocalSchemaFixture::identifier('bad`name'); throw new LogicException('Invalid identifier accepted'); } catch (RuntimeException $e) { if ($e instanceof LogicException) { throw $e; } }
echo "local_schema_fixture_test: OK\n";
