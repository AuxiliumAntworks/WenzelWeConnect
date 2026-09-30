<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth { public static function user(): array { return ['id'=>1, 'email'=>'admin@example.test']; } }
}
namespace App\Core {
    final class Database { public static function optionalPdo(): ?\PDO { return null; } }
}
namespace {
    require dirname(__DIR__, 2).'/vendor/autoload.php';
    function e(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
    function selected(mixed $a, mixed $b): string { return $a === $b ? ' selected' : ''; }
    function checked(bool $v): string { return $v ? ' checked' : ''; }
    function csrf_field(): string { return '<input type="hidden" name="_csrf" value="fixture">'; }
    function alert_saved(): void {}
    function page_start(string $title, string $subtitle): void {
        echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
        foreach (['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $asset) echo '<link rel="stylesheet" href="/'.$asset.'">';
        echo '</head><body class="wc-design-system"><main class="uk-container"><header class="wc-page-header"><div class="wc-page-header__content"><h1 class="wc-page-header__title">'.e($title).'</h1><p>'.e($subtitle).'</p></div></header>';
    }
    function page_end(): void { echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>'; }
    $transport = $argv[2] ?? 'microsoft_graph_system';
    if (($argv[1] ?? '') === 'tenant') {
        $area='mail'; $tenant=1; $draft=null; $draftId=''; $fields=['context'=>'fixture','signature'=>'fixture'];
        $values=App\Tenancy\TenantMailCatalog::defaults();
        $values=array_replace($values,['transport'=>$transport,'from_email'=>'mail@example.test','from_name'=>'Beispiel & Partner Österreich','smtp_host'=>'smtp.example.test']);
        $panel=['target'=>['name'=>'Beispiel Österreich','can_write'=>($argv[3]??'')!=='readonly'],'contexts'=>[['id'=>1,'name'=>'Beispiel Österreich'],['id'=>2,'name'=>'Zweiter Mandant']], 'primary'=>['name'=>'Beispiel Österreich'],'values'=>$values,'hasPassword'=>true,'m365'=>['connected'=>false,'has_client_secret'=>false,'redirect_uri'=>'https://example.test/system/settings/tenant-operations/oauth/callback'],'history'=>[],'canCopy'=>false];
        require dirname(__DIR__,2).'/app/Views/tenancy/operations.php';
    } else {
        $settingsSnapshot=new class($transport) {
            public function __construct(private string $transport) {}
            public function get(string $key,string $default=''): string { return match($key) {'offer_mail_transport'=>$this->transport,'offer_mail_from_email'=>'mail@example.test',default=>$default}; }
        };
        $mailHealth=['problems'=>[],'transport'=>$transport,'smtpHost'=>'smtp.example.test','smtpPort'=>'587','smtpEnc'=>'tls'];
        $systemMailRedirectUri='https://example.test/system/settings/mail/oauth/callback';
        $systemMailPreview='<p>Beispielnachricht</p>'; $signaturePreview='<p>Beispiel Österreich</p>'; $reminderDiagnostics=[]; $recentTests=[];
        require dirname(__DIR__,2).'/app/Views/settings/mail.php';
    }
}
