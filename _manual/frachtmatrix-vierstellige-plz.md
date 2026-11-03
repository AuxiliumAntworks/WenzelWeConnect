# Frachtmatrix (Gewicht): vierstellige PLZ-Bereiche

Stand 03.11.2026 – Stufe 1 und 2 hochgeladen (Server hashgleich, mtime 12:29:43 UTC) und produktiv abgenommen: Der Nutzer hat den erfolgreichen Import der Matrix bestätigt.

## Anlass

Der Excel-Import einer gewichtsabhängigen Frachtmatrix (Basis GW) scheiterte mit „Ungültige Regionsbezeichnung“ und „PLZ-Bereiche und Regionsbezeichnungen dürfen nicht vermischt werden“. Die PLZ-Zeile enthielt in Zone 1 `8061-8795` und in Zone 6 `8010-8059`. Der Import erkannte nur ein- oder zweistellige PLZ-Präfixe und wertete diese Zellen deshalb als Regionsbezeichnung. Die Meldung wurde lokal mit dem tatsächlich importierten Text exakt reproduziert.

Ein zweiter Fehler lag in der Quelle: `70-75- 88-94` in Zone 2. Er wird weiterhin abgelehnt. Der Nutzer hat die Zellen auf Komma-Schreibweise umgestellt (Komma mit folgendem Zeilenumbruch in der Zelle ist bereits zulässig).

## Änderung (Nutzerentscheidung Variante A)

`FreightMatrixWeightParser` erkennt in der PLZ-Zeile zusätzlich vierstellige PLZ und Bereiche mit gleicher Stellenzahl auf beiden Seiten. Diese sind mit zweistelligen Präfixen in derselben Matrix kombinierbar. Weiterhin abgelehnt bleiben:
- dreistellige und fünfstellige Angaben (`800-850`, `12345`),
- Bereiche mit unterschiedlicher Stellenzahl (`80-8059`),
- absteigende Bereiche (`8059-8010`),
- Text in PLZ-Zellen.

Zonenmodell, Bezeichnungen und PDF verarbeiten die Bereiche unabhängig von der Stellenzahl; dort wurde nichts geändert. Keine Überschneidungsprüfung zwischen Präfix und vierstelligem Bereich (wie bisher).

## Prüfungen

- `tests/freight_matrix_weight_plz_test.php` um die Matrix des Anlasses erweitert (sechs Zonen, Preise, PLZ-Zuordnung und Fehlerfälle): grün.
- `freight_matrix_weight_import_test.php`, `freight_matrix_weight_regions_test.php`, `freight_matrix_weight_additional_pdf_test.php`, `freight_matrix_weight_regions_pdf_test.php`: grün.
- Alle `tests/freight_matrix*_test.php` ohne MariaDB: dieselben 16 Tests rot wie im unveränderten HEAD-Stand. Sie benötigen die Testinstanz `…-matrix-block`, die `tools/local-test/mariadb.sh` nicht anlegt.
- Nicht geprüft: Speicherung in die Datenbank und Bildschirmprüfung des Imports. Die Prüfung erfolgt beim erneuten Import nach dem Upload.

## Upload und Rückweg

Upload: `app/Services/FreightMatrixWeightParser.php`. Keine Migration.
Sicherung (Serverstand = HEAD, hashgeprüft): `../WeConnect-Sicherungen/20261103-frachtmatrix-vierstellige-plz/`.

Offene fachliche Rückfrage: PLZ 8060 liegt zwischen Zone 6 (bis 8059) und Zone 1 (ab 8061) und ist keiner Zone zugeordnet.

## Stufe 2: PLZ-Zellen mit manuellem Zeilenumbruch (Nutzerfreigabe 03.11.2026)

Nach Stufe 1 schlug der Import erneut fehl. Der Nutzer hat den Inhalt des Importfelds geschickt. Die PLZ-Zellen enthielten manuelle Zeilenumbrüche (Alt+Enter) und kamen ohne Anführungszeichen an. Jeder Umbruch wurde dadurch zu einer eigenen Tabellenzeile. Die Meldung wurde lokal exakt reproduziert. Warum die Anführungszeichen fehlen, ist ungeklärt (Quellprogramm/Kopierweg).

Änderung: `FreightMatrixWeightParser::joinBrokenPostalCells()` setzt solche Zeilen wieder zusammen, nur unter diesen Bedingungen:
- Nur Tabulatorzeilen zwischen der Zonenüberschrift und der ersten Gewichtszeile.
- Die Startzeile beginnt mit leerer Gewichtsspalte.
- Jede Folgezeile beginnt mit Text (Rest der Zelle), nicht mit einer leeren Zelle.
- Das Ergebnis hat **exakt** die Spaltenzahl der Überschrift.

Sonst bleibt der Text unverändert und die bisherigen Fehlermeldungen erscheinen. Preiszeilen werden nie verbunden. Zeilennummern in Fehlermeldungen bleiben die der Quelle.

Lokal geprüft:
- Der vom Nutzer gesendete Text (31 Gewichtsstufen, 186 Preise) ergibt dieselbe Zonenzuordnung wie korrekt zitierte Excel-Zellen.
- Fehlerfälle werden abgelehnt: zu wenige oder zu viele Spalten, Folgezeile beginnt leer, Umbruch in einer Preiszeile.
- Gewichtsmatrix-Tests grün; übrige Frachtmatrix-Tests identisch zum Ausgangsstand (16 rot, nur wegen fehlender Testinstanz `…-matrix-block`).

Upload: `app/Services/FreightMatrixWeightParser.php` (SHA-256 b8c3d680…). Sicherung des Serverstands (Stufe 1, lesend geholt): `../WeConnect-Sicherungen/20261103-frachtmatrix-zeilenumbruch-plz/`.
