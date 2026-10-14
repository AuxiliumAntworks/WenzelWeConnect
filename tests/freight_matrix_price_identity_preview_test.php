<?php
declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) require_once dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
});
function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function page_back_action(string $url, string $label): void { $GLOBALS['back_action']=[$url,$label]; }
function page_start(string $title, string $description): void {}
function page_end(): void {}
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="synthetic">'; }
function priceIdentityAssert(bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); }

foreach (['VP','FP'] as $basis) {
    $preview=App\Services\FreightMatrixParser::validate("Zonen\tAT\t1\n1\t$basis\t85\n2\t$basis\t96",$basis);
    priceIdentityAssert($preview['ok'], implode('; ',$preview['errors']));
    $preview['price_basis']=$basis;
    $setId=12;$zoneModelPayload=null;$senderForPreview='';$matchedZoneModel=null;$suggestedZoneModelName='';$importSenderLocation='';
    ob_start();require dirname(__DIR__).'/app/Views/settings/tariff-matrix-preview.php';$html=ob_get_clean();
    priceIdentityAssert(str_contains($html,'96,00 €')&&!str_contains($html,'48,00 €'),'Central preview recalculated the source price.');
    priceIdentityAssert(!str_contains($html,'÷')&&!str_contains($html,'×')&&!str_contains($html,'bereits Palettenpreise'),'Central preview describes an implicit conversion.');
    priceIdentityAssert(str_contains($html,'Quellpreise')&&str_contains($html,'name="matrix_import_price_basis" value="'.$basis.'"'),'Source basis not retained in confirmation.');
    priceIdentityAssert($GLOBALS['back_action']===['/system/settings/tariff-matrix?set_id=12','Zurück'],'Shared header return changed.');
}
priceIdentityAssert(App\Services\FreightMatrixParser::modeLabel('VP')==='VP – Sendungspreis (unverändert)','Legacy VP label still implies multiplication.');
echo "freight_matrix_price_identity_preview_test: unchanged source amounts, basis, labels and header return passed\n";
