<?php
declare(strict_types=1);

$newsletterTestSettings=['app_base_url'=>'https://weconnect.wenzel-logistics.com'];
function offer_setting_value(string $key, string $default=''): string
{
    global $newsletterTestSettings;
    return (string)($newsletterTestSettings[$key] ?? $default);
}
function wenzel_absolute_admin_url(string $path): string
{
    return 'http://localhost'.('/'.ltrim($path,'/'));
}

require_once dirname(__DIR__).'/app/bootstrap.php';
require_once __DIR__.'/support/settings_reader_stub.php';

$service=new App\Services\NewsletterService(new PDO('sqlite::memory:'));
$invoke=static function (string $method, string $value) use ($service): string {
    $reflection=new ReflectionMethod($service,$method);
    return (string)$reflection->invoke($service,$value);
};

$token=str_repeat('a',64);
$cases=[
    $invoke('imageUrl',$token)=>'https://weconnect.wenzel-logistics.com/newsletter/image?token='.$token,
    $invoke('attachmentUrl',$token)=>'https://weconnect.wenzel-logistics.com/newsletter/attachment?token='.$token,
    $invoke('absoluteMailUrl','/newsletter/unsubscribe?token='.$token)=>'https://weconnect.wenzel-logistics.com/newsletter/unsubscribe?token='.$token,
    $invoke('absoluteMailUrl','/asset/public-logo-dark')=>'https://weconnect.wenzel-logistics.com/assets/branding/wenzel-logo-mail-v2.png',
];
foreach ($cases as $actual=>$expected) {
    if ($actual!==$expected || str_contains($actual,'localhost')) { throw new RuntimeException('Öffentliche Newsletter-URL ist ungültig: '.$actual); }
}

$newsletterTestSettings['app_base_url']='http://localhost';
$fallback=$invoke('imageUrl',$token);
if ($fallback!=='https://weconnect.wenzel-logistics.com/newsletter/image?token='.$token) { throw new RuntimeException('Unsichere Basis-URL wurde nicht auf den HTTPS-Fallback gesetzt.'); }

echo "newsletter_public_urls_test: ok\n";
