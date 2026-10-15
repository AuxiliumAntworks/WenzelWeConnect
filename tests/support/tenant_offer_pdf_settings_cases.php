<?php
// Runs only at the end of the guarded, disposable MariaDB workflow fixture.
$pdo->exec('CREATE TABLE offer_settings(setting_key VARCHAR(190) PRIMARY KEY,setting_value TEXT,is_active TINYINT)');
$pdo->exec('CREATE TABLE design_settings(setting_key VARCHAR(190) PRIMARY KEY,setting_value TEXT)');
$pdo->exec("INSERT INTO offer_settings VALUES('pdf_margin_left_mm','27',1),('pdf_footer_enabled','0',1),('pdf_font_size_heading','30',0),('pdf_font_size_description','7,25',1),('pdf_use_letterhead','0',1),('pdf_toc_enabled','1',1),('pdf_footer_left_template','WENZEL-ONLY',1)");
$pdo->exec("INSERT INTO design_settings VALUES('pdf_font_size_footer','6,75')");
$settingsService=new App\Tenancy\TenantOfferPdfSettings();
$settingsCapture=static function(int $tenant)use($pdo,$settingsService):array{
 $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$pdo->beginTransaction();
 try{return $settingsService->capture($pdo,$tenant);}finally{$pdo->rollBack();}
};
$capturedSettings=$settingsCapture($w);
repairAssert($capturedSettings['values']['pdf_use_letterhead']==='0'&&$capturedSettings['values']['pdf_toc_enabled']==='1'&&$capturedSettings['values']['pdf_font_size_description']==='7,25','PDF detail settings lost');
repairAssert($capturedSettings['values']['pdf_margin_left_mm']==='27'&&$capturedSettings['values']['pdf_footer_enabled']==='0','Existing Wenzel settings lost');
repairAssert($capturedSettings['values']['pdf_font_size_heading']==='16'&&$capturedSettings['values']['pdf_font_size_footer']==='6,75','Active/default/older-footer semantics changed');
$otherSettings=$settingsCapture($g);
repairAssert((int)($otherSettings['tenant_id']??0)===$g
    && ($otherSettings['source']??'')==='tenant_design'
    && !array_key_exists('values',$otherSettings)
    && ($otherSettings['footer_template']??'')!=='WENZEL-ONLY',
    'Wenzel settings disclosed to other tenant');
$fails(fn()=>$settingsCapture(999999));
try{$settingsService->capture($pdo,$w);throw new RuntimeException('Snapshot transaction missing');}catch(LogicException){}
$settingsWriter=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$pdo->beginTransaction();
try{
 $firstRead=$settingsService->capture($pdo,$w);
 $settingsWriter->exec("UPDATE offer_settings SET setting_value='32' WHERE setting_key='pdf_margin_left_mm'");
 repairAssert($settingsService->capture($pdo,$w)===$firstRead,'Concurrent settings update mixed into current PDF snapshot');
}finally{$pdo->rollBack();$settingsWriter=null;}
repairAssert($settingsCapture($w)['values']['pdf_margin_left_mm']==='32'&&$capturedSettings['values']['pdf_margin_left_mm']==='27','Next capture missed drift or old capture mutated');
echo "PDF settings MariaDB: read-only repeatable capture, concurrent drift, active values, Wenzel-only ownership, other tenant separation and footer fallback passed.\n";
