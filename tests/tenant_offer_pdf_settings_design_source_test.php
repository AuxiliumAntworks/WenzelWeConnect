<?php
declare(strict_types=1);
// 27.11.2026 (OP-017): Wenzel-PDF-Einstellungen kommen bei aktiven Design-Parametern aus dem Mandantendesign
// (eigener Wert vor Grundwert); ohne aktive Design-Parameter wie bisher aus offer_settings. Nur synthetische SQLite-Daten.
require dirname(__DIR__).'/vendor/autoload.php';
function settingsSourceAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec("CREATE TABLE offer_settings(setting_key TEXT,setting_value TEXT,is_active INTEGER)");
$pdo->exec("INSERT INTO offer_settings VALUES('pdf_margin_left_mm','11',1),('pdf_font_family','Alt',1)");
$pdo->exec("CREATE TABLE tenant_design_parameter_profiles(scope_id INTEGER PRIMARY KEY,values_json TEXT)");
$pdo->prepare('INSERT INTO tenant_design_parameter_profiles VALUES(?,?)')->execute([0,json_encode(['pdf_margin_left_mm'=>'15','pdf_font_family'=>'Grund','pdf_font_size_base'=>10])]);
$pdo->prepare('INSERT INTO tenant_design_parameter_profiles VALUES(?,?)')->execute([1,json_encode(['pdf_margin_left_mm'=>'20'])]);
$raw=static fn(PDO $pdo,int $tenant):array=>(fn()=>self::wenzelRaw($pdo,$tenant))->call((new ReflectionClass(App\Tenancy\TenantOfferPdfSettings::class))->newInstanceWithoutConstructor());
putenv('TENANT_DESIGN_PARAMETERS=0');
settingsSourceAssert($raw($pdo,1)===['pdf_margin_left_mm'=>'11','pdf_font_family'=>'Alt'],'Ohne Design-Parameter nicht aus offer_settings');
putenv('TENANT_DESIGN_PARAMETERS=1');
$values=$raw($pdo,1);
settingsSourceAssert($values['pdf_margin_left_mm']==='20','Eigener Mandantenwert nicht vor Grundwert');
settingsSourceAssert($values['pdf_font_family']==='Grund'&&$values['pdf_font_size_base']==='10','Grundwert nicht übernommen oder nicht als Text');
settingsSourceAssert(!array_key_exists('pdf_toc_enabled',$values),'Fehlender Wert nicht dem bisherigen Standard überlassen');
$pdo->exec("UPDATE tenant_design_parameter_profiles SET values_json='{\"pdf_font_family\":[\"x\"]}' WHERE scope_id=1");
try{$raw($pdo,1);throw new RuntimeException('Nicht skalarer Wert akzeptiert');}catch(DomainException){}
$pdo->exec("DELETE FROM tenant_design_parameter_profiles");
try{$raw($pdo,1);throw new RuntimeException('Fehlendes Profil akzeptiert');}catch(DomainException){}
echo "Wenzel-PDF-Einstellungen: Mandantendesign (eigener Wert vor Grundwert) bzw. offer_settings ohne Design-Parameter passed.\n";
