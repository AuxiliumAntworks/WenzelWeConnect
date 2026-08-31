<?php
declare(strict_types=1);

$public = (string)file_get_contents(__DIR__.'/../public/index.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Services/PublicRequestService.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Services/PublicRequestValidationService.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Views/public-request.php');

foreach ([
    '.w-kind-choice{position:relative;overflow:hidden;border:2px solid',
    '.w-kind-choice-head{',
    '.w-kind-required{',
    'min-height:52px!important',
    '<span uk-icon="file-edit"></span> Art des Formulars',
    '<span class="w-kind-required">Pflichtfeld</span>',
    "['request_kind'=>'','delivery_customer_type'=>'company','delivery_date_mode'=>'']",
    '<option value=""'."'.selected((string)(\$old['request_kind']??''),'').'".'>Bitte auswählen</option>',
    "if (\$requestKind === '') \$errors[]='Bitte die Art des Formulars auswählen.';",
] as $needle) {
    if (!str_contains($public, $needle)) {
        throw new RuntimeException('Hervorhebung der Formularart fehlt: '.$needle);
    }
}

echo "public request kind visual test passed\n";
