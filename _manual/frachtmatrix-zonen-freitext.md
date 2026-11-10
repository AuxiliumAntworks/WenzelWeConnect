# Frachtmatrix-Import: Zonen als Freitext, „Eup“ als Palette (09.11.2026)

## Anlass

Die Tabelle

| | Zone 1 | Zone 2 | Zone 3 | Zone 4 | Zone 5 |
|---|---|---|---|---|---|
| | Billa 2355 Wr.Neudorf | Billa 4694 Ohlsdorf | Spar 4600 Wels | Spar 3100 St.Pölten | Spar Ebergassing |
| | | | Spar 4614 Marchtrenk | | |
| bis 33 Eup | € 545,00 | € 685,00 | € 685,00 | € 595,00 | € 545,00 |

wurde mit „Ungültiger PLZ-Bereich (erwartet z. B. 80xx–81xx)“ abgelehnt. Lokal reproduziert, zwei Ursachen belegt:

1. „bis 33 Eup“ wurde nicht als Palettenstaffel erkannt; deshalb griff der Paketpreis-Parser („bis … kg“), der PLZ verlangt.
2. Die Palettenstaffel ließ nur eine Bezeichnungszeile je Zone zu; die zweite Zeile in Zone 3 war ein Fehler.

## Nutzerentscheidungen 09.11.2026

- „Eup“, „Eup.“, „EUP“, „Europalette(n)“ gelten wie „Pal.“ und werden als „bis 33 Pal.“ gespeichert (Rechnung wie bestehende Palettenstaffel).
- Mehrzeilige Zonenbezeichnungen werden mit Komma verbunden („Spar 4600 Wels, Spar 4614 Marchtrenk“).
- Zonenangaben, die nicht eindeutig als PLZ erkennbar sind, gelten **in allen Zonen-Importformaten** als Freitext.
- Eindeutige PLZ: 1–5 Ziffern, optional mit x-Platzhaltern (9xxx, 80xx), optional „PLZ“ davor, Bereiche (80-90, 80xx–81xx) mit gleicher Stellenzahl auf beiden Seiten, Listen mit `,` `;` `/`. Alles andere ist Freitext (z. B. „8010 Graz“, „80-8059“, „Spar Wels“).
- Enthält eine Tabelle auch nur eine nicht eindeutige Angabe, werden **alle** Zonen als Freitext übernommen (keine gemischte PLZ-/Text-Zuordnung).

## Umsetzung

- Neuer gemeinsamer Helfer `App\Services\FreightMatrixZoneText` (PLZ-Erkennung, Freitext-Bezeichnungen, Textzonen-Kennzeichen `metadata.text_zones`).
- Angepasste Formate: Paketpreise „bis … kg“, Einzelpreiszeile, Europaletten-/Einwegpaletten-Tabelle, Zonenblöcke („Zone 1: …“), allgemeiner Länder-/LDM-Parser, gewichtsabhängige Frachtmatrix, Palettenstaffel, EWP-Gewichtsstaffel.
- Freitext-Zonen werden wie die bestehenden Textzonen gespeichert: Zonenname im Zonenmodell und in der Matrix, keine PLZ-Bereiche. Erkennung zentral über `FreightMatrixZoneText::isTextZones()` (Import, Zonenmodell, Vorschau, Angebots-Matrix-Speicherung).
- Unverändert: bestehende gewichtsabhängige Regionstabellen verbinden mehrere Zeilen weiter mit „ / “; absteigende PLZ-Bereiche bleiben ein Fehler; die EWP-Gewichtsstaffel kann keine PLZ speichern, eine reine PLZ-Zeile bleibt dort ein Fehler.
- Bezeichnungen: 1–120 Zeichen, keine spitzen Klammern/Steuerzeichen, nicht nur „Zone N“.

## Prüfung (lokal)

- Neue Tests: `tests/freight_matrix_zone_text_test.php` (Erkennung, alle Formate, Originaltabelle), `tests/freight_matrix_zone_text_storage_test.php` (isolierte MariaDB: Speicherung Originaltabelle, Paket- und Einzelpreis-Freitextzonen, Wiedererkennung des Zonenmodells, PLZ bleiben PLZ).
- Angepasste Bestandstests: Fälle, die bisher „ungültige PLZ“ ablehnen mussten, prüfen jetzt die Übernahme als Freitext.
- Vorher/Nachher-Vergleich von 170 Frachtmatrix-/Zonen-/Pakettests: keine neue Regression. Im Ausgangsstand bereits rote Tests (fehlende Testinstanzen/Fixtures, fehlende Migration 431 im Testschema, Monolith-Guard `styles.php`) bleiben unverändert rot.
- Nicht durchgeführt: Browser-Tests der Importvorschau, produktive Abnahme.

## Upload

`_manual/frachtmatrix-zonen-freitext-upload.json` – 13 Dateien, `FreightMatrixZoneText.php` zuerst. Keine Migration.
Sicherung: `../WeConnect-Sicherungen/20261109-frachtmatrix-zonen-freitext/` (Rücksicherung siehe LIESMICH).
