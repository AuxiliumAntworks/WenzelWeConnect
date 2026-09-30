<?php
declare(strict_types=1);

require __DIR__.'/../app/Core/PhpRuntime.php';

use App\Core\PhpRuntime;

foreach ([
    '8.3.99'=>false, '8.4.0'=>false, '8.4.99'=>false,
    '8.5.0'=>true, '8.5.7'=>true, '8.5.99'=>true,
    '8.5.0RC1'=>false, '8.5.8-dev'=>false,
    '8.6.0-dev'=>false, '8.6.0RC1'=>false, '8.6.0'=>false,
    '8.7.0'=>false, '9.0.0'=>false,
] as $version=>$expected) {
    if (PhpRuntime::supports($version) !== $expected) {
        throw new RuntimeException('Unexpected PHP support decision: '.$version);
    }
}

$root = dirname(__DIR__);
$composer = json_decode(file_get_contents($root.'/composer.json'), true, 512, JSON_THROW_ON_ERROR);
$lock = json_decode(file_get_contents($root.'/composer.lock'), true, 512, JSON_THROW_ON_ERROR);
if ($composer['require']['php'] !== PhpRuntime::CONSTRAINT || $lock['platform']['php'] !== PhpRuntime::CONSTRAINT) {
    throw new RuntimeException('Composer and runtime PHP requirements must match');
}

require $root.'/vendor/autoload.php';
$checks = [];
(new ReflectionMethod(App\Services\SystemCompatibilityService::class, 'checkRuntime'))->invoke(
    new App\Services\SystemCompatibilityService(),
    $root,
    static function (string $category, string $name, string $status, string $summary, string $details = '') use (&$checks): void {
        $checks[$name] = compact('status', 'summary', 'details');
    }
);
$php = $checks['PHP-Version'] ?? [];
if (($php['status'] ?? '') !== (PhpRuntime::supports(PHP_VERSION) ? 'ok' : 'error')
    || !str_contains($php['summary'] ?? '', PhpRuntime::CONSTRAINT)
    || !str_contains($php['details'] ?? '', '8.5.x')) {
    throw new RuntimeException('System compatibility report must apply and display the PHP support policy');
}

echo "PHP runtime policy: version boundaries, previews, Composer/lock consistency and runtime report passed.\n";
