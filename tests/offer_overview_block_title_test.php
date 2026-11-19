<?php
declare(strict_types=1);
// Nutzerauftrag 12.11.2026: Angebotsübersicht – Bausteintitel aus „Weitere Einstellungen“ unter dem Bausteinnamen
// (alle Bausteine, nicht bei leerem oder gleichem Titel). Frachtbaustein: „Titel · Land“, dann Maße, Gewicht, Lademittel je Zeile.
$root = dirname(__DIR__);
require_once $root.'/app/Services/OfferFreightBasisScope.php';
use App\Services\OfferFreightBasisScope;
$view = (string)file_get_contents($root.'/app/Views/offers/show.php');
$start = strpos($view, "            \$overviewTitleHtml = '<strong>'");
$end = $start === false ? false : strpos($view, "            \$overviewToggleHtml = '';", $start);
if ($start === false || $end === false || !str_contains(substr($view, $start, $end - $start), 'Bausteintitel aus')) throw new RuntimeException('overview block title snippet missing');
$snippet = substr($view, $start, $end - $start);
if (!function_exists('e')) { function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); } }
$render = static function (array $b, string $scope = '', bool $isManagedGroup = false) use ($snippet): string {
    $overviewTitle = trim((string)($b['title'] ?? ''));
    $freightScopeLines = OfferFreightBasisScope::overviewLines($scope);
    eval($snippet);
    return $overviewTitleHtml;
};
$sub = static fn(string $inner): string => '<div class="w-small w-muted uk-text-break">'.$inner.'</div>';
$freight = ['library_name' => 'Frachtkosten-Tabelle', 'block_code' => 'freight.matrix'];
$scope = 'Österreich · 120 × 100 × 200 cm · bis 1100 kg · Einwegpalette (EWP)';
$name = '<strong>Frachtkosten-Tabelle</strong>';

$html = $render($freight + ['title' => 'Frachtkosten'], $scope);
if ($html !== $name.$sub('Frachtkosten · Österreich<br>120 × 100 × 200 cm<br>bis 1100 kg<br>Einwegpalette (EWP)')) throw new RuntimeException('freight title/scope lines wrong: '.$html);
if ($render($freight + ['title' => ''], $scope) !== $name.$sub('Österreich<br>120 × 100 × 200 cm<br>bis 1100 kg<br>Einwegpalette (EWP)')) throw new RuntimeException('freight scope without title wrong');
if ($render($freight + ['title' => ' frachtkosten-tabelle '], $scope) !== $name.$sub('Österreich<br>120 × 100 × 200 cm<br>bis 1100 kg<br>Einwegpalette (EWP)')) throw new RuntimeException('title equal to block name must not be repeated');
if ($render($freight + ['title' => 'Frachtkosten'], 'Freitext Bestand') !== $name.$sub('Frachtkosten · Freitext Bestand')) throw new RuntimeException('historical free text wrong');
if ($render($freight + ['title' => 'Frachtkosten']) !== $name.$sub('Frachtkosten')) throw new RuntimeException('freight block without scope wrong');
if ($render($freight + ['title' => '']) !== $name) throw new RuntimeException('no title, no scope must add nothing');

$text = ['library_name' => 'Einleitung', 'block_code' => 'text.intro'];
if ($render($text + ['title' => 'Angebot Österreich 2026']) !== '<strong>Einleitung</strong>'.$sub('Angebot Österreich 2026')) throw new RuntimeException('title not shown for other blocks');
if ($render(['library_name' => '', 'block_code' => 'x', 'title' => 'Gruppe A'], '', true) !== '<strong>Gruppe A</strong>') throw new RuntimeException('service group heading must not repeat its title');
if (!str_contains($render($text + ['title' => '<b>x</b>']), '&lt;b&gt;x&lt;/b&gt;')) throw new RuntimeException('title must be escaped');
if (!str_contains($render($freight, '<i>AT</i> · 1 cm'), '&lt;i&gt;AT&lt;/i&gt;<br>1 cm')) throw new RuntimeException('scope must be escaped');
if (OfferFreightBasisScope::overviewLines('  ') !== []) throw new RuntimeException('empty scope must give no lines');
if (substr_count($view, '$overviewTitleHtml.$freightScopeHint') !== 2 || substr_count($view, "\$freightScopeHint = '<") !== 0) throw new RuntimeException('freight scope must only be rendered via the combined title block');
echo "offer overview block title test passed\n";
