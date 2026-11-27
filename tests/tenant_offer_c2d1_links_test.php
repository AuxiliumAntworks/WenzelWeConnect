<?php
declare(strict_types=1);
// Paket C-II-d, Teilpaket d1 (12.11.2026): D9 document page in the tenant offer mode, D12 disabled links instead of
// error pages. Pure in-process checks; tenant context and switches are simulated, no database rows are written.
require_once dirname(__DIR__).'/app/bootstrap.php';
require_once dirname(__DIR__).'/app/Helpers/admin.php';

use App\Http\{TenantAreaBoundary,TenantOfferRouteBoundary};
use App\Tenancy\TenantRequestContext;

$failures = 0;
$check = static function (bool $ok, string $message) use (&$failures): void {
    if (!$ok) { $failures++; fwrite(STDERR, 'FAIL: '.$message.PHP_EOL); }
};
$router = require dirname(__DIR__).'/app/Http/routes.php';
$routes = (new ReflectionProperty($router, 'routes'))->getValue($router);
$check(($routes['GET']['/system/offers/documents']['handler'][0] ?? null) === App\Http\Controller\TenantOfferDocumentsController::class, 'D9: document route uses the tenant controller');
$check(App\Http\Router::tenantReadyPath('/system/offers/documents') === true, 'D9: document route is tenant-ready');

$areas = static fn(bool $customers, bool $offers, bool $tenders): array => ['customers'=>$customers,'offers'=>$offers,'tenders'=>$tenders];
$env = static function (string $reads, string $appEnv = 'production'): void {
    putenv('TENANT_OFFER_READS='.$reads); $_ENV['TENANT_OFFER_READS'] = $reads;
    putenv('APP_ENV='.$appEnv); $_ENV['APP_ENV'] = $appEnv;
};
$wenzel = ['tenant'=>1,'name'=>'Wenzel','legacy_owner'=>true];
$weCombi = ['tenant'=>3,'name'=>'WeCombi','legacy_owner'=>false];

// 1. Offer mode off (Wenzel today): every link unchanged.
$env('1');
TenantRequestContext::reset($wenzel + ['areas'=>$areas(false,false,true)], true);
foreach (['/system/offers/services','/system/offers/svs-insurance','/system/offers/analysis','/system/offers/documents','/system/leads/mail-inbox','/system/tools/address-map','/system/documents/upload','/system/tenders/analysis'] as $path) {
    $check(TenantAreaBoundary::opens($path), 'Wenzel without offer mode keeps link '.$path);
}
$env('0');
TenantRequestContext::reset(null, true);
$check(TenantAreaBoundary::opens('/system/offers/services') && TenantOfferRouteBoundary::opens('/system/offers/services'), 'Emergency switch off: links unchanged');

// 2. Offer mode on for the legacy owner (later switch): links follow TenantOfferRouteBoundary (D12).
$env('1');
TenantRequestContext::reset($wenzel + ['areas'=>$areas(false,true,true)], true);
// Nutzerentscheidung 26.11.2026: globale Preiswartung entfernt; kein Angebotspfad mehr ohne Mandantenweg.
// Paket C-II-d d2 (D7, 25.11.2026): the status analysis is tenant-ready.
$check(TenantAreaBoundary::opens('/system/offers/analysis'), 'Legacy owner in offer mode: status analysis stays linked');
// Grundmandant GM-1 (25.11.2026): shared catalogue pages are tenant-ready and stay linked in offer mode.
foreach (['/system/offers/services','/system/offers/svs-insurance'] as $path) {
    $check(TenantAreaBoundary::opens($path), 'Legacy owner in offer mode: shared catalogue stays linked: '.$path);
}
foreach (['/system/offers/documents','/system/offers/show','/system/leads/mail-inbox','/system/tools/address-map','/system/settings/services'] as $path) {
    $check(TenantAreaBoundary::opens($path), 'Legacy owner in offer mode keeps '.$path);
}
$check(!TenantAreaBoundary::opens('/system/offers/send-mail'), 'Delivery stays closed without TENANT_OFFER_DELIVERY');

// 3. Further tenant with released offers and customers (WeCombi today).
TenantRequestContext::reset($weCombi + ['areas'=>$areas(true,true,true)], true);
$check(TenantAreaBoundary::opens('/system/offers/documents'), 'WeCombi: document page is open');
// Grundmandant GM-1: shared catalogues open in WeCombi (offers released).
foreach (['/system/offers/services','/system/offers/svs-insurance','/system/settings/services','/system/settings/tariff-countries'] as $path) {
    $check(TenantAreaBoundary::opens($path), 'WeCombi: shared catalogue is open: '.$path);
}
$check(TenantAreaBoundary::opens('/system/offers/analysis'), 'WeCombi: status analysis is open (D7)');
foreach (['/system/tenders/analysis','/system/leads/mail-inbox','/system/leads/show','/system/tools/address-map','/system/documents/upload','/system/documents/show','/system/documents/download'] as $path) {
    $check(!TenantAreaBoundary::opens($path), 'WeCombi: link must be shown disabled: '.$path);
}
foreach (['/system/offers/customer-document-download','/system/offers/customer-letter-pdf','/system/offers/lead-document-download','/system/offers/source-mail-download','/system/offers/pdf-archive-download','/system/offers/related-document-delete','/system/offers/address-map'] as $path) {
    $check(TenantAreaBoundary::opens($path), 'WeCombi: document action stays reachable: '.$path);
}
http_response_code(200); ob_start();
$check(TenantAreaBoundary::enforce('/system/offers/documents', true) && TenantOfferRouteBoundary::enforce('GET', '/system/offers/documents', true), 'WeCombi: document request passes both boundaries');
ob_end_clean();

