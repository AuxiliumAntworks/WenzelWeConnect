<?php
declare(strict_types=1);

// php -S 127.0.0.1:8774 -t public tests/support/mail_template_tabs_router.php
// Synthetic form round-trip only. Does not load the application router or a database.
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if (str_starts_with($path,'/assets/') || str_starts_with($path,'/vendor/')) return false;
if ($path!=='/system/settings/mail-templates') { http_response_code(404); return; }
session_name('mail_template_tabs_fixture');
session_start();
$tenant=isset($_GET['tenant'])?(int)$_GET['tenant']:null;
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $_SESSION['fixture_values'][$tenant??'legacy']=$_POST;
    $query=$tenant===null?['saved'=>1]:['tenant'=>$tenant,'saved'=>1];
    header('Location: /system/settings/mail-templates?'.http_build_query($query),true,$tenant===null?302:303);
    exit;
}
$mailTemplateFixtureInput=$_SESSION['fixture_values'][$tenant??'legacy']??[];
if ($tenant!==null) require __DIR__.'/tenant_mail_templates_page.php';
else require __DIR__.'/mail_templates_page.php';
