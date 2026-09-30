<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

function deletePlacementAssert(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
$view = new App\Views\ViewRenderer();
$html = $view->render('offers/price-request-delete', ['requestId'=>19, 'canDelete'=>true]);
$dom = new DOMDocument();
$dom->loadHTML('<!doctype html><html><body>'.$html.'</body></html>');
$forms = $dom->getElementsByTagName('form');
deletePlacementAssert($forms->length === 1, 'One standalone deletion form');
$form = $forms->item(0);
deletePlacementAssert($form->getAttribute('method') === 'post' && $form->getAttribute('action') === '/system/offers/price-requests/delete', 'Existing POST endpoint retained');
deletePlacementAssert(str_contains($form->getAttribute('onsubmit'), 'return confirm('), 'Deletion requires confirmation');
$fields = [];
foreach ($form->getElementsByTagName('input') as $input) $fields[$input->getAttribute('name')] = $input->getAttribute('value');
deletePlacementAssert(($fields['id'] ?? '') === '19' && !empty($fields['_csrf']), 'Correct request and CSRF token');
deletePlacementAssert(!str_contains($view->render('offers/price-request-delete', ['requestId'=>19, 'canDelete'=>false]), '<form'), 'No deletion form without superadmin permission');
$source = file_get_contents(__DIR__.'/../app/Services/OfferPriceRequestService.php');
$edit = substr($source, strpos($source, 'public function edit(): void'), strpos($source, 'public function update(): void') - strpos($source, 'public function edit(): void'));
$position = strpos($edit, "render('offers/price-request-delete'");
deletePlacementAssert($position !== false && $position > strpos($edit, 'Preisanfrage speichern') && $position > strpos($edit, '</form>'), 'Deletion is after the completed edit form');
deletePlacementAssert(str_contains(substr($edit, $position), "'canDelete'=>current_user_is_superadmin()"), 'Existing superadmin visibility retained');
deletePlacementAssert(substr_count($source, "render('offers/price-request-delete'") === 1 && !str_contains($source, 'action="/system/offers/price-requests/delete"'), 'Only the edit footer renders deletion');
deletePlacementAssert(!str_contains(file_get_contents(__DIR__.'/../app/Services/SpotPriceRequestRenderer.php'), '/system/offers/price-requests/delete'), 'No deletion in overview cards');
echo "Price request deletion: edit footer, separate POST form, confirmation, CSRF and superadmin visibility passed.\n";

require_once __DIR__.'/../app/Helpers/admin.php';
$backCall="page_back_action('/system/offers/price-requests', 'Zurück zur Übersicht');";
$backPosition=strpos($edit, $backCall);
deletePlacementAssert($backPosition!==false && $backPosition<strpos($edit, "page_start('Preisanfrage bearbeiten'"), 'Register overview link before rendering the common page header');
deletePlacementAssert(substr_count($edit, 'Zurück zur Übersicht')===1, 'Only the common header offers the return action');
$GLOBALS['wenzel_page_header_aside_html']='';
page_back_action('/system/offers/price-requests', 'Zurück zur Übersicht');
$header=$GLOBALS['wenzel_page_header_aside_html'];
deletePlacementAssert(str_contains($header, 'wc-page-header__back') && str_contains($header, 'href="/system/offers/price-requests"') && str_contains($header, 'Zurück zur Übersicht'), 'Common header component uses the correct link and label');
foreach ([true,false] as $canDelete) {
    $footer=$view->render('offers/price-request-delete', ['requestId'=>19, 'canDelete'=>$canDelete]);
    deletePlacementAssert(!str_contains($footer, '<a '), 'No misplaced footer return action');
}
echo "Price request edit: return action registered in the common page header only.\n";

$showStart=strpos($source, 'public function show(): void');
$showEnd=strpos($source, "\n    public function ", $showStart+1);
$show=substr($source, $showStart, $showEnd-$showStart);
$backPosition=strpos($show, $backCall);
deletePlacementAssert($backPosition!==false && $backPosition<strpos($show, "page_start('Preisanfrage Tagespreis'"), 'Detail registers return action before common header rendering');
deletePlacementAssert(substr_count($show, 'Zurück zur Übersicht')===1 && !str_contains($show, 'href="/system/offers/price-requests"'), 'No duplicate detail overview action outside the header');
foreach (['/system/offers/price-requests/edit?id=', '/system/offers/price-requests/reject?id=', '/system/offers/show?id='] as $target) {
    deletePlacementAssert(str_contains($show, $target), 'Detail retains action: '.$target);
}
echo "Price request detail: common header return action and existing actions passed.\n";
