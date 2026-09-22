<?php
declare(strict_types=1);
require __DIR__.'/support/offer_trash_bootstrap.php';
use App\Views\OfferTrashRenderer as Renderer;
use App\Views\ViewRenderer;

function page_start(string $title, string $subtitle = ''): void { echo '<h1>'.e($title).'</h1><p>'.e($subtitle).'</p>'; }
function page_end(): void { echo '<footer></footer>'; }
function wenzel_admin_pagination_controls(array $state): string { throw new RuntimeException('View must receive pagination HTML'); }

$pdo = trashFixture();
(new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
$queries = $pdo->queries;
trashSame('', Renderer::badge([]), 'Active offer has no badge');
trashSame('', Renderer::badge(['hidden_at'=>null]), 'NULL timestamp has no badge');
$offer = ['id'=>11,'offer_number'=>'A-Ö-001','customer_name'=>'Größe & Süd','main_customer_number'=>'00123','title'=>'<script>bad()</script>','project_name'=>'Straße','hidden_at'=>'2026-09-06 12:34:56','hidden_by_name'=>' Müller <script>bad()</script> ','hidden_reason'=>' Prüfung & Rückfrage <img src=x onerror=bad()> '];
$badge = Renderer::badge($offer);
trashSame('<span class="uk-label w-badge-inactive"><span uk-icon="trash"></span> Papierkorb</span><div class="w-small w-muted">Ausgeblendet: 06.09.2026 12:34 · Müller &lt;script&gt;bad()&lt;/script&gt;</div><div class="w-small">Prüfung &amp; Rückfrage &lt;img src=x onerror=bad()&gt;</div>', $badge, 'Badge HTML and escaping');
$minimal = Renderer::badge(['hidden_at'=>'invalid']);
trashSame('<span class="uk-label w-badge-inactive"><span uk-icon="trash"></span> Papierkorb</span><div class="w-small w-muted">Ausgeblendet: '.date('d.m.Y H:i', 0).'</div>', $minimal, 'Legacy invalid timestamp fallback and missing actor/reason');
$data = ['q'=>'Süd & West','status'=>'draft','statusOptions'=>['draft'=>'Entwurf & Prüfung'],'offers'=>[$offer + ['status_html'=>'<span>Entwurf</span>','trash_badge_html'=>$badge]],'pagination'=>['per_page'=>25],'hidden'=>true,'csrfField'=>'<input type="hidden" name="_csrf" value="fixed-token">','paginationTopHtml'=>'<nav id="top"></nav>','paginationBottomHtml'=>'<nav id="bottom"></nav>'];
$html = (new ViewRenderer())->render('offers/trash', $data);
$dom = new DOMDocument(); @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html); $xpath = new DOMXPath($dom);
trashSame(0, $xpath->query('//script|//img')->length, 'Stored values cannot inject markup');
trashSame('Größe & Süd', $xpath->query('//tbody/tr/td[2]')->item(0)->firstChild->textContent, 'Customer is readable');
trashSame('Süd & West', $xpath->query('//input[@name="q"]')->item(0)->getAttribute('value'), 'Query escaping');
trashSame('draft', $xpath->query('//option[@selected]')->item(0)->getAttribute('value'), 'Selected status');
trashSame(1, $xpath->query('//form[@method="post"][@action="/system/offers/restore"]')->length, 'Restore POST form');
trashSame('fixed-token', $xpath->query('//input[@name="_csrf"]')->item(0)->getAttribute('value'), 'Supplied CSRF token');
trashSame('11', $xpath->query('//input[@name="offer_id"]')->item(0)->getAttribute('value'), 'Correct offer ID');
trashSame(2, $xpath->query('//nav')->length, 'Both prepared pagination controls');
trashSame(true, str_contains($html, 'Angebot wurde in den Papierkorb verschoben.'), 'Prepared success notice');
$data['offers'] = []; $data['hidden'] = false;
$empty = (new ViewRenderer())->render('offers/trash', $data);
trashSame(true, str_contains($empty, 'Der Papierkorb ist leer.'), 'Empty list');
trashSame(false, str_contains($empty, 'Angebot wurde in den Papierkorb verschoben.'), 'Success notice not inferred from request');
foreach ([false,true] as $restore) {
    $error = Renderer::actionError($restore, 11, 'Größe <script>bad()</script>');
    trashSame(true, str_contains($error, 'Größe &lt;script&gt;bad()&lt;/script&gt;'), 'Error escaped');
    trashSame(true, str_contains($error, $restore ? 'href="/system/offers/trash"' : 'href="/system/offers/show?id=11"'), 'Error return link');
}
trashSame($queries, $pdo->queries, 'Rendering performs no database work');
echo "offer trash renderer test passed\n";
