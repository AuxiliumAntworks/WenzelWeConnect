<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$index = file_get_contents($root.'/public/index.php');
$formData = file_get_contents($root.'/app/Services/OfferFormDataService.php');
$form = file_get_contents($root.'/app/Views/offers/form.php');
$show = file_get_contents($root.'/app/Views/offers/show.php');

foreach ([$index, $formData, $form, $show] as $source) {
    if (!is_string($source)) { throw new RuntimeException('Quelldatei für Mehrfach-Disponenten fehlt.'); }
}

foreach (['function offer_wenzel_contact_assignments_by_role', 'return $stmt->fetchAll() ?: [];', "foreach (offer_wenzel_contact_assignments_by_role(\$offerId, 'dispatcher') as \$dispatcher)"] as $needle) {
    if (!str_contains($index, $needle)) { throw new RuntimeException('Mehrfach-Disponenten-Auflösung fehlt: '.$needle); }
}
if (!str_contains($formData, "'dispatcher'=>['label'=>'Disponenten'") || !str_contains($formData, "'multiple'=>true")) {
    throw new RuntimeException('Disponentenrolle ist nicht als Mehrfachauswahl gekennzeichnet.');
}
foreach (['wenzel_contacts[', '[]', 'Mehrfachauswahl möglich'] as $needle) {
    if (!str_contains($form, $needle)) { throw new RuntimeException('Mehrfachauswahl im Angebotsformular fehlt: '.$needle); }
}
foreach (['offer_wenzel_contact_assignments_by_role', 'wenzel_offer_contacts_card_html', "'Disponenten'"] as $needle) {
    if (!str_contains($show, $needle)) { throw new RuntimeException('Mehrere Disponenten fehlen in der Angebotsdetailseite: '.$needle); }
}

echo "offer multiple dispatchers test passed\n";
