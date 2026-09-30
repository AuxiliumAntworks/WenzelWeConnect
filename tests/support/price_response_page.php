<?php
declare(strict_types=1);
ob_start(); $argv[1]='/system/offers/price-requests/show'; require __DIR__.'/settings_navigation_page.php'; ob_end_clean();
require __DIR__.'/price_response_fixture.php';
function current_user_id(): int { return 1; }
function selected(mixed $a, mixed $b): string { return (string)$a===(string)$b?' selected':''; }
$request=priceResponseFixture();
page_start('Preisanfrage #16');
echo '<div class="uk-grid" uk-grid><div class="uk-width-2-3@m">Transportdaten</div><div class="uk-width-1-3@m">';
echo App\Services\SpotPriceRequestRenderer::responsePanelHtml($request);
echo '</div></div>';
page_end();
