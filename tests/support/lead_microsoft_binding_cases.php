<?php
// Same isolated, disposable MariaDB; no real Microsoft calls.
// Reproduce the observed production database default instead of inheriting the
// isolated database's utf8mb4 default and accidentally hiding migration defects.
$bindingSchema=str_replace('ENGINE=InnoDB;', 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb3;', file_get_contents(dirname(__DIR__,2).'/_database/migrations/388_lead_microsoft_bindings.sql'));
foreach(App\Database\MigrationRunner::splitStatements($bindingSchema) as $sql)$pdo->exec($sql);
$pdo->exec('CREATE TABLE user_m365_connections(id BIGINT UNSIGNED PRIMARY KEY,user_id INT,tenant_id VARCHAR(100),microsoft_user_id VARCHAR(190),microsoft_email VARCHAR(190),display_name VARCHAR(190),connection_status VARCHAR(30),granted_scopes TEXT)');
$pdo->exec("INSERT INTO user_m365_connections VALUES(10,2,'provider-global','account-global','global@example.test','Global','connected','Calendars.ReadWrite Mail.Read'),(11,2,'provider-wenzel','account-wenzel','wenzel@example.test','Wenzel','connected','Calendars.ReadWrite'),(12,4,'provider-global','account-global','global@example.test','Global','connected','Calendars.ReadWrite')");
// Existing double memberships (allowed before 09.11.2026) must still keep their bindings tenant-separated.
$pdo->exec("INSERT INTO user_tenant_memberships(user_id,tenant_id,status,revision) VALUES(2,1,'active',1),(2,2,'active',1),(4,1,'active',1),(4,2,'active',1) ON DUPLICATE KEY UPDATE status='active',revision=revision+1");
$pdo->exec('INSERT INTO user_tenant_preferences(user_id,primary_tenant_id,revision) VALUES(2,2,1),(4,1,1) ON DUPLICATE KEY UPDATE primary_tenant_id=VALUES(primary_tenant_id),revision=revision+1');
$pdo->exec("INSERT INTO tenant_permission_scopes VALUES(1,'leads',1),(2,'leads',1)");
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(2,1,'leads',3),(2,2,'leads',3),(4,1,'leads',3),(4,2,'leads',3)");
$bindings=new App\Tenancy\LeadMicrosoftBindings($pdo);
$source=static fn(int $tenant,string $kind,string $id):array=>['tenant_id'=>$tenant,'source_kind'=>$kind,'source_id'=>$id,'source_name'=>'Doppelter Kalendername','owner'=>'global@example.test','connection_id'=>10,'provider_tenant_id'=>'provider-global','provider_user_id'=>'account-global'];
$write=static function(array $sources,int $user=2,?string $version=null,int $actor=1)use($pdo,$bindings):void {
    $version??=App\Tenancy\UserTenantAssignment::version($bindings->snapshot($user));
    $pdo->beginTransaction();try{$bindings->save($actor,$user,$version,$sources);$pdo->commit();}catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
};
$global=[$source(2,'appointments','calendar-appointments'),$source(2,'leads','calendar-leads')];
$write($global);
$bindingTables=['tenant_lead_microsoft_sources','tenant_lead_microsoft_bindings','tenant_lead_microsoft_defaults','tenant_lead_microsoft_audit'];
$unicodeSnapshot=static function()use($pdo,$bindingTables):array {
    $rows=[];foreach($bindingTables as $table)$rows[$table]=$pdo->query('SELECT * FROM '.$table.' ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);return $rows;
};
$beforeUnicode=$unicodeSnapshot();
$unicodeSql=App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/392_lead_microsoft_unicode.sql'));
foreach([1,2] as $attempt) {
    foreach($unicodeSql as $sql)$pdo->exec($sql);
    repairAssert($unicodeSnapshot()===$beforeUnicode,'Unicode migration changed source identities, defaults or audit data');
}
$hashColumns=$pdo->query("SELECT COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('tenant_lead_microsoft_sources','tenant_lead_microsoft_bindings') AND COLUMN_NAME IN ('source_hash','binding_hash')")->fetchAll(PDO::FETCH_COLUMN);
repairAssert(count($hashColumns)===3 && array_unique($hashColumns)===['ascii_bin'],'Unicode migration changed immutable hash collation');
$unicodeSource=$source(2,'appointments','calendar-unicode-📅');$unicodeSource['source_name']='Global WeConnect 📅';
$write([$unicodeSource,$global[1]]);
repairAssert($bindings->current(2,2,'appointments')['source_name']==='Global WeConnect 📅','Four-byte calendar name did not survive save/reload');
$unicodeAudit=json_decode((string)$pdo->query('SELECT after_values FROM tenant_lead_microsoft_audit ORDER BY id DESC LIMIT 1')->fetchColumn(),true,512,JSON_THROW_ON_ERROR);
repairAssert(str_contains(json_encode($unicodeAudit,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),'📅'),'Four-byte calendar audit was lost');
$write($global);
$appointment=$bindings->current(2,2,'appointments');$oldId=(int)$appointment['id'];
repairAssert($appointment['source_id']==='calendar-appointments' && $appointment['connection_id']===10,'Explicit binding not selected');
$fails(fn()=>$bindings->current(2,1,'appointments'),DomainException::class);
$pdo->exec('UPDATE user_tenant_preferences SET primary_tenant_id=1,revision=revision+1 WHERE user_id=2');
repairAssert((int)$bindings->current(2,2,'appointments')['id']===$oldId,'Login default changed Microsoft source');
$fails(fn()=>$write([$source(2,'appointments','calendar-appointments'),$source(2,'leads','calendar-appointments')]),DomainException::class);
$fails(fn()=>$write([$source(1,'appointments','calendar-appointments')]),DomainException::class);
$peer=$source(1,'appointments','calendar-appointments');$peer['connection_id']=12;
$fails(fn()=>$write([$peer],4),DomainException::class);
$foreign=$source(1,'appointments','different');$foreign['connection_id']=12;
$fails(fn()=>$write([$foreign]),DomainException::class);
$version=App\Tenancy\UserTenantAssignment::version($bindings->snapshot(2));
$changed=[$source(2,'appointments','calendar-new'),$source(2,'leads','calendar-leads')];$write($changed);
$fails(fn()=>$write($global,2,$version),App\Tenancy\PermissionConflict::class);
repairAssert($bindings->requireBinding($oldId)['source_id']==='calendar-appointments','Changing default destroyed historical event association');
$pdo->exec("UPDATE user_m365_connections SET microsoft_user_id='replacement' WHERE id=10");
$fails(fn()=>$bindings->current(2,2,'appointments'),DomainException::class);
$pdo->exec("UPDATE user_m365_connections SET microsoft_user_id='account-global' WHERE id=10");
$pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=2 AND tenant_id=2");
$fails(fn()=>$bindings->current(2,2,'appointments'),DomainException::class);
$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=2 AND tenant_id=2");
$pdo->exec("UPDATE users SET status='locked' WHERE id=2");$fails(fn()=>$bindings->current(2,2,'appointments'),DomainException::class);$pdo->exec("UPDATE users SET status='active' WHERE id=2");
$before=$bindings->snapshot(2);
$pdo->exec("CREATE TRIGGER reject_microsoft_audit BEFORE INSERT ON tenant_lead_microsoft_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'");
$fails(fn()=>$write([]),PDOException::class);repairAssert($bindings->snapshot(2)===$before,'Microsoft audit failure did not roll back');
$pdo->exec('DROP TRIGGER reject_microsoft_audit');
require __DIR__.'/lead_calendar_tenant_cases.php';
$write([]);$fails(fn()=>$bindings->requireBinding($oldId),DomainException::class);
repairAssert($bindings->snapshot(2)===[],'Clear kept default mapping');
echo "Microsoft binding: explicit account/calendar, cross-tenant source ownership, stale saves, history, revocation and atomic audit passed.\n";
