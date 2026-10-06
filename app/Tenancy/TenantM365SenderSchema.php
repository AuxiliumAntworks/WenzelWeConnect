<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use PDO;
use RuntimeException;

/** Add one empty table; never modify existing data, identities or release flags. */
final class TenantM365SenderSchema
{
    private const TABLE='tenant_m365_sender_grants';
    public function __construct(private readonly PDO $pdo,private readonly string $root) {}

    public function inspect(): array
    {
        foreach(['app_tenants'=>['id','access_enabled'],'users'=>['id','name','status'],
            'user_tenant_memberships'=>['user_id','tenant_id','status'],
            'roles'=>['id','code','name'],'user_roles'=>['user_id','role_id'],
            'tenant_operation_permissions'=>['user_id','tenant_id','area','can_write'],
            'tenant_operation_audit'=>['tenant_id','area','actor_id','before_values','after_values','reason'],
            'user_m365_connections'=>['id','user_id','tenant_id','microsoft_user_id','microsoft_email','display_name','connection_status','granted_scopes','is_default_mail'],
            'user_m365_mailboxes'=>['id','connection_id','mailbox_address','display_name','mailbox_type','graph_mailbox_id','can_send','is_enabled','is_default_sender','reply_to_address'],
        ] as $table=>$fields){
            if(array_diff($fields,array_keys(DatabaseSchema::columns($this->pdo,$table))))throw new RuntimeException('Schema-Voraussetzung fehlt: '.$table);
        }
        foreach(['app_tenants','users'] as $table){
            $s=$this->pdo->query('SHOW COLUMNS FROM '.$table.' WHERE Field=\'id\'');$column=$s->fetch(PDO::FETCH_ASSOC);
            if(!$column||self::type($column['Type'])!=='int unsigned'||$column['Key']!=='PRI')throw new RuntimeException('Unerwarteter Primärschlüssel: '.$table);
        }
        $exists=DatabaseSchema::tableExists($this->pdo,self::TABLE);
        if($exists){
            $expected=['tenant_id'=>'int unsigned','mailbox_id'=>'bigint unsigned','identity_hash'=>'char(64)','is_allowed'=>'tinyint unsigned','revision'=>'int unsigned','updated_by'=>'int unsigned','updated_at'=>'datetime(6)'];
            $actual=[];foreach($this->pdo->query('SHOW COLUMNS FROM '.self::TABLE)->fetchAll(PDO::FETCH_ASSOC) as $column){
                $actual[$column['Field']]=self::type($column['Type']);if($column['Null']!=='NO')throw new RuntimeException('Abweichende Freigabetabelle: NULL-Spalte.');
            }
            if($actual!==$expected)throw new RuntimeException('Abweichende Freigabetabelle: Spalten. Keine automatische Anpassung.');
            $primary=[];foreach($this->pdo->query('SHOW INDEX FROM '.self::TABLE)->fetchAll(PDO::FETCH_ASSOC) as $key){
                if($key['Key_name']==='PRIMARY')$primary[(int)$key['Seq_in_index']]=$key['Column_name'];
            }ksort($primary);if(array_values($primary)!==['tenant_id','mailbox_id'])throw new RuntimeException('Abweichende Freigabetabelle: Primärschlüssel.');
            $s=$this->pdo->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".self::TABLE."'");
            if($s->fetchColumn()!=='InnoDB')throw new RuntimeException('Freigabetabelle ist nicht transaktional.');
            $refs=$this->pdo->query("SELECT COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".self::TABLE."' AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY COLUMN_NAME")->fetchAll(PDO::FETCH_NUM);
            if($refs!==[['tenant_id','app_tenants','id'],['updated_by','users','id']])throw new RuntimeException('Abweichende Freigabetabelle: Fremdschlüssel.');
        }
        $sql=file_get_contents($this->root.'/_database/migrations/383_tenant_m365_sender_grants.sql');
        if($sql===false)throw new RuntimeException('Schema-Datei fehlt.');
        return ['schema_ready'=>$exists,'rows'=>$exists?(int)$this->pdo->query('SELECT COUNT(*) FROM '.self::TABLE)->fetchColumn():0,'schema_sha256'=>hash('sha256',$sql),'automatic_grants'=>false,'offer_delivery_changed'=>false];
    }

    /** Caller records inspect() outside public first. Existing tables are never rewritten. */
    public function install(string $expectedHash): array
    {
        if($this->pdo->inTransaction())throw new RuntimeException('Schema-Installation darf keine laufende Transaktion beenden.');
        $previousTimeout=(int)$this->pdo->query('SELECT @@SESSION.lock_wait_timeout')->fetchColumn();
        if((int)$this->pdo->query("SELECT GET_LOCK('weconnect_sender_grants_v1',5)")->fetchColumn()!==1)throw new RuntimeException('Schema-Installation läuft bereits.');
        try{
            $this->pdo->exec('SET SESSION lock_wait_timeout=5');
            $before=$this->inspect();
            if(!hash_equals($before['schema_sha256'],$expectedHash))throw new RuntimeException('Schema-Datei seit Vorschau geändert.');
            if(!$before['schema_ready']){
                $sql=file_get_contents($this->root.'/_database/migrations/383_tenant_m365_sender_grants.sql');
                if(!is_string($sql)||!hash_equals($expectedHash,hash('sha256',$sql)))throw new RuntimeException('Schema-Datei seit Vorschau geändert.');
                foreach(\App\Database\MigrationRunner::splitStatements($sql) as $statement)$this->pdo->exec($statement);
            }
            return $this->inspect()+['created'=>!$before['schema_ready']];
        }finally{$this->pdo->exec('SET SESSION lock_wait_timeout='.$previousTimeout);$this->pdo->query("SELECT RELEASE_LOCK('weconnect_sender_grants_v1')");}
    }

    private static function type(string $type): string
    {
        return preg_replace('/\b(tinyint|int|bigint)\([0-9]+\)/','$1',strtolower($type));
    }
}
