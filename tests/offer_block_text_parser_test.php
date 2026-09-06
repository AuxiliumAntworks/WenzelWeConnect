<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

use App\Services\OfferBlockTextParser as Parser;

$same = static function(mixed $expected, mixed $actual, string $message): void {
    if ($expected !== $actual) {
        throw new RuntimeException($message.' Expected '.json_encode($expected).' got '.json_encode($actual));
    }
};
foreach (["\n", "\r\n", "\r", "\v", "\f", "\u{0085}", "\u{2028}", "\u{2029}"] as $break) {
    $same(['Größe','0','Österreich'], Parser::structuredLines(' Größe '.$break.$break.'0'.$break.' Österreich '), 'Line separation or zero preservation changed.');
}
$same([], Parser::structuredLines(" \n\t "), 'Blank text acquired lines.');
foreach (['{broken','{"blocks":null}','{"price":"1,20"}','null','17'] as $raw) {
    $same([$raw], Parser::structuredLines($raw), 'Non-Editor.js text was discarded.');
}
$same([], Parser::structuredLines('{"blocks":[],"version":"2.31.6","time":123}'), 'Editor metadata became table content.');
$editor = json_encode(['blocks'=>[
    ['type'=>'paragraph','data'=>['text'=>'<b>Größe &amp; Süd</b><br>€ 1,20 | 0% | Grüße']],
    ['type'=>'header','data'=>['text'=>'Dąbek &amp; Åström']],
    ['type'=>'paragraph','data'=>['text'=>'']],
]], JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
$same(['Größe & Süd','€ 1,20 | 0% | Grüße','Dąbek & Åström'], Parser::structuredLines($editor), 'Editor.js paragraphs, HTML, entities or Unicode changed.');

$same('€ 1,118', Parser::normalizeCurrencyToken(" <b>€</b>\u{00A0}\t1,118 "), 'Currency token spacing or tags changed.');
$same('&euro; 1,20', Parser::normalizeCurrencyToken(' &euro; 1,20 '), 'Token normalization must retain its historical entity handling.');
$same('0', Parser::normalizeCurrencyToken(' 0 '), 'Zero was discarded.');
$same("\xC3", Parser::normalizeCurrencyToken(" \xC3 "), 'Invalid UTF-8 no longer retains the original token fallback.');

$same([['A','','0','']], Parser::rowsFromText(' A | | 0 | '), 'Pipe parsing lost empty or zero cells.');
$same([['<b>A</b>','€  1,20','Größe']], Parser::rowsFromText('<b>A</b> | €  1,20 | Größe'), 'Pipe rows were normalized before the existing output boundary.');
$same([['A','B','C'],['D']], Parser::rowsFromLines([' A ', '', 'B', 'C', ' D ']), 'Three-value fallback lost an incomplete final row.');
$same([['A','B','C']], Parser::rowsFromLines(["A\nB\nC"]), 'Multiline cells no longer split into fallback values.');
$same([['€ 1,118 bis € 1,153','0%',''],['€ 1,154 bis € 1,200','2%','']], Parser::rowsFromLines(['€','1,118','EUR','1,153','0%','eur','1,154','€','1,200','2%']), 'Historical five-part fuel import changed.');
$same([['€','1,118','EUR'],['1,153']], Parser::rowsFromLines(['€','1,118','EUR','1,153']), 'Incomplete fuel imports were completed artificially.');
$same([['Direkt','0',''],['A','B','C']], Parser::rowsFromLines(['<b>A</b>','B','Direkt | 0 |','C']), 'Historical mixed pipe/buffer ordering changed.');
$same([], Parser::rowsFromText('{"blocks":[],"version":"2.31.6"}'), 'Empty Editor.js document acquired a scale row.');

$rows = [['Größe & Süd','€ 1,20',''],['Dąbek & Åström','0','Hinweis']];
$text = "Größe & Süd | € 1,20 | \nDąbek & Åström | 0 | Hinweis";
$same($text, Parser::rowsToText($rows), 'Editing text lost spaces, empty cells, Unicode or line breaks.');
$same($rows, Parser::rowsFromText(Parser::rowsToText($rows)), 'Ordinary editing round-trip changed rows.');
$same("A | 0\n\nB", Parser::rowsToText([['A',0], 'ignored', null, [], ['B']]), 'Malformed rows or intentionally empty arrays changed serialization.');
$same('A|B | C', Parser::rowsToText([['A|B','C']]), 'Serialization introduced new quoting or escaping.');
$same([['A','B','C']], Parser::rowsFromText(Parser::rowsToText([['A|B','C']])), 'Historical literal-pipe splitting changed.');
$same('', Parser::rowsToText([]), 'Empty rows acquired editing text.');

$same(['A','0','C','D','E','F'], Parser::headersFromText(' A | | 0 | C | D | E | F | G '), 'Header filtering, zero or six-column limit changed.');
$same(['Staffel','Wert','Hinweis'], Parser::headersFromText(' | '), 'Default headers changed.');
$same([' Untrimmed ', '', 'Österreich'], Parser::headersFromText('', [7=>' Untrimmed ',9=>'',12=>'Österreich']), 'Custom fallback was normalized instead of only reindexed.');
$same([], Parser::headersFromText('', []), 'Explicitly empty fallback acquired headers.');
echo "offer block text parser test passed\n";
