<?php
$GLOBALS['validation_snapshot_active']=true;
require __DIR__.'/OfferValidationChecklistReference.php';
use App\Services\OfferValidationService as Validation;
use App\Services\OfferValidationChecklistReference as Reference;
use App\Services\OfferValidationSnapshot as Snapshot;
use App\Services\OfferStructureService as Structure;
use App\Services\OfferStructureLayout as Layout;
$addOverviewColumns('offer_blocks',['default_text_align'=>'VARCHAR(20)']);
$addOverviewColumns('offers',['valid_until'=>'DATE']);
$pdo->exec('ALTER TABLE offers MODIFY customer_id INT UNSIGNED NULL');
$addOverviewColumns('offer_companies',['service_scope'=>'VARCHAR(40)']);
$addOverviewColumns('offer_block_groups',['is_required_offer'=>'INT DEFAULT 0','is_required_pdf'=>'INT DEFAULT 0','is_validation_relevant'=>'INT DEFAULT 0','is_active'=>'INT DEFAULT 1','sort_order'=>'INT DEFAULT 10']);
$addOverviewColumns('offer_block_instances',['is_required'=>'INT DEFAULT 0']);
$addOverviewColumns('offer_locations',['offer_id'=>'INT','country_code'=>'VARCHAR(80)']);
$pdo->exec('CREATE TABLE IF NOT EXISTS offer_settings(setting_key VARCHAR(100) PRIMARY KEY,setting_value TEXT,is_active INT DEFAULT 1)');
// The deployed legacy reader now requires the migrated Wenzel warehouse catalog.
// Install the real additive migration using synthetic settings only.
foreach (App\Database\MigrationRunner::splitStatements((string)file_get_contents(dirname(__DIR__,2).'/_database/migrations/354_tenant_warehouse_catalogs.sql')) as $sql) $pdo->exec($sql);
$legacyValidation = static function (callable $read): mixed {
 $previous = $_ENV['TENANT_OFFER_READS'] ?? null;
 $_ENV['TENANT_OFFER_READS'] = '0';
 try { return $read(); }
 finally { if ($previous === null) unset($_ENV['TENANT_OFFER_READS']); else $_ENV['TENANT_OFFER_READS'] = $previous; }
};
$pdo->exec('CREATE TABLE IF NOT EXISTS freight_countries(country_code VARCHAR(2) PRIMARY KEY,name VARCHAR(100),is_eu INT,is_active INT DEFAULT 1,sort_order INT DEFAULT 10)');
$pdo->exec("INSERT INTO freight_countries(country_code,name,is_eu) VALUES('AT','Österreich',1),('CH','Schweiz',0) ON DUPLICATE KEY UPDATE name=VALUES(name),is_eu=VALUES(is_eu)");
$pdo->exec("UPDATE offer_companies SET service_scope='standard' WHERE id=1");
foreach(['customer','customer_contact','valid_until','internal_contact','cover_customer','contact_container','company_contact','booking_contact','non_eu_customs','required_block_complete','required_block_content','fuel_surcharge']as$key){repairAssert(isset(Validation::baseRuleDefaults()[$key]),'Fixture base rule typo: '.$key);}
$pdo->exec("INSERT INTO offer_block_groups(id,code,name,is_required_offer,is_validation_relevant) VALUES(11000,'freight_costs','Fracht',1,1),(11001,'customs','Zoll',0,0),(11002,'required-extra','Zusatz',1,1)");
$definitions=[
 11000=>['cover.customer','cover_customer','front','cover_customer'],11001=>['logistics.services','logistics_group','logistics_container','logistics'],
 11002=>['freight.table','freight_matrix','road_freight','freight_costs'],11003=>['freight.spot','freight_spot','road_freight','freight_costs'],
 11004=>['terms.spot','text','terms','terms'],11005=>['customs.services','text','general','customs'],
 11006=>['surcharge.fuel','text','charges_surcharge','surcharge'],11007=>['custom.required','text','general','required-extra'],
 11008=>['wenzel.contact_group','contact_group','contact_container','contact_group'],11009=>['wenzel.contact_placeholder','contact_placeholder','contact_company','contact'],
 11010=>['wenzel.booking_contact_placeholder','contact_placeholder','contact_booking','booking_contact'],11011=>['wenzel.contact_persons_placeholder','contact_placeholder','contact_persons','contact_persons'],
 11012=>['intermodal.route','intermodal_route','intermodal_delivery','intermodal'],
];
foreach($definitions as$id=>[$code,$kind,$area,$group])$pdo->prepare('INSERT INTO offer_blocks(id,name,code,block_type,config_json,structure_area_key,group_code,default_data_json,is_active) VALUES(?,?,?,?,?,?,?,?,1)')->execute([$id,$code,$code,$kind,json_encode(['editor'=>$kind]),$area,$group,'{}']);
$putBlock=static function(int $library,array $data=[],string $content='Text',string $status='complete',?int $parent=null)use($pdo,$definitions):void{
 $d=$definitions[$library];$id=$library+100000;
 $pdo->prepare('INSERT INTO offer_block_instances(id,offer_id,block_id,block_code,title,content,data_json,group_code,structure_area,structure_parent_id,document_sort_order,sort_order,is_enabled,edit_status) VALUES(?,9940,?,?,?,?,?,?,?,?,?,?,1,?)')->execute([$id,$library,$d[0],$d[0],$content,json_encode($data),$d[3],$d[2],$parent,$library,$library,$status]);
};
$resetValidation=static function()use($pdo,$putBlock):void{
 $pdo->exec('DELETE FROM offer_block_instances WHERE offer_id=9940');$pdo->exec('DELETE FROM offer_locations WHERE offer_id=9940');$pdo->exec('DELETE FROM offer_freight_tariff_lines WHERE offer_id=9940');
 $pdo->exec("UPDATE offers SET customer_id=1,customer_contact_id=9940,offer_company_id=1,valid_until='2099-12-31' WHERE id=9940");
 $pdo->exec("UPDATE offer_companies SET service_scope='standard' WHERE id=1");
 $pdo->exec("UPDATE offer_blocks SET default_data_json='{}' WHERE id=11006");
 $pdo->exec("DELETE FROM offer_settings WHERE setting_key='offer_validation_base_rules_json'");
 foreach([11000,11008]as$id)$putBlock($id);
 $putBlock(11009,[],'Text','complete',111008);$putBlock(11010,[],'Text','complete',111008);
};
$stateValidation=static function()use($pdo):string{$out=[];foreach(['offers','offer_block_instances','offer_blocks','offer_structure_rules','offer_contact_assignments','offer_settings','freight_countries','offer_locations','offer_freight_tariff_lines']as$t)$out[$t]=$pdo->query('SELECT * FROM '.$t.' ORDER BY 1')->fetchAll();return serialize($out);};
$compareValidation=static function(string $case)use($pdo,$stateValidation,$w,$legacyValidation):array{
 // Reset request caches only in this synthetic reference process; production reference source remains exact.
 (new ReflectionProperty(App\Services\SettingsReader::class,'cache'))->setValue(null,null);
 Reference::baseRules(true);Validation::baseRules(true);
 $layout=new Layout(Structure::rules(true));
 $before=$stateValidation();$pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$pdo->beginTransaction();
 try{
  // Compare the actual operational legacy mode; the explicit snapshot and tenant
  // adapter below must still run with pilot mode enabled and global PDO forbidden.
  $expected=$legacyValidation(static fn()=>Reference::checklist(9940));
  repairAssert($legacyValidation(static fn()=>Validation::checklist(9940))===$expected,'Existing caller changed: '.$case);
  $visibleSql=App\Services\OfferContactAssignmentService::visibleSql($pdo);
  $visible=(int)$pdo->query('SELECT COUNT(*) FROM offer_contact_assignments WHERE offer_id=9940 AND '.$visibleSql.'=1')->fetchColumn();
  $snapshot=Snapshot::capture($pdo,9940,$layout,$visible,Reference::fuelSurchargeAvailable($pdo,9940));
  $GLOBALS['validation_forbid_global_pdo']=true;$GLOBALS['validation_global_pdo_calls']=0;
  try{$actual=Validation::checklist(9940,$snapshot);}finally{$GLOBALS['validation_forbid_global_pdo']=false;}
  repairAssert($GLOBALS['validation_global_pdo_calls']===0,'Snapshot used global PDO: '.$case);
  repairAssert($actual===$expected,'Full checklist differs: '.$case.' '.json_encode([$expected,$actual],JSON_UNESCAPED_UNICODE));
  if(defined('TENANT_OFFER_CHECKLIST_TEST')){
   $GLOBALS['validation_forbid_global_pdo']=true;
   try{
    $adapted=null;
    try{$adapted=(new App\Tenancy\TenantOfferChecklist($pdo))->data(1,$w,9940);}
    catch(DomainException $error){if(!in_array($case,['no-customer','custom-rules'],true))throw $error;}
    if(in_array($case,['no-customer','custom-rules'],true))repairAssert($adapted===null,'Existing object access allowed offer without customer');
    else{
     repairAssert($adapted['check']===$expected,'Authorized checklist differs: '.$case);
     $candidates=[];foreach($expected['issues']as$issue){$group=(string)($issue['group_code']??'');if(($issue['action_type']??'')==='load_group'&&$group!==''&&!isset($candidates[$group]))$candidates[$group]=Reference::groupCandidateBlocks($pdo,$group);}
     repairAssert($adapted['issueGroupCandidates']===$candidates,'Authorized issue candidates differ: '.$case);
    }
   }finally{$GLOBALS['validation_forbid_global_pdo']=false;}
  }
 }finally{$pdo->rollBack();}
 repairAssert($before===$stateValidation(),'Checklist wrote data: '.$case);
 return $actual;
};
$cases=0;
foreach(['base','no-customer','no-contact','no-date','expired','no-cover','no-contact-container','intermodal-wrong-company','intermodal-correct-company','regular-empty','regular-skipped','regular-saved-price','daily-empty','daily-other','daily-ltl-ftl','daily-terms-empty','daily-tour','daily-tour-invalid','non-eu-no-customs','non-eu-customs','fuel-library','fuel-saved','custom-rules']as$case){
 $resetValidation();
 if($case==='no-customer')$pdo->exec('UPDATE offers SET customer_id=NULL WHERE id=9940');
 if($case==='no-contact')$pdo->exec('UPDATE offers SET customer_contact_id=NULL WHERE id=9940');
 if($case==='no-date')$pdo->exec('UPDATE offers SET valid_until=NULL WHERE id=9940');
 if($case==='expired')$pdo->exec("UPDATE offers SET valid_until='2000-01-01' WHERE id=9940");
 if($case==='no-cover')$pdo->exec('DELETE FROM offer_block_instances WHERE id=111000');
 if($case==='no-contact-container')$pdo->exec('DELETE FROM offer_block_instances WHERE id=111008');
 if(str_starts_with($case,'intermodal')){$putBlock(11012);if($case==='intermodal-correct-company')$pdo->exec("UPDATE offer_companies SET service_scope='intermodal' WHERE id=1");}
 if(str_starts_with($case,'regular')||str_starts_with($case,'fuel')){
  $putBlock(11001);$putBlock(11002,[],'','open',111001);$putBlock(11007,[],'',$case==='regular-skipped'?'skipped':'open');
 }
 if($case==='regular-saved-price')$pdo->exec('INSERT INTO offer_freight_tariff_lines(id,offer_id,block_instance_id) VALUES(110000,9940,111002)');
 if(str_starts_with($case,'daily')){
  $putBlock(11001);$rows=[];
  if($case==='daily-other')$rows=[['spot_type'=>'other','description'=>'Leistung','price'=>'125,00']];
  if($case==='daily-ltl-ftl')$rows=[['spot_type'=>'ltl','sender_zip'=>'1000','recipient_zip'=>'2000','loading_unit_label'=>'Palette','price'=>'50'],['spot_type'=>'ftl','sender_zip'=>'1000','recipient_zip'=>'2000','description'=>'LKW','price'=>'0']];
  $data=['spot_rows'=>$rows];
  if(str_starts_with($case,'daily-tour')){
   $tour=['title'=>'Tour','start_location'=>'Start','end_location'=>'Ende','rate'=>'85,25','unit'=>'hour','loading'=>[['kind'=>'area','area'=>'Graz','country'=>'AT']],'unloading'=>[['kind'=>'area','area'=>'Wien','country'=>'AT']]];
   foreach(App\Services\OfferFreightTourService::FLAGS as$key=>$label)$tour[$key]='1';
   if($case==='daily-tour-invalid')$tour['end_location']='';
   $data['spot_tours']=[$tour];
  }
  $putBlock(11003,$data,'','complete',111001);$putBlock(11004,[],$case==='daily-terms-empty'?'':'Bedingungen');
 }
 if(str_starts_with($case,'non-eu')){$pdo->exec("INSERT INTO offer_locations(id,offer_id,country_code) VALUES(110000,9940,'Schweiz')");if($case==='non-eu-customs')$putBlock(11005);}
 if($case==='fuel-library')$pdo->exec("UPDATE offer_blocks SET default_data_json='{\"scale_rows\":[{\"price\":10}]}' WHERE id=11006");
 if($case==='fuel-saved')$putBlock(11006,['scale_rows'=>[['price'=>10]]]);
 if($case==='custom-rules'){$pdo->exec("INSERT INTO offer_settings VALUES('offer_validation_base_rules_json','{\"customer\":{\"active\":0},\"valid_until\":{\"level\":\"yellow\"}}',1)");$pdo->exec('UPDATE offers SET customer_id=NULL,valid_until=NULL WHERE id=9940');}
 $result=$compareValidation($case);repairAssert($result['modules']['base']===true&&count($result['issues'])>3,'Reference short-circuited');$cases++;
 if($case==='daily-terms-empty')repairAssert(in_array('Tagespreisbedingungen ohne Inhalt',array_column($result['issues'],'title'),true),'Empty terms case not exercised');
 if($case==='daily-other')repairAssert(in_array('Tagespreisbedingungen vorhanden',array_column($result['issues'],'title'),true),'Daily terms case not exercised');
 if($case==='daily-tour')repairAssert(in_array('Tourangebot vollständig',array_column($result['issues'],'title'),true),'Tour case not exercised');
 if($case==='base')repairAssert($result['ready']&&$result['status']==='green','Base complete case not green');
 if($case==='regular-saved-price')repairAssert(!in_array('Baustein ohne verwertbaren Inhalt: freight.table',array_column($result['issues'],'title'),true),'Saved freight position incorrectly requires matrix snapshot');
 if($case==='daily-other')repairAssert(in_array('Tagespreisposition vollständig',array_column($result['issues'],'title'),true),'Daily case not exercised');
 if($case==='non-eu-no-customs')repairAssert(in_array('Zollbaustein fehlt',array_column($result['issues'],'title'),true),'Named non-EU country not exercised');
}
// Match the legacy normalization order, including empty/invalid rows before library fallback.
$spotProjectionCases=0;
foreach(['freight_spot','text'] as $kind)foreach(['','{}','broken','{"spot_rows":null}','{"spot_rows":["invalid"]}','{"spot_rows":[{"spot_type":"other","description":"Stored","price":"10"}]}']as$raw){
 $block=['block_type'=>$kind,'config_json'=>json_encode(['editor'=>$kind]),'block_code'=>'freight.spot','data_json'=>$raw,'library_default_data_json'=>json_encode(['spot_rows'=>[['spot_type'=>'other','description'=>'Default','price'=>'20']],'spot_tours'=>[]])];
 $referenceRows=$legacyValidation(static fn()=>Reference::spotRows($block));
 $referenceData=$legacyValidation(static fn()=>App\Services\OfferBlockDataService::effectiveInstanceData($block));
 $GLOBALS['validation_forbid_global_pdo']=true;$GLOBALS['validation_global_pdo_calls']=0;
 try{
  repairAssert(Validation::spotRows($block,[])===$referenceRows,'Spot fallback order changed');
  repairAssert(App\Services\OfferFreightTourService::normalize(Snapshot::spotData($block)['spot_tours'])===App\Services\OfferFreightTourService::normalize($referenceData['spot_tours']??[]),'Tour projection changed');
  repairAssert($GLOBALS['validation_global_pdo_calls']===0,'Spot projection used global database');
 }finally{$GLOBALS['validation_forbid_global_pdo']=false;}
 $spotProjectionCases++;
}
// Explicit contact count must not fall back to global assignments when zero is supplied.
$GLOBALS['validation_forbid_global_pdo']=true;$GLOBALS['validation_global_pdo_calls']=0;
try{
 $contactBlock=['id'=>111011,'offer_id'=>9940,'block_code'=>'wenzel.contact_persons_placeholder','block_type'=>'contact_placeholder'];
 repairAssert(!Validation::blockHasContent($contactBlock,[],0)&&Validation::blockHasContent($contactBlock,[],1),'Explicit contact visibility ignored');
 repairAssert($GLOBALS['validation_global_pdo_calls']===0,'Contact content used global PDO');
}finally{$GLOBALS['validation_forbid_global_pdo']=false;}
// Rules and country names must refresh between snapshots, even on a reused connection.
$resetValidation();$layout=new Layout(Structure::rules(true));
$pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$pdo->beginTransaction();
try{
 $old=Snapshot::capture($pdo,9940,$layout,0,false);
 $other->exec("INSERT INTO offer_settings VALUES('offer_validation_base_rules_json','{\"customer\":{\"active\":0}}',1)");
 $other->exec("UPDATE freight_countries SET name='Helvetia' WHERE country_code='CH'");
 $same=Snapshot::capture($pdo,9940,$layout,0,false);
 repairAssert($old->baseRules===$same->baseRules&&$old->countryMap===$same->countryMap,'Mixed settings/country snapshot');
 try{Validation::checklist(9943,$old);throw new RuntimeException('Foreign snapshot offer accepted');}catch(LogicException){}
}finally{$pdo->rollBack();}
try{Validation::checklist(9940,$old);throw new RuntimeException('Closed snapshot accepted');}catch(LogicException){}
$pdo->exec('SET TRANSACTION READ ONLY');$pdo->beginTransaction();try{
 $new=Snapshot::capture($pdo,9940,$layout,0,false);
 repairAssert(!$new->baseRules['customer']['active']&&($new->countryMap['helvetia']??'')==='CH'&&!isset($new->countryMap['schweiz']),'Stale global settings/countries reused');
 repairAssert(($new->countryOptions['CH']??'')==='Helvetia (CH)','Stale tour country options reused');
 $explicit=Validation::checklist(9940,$new);repairAssert(!in_array('Kunde vorhanden',array_column($explicit['issues'],'title'),true),'Disabled snapshot rule ignored');
}finally{$pdo->rollBack();}
foreach(['{broken','{}','{"customer":{"active":0,"level":"invalid"}}','{"customer":{"active":1,"level":" YELLOW "}}']as$raw){
 $rules=Validation::baseRulesFromJson($raw);repairAssert(isset($rules['customer'])&&in_array($rules['customer']['level'],['red','yellow'],true),'Base-rule normalization drift');
}
// Nutzerauftrag 10.11.2026: Erlaubt der Mandant Angebote ohne Ansprechpartner, ist der fehlende Kontakt nur ein Hinweis.
$contactIssue=static function(array $r):array{foreach($r['issues'] as $i)if(($i['title']??'')==='Kunden-Ansprechpartner fehlt')return $i;throw new RuntimeException('Contact issue missing');};
$resetValidation();$pdo->exec('UPDATE offers SET customer_contact_id=NULL WHERE id=9940');$layout=new Layout(Structure::rules(true));
$pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$pdo->beginTransaction();
try{
 $GLOBALS['validation_forbid_global_pdo']=true;$GLOBALS['validation_global_pdo_calls']=0;
 try{
  $strict=Validation::checklist(9940,Snapshot::capture($pdo,9940,$layout,0,false));
  $optional=Validation::checklist(9940,Snapshot::capture($pdo,9940,$layout,0,false,true));
 }finally{$GLOBALS['validation_forbid_global_pdo']=false;}
 repairAssert($GLOBALS['validation_global_pdo_calls']===0,'Contact-optional snapshot used global PDO');
 repairAssert($contactIssue($strict)['level']==='red'&&$contactIssue($optional)['level']==='yellow','Contact-optional level not applied');
 repairAssert($optional['red_count']===$strict['red_count']-1&&$optional['yellow_count']===$strict['yellow_count']+1,'Contact-optional counters wrong');
 repairAssert($contactIssue($optional)['action_url']===$contactIssue($strict)['action_url']&&$contactIssue($optional)['action_label']==='Ansprechpartner wählen','Contact-optional action changed');
}finally{$pdo->rollBack();}
// Altpfad: Wenzel-Wert aus offer_settings; ohne Einstellung bleibt die Regelstufe wirksam.
$legacyLevel=static function()use($pdo,$legacyValidation,$contactIssue):string{$pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$pdo->beginTransaction();try{return $contactIssue($legacyValidation(static fn()=>Validation::checklist(9940)))['level'];}finally{$pdo->rollBack();}};
repairAssert($legacyLevel()==='red','Legacy contact level without setting');
$pdo->exec("INSERT INTO offer_settings(setting_key,setting_value,is_active) VALUES('offer_contact_optional','1',1) ON DUPLICATE KEY UPDATE setting_value='1',is_active=1");
repairAssert($legacyLevel()==='yellow','Legacy contact-optional setting ignored');
$pdo->exec("UPDATE offer_settings SET setting_value='0' WHERE setting_key='offer_contact_optional'");
repairAssert($legacyLevel()==='red','Legacy disabled setting not red');
$pdo->exec("DELETE FROM offer_settings WHERE setting_key='offer_contact_optional'");
if(defined('TENANT_OFFER_CHECKLIST_TEST')){
 // Nur die Tabelle aus Migration 379; deren Startwerte benötigen weitere Mandantentabellen.
 $pdo->exec(App\Database\MigrationRunner::splitStatements((string)file_get_contents(dirname(__DIR__,2).'/_database/migrations/379_tenant_offer_numbering_defaults.sql'))[0]);
 $tenantLevel=static function()use($pdo,$w,$contactIssue):string{
  $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$pdo->beginTransaction();
  $GLOBALS['validation_forbid_global_pdo']=true;
  try{return $contactIssue((new App\Tenancy\TenantOfferChecklist($pdo))->data(1,$w,9940)['check'])['level'];}
  finally{$GLOBALS['validation_forbid_global_pdo']=false;$pdo->rollBack();}
 };
 $pdo->prepare("INSERT INTO tenant_offer_numbering_defaults(tenant_id,values_json) VALUES(?,'{\"offer_contact_optional\":\"0\"}') ON DUPLICATE KEY UPDATE values_json=VALUES(values_json)")->execute([$w]);
 repairAssert($tenantLevel()==='red','Tenant contact level without setting');
 $pdo->prepare("UPDATE tenant_offer_numbering_defaults SET values_json='{\"offer_contact_optional\":\"1\"}' WHERE tenant_id=?")->execute([$w]);
 repairAssert($tenantLevel()==='yellow','Tenant contact-optional setting ignored');
 $pdo->prepare('DELETE FROM tenant_offer_numbering_defaults WHERE tenant_id=?')->execute([$w]);
}
echo "Offer validation: $cases exact full server checklist comparisons; legacy caller parity, 12 Spot fallback projections, no writes/global PDO, saved freight without matrix, explicit offer identity, concurrent settings/country snapshot and fresh next snapshot passed.\n";
