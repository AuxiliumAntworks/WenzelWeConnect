<?php
declare(strict_types=1);
require __DIR__.'/support/tender_portal_bootstrap.php';
use App\Services\LeadSalesPotentialService as Sales;
$pdo=portalFixture();$pdo->exec('CREATE TABLE leads(id INTEGER PRIMARY KEY,subject TEXT)');
$pdo->exec("INSERT INTO leads VALUES(1,'Test'),(2,'Andere Daten')");
portalCheck(!Sales::ready($pdo),'Older schema recognized');
portalCheck(Sales::fromPost($pdo,[])===null,'Old forms preserve existing fields');
portalReject(fn()=>Sales::fromPost($pdo,['sales_potential_present'=>1]));
$pdo->exec(file_get_contents(__DIR__.'/../_database/migrations/321_lead_sales_potential.sql'));
$pdo->exec(file_get_contents(__DIR__.'/../_database/migrations/334_lead_sales_opportunity.sql'));
App\Core\DatabaseSchema::columns($pdo,'leads',true);
portalCheck(Sales::ready($pdo),'Migration enables sales potential');
foreach(['25000'=>'25000.00','0'=>'0.00','0001.2'=>'1.20','1.234,56'=>'1234.56','1.234'=>'1234.00','9.999.999.999.999,99'=>'9999999999999.99','12,50'=>'12.50','9999999999999.99'=>'9999999999999.99',''=>null] as $input=>$expected){
 portalCheck(Sales::normalize(['expected_revenue'=>(string)$input])['expected_revenue']===$expected,'Exact money conversion: '.$input);
}
foreach(['-1','1e3','1234.567','12,345','1,234.56','10000000000000','NaN',['1']] as $input)portalReject(fn()=>Sales::normalize(['expected_revenue'=>$input]));
foreach(['day',[],null] as $period){if($period!==null)portalReject(fn()=>Sales::normalize(['expected_revenue_period'=>$period]));}
foreach(['offers',['unknown'],[['offers']]] as $types)portalReject(fn()=>Sales::normalize(['offer_types'=>$types]));
foreach(array_keys(Sales::PERIODS) as $period)for($mask=0;$mask<8;$mask++){
 $types=[];foreach(array_keys(Sales::OFFER_TYPES) as $i=>$type)if($mask&(1<<$i))$types[]=$type;
 $values=Sales::fromPost($pdo,['sales_potential_present'=>1,'expected_revenue'=>'1200,50','expected_revenue_period'=>$period,'offer_types'=>array_merge($types,$types)]);
 $pdo->beginTransaction();Sales::save($pdo,1,$values);$pdo->commit();
 $record=$pdo->query('SELECT * FROM leads WHERE id=1')->fetch();$data=Sales::formData($pdo,$record);
 portalCheck($data['period']===$period && $data['types']===$types,'Every period and checkbox combination roundtrips without duplicates');
 portalCheck(Sales::summary($data)['revenue']==='1.200,50 EUR '.Sales::PERIODS[$period],'Localized summary retains time unit');
}
foreach (Sales::PROBABILITIES as $probability) {
 $values=Sales::fromPost($pdo,['sales_potential_present'=>1,'sales_opportunity_present'=>1,'is_sales_opportunity'=>'1','closing_probability'=>(string)$probability,'expected_revenue_period'=>'once']);
 $pdo->beginTransaction();Sales::save($pdo,1,$values);$pdo->commit();
 $data=Sales::formData($pdo,$pdo->query('SELECT * FROM leads WHERE id=1')->fetch());
 portalCheck($data['is_sales_opportunity']===1 && (int)$data['closing_probability']===$probability && $data['period']==='once','Opportunity and probability roundtrip');
 portalCheck(Sales::summary($data)['probability']===$probability.' %','Probability summary');
}
foreach ([0,11,101,'50.0',[],true] as $invalid) portalReject(fn()=>Sales::normalize(['closing_probability'=>$invalid]));
foreach ([2,'yes',[],true] as $invalid) portalReject(fn()=>Sales::normalize(['is_sales_opportunity'=>$invalid]));
$pdo->beginTransaction();Sales::save($pdo,1,Sales::fromPost($pdo,['sales_potential_present'=>1]));$pdo->commit();
portalCheck((int)$pdo->query('SELECT closing_probability FROM leads WHERE id=1')->fetchColumn()===100,'Old open forms preserve opportunity fields');
$pdo->beginTransaction();Sales::save($pdo,1,Sales::fromPost($pdo,['sales_potential_present'=>1,'sales_opportunity_present'=>1,'closing_probability'=>'']));$pdo->commit();
$cleared=$pdo->query('SELECT * FROM leads WHERE id=1')->fetch();
portalCheck((int)$cleared['is_sales_opportunity']===0 && $cleared['closing_probability']===null,'Unchecking and clearing probability persists');
$before=$pdo->query('SELECT * FROM leads WHERE id=1')->fetch();
$pdo->beginTransaction();Sales::save($pdo,1,null);$pdo->commit();portalCheck($before===$pdo->query('SELECT * FROM leads WHERE id=1')->fetch(),'Unrelated save preserves data');
$pdo->exec("CREATE TRIGGER reject_sales BEFORE UPDATE ON leads WHEN NEW.expected_revenue=42 BEGIN SELECT RAISE(FAIL,'fixture'); END");
$pdo->beginTransaction();try{$pdo->exec("UPDATE leads SET subject='Changed' WHERE id=1");Sales::save($pdo,1,Sales::normalize(['expected_revenue'=>'42']));throw new RuntimeException('Expected SQL failure');}catch(PDOException){$pdo->rollBack();}
portalCheck($before===$pdo->query('SELECT * FROM leads WHERE id=1')->fetch(),'Joint transaction rolls back master data on sales failure');
$pdo->exec('DROP TRIGGER reject_sales');
$pdo->beginTransaction();Sales::save($pdo,1,Sales::normalize([]));$pdo->commit();$record=$pdo->query('SELECT * FROM leads WHERE id=1')->fetch();
portalCheck($record['expected_revenue']===null && $record['offer_types_json']==='[]','Clearing optional amount and all checkboxes persists');
portalCheck($pdo->query('SELECT expected_revenue FROM leads WHERE id=2')->fetchColumn()===null,'Other lead untouched');
$view=new App\Views\ViewRenderer();$data=['ready'=>true,'amount'=>'1250.50','period'=>'month','types'=>['daily_prices','tenders']];
$html=$view->render('leads/sales-potential-fields',['salesPotential'=>$data]);
portalCheck(substr_count($html,'type="checkbox"')===4 && substr_count($html,' checked')===2 && str_contains($html,'value="month" selected'),'Correct form options and multi-selection');
portalCheck(str_contains($view->render('leads/sales-potential-summary',['salesPotential'=>$data]),'1.250,50 EUR pro Monat'),'Read-only summary displays expected revenue');
portalCheck(trim($view->render('leads/sales-potential-fields',['salesPotential'=>['ready'=>false]]))==='','Fields hidden before migration');
$controller=file_get_contents(__DIR__.'/../app/Http/Controller/LeadController.php');
portalCheck(substr_count($controller,'LeadSalesPotentialService::fromPost($pdo,$_POST)')===2 && substr_count($controller,'LeadSalesPotentialService::save($pdo,$leadId,$salesPotentialValues)')===2,'Both creation/edit and inline master save wired');
echo "Lead sales potential parsing, migration, persistence, rollback, combinations and rendering tests passed.\n";
