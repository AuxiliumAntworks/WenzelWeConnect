<?php
declare(strict_types=1);
$root = '/Volumes/Daten HD/Wenzel/Kalkulation/Programmierung/Wenzel WeConnect';
if (($argv[1] ?? '') === 'candidate') {
    require __DIR__.'/remote-files/vendor/psr/clock/src/ClockInterface.php';
}
require $root.'/vendor/autoload.php';
if (!interface_exists(Psr\Clock\ClockInterface::class)) {
    throw new RuntimeException('ClockInterface missing');
}
// Public RFC 6238 SHA-1 test fixture, not an operational account secret.
$otp = OTPHP\TOTP::create('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 30, 'sha1', 8);
$vectors = [59=>'94287082', 1111111109=>'07081804', 1111111111=>'14050471', 1234567890=>'89005924', 2000000000=>'69279037', 20000000000=>'65353130'];
foreach ($vectors as $time => $expected) {
    if ($otp->at($time) !== $expected || !$otp->verify($expected, $time) || $otp->verify('00000000', $time)) {
        throw new RuntimeException('TOTP regression at '.$time);
    }
}
$clock = new OTPHP\InternalClock();
if (!$clock->now() instanceof DateTimeImmutable) throw new RuntimeException('Clock contract failed');
$xml = new DOMDocument();
$xmlFile = ($argv[1] ?? '') === 'candidate'
    ? __DIR__.'/remote-files/vendor/paragonie/random_compat/psalm.xml'
    : $root.'/vendor/paragonie/random_compat/psalm.xml';
if (!$xml->load($xmlFile, LIBXML_NONET) || $xml->documentElement->nodeName !== 'psalm') throw new RuntimeException('Psalm XML invalid');
echo "PASS: Clock interface, default clock, six TOTP vectors, valid/invalid OTP verification, Psalm XML.\n";
