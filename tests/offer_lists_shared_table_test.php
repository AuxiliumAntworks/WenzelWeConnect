<?php
declare(strict_types=1);

/**
 * Nutzerauftrag 04.11.2026: Die Angebotsliste (/system/offers) und die Angebotsliste im Kundenbereich
 * (Kunde → „Angebote & Ausschreibungen“) sind inhaltlich gleich; nur der Kundenname entfällt im Kundenbereich.
 * Beide Listen müssen denselben Tabellenbaustein und dieselbe Zeilenaufbereitung verwenden.
 */
$root = dirname(__DIR__);
require $root.'/app/bootstrap.php';

function shared_table_fail(string $message): never { fwrite(STDERR, $message.PHP_EOL); exit(1); }
function shared_table_source(string $root, string $path): string
{
    $source = file_get_contents($root.'/'.$path);
    if (!is_string($source)) { shared_table_fail('Quelle fehlt: '.$path); }
    return $source;
}

$index = shared_table_source($root, 'app/Views/offers/index.php');
$customerShow = shared_table_source($root, 'app/Views/customers/show.php');
$tenantCustomer = shared_table_source($root, 'app/Views/customers/tenant-offers.php');
$sections = shared_table_source($root, 'app/Services/CustomerDetailSections.php');
$page = shared_table_source($root, 'app/Services/OfferListPageService.php');
$tenantOffers = shared_table_source($root, 'app/Tenancy/TenantCustomerOffers.php');

// Alle drei Darstellungen nutzen den gemeinsamen Baustein, keine eigenen Tabellenzeilen mehr.
if (!str_contains($index, "render('offers/list-table'")) { shared_table_fail('Angebotsliste nutzt den gemeinsamen Baustein nicht.'); }
foreach (['customers/show.php'=>$customerShow, 'customers/tenant-offers.php'=>$tenantCustomer] as $name => $view) {
    if (!str_contains($view, "render('offers/list-table'") || !str_contains($view, "'showCustomer'=>false")) { shared_table_fail($name.' nutzt den gemeinsamen Baustein ohne Kundenspalte nicht.'); }
    if (!str_contains($view, "render('offers/list-table-assets')")) { shared_table_fail($name.' lädt das Listenstylesheet nicht.'); }
    foreach (['<th>Anbietende Firma</th>', 'customerOfferOwnerInitials', '<th>Titel</th>', '$versionMeta', '/system/offers/hide'] as $legacy) {
        if (str_contains($view, $legacy)) { shared_table_fail($name.' enthält noch eine eigene Listendarstellung: '.$legacy); }
    }
}
if (!str_contains($index, 'mobile-entity-lists.css?v=')) { shared_table_fail('Angebotsliste lädt das Listenstylesheet nicht.'); }
// Dieselbe Zeilenaufbereitung (KB, Disponent, Freigabe-/Downloadstatus, Umsatzpotenzial).
foreach (['OfferListPageService'=>$page, 'CustomerDetailSections'=>$sections] as $name => $source) {
    if (!str_contains($source, '(new OfferListRowService())->prepare(')) { shared_table_fail($name.' nutzt die gemeinsame Zeilenaufbereitung nicht.'); }
}
foreach (['c.main_customer_number', 'o.spot_dispatcher_user_id', 'owner.name AS owner_name'] as $needle) {
    if (!str_contains($tenantOffers, $needle)) { shared_table_fail('Mandanten-Kundenliste lädt nicht dieselben Zeilendaten: '.$needle); }
}
if (!str_contains($sections, 'c.main_customer_number')) { shared_table_fail('Kundenliste lädt keine Kundennummer.'); }

