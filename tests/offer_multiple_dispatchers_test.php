<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$index = file_get_contents($root.'/public/index.php');
$formData = file_get_contents($root.'/app/Services/OfferFormDataService.php');
$form = file_get_contents($root.'/app/Views/offers/form.php');
$show = file_get_contents($root.'/app/Views/offers/show.php');
$renderer = file_get_contents($root.'/app/Views/OfferContactCardRenderer.php');

foreach ([$index, $formData, $form, $show, $renderer] as $source) {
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
foreach (['offer_wenzel_contact_assignments_by_role', 'OfferContactCardRenderer::multiple', "'Disponenten'"] as $needle) {
    if (!str_contains($show, $needle)) { throw new RuntimeException('Mehrere Disponenten fehlen in der Angebotsdetailseite: '.$needle); }
}
if (str_contains($show, 'wenzel_offer_contacts_card_html')) {
    throw new RuntimeException('Angebotsdetailseite ruft weiterhin den nicht vorhandenen Legacy-Renderer auf.');
}

require_once $root.'/app/bootstrap.php';
$multipleHtml = \App\Views\OfferContactCardRenderer::multiple('Disponenten', [
    ['name'=>'Max Muster','role_title'=>'Disposition','email'=>'max@example.test','phone'=>'+43 1 234','assignment_show_on_pdf'=>1],
    ['name'=>'Erika Beispiel','department_name'=>'Stückgut','email'=>'erika@example.test','mobile'=>'+43 2 345','assignment_show_on_pdf'=>0],
], 403);
foreach (['Disponenten', 'Max Muster', 'Erika Beispiel', 'nicht im PDF angedruckt'] as $needle) {
    if (!str_contains($multipleHtml, $needle)) { throw new RuntimeException('Disponentenkarte rendert Inhalt nicht: '.$needle); }
}
$emptyHtml = \App\Views\OfferContactCardRenderer::multiple('Disponenten', [], 403);
if (!str_contains($emptyHtml, '/admin/offers/edit?id=403') || !str_contains($emptyHtml, 'Nicht ausgewählt')) {
    throw new RuntimeException('Leere Disponentenkarte enthält keinen Bearbeitungshinweis.');
}

echo "offer multiple dispatchers test passed\n";
