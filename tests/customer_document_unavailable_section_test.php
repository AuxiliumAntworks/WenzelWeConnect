<?php
declare(strict_types=1);
namespace App\Tenancy {
    final class TenantCustomerRelation {
        public static function documentContext(\PDO $pdo): array {throw new \RuntimeException('Synthetic authorization failure',403);}
    }
}
namespace {
require __DIR__.'/../vendor/autoload.php';
use App\Core\Database;
use App\Services\CustomerDetailSections;
use App\Tenancy\{TenantCustomerDocumentMode,TenantCustomerDocumentReadiness};
final class SectionProbePDO extends PDO {
    public int $documentReads=0;
    private function probe(string $sql): void {
        if (preg_match('/\bFROM\s+(customer_documents|customer_address_maps)\b/i',$sql)) {
            $this->documentReads++;throw new LogicException('Unscoped document read attempted');
        }
    }
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs): PDOStatement|false {$this->probe($query);return $fetchMode===null?parent::query($query):parent::query($query,$fetchMode,...$fetchModeArgs);}
    public function prepare(string $query,array $options=[]): PDOStatement|false {$this->probe($query);return parent::prepare($query,$options);}
}
function check(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
$_ENV['APP_ENV']='production';$_ENV['TENANT_OFFER_READS']='0';$_SESSION=[];
$p=new SectionProbePDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
(new ReflectionProperty(Database::class,'pdo'))->setValue(null,$p);
$p->exec("CREATE TABLE tenant_document_legacy_binding(id INTEGER PRIMARY KEY,is_enabled INTEGER,activated_at TEXT);INSERT INTO tenant_document_legacy_binding VALUES(1,1,'2026-10-01');CREATE TABLE customer_documents(id INTEGER PRIMARY KEY,tenant_id INTEGER);INSERT INTO customer_documents VALUES(1,99);");
foreach ([[1,'0'],[0,'1'],[1,'1']] as [$enabled,$workspace]) {
    $p->exec('UPDATE tenant_document_legacy_binding SET is_enabled='.$enabled);$_ENV['TENANT_WORKSPACE_UI']=$workspace;
    check(TenantCustomerDocumentMode::selected(),'Selected tenant boundary lost');
    try{TenantCustomerDocumentReadiness::requireReady($p);throw new LogicException('Expected readiness rejection');}catch(RuntimeException $e){check($e->getCode()===503,'Wrong readiness result');}
    foreach ([null,['actor'=>1,'tenant'=>1]] as $context) {
        $data=(new CustomerDetailSections($p,$context))->documents(22,[],['customers.edit'=>true]);
        check($data['customerDocumentsReady']===false && $data['customerDocumentTenantMode']===true,'Unready section did not stay closed');
        check($data['customerDocumentCount']===0 && $data['customerDocuments']===[] && $data['customerAddressMaps']===[],'Document data leaked');
        check(!$data['canCreateCustomerDocument'] && !$data['canUploadCustomerDocument'] && $data['customerDocumentUploadForm']===null,'Write action enabled');
        check($data['customerDocumentUnavailableMessage']!=='','Missing meaningful state');
    }
}
check($p->documentReads===0,'Document rows queried while unavailable');
// Readiness restoration must re-enter the regular authorization path, not cache the unavailable state.
foreach (['customer_document_versions','customer_document_approvals','customer_document_events','customer_document_access_log','customer_document_attachments','tenant_document_review_notifications','tenant_document_request_leases','tenant_document_operations','tenant_document_deliveries','tenant_document_delivery_resolutions','tenant_document_legacy_versions','audit_logs'] as $table) $p->exec('CREATE TABLE '.$table.'(id INTEGER)');
foreach (['offer_id','offer_company_id','document_date','approval_mode','responsible_user_id'] as $column) $p->exec('ALTER TABLE customer_documents ADD COLUMN '.$column.' TEXT');
TenantCustomerDocumentReadiness::requireReady($p);
try{(new CustomerDetailSections($p,null))->documents(22,[],[]);throw new LogicException('Authorization error swallowed');}catch(RuntimeException $e){check($e->getCode()===403,'Expected live authorization path');}
check($p->documentReads===0,'Authorization failure caused legacy read');
echo "Unavailable customer document section: workspace disabled, release disabled, incomplete schema, no data/write fallback, immediate readiness recovery and unswallowed authorization passed.\n";
}
