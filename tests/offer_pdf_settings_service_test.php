<?php
declare(strict_types=1);
require __DIR__.'/support/offer_pdf_document_bootstrap.php';

use App\Services\OfferPdfSettingsService as Settings;

foreach ([
    ['baseFontSize','pdf_font_size_base',10.0,10.0,6.0,18.0,8.5],
    ['descriptionFontSize','pdf_font_size_description',9.0,9.0,5.0,10.0,8.5],
    ['termsFontSize','pdf_font_size_offer_terms',10.0,10.0,5.0,18.0,8.5],
    ['listIconSizeMm','pdf_list_icon_size_mm',3.2,1.0,1.0,12.0,8.5],
    ['termsListIconSizeMm','pdf_terms_list_icon_size_mm',3.2,3.2,1.0,12.0,8.5],
    ['freightMatrixRowPaddingMm','pdf_freight_matrix_row_padding_mm',2.0,0.0,0.1,10.0,8.5],
] as [$method,$key,$default,$invalid,$minimum,$maximum,$decimal]) {
    foreach ([[null,$default],['invalid',$invalid],['0',$invalid],['0.1',$minimum],['99',$maximum],['8,5',$decimal]] as [$value,$expected]) {
        contactTestSettings($value === null ? [] : [$key=>$value]);
        orderingAssertSame($expected, Settings::$method(), $method.' changed its default, decimal or range handling.');
    }
}
contactTestSettings(['pdf_font_size_base'=>'6,5']);
orderingAssertSame(5.5, Settings::descriptionFontSize(), 'Description default no longer follows the base font.');
orderingAssertSame(5.5, Settings::smallTextFontSize(), 'Small text diverged from descriptions.');
orderingAssertSame(6.5, Settings::termsFontSize(), 'Terms default no longer follows the base font.');
contactTestSettings(['pdf_list_icon_size_mm'=>'4,5', 'pdf_terms_list_icon_size_mm'=>'-1']);
orderingAssertSame(4.5, Settings::termsListIconSizeMm(), 'Invalid terms icon size did not inherit the list icon.');

contactTestSettings([]);
orderingAssertSame(true, Settings::footerEnabled(), 'Footer should be enabled by default.');
orderingAssertSame(false, Settings::tocEnabled(), 'TOC should be disabled by default.');
orderingAssertSame('#82BC21', Settings::footerAccentColor(), 'Footer accent default changed.');
foreach (['0','1','true','', '2'] as $value) {
    contactTestSettings(['pdf_footer_enabled'=>$value,'pdf_toc_enabled'=>$value]);
    orderingAssertSame($value === '1', Settings::footerEnabled(), 'Footer switch became permissive.');
    orderingAssertSame($value === '1', Settings::tocEnabled(), 'TOC switch became permissive.');
}
$assetRoot = dirname(__DIR__).'/storage/branding';
if (!is_dir($assetRoot)) { mkdir($assetRoot, 0700, true); }
$assetPath = $assetRoot.'/.test-icon-'.bin2hex(random_bytes(6)).'.svg';
file_put_contents($assetPath, '<svg xmlns="http://www.w3.org/2000/svg"/>');
$contactPdo->exec('CREATE TABLE IF NOT EXISTS branding_assets(asset_key TEXT, file_path TEXT, is_active INTEGER)');
$contactPdo->prepare('INSERT INTO branding_assets VALUES(?,?,1)')->execute(['main_icon','storage/branding/'.basename($assetPath)]);
try { orderingAssertSame($assetPath, Settings::listIconSource(), 'List icon lost the local branding path.'); }
finally { unlink($assetPath); $contactPdo->exec('DELETE FROM branding_assets'); }
orderingAssertSame(null, Settings::listIconSource(), 'Missing branding should have no icon.');

contactTestSettings([]);
orderingAssertSame(7.5, Settings::footerFontSize(), 'Missing legacy settings table lost the footer default.');
$contactPdo->exec('CREATE TABLE design_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT)');
$insert = $contactPdo->prepare('INSERT OR REPLACE INTO design_settings VALUES (?,?)');
foreach ([[null,7.5],['',7.5],['9,25',9.25],['2',5.0],['22',12.0],['invalid',5.0]] as [$value,$expected]) {
    $insert->execute(['pdf_font_size_footer',$value]);
    orderingAssertSame($expected, Settings::footerFontSize(), 'Legacy footer font fallback changed.');
}
$insert->execute(['pdf_font_size_footer','11']);
contactTestSettings(['pdf_font_size_footer'=>'8,75']);
orderingAssertSame(8.75, Settings::footerFontSize(), 'Legacy value overrode the explicit offer setting.');
contactTestSettings(['pdf_font_size_footer'=>'0']);
orderingAssertSame(5.0, Settings::footerFontSize(), 'Explicit zero incorrectly used the legacy fallback.');
echo "offer PDF settings service test passed\n";
