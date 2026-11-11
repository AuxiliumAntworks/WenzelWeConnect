# Frachtmatrix-Import: PLZ mit Punkten und Zeilenumbruch in Zellen

Stand 10.11.2026: Lokal geprüft und im Projektordner bereitgestellt. Kein Upload durch den Agenten, keine produktive Abnahme.
Konzept: `_docs/frachtmatrix-import-vereinheitlichung-konzept.md`, Entscheidungen E16 und E17. Setzt auf diese Pakete auf: „frachtmatrix-mengen-lademittel“, „frachtmatrix-regel-erkennung“ und „frachtmatrix-je-lademittel“. Alle drei lagen beim Abgleich (10.11.2026 nach 15:01 UTC) auf dem Server.

## Nutzerentscheidungen (10.11.2026)

1. **Punkte als Platzhalter sind PLZ.** „80..“ und „10..-12..“ werden in beiden Wegen als PLZ erkannt, „Matrix importieren“ und „Mit KI erkennen“. Bisher galten sie in Staffeltabellen als Text, und der KI-Weg meldete bei „Zonenangaben: PLZ“ „keine eindeutige PLZ“.
2. **Zeilenumbruch innerhalb einer Zelle wird mit „, “ verbunden.** Ein Beispiel: „Steiermark⏎Süd-Burgenland“ in einer Zelle ergibt „Steiermark, Süd-Burgenland“. Bisher wurde mit Leerzeichen verbunden.

Unverändert gilt die Regel vom 09.11.2026: Enthält die Zonenzeile auch nur eine Textangabe, werden alle Zonen als Freitext übernommen. Die Nutzertabellen mit „80..“ neben „Steiermark“ bleiben daher Textzonen. Eine gemischte Option gibt es nicht (Entscheidung 10.11.2026).

## Änderung (fünf Laufzeitdateien, keine Migration, keine Oberfläche)

| Datei | Änderung |
|---|---|
| `app/Services/FreightMatrixZoneText.php` | Neu sind `lines()` und `label()`. Die Zeilen einer Zelle werden mit „, “ verbunden. Endet eine Zeile schon mit „,“, „;“ oder „/“, kommt kein zweites Komma dazu. Das betrifft Excel-Zellen wie „10-28,⏎70-75“. `isPostal()` und `hasDescendingRange()` nehmen jetzt Punkte nach der Zahl an, z. B. „80..“ oder „10..-12..“, und lesen Zeilen in einer Zelle wie „, “. Auch die gemeinsame Funktion `labels()` für die übrigen Textzonen-Importe nutzt die neue Zellregel: Paketpreise, Einzelpreis, Zonenblock, einfacher Mengenimport, Europalette. |
| `app/Services/FreightMatrixPalletTierParser.php` | Staffeltabellen: Die PLZ-Zeilenprüfung nimmt die Punkt-Schreibweise an. Zonentexte entstehen über `label()`. |
| `app/Services/FreightMatrixLayoutImport.php` | KI-Weg: Zonentexte und deren Prüfung laufen über `label()`. Die PLZ-Prüfung läuft über `isPostal()`, siehe oben. |
| `app/Services/FreightMatrixWeightParser.php` | Gewichtsimport: Die Zeilen einer Zelle zählen wie eigene Zeilen. „Rest“ wird wie bisher mit Leerzeichen angehängt. |
| `app/Services/FreightMatrixPalletWeightParser.php` | Einwegpaletten-Gewichtsstaffel: Zonentexte entstehen über `label()`. |

Die PLZ-Bereiche selbst liest wie bisher `ZoneModelService::parsePostalCodeCell()`. „10..-12..“ ergibt seit dem Paket „frachtmatrix-mengen-lademittel“ den Bereich 10–12. Angrenzende Bereiche fasst die bestehende Normalisierung zusammen: „40..-45..⏎46..-49..“ wird zu 40–49. Absteigende Bereiche wie „12..-10..“ werden weiter abgewiesen.

**Nicht geändert:**
- Der bisherige KI-Weg `FreightMatrixAiValidation`. Er wird produktiv nicht genutzt, weil der Schalter „Neuen Importablauf verwenden“ laut lesender Prüfung eingeschaltet ist (Stand der Einstellung 09.11.2026 16:56).
- Die Importe für Länder-Paketpreise und IBC-Ziele.
- Der Einstellungsimport, soweit er nicht die gemeinsamen Funktionen nutzt.
- Bereits gespeicherte Matrizen und Angebote.

**Wirkung auf bestehende Abläufe:**
- Tabellen mit reiner Punkt-PLZ-Zeile werden jetzt als PLZ-Zonen importiert statt als Textzonen.
- Zonentexte mit Zeilenumbruch in einer Zelle erhalten bei neuem Import „, “ statt Leerzeichen.
- An allen 145 Referenzfällen ändert sich nichts.

