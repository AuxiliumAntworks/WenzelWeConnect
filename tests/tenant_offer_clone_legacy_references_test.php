<?php
declare(strict_types=1);
// 27.11.2026 (Nutzerentscheidung „Ungültiges weglassen“, alle Mandanten): Beim Duplizieren im Mandantenweg werden
// Kind-Bausteinverweise früherer Kopien auf das Quellangebot entfernt statt abzubrechen; gültige werden umgeschrieben.
// Altzuordnungen ohne Rolle/mit inaktivem Kontakt filtert TenantOfferPdfPreparation::pdfContactAssignments
// (abgesichert in tenant_offer_pdf_legacy_tolerance_test.php). Nur synthetische Daten.
require dirname(__DIR__).'/vendor/autoload.php';
function cloneAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$clone=new App\Tenancy\TenantOfferCloneChildren($pdo);
$rewrite=static function(array $data,array $blocks)use($clone):array{
    (function()use(&$data,$blocks){$this->rewrite($data,$blocks,new App\Tenancy\TenantOfferResources($this->pdo),1);})->call($clone);return $data;
};
$blocks=[10=>110,11=>111,12=>112];
$data=$rewrite(['logistics_child_ids'=>[11,9999,12],'contact_child_ids'=>[12,8888],'nested'=>['logistics_child_ids'=>[7777,10]]],$blocks);
cloneAssert($data['logistics_child_ids']===[111,112],'Fremde Kind-IDs nicht entfernt oder gültige nicht umgeschrieben');
cloneAssert($data['contact_child_ids']===[112],'Fremde Kontakt-Kind-IDs nicht entfernt');
cloneAssert($data['nested']['logistics_child_ids']===[110],'Verschachtelte Kind-IDs nicht behandelt');
cloneAssert($rewrite(['logistics_child_ids'=>[]],$blocks)['logistics_child_ids']===[],'Leere Liste verändert');
// Andere Bezüge außerhalb des Ursprungsangebots bleiben unzulässig.
try{$rewrite(['block_instance_id'=>9999],$blocks);throw new RuntimeException('Fremder Bausteinbezug akzeptiert');}catch(DomainException){}
// Dieselbe Toleranz in der gemeinsamen Kalkulationsprüfung (PDF-Vorbereitung, Duplizieren, Leistungsgruppen).
$calc=new App\Tenancy\TenantOfferCalculationAccess($pdo);
$snapshot=static fn(array $data):array=>['offer'=>['id'=>7,'tenant_id'=>1],'offer_block_instances'=>[['id'=>10,'offer_id'=>7,'data_json'=>json_encode($data)],['id'=>11,'offer_id'=>7,'data_json'=>'{}']]];
$calc->validate(1,$snapshot(['logistics_child_ids'=>[11,9999],'contact_child_ids'=>[8888]]));
try{$calc->validate(1,$snapshot(['block_instance_id'=>9999]));throw new RuntimeException('Fremder JSON-Bausteinbezug akzeptiert');}catch(DomainException){}
try{$calc->validate(1,$snapshot(['logistics_child_ids'=>[['x']]]));throw new RuntimeException('Nicht skalare Kind-ID akzeptiert');}catch(DomainException){}
try{$calc->validate(1,$snapshot(['logistics_child_ids'=>'11']));throw new RuntimeException('Kind-ID-Liste ohne Liste akzeptiert');}catch(DomainException){}
echo "Duplizieren: fremde Kind-Bausteinverweise entfernt, gültige umgeschrieben, sonstige Fremdbezüge weiter abgelehnt passed.\n";
