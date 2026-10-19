<?php
declare(strict_types=1);
require_once __DIR__.'/../../app/bootstrap.php';
function loginBrandingFixture(): PDO {
    $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $pdo->exec("CREATE TABLE app_tenants(id INTEGER,code TEXT,name TEXT); INSERT INTO app_tenants VALUES(7,'globalmind','Global Mind'),(9,'wenzel','Wenzel');
    CREATE TABLE tenant_design_parameter_profiles(scope_id INTEGER,values_json TEXT);
    CREATE TABLE tenant_design_parameter_assets(sha256 TEXT,mime_type TEXT,file_name TEXT,contents BLOB);
    CREATE TABLE design_settings(setting_key TEXT,setting_value TEXT,is_active INTEGER);
    INSERT INTO design_settings VALUES('admin_brand_title','WeConnect',1),('login_brand_subtitle','Backend-Zugang',1);
    CREATE TABLE offer_settings(setting_key TEXT,setting_value TEXT,is_active INTEGER);
    INSERT INTO offer_settings VALUES('auth_m365_enabled','1',1);");
    $logo='<svg xmlns="http://www.w3.org/2000/svg" width="300" height="78" viewBox="0 0 300 78"><text x="8" y="50" font-size="36" fill="#111429">Global Mind</text></svg>';
    $sha=hash('sha256',$logo);
    $pdo->prepare('INSERT INTO tenant_design_parameter_assets VALUES(?,?,?,?)')->execute([$sha,'image/svg+xml','synthetic.svg',$logo]);
    $pdo->prepare('INSERT INTO tenant_design_parameter_profiles VALUES(?,?)')->execute([0,json_encode(['font_family'=>'Montserrat','login_logo_height'=>'92','admin_brand_title'=>'WeConnect','admin_brand_subtitle'=>'Inherited subtitle','login_brand_subtitle'=>'Backend-Zugang'])]);
    $pdo->prepare('INSERT INTO tenant_design_parameter_profiles VALUES(?,?)')->execute([7,json_encode(['admin_brand_title'=>'Global Mind','admin_brand_subtitle'=>'Global Mind WeMail','asset:main_logo'=>$sha,'asset:site_favicon'=>$sha])]);
    (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
    return $pdo;
}
