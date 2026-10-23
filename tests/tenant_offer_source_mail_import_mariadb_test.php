<?php
declare(strict_types=1);
define('TENANT_OFFER_SOURCE_MAIL_IMPORT_TEST', true);
final class SourceMailImportTestPdo extends PDO {
 public string $commitFailure='';
 public function commit():bool {$failure=$this->commitFailure;$this->commitFailure='';if($failure==='before')throw new RuntimeException('Synthetic commit outcome unknown');$ok=parent::commit();if($failure==='after')throw new RuntimeException('Synthetic commit response lost');return $ok;}
}
require __DIR__.'/tenant_offer_workflow_mariadb_test.php';
