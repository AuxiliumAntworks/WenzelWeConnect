<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit; }
require dirname(__DIR__).'/app/bootstrap.php';
\App\Core\Env::load(dirname(__DIR__).'/.env');
$options=getopt('',['tenant:','actor:','profile-revision:','callback-domain:','apply','disable','confirm:']);
try {
    $tenant=filter_var($options['tenant']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if (!$tenant) throw new RuntimeException('Prüfung: --tenant=<ID>; Aktivierung zusätzlich --apply --actor=<Sysadmin-ID> --profile-revision=<Prüfergebnis> --callback-domain=<Prüfergebnis> --confirm=ACTIVATE_TENANT_MAIL_ONLY_V1.');
    $service=new \App\Tenancy\TenantMailReleaseAdministration(\App\Core\Database::pdo());
    if (isset($options['disable']) && !isset($options['apply'])) throw new RuntimeException('--disable benötigt --apply.');
    if (isset($options['apply'])) {
        $actor=filter_var($options['actor']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $revision=filter_var($options['profile-revision']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
        $enable=!isset($options['disable']);
        if (!$actor || $revision===false || $revision===null || ($options['confirm']??'')!==($enable?'ACTIVATE_TENANT_MAIL_ONLY_V1':'DISABLE_TENANT_MAIL_ONLY_V1')) throw new RuntimeException('Aktiver Sysadmin, geprüfte Profilrevision und passende Bestätigung erforderlich.');
        $result=$service->change($actor,$tenant,$revision,$enable,(string)($options['callback-domain']??''));
    } else $result=$service->inspect($tenant);
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $e) { fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1); }
