<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function page_start(string $title, string $subtitle = ''): void
{
    echo '<main><h1>'.e($title).'</h1><p>'.e($subtitle).'</p>';
}

function page_end(): void
{
    echo '</main>';
}

function snapshotPageAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$routes = (string) file_get_contents(__DIR__.'/../app/Http/routes.php');
$controller = (string) file_get_contents(__DIR__.'/../app/Http/Controller/OfferFreightSnapshotRecoveryController.php');

snapshotPageAssert(
    str_contains($routes, '$router->get(\'/system/system/offer-freight-snapshot-check\', [OfferFreightSnapshotRecoveryController::class, \'index\'], Router::LOGIN);'),
    'Die lesende Prüfroute fehlt oder hat keine explizite Login-Regel.'
);
snapshotPageAssert(
    !str_contains($routes, '$router->post(\'/system/system/offer-freight-snapshot-check\''),
    'Die Prüfoberfläche darf keine schreibende POST-Route besitzen.'
);
snapshotPageAssert(str_contains($controller, 'current_user_is_sysadmin()'), 'Der Sysadmin-Schutz fehlt.');
snapshotPageAssert(
    str_contains($controller, '->run(false, $offerId)') && !str_contains($controller, '->run(true,'),
    'Der Controller muss den Recovery-Service ausschließlich lesend ausführen.'
);

$html = (new App\Views\ViewRenderer())->render('system/offer-freight-snapshot-recovery', [
    'requested'=>true,
    'offerInput'=>'12\"><script>alert(1)</script>',
    'offerId'=>12,
    'error'=>'',
    'report'=>[
        'offers_scanned'=>1,
        'active_freight_blocks'=>1,
        'lines_scanned'=>2,
        'lines_complete'=>0,
        'lines_repairable'=>1,
        'lines_inactive'=>0,
        'lines_review_required'=>1,
        'matrix_tenant_assignments_pending'=>1,
        'affected_offers'=>2,
        'issue_counts'=>['saved_price_mismatch'=>1, '<script>issue</script>'=>1],
        'review_groups'=>[
            [
                'offer_id'=>12,
                'issue_count'=>1,
                'affected_line_count'=>1,
                'object_issue_count'=>0,
                'codes'=>[
                    ['code'=>'saved_price_mismatch', 'issue_count'=>1, 'affected_line_count'=>1, 'object_issue_count'=>0],
                ],
            ],
            [
                'offer_id'=>13,
                'issue_count'=>1,
                'affected_line_count'=>0,
                'object_issue_count'=>1,
                'codes'=>[
                    ['code'=>'<script>issue</script>', 'issue_count'=>1, 'affected_line_count'=>0, 'object_issue_count'=>1],
                ],
            ],
        ],
        'issues'=>[
            ['code'=>'saved_price_mismatch', 'offer_id'=>12, 'block_instance_id'=>7, 'matrix_id'=>9, 'line_id'=>15],
            ['code'=>'<script>issue</script>', 'offer_id'=>13],
        ],
    ],
]);

foreach (['Nur-Lese-Prüfung', 'Exakt reparierbare Positionen', 'Gespeicherter Preis widerspricht dem Matrixstand', 'Fachprüfung nach Angebot', 'Einzelprüfung', 'Technische Zuordnung'] as $needle) {
    snapshotPageAssert(str_contains($html, $needle), 'Erwarteter Seiteninhalt fehlt: '.$needle);
}
snapshotPageAssert(!str_contains($html, '<script>'), 'Dynamische Werte werden nicht sicher maskiert.');
snapshotPageAssert(!str_contains($html, 'method="post"'), 'Die View enthält unerwartet eine Schreibaktion.');
snapshotPageAssert(!str_contains($html, 'name="apply"'), 'Die View bietet unerwartet eine Reparaturaktion an.');
snapshotPageAssert(str_contains($html, '/system/offers/show?id=12'), 'Der sichere Einstieg zum betroffenen Angebot fehlt.');
snapshotPageAssert(str_contains($html, '>Angebot öffnen</a>'), 'Der Button zum betroffenen Angebot fehlt.');
snapshotPageAssert(str_contains($html, 'target="_blank" rel="noopener noreferrer"'), 'Das Angebot wird nicht sicher in einem neuen Fenster geöffnet.');
snapshotPageAssert(str_contains($html, 'offer_id=12'), 'Der Einstieg in die vollständige Einzelprüfung fehlt.');

$manyIssues=[];
for($lineId=1;$lineId<=501;$lineId++){
    $manyIssues[]=['code'=>'missing_saved_zone','offer_id'=>12,'line_id'=>$lineId];
}
$detailHtml=(new App\Views\ViewRenderer())->render('system/offer-freight-snapshot-recovery',[
    'requested'=>true,
    'offerInput'=>'12',
    'offerId'=>12,
    'error'=>'',
    'report'=>[
        'offers_scanned'=>1,'affected_offers'=>1,'active_freight_blocks'=>1,'lines_scanned'=>501,
        'lines_complete'=>0,'lines_repairable'=>0,'lines_inactive'=>0,'lines_review_required'=>501,
        'matrix_tenant_assignments_pending'=>0,'issue_counts'=>['missing_saved_zone'=>501],
        'review_groups'=>[],'issues'=>$manyIssues,
    ],
]);
snapshotPageAssert(str_contains($detailHtml,'<td>501</td>'),'Die Einzelprüfung schneidet technische Befunde ab.');
snapshotPageAssert(!str_contains($detailHtml,'weitere Befunde sind in dieser Ansicht ausgeblendet'),'Die Einzelprüfung meldet fälschlich ausgeblendete Befunde.');

echo "Offer freight snapshot recovery page: read-only route, sysadmin gate and safe technical report passed.\n";
