<?php
declare(strict_types=1);
require __DIR__.'/support/offer_acceptance_picker_catalog.php';
foreach(['legacy','tenant'] as $mode)foreach([true,false] as $sectors){
 $result=acceptancePickerCatalog($mode,$sectors);$rows=array_column($result['rows'],null,'id');
 if(!isset($rows[105]['picker_config_json'])||$rows[105]['requires_service_group']!==false)throw new RuntimeException($mode.': catalog projection loses signature type; group incorrectly required.');
 if(isset($rows[105]['config_json']))throw new RuntimeException('Picker metadata changes existing structure inputs.');
 if($rows[102]['requires_service_group']!==true)throw new RuntimeException('Service-group requirement lost.');
 if(isset($rows[107])||($mode==='tenant'&&isset($rows[106])))throw new RuntimeException('Catalog filter result widened.');
 if($result['catalog_queries']!==1)throw new RuntimeException('Catalog reloaded per row.');
 echo 'PASS: '.$mode.' sectors='.(int)$sectors.'; real SELECT preserves signature config; service requirement/filter retained; one catalog query.' . "\n";
}