## Prüfungen (lokal)

Isolierte Arbeitskopie: `/private/tmp/weconnect-fm-tiers2-20261110`. Sie wurde aus dem aktuellen Projektordner erzeugt, enthält also die drei oben genannten Pakete. Darauf ist diese Änderung als Patch angewendet, ohne Konflikt: Die Änderungen von „je-lademittel“ liegen in anderen Abschnitten derselben Dateien.

- **`tests/freight_matrix_user_tables_20261110_test.php`**: von 92 auf 109 Prüfungen erweitert. Geprüft werden:
  - Punkt-PLZ in einer Staffeltabelle mit Palettenpreisen, mit Sendungspreisen und im KI-Weg, bis zu den gespeicherten Zonenbereichen (`payloadFromValidation`)
  - absteigender Punkt-Bereich
  - Gewichtsstaffel mit Punkt-PLZ
  - gemischte Zeile bleibt Freitext
  - Zeilenumbruch in der Zelle bei Mengenstaffel (Palettenpreise, Sendungspreise, KI-Weg) und Gewichtsstaffel (gewichtsabhängig, Paketpreise; „Rest“)
  - PLZ-Liste mit Umbruch
  - kein doppeltes Komma
- **Regressionsvergleich** über 165 Fracht-, Zonen- und Mandanten-PDF-Tests, Projektstand gegen Projektstand mit dieser Änderung, mit MariaDB-Testinstanzen: in beiden Fällen dieselben 26 roten Tests, keine Abweichung.
  - Darunter `offer_freight_parcel_country_test`. Er ist im Ausgangsstand vor allen heutigen Paketen grün und schon mit dem Paket „frachtmatrix-regel-erkennung“ allein rot („Invalid import mutated data“), unabhängig von dieser Änderung. Das ist ein Hinweis an jenes Paket.
- **Einzelne Testläufe, alle grün:**
  - `freight_matrix_weight_plz_test.php` (Excel-Zellen mit Komma plus Umbruch, z. B. „10-28,⏎70-75“)
  - `offer_freight_weight_plz_storage_test.php`
  - `freight_matrix_rule_recognizer_test.php` und `freight_matrix_rule_recognizer_storage_test.php`
  - `offer_freight_per_unit_label_test.php`
  - `freight_matrix_ibc_tiers_test.php`
- **Referenz und Lagetest:** Referenztest 145 von 145, Lagetest mit 2116 Prüfungen.
- **Excel und `composer check`:** `freight_matrix_xlsx_reader_browser_test.cjs` liest 29 Arbeitsmappen, alle Parserfälle stimmen mit der Referenz überein. `composer check` ist grün.

**Nicht geprüft:**
- Import mit Speichern über die echte Frachtseite.
- Zielsystem.
- Echte Excel-Zusammenführung (`mergeCells`).
- Ein Zeilenumbruch direkt nach einem Trennstrich („Süd-⏎Burgenland“) ergibt „Süd-, Burgenland“. Ein bloß optischer Umbruch durch die Spaltenbreite ist davon nicht betroffen, weil er in der Datei kein Zeichen ist.

## Betrieb, Sicherheit, Performance

- Keine Migration, Einstellung, Route oder Abhängigkeit.
- Je Zelle eine Zeilenaufteilung und geänderte reguläre Ausdrücke, keine zusätzliche Datenbank- oder Dateiabfrage.
- Die Zonentext-Prüfung (Länge, spitze Klammern, Steuerzeichen) ist unverändert wirksam.
- Zugriffsschutz, Mandantentrennung und atomare Speicherung sind nicht berührt. Keine NIS2-Konformitätsaussage.

## Upload und Rückweg

- **Hochzuladen** sind die fünf Dateien laut `frachtmatrix-plz-punkte-umbruch-upload.json`. `FreightMatrixPalletTierParser.php` und `FreightMatrixLayoutImport.php` enthalten den Stand von „je-lademittel“ und ersetzen ihn. Der Test und die Dokumentation werden auf dem Server nicht benötigt.
- **Nach dem Upload:** eine Testtabelle mit reiner Punkt-PLZ-Zeile (z. B. „10..-12..“, „80..“) im Angebot mit „Matrix importieren“ einfügen. Erwartet werden PLZ-Zonen 10–12 und 80. Dafür kein operatives Angebot verwenden.
- **Sicherung:** `../WeConnect-Sicherungen/20261110-frachtmatrix-plz-punkte-umbruch/`. Projekt- und Serverstand der fünf Dateien sind per Hashvergleich gleich, mit SHA-256-Liste und Anleitung.
- **Rückweg:** die fünf Dateien zurückkopieren und hochladen, keine Datenbankrücksicherung.
