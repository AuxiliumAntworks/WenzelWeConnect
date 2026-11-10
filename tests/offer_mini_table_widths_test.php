<?php
declare(strict_types=1);
/* Steuerzeile „[Breiten 30 | 70]“ für |-Tabellen (Nutzerauftrag 05.11.2026): gilt nur für die folgende Tabelle,
   wird nicht ausgegeben; ohne Steuerzeile unverändert 25/75 bzw. gleiche Breiten. */
require __DIR__.'/../app/bootstrap.php';
use App\Views\OfferMiniTableRenderer as Mini;
function widthCheck(bool $ok,string $message): void { if(!$ok) throw new RuntimeException('FEHLER: '.$message); }
$widths=static function(string $table): array { preg_match_all('/<td width="([0-9.]+)%"/',$table,$m); return array_map('floatval',$m[1]); };
$tables=static function(string $html): array { preg_match_all('~<table.*?</table>~s',$html,$m); return $m[0]; };
$doc=static fn(array $lines): string => json_encode(['blocks'=>array_map(static fn(string $t): array => ['type'=>'paragraph','data'=>['text'=>$t]],$lines)],JSON_UNESCAPED_UNICODE);
$content=$doc(['<b>Fixplätze</b>','[Breiten 30 | 70]','Abfahrt Montag | Storno bis Freitag','Abfahrt Dienstag | Storno bis Montag',
    '<b>Allgemeine Buchungen</b>','[Breiten 45,5 | 54,5 %]','Am Tag der Abfahrt von 10:01 Uhr bis 16:00 Uhr | € 155,- pro Stellplatz',
    'Ohne Steuerzeile','A | B','[Breiten 20 | 30 | 50]','X | Y | Z','[Breiten 50 | 60]','C | D','[Breiten 50 | 50]','E | F | G']);
$html=Mini::html(editorjs_html($content));
$t=$tables($html);
widthCheck(count($t)===6,'Sechs getrennte Tabellen');
widthCheck(!str_contains($html,'Breiten'),'Steuerzeilen werden nie ausgegeben');
widthCheck(array_slice($widths($t[0]),0,2)===[30.0,70.0] && array_slice($widths($t[1]),0,2)===[45.5,54.5],'Eigene Breiten je Tabelle, Komma und % erlaubt');
widthCheck(array_slice($widths($t[2]),0,2)===[25.0,75.0],'Ohne Steuerzeile Standard 25/75');
widthCheck($widths($t[3])===[20.0,30.0,50.0],'Drei Spalten');
widthCheck(array_slice($widths($t[4]),0,2)===[25.0,75.0],'Summe ≠ 100: Standardbreiten');
widthCheck(abs($widths($t[5])[0]-100/3)<0.01,'Spaltenzahl passt nicht: Standardbreiten');
widthCheck(str_contains($html,'<p><b>Fixplätze</b></p>') && str_contains($html,'<p>Ohne Steuerzeile</p>'),'Überschriften bleiben Absätze');
// Unveränderter Bestand ohne Steuerzeile.
$plainTable=$doc(['Name | Wert','Zweite | Zeile']);
widthCheck(array_slice($widths(Mini::html(editorjs_html($plainTable))),0,2)===[25.0,75.0],'Bestand unverändert');
widthCheck(Mini::widthControl('[Breiten 30|70]')===[30.0,70.0] && Mini::widthControl('Breiten 30|70')===false && Mini::widthControl('[Breiten 30|x]')===null,'Erkennung der Steuerzeile');
echo "offer mini table widths test passed\n";
