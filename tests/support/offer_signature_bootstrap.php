<?php
declare(strict_types=1);
require_once __DIR__.'/offer_contact_roles_bootstrap.php';

$contactPdo->query("ALTER TABLE users ADD COLUMN status TEXT DEFAULT 'active'");
foreach (['signature_text TEXT','signature_svg_path TEXT','signature_height_mm REAL','signature_height_px INTEGER','signature_offset_y_mm REAL'] as $column) {
    $contactPdo->query('ALTER TABLE wenzel_contacts ADD COLUMN '.$column);
}
$contactPdo->exec("UPDATE wenzel_contacts SET signature_text='Contact fallback' WHERE id=1");
$contactPdo->exec("UPDATE wenzel_contacts SET signature_text='Sales signature' WHERE id=2");
$contactPdo->exec("UPDATE wenzel_contacts SET signature_text='Linked contact signature' WHERE id=8");

// The shared asset resolver remains in the front controller. Exercise its real
// path checks against disposable fixtures, preserving its original base path.
(static function(): void {
    $source = (string)file_get_contents(__DIR__.'/../../public/index.php');
    if (!preg_match('/^function wenzel_contact_asset_path\([^\n]*\n.*?^}\n/ms',$source,$match)) {
        throw new RuntimeException('Shared contact asset resolver missing.');
    }
    eval(str_replace('__DIR__',var_export(realpath(__DIR__.'/../../public'),true),$match[0]));
})();
$signatureFixtureRelative = 'storage/contacts/.signature-test-'.bin2hex(random_bytes(8));
$signatureFixtureDirectory = dirname(__DIR__,2).'/'.$signatureFixtureRelative;
if (!mkdir($signatureFixtureDirectory,0700,true)) { throw new RuntimeException('Cannot create isolated signature fixture.'); }
register_shutdown_function(static function() use ($signatureFixtureDirectory): void {
    foreach (['left & signature.svg','right.svg'] as $file) {
        if (is_file($signatureFixtureDirectory.'/'.$file)) { unlink($signatureFixtureDirectory.'/'.$file); }
    }
    rmdir($signatureFixtureDirectory);
});
foreach (['left & signature.svg','right.svg'] as $file) {
    file_put_contents($signatureFixtureDirectory.'/'.$file,'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 30"><path d="M5 25 Q30 0 50 20 T95 5" fill="none" stroke="#111"/></svg>');
}
$asset = $contactPdo->prepare('UPDATE wenzel_contacts SET signature_svg_path=?,signature_height_mm=?,signature_offset_y_mm=? WHERE id=?');
$asset->execute([$signatureFixtureRelative.'/left & signature.svg',8,2,1]);
$asset->execute([$signatureFixtureRelative.'/right.svg',20,5,2]);

function signatureTestContact(int $id): array {
    $stmt = App\Core\Database::pdo()->prepare('SELECT * FROM wenzel_contacts WHERE id=?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: [];
}