// Rendern: gleiche Zeile, nur ohne Kundennamen.
if (!function_exists('csrf_field')) { function csrf_field(): string { return ''; } }
$offer = ['id'=>41, 'offer_number'=>'WL-41', 'main_customer_number'=>'K-100', 'customer_name'=>'Muster Kunde GmbH', 'title'=>'Jahresofferte', 'project_name'=>'Projekt Nord',
    'offer_date'=>'2026-10-01', 'valid_until'=>'2026-12-31', 'status'=>'sent', 'status_key'=>'sent', 'status_html'=>'<span class="uk-label">Versendet</span>',
    'owner_name'=>'Max Mustermann', 'sales_contact_names'=>['Anna Berg'], 'dispatcher_contact_names'=>['Dora Dispo'], 'offer_company_id'=>3, 'offer_company_name'=>'Wenzel AT'];
$views = new \App\Views\ViewRenderer();
$base = ['offers'=>[$offer], 'canViewOfferSalesPotential'=>false, 'tenantId'=>0, 'statusOptions'=>['sent'=>'Versendet']];
$list = $views->render('offers/list-table', $base);
$customer = $views->render('offers/list-table', $base + ['showCustomer'=>false, 'rowIdPrefix'=>'customer-offer-', 'rowClass'=>'w-customer-offer-row']);
foreach (['title="Disponent">D</th>', 'title="Kundenbetreuer">KB</th>', 'wc-owner-avatar--dispatcher', 'title="Dora Dispo"', 'title="Anna Berg"', '>DD<', 'K-100', 'Projekt Nord | Jahresofferte', 'data-status="sent"', 'data-company="3"'] as $needle) {
    if (!str_contains($customer, $needle)) { shared_table_fail('Kundenliste zeigt nicht: '.$needle); }
    if (!str_contains($list, $needle)) { shared_table_fail('Angebotsliste zeigt nicht: '.$needle); }
}
if (!str_contains($list, 'Muster Kunde GmbH') || !str_contains($list, 'Kunde / Projekt / Angebot')) { shared_table_fail('Angebotsliste zeigt den Kunden nicht.'); }
if (str_contains($customer, 'Muster Kunde GmbH') || str_contains($customer, 'muster kunde') || !str_contains($customer, '<th>Projekt / Angebot</th>')) { shared_table_fail('Kundenliste darf den Kundennamen nicht wiederholen.'); }
if (!str_contains($customer, 'id="customer-offer-41" class="js-offer-row w-customer-offer-row"')) { shared_table_fail('Kundenfilter benötigt Zeilen-ID und Klasse.'); }
// Bis auf Kundennamen, Zeilen-ID/-Klasse und Suchtext identisch.
$normalize = static function (string $html): string {
    $html = preg_replace('/ data-search="[^"]*"/', '', $html);
    $html = str_replace(['id="customer-offer-41" class="js-offer-row w-customer-offer-row"', 'id="offer-41" class="js-offer-row"'], 'ROW', $html);
    $html = str_replace(['<div class="w-offer-list-customer">Muster Kunde GmbH</div>', 'Kunde / Projekt / Angebot', 'Projekt / Angebot', ' von Muster Kunde GmbH'], '', $html);
    return str_replace(['<strong class="w-mobile-list-summary__title">Muster Kunde GmbH</strong><div class="w-mobile-list-summary__subtitle">Projekt Nord | Jahresofferte</div>', '<strong class="w-mobile-list-summary__title">Projekt Nord | Jahresofferte</strong>'], 'HEADING', $html);
};
if ($normalize($list) !== $normalize($customer)) { shared_table_fail('Kundenliste weicht inhaltlich von der Angebotsliste ab.'); }
// Mandantenmodus: dieselben Aktionsregeln wie die Mandanten-Angebotsliste.
$tenant = $views->render('offers/list-table', ['tenantId'=>9, 'showCustomer'=>false] + $base);
if (str_contains($tenant, '/system/offers/pdf') || str_contains($tenant, '/system/offers/edit') || !str_contains($tenant, '/system/offers/show?id=41&tenant=9')) { shared_table_fail('Mandantenaktionen weichen ab.'); }

echo "offer lists shared table test passed\n";
