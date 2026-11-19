<?php
declare(strict_types=1);

// Nutzerauftrag 11.11.2026: Tauschgebühren als Zeilen (Preis, Lademittel, Hinweis).
require dirname(__DIR__).'/app/bootstrap.php';

use App\Services\OfferSwapFeeService as Swap;
use App\Services\OfferSwapFeeValidationException;

$failures = 0;
$check = static function (bool $ok, string $label) use (&$failures): void {
    if (!$ok) { $failures++; fwrite(STDERR, "FAIL: $label\n"); }
};
$doc = static fn(string ...$texts): string => json_encode(['time' => 1, 'blocks' => array_map(
    static fn(string $t): array => ['id' => 'x', 'type' => 'paragraph', 'data' => ['text' => $t]], $texts)], JSON_UNESCAPED_UNICODE);

$check(Swap::applies(['block_code' => 'surcharge.swap_fees']), 'applies block_code');
$check(Swap::applies(['code' => 'surcharge.swap_fees']), 'applies library code');
$check(!Swap::applies(['block_code' => 'surcharge.length']), 'not other blocks');

// Preisformat
$check(Swap::normalizePrice('2,06') === '2.06', 'price comma');
$check(Swap::normalizePrice('3') === '3.00', 'price integer');
$check(Swap::normalizePrice('1,114') === '1.114', 'price three decimals');
$check(Swap::normalizePrice('1.250,5') === '1250.50', 'price thousands');
$check(Swap::normalizePrice('2.06') === '2.06', 'price dot');
$check(Swap::normalizePrice('1,1234') === null, 'four decimals rejected');
$check(Swap::normalizePrice('-1') === null && Swap::normalizePrice('abc') === null, 'invalid rejected');
$check(Swap::formatPrice('3.00') === '€ 3,00' && Swap::formatPrice('1.114') === '€ 1,114' && Swap::formatPrice('1250.50') === '€ 1.250,50', 'format');

// Erkennung der Produktivvarianten (11.11.2026)
[$rows, $text] = Swap::parse($doc('€ 3,64 pro Europalette&nbsp;'));
$check(count($rows) === 1 && $rows[0]['price'] === '3.64' && $rows[0]['loading_unit'] === 'Europalette' && $text === '', 'single row');
[$rows, $text] = Swap::parse($doc('€ 2,06 pro Europalette', '€ 4,12 pro Aufsatzrahmen ', '&nbsp;', 'Tausch nur gegen Quittung'));
$check(count($rows) === 2 && $rows[1]['loading_unit'] === 'Aufsatzrahmen', 'two rows');
$check(editorjs_is_json($text) && str_contains($text, 'Tausch nur gegen Quittung') && !str_contains($text, 'Aufsatzrahmen'), 'rest stays free text');
[$rows] = Swap::parse($doc('€ 3,50 pro Europalette&nbsp;    (normale Tauschqualität, keine Weißen Paletten) '));
$check(($rows[0]['note'] ?? '') === 'normale Tauschqualität, keine Weißen Paletten', 'note in parentheses');
[$rows] = Swap::parse($doc('€ 7,88 pro H1 Palette ( nur in Österreich bei Stückgut möglich ) '));
$check(($rows[0]['loading_unit'] ?? '') === 'H1 Palette' && $rows[0]['note'] === 'nur in Österreich bei Stückgut möglich', 'H1 with note');
[$rows] = Swap::parse($doc('€4,16 pro Europalette&nbsp;'));
$check(($rows[0]['price'] ?? '') === '4.16', 'no space after euro');
[$rows] = Swap::parse($doc('€ 1,114 pro Europalette&nbsp;'));
$check(($rows[0]['price'] ?? '') === '1.114', 'three decimals parsed');
[$rows] = Swap::parse($doc('pro Europalette |&nbsp;€ 3,12'));
$check(($rows[0]['price'] ?? '') === '3.12' && $rows[0]['loading_unit'] === 'Europalette', 'reversed form');
$plain = $doc('kein Palettentausch');
[$rows, $text] = Swap::parse($plain);
$check($rows === [] && $text === $plain, 'pure text unchanged');
[$rows, $text] = Swap::parse("€ 3,00 pro Europalette\nKeine Weißpaletten");
$check(count($rows) === 1 && $text === 'Keine Weißpaletten', 'legacy plain text');

// Zusammensetzen: Zeilen, dann Freitext; PDF-Text wie bisher
$composed = Swap::compose([['loading_unit' => 'Europalette', 'price' => '2.06', 'note' => ''], ['loading_unit' => 'H1 Palette', 'price' => '7.88', 'note' => 'nur AT']], $doc('Freitext <b>fett</b>'));
$html = editorjs_html($composed);
$check(strpos($html, '€ 2,06 pro Europalette') < strpos($html, '€ 7,88 pro H1 Palette (nur AT)')
    && strpos($html, '€ 7,88 pro H1 Palette (nur AT)') < strpos($html, 'Freitext'), 'compose order');