// 4. Rendered document page for WeCombi (tenant read model variables).
$_SESSION = ['user'=>['id'=>1]];
// The renderer pretty-prints; compare with whitespace between tags removed.
$render = static fn(array $vars): string => (string)preg_replace(['/>\s+</', '/\s+/'], ['><', ' '], (new App\Views\ViewRenderer())->render('offers/documents', $vars));
$base = ['offerId'=>5,'tenantId'=>3,'documentOffer'=>['customer_id'=>9,'offer_number'=>'A-1','title'=>'Projekt','customer_name'=>'Kunde'],
    'offerDocuments'=>[['id'=>11,'file_name'=>'mail.eml','mime_type'=>'message/rfc822','document_type'=>'attachment','file_size'=>2048,'created_at'=>'2026-11-12 10:00:00']],
    'relatedDocuments'=>[
        ['id'=>21,'_document_source'=>'customer_document','document_type'=>'upload','original_name'=>'plan.pdf','title'=>'Plan','status'=>'released','created_at'=>'2026-11-12 09:00:00','_can_download'=>true],
        ['id'=>31,'_document_source'=>'lead_document','original_name'=>'lead.pdf','lead_id'=>7,'lead_subject'=>'Anfrage','file_size'=>1024,'created_at'=>'2026-11-12 08:00:00'],
    ],
    'relatedCustomerDocumentsReady'=>true,'relatedLeadDocumentsReady'=>true,'canUploadOfferDocuments'=>true,'documentUploadForm'=>null,
    'documentContext'=>['actor'=>1,'tenant'=>3,'workspace'=>'r1','name'=>'WeCombi'],
    'documentActions'=>['source_mail.attach'=>true,'documents.download'=>true,'documents.remove'=>true,'archives.download'=>true,'edit'=>true],
    'addressMapsReady'=>false];
$html = $render($base);
$closed = 'disabled title="Im aktuellen Mandanten noch nicht freigegeben"';
$check(!str_contains($html, 'href="/system/leads/mail-inbox'), 'WeCombi: mail selection not linked');
$check((bool)preg_match('#<button class="uk-button w-primary" type="button" '.preg_quote($closed, '#').'><span uk-icon="lock"></span> ?Kundenmail hinzufügen</button>#', $html), 'WeCombi: "Kundenmail hinzufügen" disabled with lock');
$check(!str_contains($html, 'action="/system/documents/upload"') && (bool)preg_match('#'.preg_quote($closed, '#').'><span uk-icon="lock"></span> ?Hochladen#', $html), 'WeCombi: upload disabled with lock, no form');
$check(!str_contains($html, 'href="/system/documents/show') && (bool)preg_match('#'.preg_quote($closed, '#').'><span uk-icon="lock"></span> ?Details#', $html), 'WeCombi: details disabled with lock');
$check(str_contains($html, 'href="/system/offers/customer-document-download?offer_id=5&amp;document_id=21&amp;disposition=inline"'), 'WeCombi: customer document opens via the offer-scoped route');
$check(!str_contains($html, 'href="/system/leads/show') && str_contains($html, 'Anfrage'), 'WeCombi: lead subject shown without link');
$check(str_contains($html, '/system/offers/source-mail-download?id=11') && str_contains($html, 'action="/system/offers/related-document-delete"'), 'WeCombi: download and delete stay available');
$check(str_contains($html, 'href="/system/offers/show?id=5&amp;tenant=3"'), 'Back action keeps the tenant');

$denied = $base;
$denied['documentActions'] = array_fill_keys(array_keys($base['documentActions']), false);
$html = $render($denied);
$check(!str_contains($html, 'Kundenmail hinzufügen'), 'Without source_mail.attach the button is not shown');
$check(!str_contains($html, '/system/offers/source-mail-download') && !str_contains($html, 'related-document-delete'), 'Without download/remove rights no download or delete action');

// 5. Same view for the legacy owner without offer mode (no $documentActions): previous targets unchanged.
$env('1');
TenantRequestContext::reset($wenzel + ['areas'=>$areas(false,false,true)], true);
$legacy = $base;
unset($legacy['documentActions'], $legacy['documentContext'], $legacy['tenantId']);
$html = $render($legacy);
$check(str_contains($html, 'href="/system/leads/mail-inbox?target=offer_document&amp;offer_id=5"'), 'Wenzel: mail selection link unchanged');
$check(str_contains($html, 'href="/system/documents/show?id=21"') && str_contains($html, 'href="/system/leads/show?id=7"'), 'Wenzel: details and lead link unchanged');
$check(!str_contains($html, 'Im aktuellen Mandanten noch nicht freigegeben'), 'Wenzel: no disabled controls');

TenantRequestContext::reset(null, false);
if ($failures > 0) { fwrite(STDERR, $failures." failure(s)\n"); exit(1); }
echo "tenant_offer_c2d1_links_test: OK\n";
