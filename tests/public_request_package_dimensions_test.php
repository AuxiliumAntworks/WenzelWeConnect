<?php
declare(strict_types=1);

$public = (string)file_get_contents(__DIR__.'/../public/index.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Services/PublicRequestService.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Services/PublicRequestValidationService.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Views/public-request.php');

foreach ([
    "SELECT code,name,length_cm,width_cm FROM freight_pallet_types WHERE is_active=1",
    'id="req_package_type"',
    'data-length-cm=',
    'data-width-cm=',
    'class="w-dimensions-row"',
    'grid-template-columns:repeat(3,minmax(0,1fr))',
    'placeholder="Länge in cm"',
    'placeholder="Breite in cm"',
    'placeholder="Höhe in cm"',
    "option.dataset.lengthCm",
    "setNamedField('length_cm',option.dataset.lengthCm)",
    "setNamedField('width_cm',option.dataset.widthCm)",
    "\$select('stackable','Stapelbar',[''=>'Bitte wählen','yes'=>'Ja','no'=>'Nein','unknown'=>'Unbekannt'],true",
    "'stackable'=>\$v('stackable')",
    "Bitte angeben, ob das Lademittel stapelbar ist.",
] as $needle) {
    if (!str_contains($public, $needle)) {
        throw new RuntimeException('Lademittelmaße fehlen im öffentlichen Anfrageformular: '.$needle);
    }
}

echo "public request package dimensions test passed\n";