$check(Swap::compose([], $plain) === $plain, 'no rows keeps text');
$escaped = editorjs_html(Swap::compose([['loading_unit' => '<script>', 'price' => '1.00', 'note' => '']], ''));
$check(!str_contains($escaped, '<script>'), 'escaped');

// Speichern und Wiederöffnen
$block = ['block_code' => 'surcharge.swap_fees'];
$post = [Swap::PRESENT => '1', 'swap_fees' => [
    ['loading_unit' => 'Europalette', 'price' => '2,06', 'note' => ''],
    ['loading_unit' => '', 'price' => '', 'note' => ''],
    ['loading_unit' => 'Aufsatzrahmen', 'price' => '4,12', 'note' => 'nur Stückgut'],
]];
$catalog = [['code' => 'EUR_120X80', 'name' => 'Europalette']];
[$content, $data] = Swap::forSave($block, $doc('Zusatz'), ['text_align' => 'left'], $post, $catalog);
$check(count($data['swap_fees']['rows']) === 2, 'empty row dropped');
$check($data['swap_fees']['rows'][0]['loading_unit_code'] === 'EUR_120X80' && $data['swap_fees']['rows'][1]['loading_unit_code'] === '', 'catalog code');
$check($data['swap_fees']['rows'][0]['price'] === '2.06', 'numeric price stored');
$check($data['text_align'] === 'left', 'other data kept');
$state = Swap::editorState($content, $data);
$check($state['suggested'] === false && count($state['rows']) === 2 && $state['text'] === $doc('Zusatz'), 'reopen from stored rows');
// Korrektur 11.11.2026: Wiederöffnen über den gespeicherten Datensatz (data_json), nicht über instanceData()
$stored = ['block_code' => 'surcharge.swap_fees', 'content' => $content, 'data_json' => json_encode($data, JSON_UNESCAPED_UNICODE)];
$state = Swap::editorStateForBlock($stored);
$check($state['suggested'] === false && count($state['rows']) === 2 && $state['rows'][0]['loading_unit_code'] === 'EUR_120X80', 'reopen from data_json');
$check(!array_key_exists('swap_fees', App\Services\OfferBlockDataService::instanceData($stored)), 'instanceData drops swap_fees (reason for editorStateForBlock)');
$check(str_contains((string)file_get_contents(dirname(__DIR__).'/app/Http/Controller/OfferController.php'), 'OfferSwapFeeService::editorStateForBlock($block)'), 'controller uses raw data');
$state = Swap::editorState($doc('€ 9,99 pro Gitterbox'), $data);
$check($state['suggested'] === true && $state['rows'][0]['loading_unit'] === 'Gitterbox', 'changed content re-suggested');
[$same, $sameData] = Swap::forSave($block, 'x', ['a' => 1], ['content' => 'x']);
$check($same === 'x' && $sameData === ['a' => 1], 'old form without marker unchanged');
[$other] = Swap::forSave(['block_code' => 'surcharge.length'], 'y', [], $post);
$check($other === 'y', 'other block unchanged');
[$onlyText, $onlyTextData] = Swap::forSave($block, $plain, [], [Swap::PRESENT => '1']);
$check($onlyText === $plain && $onlyTextData['swap_fees']['rows'] === [], 'only free text');

foreach ([
    [['loading_unit' => 'Europalette', 'price' => '', 'note' => '']],
    [['loading_unit' => '', 'price' => '3,00', 'note' => '']],
    [['loading_unit' => 'Europalette', 'price' => '3,0001', 'note' => '']],
    [['loading_unit' => '', 'price' => '', 'note' => 'nur Hinweis']],
] as $i => $invalid) {
    try {
        Swap::forSave($block, '', [], [Swap::PRESENT => '1', 'swap_fees' => $invalid]);
        $check(false, 'invalid '.$i);
    } catch (OfferSwapFeeValidationException) {
    }
}

// Bausteinstandard aus Migration 500 entspricht exakt dem erzeugten Inhalt
$migration = (string)file_get_contents(dirname(__DIR__).'/_database/migrations/500_offer_swap_fees_default_rows.sql');
$expected = Swap::compose([['loading_unit' => 'Europalette', 'price' => '3.00', 'note' => '']], '');
$check(substr_count($migration, "'".$expected."'") === 2, 'migration content matches compose');

if ($failures > 0) { fwrite(STDERR, "$failures failure(s)\n"); exit(1); }
echo "offer_swap_fees_test: OK\n";
