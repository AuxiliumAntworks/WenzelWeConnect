<?php
declare(strict_types=1);
// Nutzerentscheidung 10.11.2026: Einleitungen erhalten im PDF keinen angehängten Zahlungsabsatz und keine
// Bedingungs-Schriftgröße mehr. Auslöser waren Zusatzdaten der Einleitung (Kooperations-Mustertext mit
// „Rahmenbedingungen“ und spot_*-Standardfelder). Die Angebotsprüfung bleibt unverändert.
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) { $file = dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php'; if (is_file($file)) require_once $file; }
});
use App\Services\{OfferPaymentTermsService as Terms, OfferValidationService as Validation, OfferStructureLayout, OfferStructureService};
function introAssert(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }

$data = json_encode([
    'cooperation_intro_template'=>'{"blocks":[{"type":"paragraph","data":{"text":"Die Leistungen, Konditionen und Rahmenbedingungen ergeben sich aus den folgenden Vereinbarungsbestandteilen."}}]}',
    'spot_service_date_from'=>'', 'spot_rows'=>[],
], JSON_UNESCAPED_UNICODE);
$intro = ['id'=>1,'block_id'=>2,'block_code'=>'intro.signature','library_code'=>'intro.signature','group_code'=>'intro','structure_area'=>'front',
    'library_structure_area_key'=>'front','title'=>'Einleitung','library_name'=>'Einleitung mit Unterschrift','data_json'=>$data,
    'content'=>'{"blocks":[{"type":"paragraph","data":{"text":"Vielen Dank für Ihre Anfrage!"}}]}'];
$rules = []; foreach (OfferStructureService::defaultRules() as $rule) $rules[$rule['area_key']] = $rule;
$layout = new OfferStructureLayout($rules);

foreach ([null, $layout] as $l) {
    introAssert(!Terms::isOfferTermsBlock($intro, $l), 'Intro classified as offer terms');
    introAssert(!Terms::usesTermsPdfTypography($intro, $l), 'Intro uses terms typography');
    introAssert(Terms::contentWithCustomerPaymentTerms($intro['content'], $intro, $l) === $intro['content'], 'Payment paragraph appended to intro');
}
foreach ([['group_code'=>'intro','block_code'=>'custom.intro'], ['block_type'=>'intro_text','group_code'=>'x','block_code'=>'custom.x']] as $variant) {
    introAssert(!Terms::isOfferTermsBlock($variant + $intro, $layout), 'Intro variant classified as terms: '.json_encode($variant));
}
// Angebotsprüfung unverändert: dieselben Daten gelten dort weiterhin wie bisher.
introAssert(Validation::isDailyTermsBlock($intro, $layout), 'Validation classification changed (out of scope)');

// Echte Bedingungsbausteine unverändert.
$terms = ['id'=>2,'block_code'=>'terms.conditions','group_code'=>'terms','title'=>'Offert- und Übernahmebedingungen','data_json'=>$data,'content'=>'Text'];
introAssert(Terms::isOfferTermsBlock($terms, $layout) && Terms::usesTermsPdfTypography($terms, $layout), 'Terms block lost classification');
introAssert(Terms::contentWithCustomerPaymentTerms('Text', $terms, $layout) === "Text\n\n{offer.customer_payment_terms}", 'Terms block lost payment paragraph');
$named = ['id'=>3,'block_code'=>'custom.text.x','group_code'=>'custom','title'=>'Übernahmebedingungen Tagespreis','content'=>'Text'];
introAssert(Terms::isOfferTermsBlock($named, $layout), 'Named terms block lost classification');
introAssert(!Terms::isOfferTermsBlock(['block_code'=>'logistics.payment_terms','group_code'=>'intro'], $layout), 'Payment block classification changed');
echo "offer_intro_payment_paragraph_test: OK\n";
