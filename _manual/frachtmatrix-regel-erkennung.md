# Frachtmatrix-Import: Regel-Erkennung für Frachtführer-Tabellen

Stand 10.11.2026: lokal geprüft, im Projektordner bereitgestellt. Nicht durch den Agenten hochgeladen, produktiv nicht abgenommen.

## Anlass und Befund

- Nutzer (10.11.2026): „Ich brauche einen sehr funktionalen Import aus Excel. Aktuell ist es unbrauchbar.“
- Grundlage sind 10 echte Frachtführer-Tabellen des Nutzers (Ordner `_importbeispiele`, nur lokal gelesen).
- Mit dem bisherigen „Matrix importieren“ scheiterten 5 von 10 bei jeder Preisbasis: 01, 02, 04, 06, 09. Der Grund: Die 11 bestehenden Parser erkennen nur feste Muster. Abweichungen in der Lage der Ziele, der Art der Zonenangabe oder der Staffel führen zu „Tabellenkopf nicht erkannt“.

## Nutzerentscheidungen 10.11.2026

| Punkt | Entscheidung |
|---|---|
| Weg | **Feste Regeln in PHP, ohne KI.** Sie greifen in „Matrix importieren“, wenn kein bestehender Parser die Tabelle erkennt. Für diesen Weg ersetzt das E6 aus dem Konzept („KI zuerst“). |
| 01 | Struktur eindeutig. Fehlende Zonen von links nach rechts ergänzen. |
| 02 | Wie 01. Bei Zeilen mit verschiedenen Lademitteln (Euro Pal, Container) wird **nur die Zeile zum gewählten Lademittel** importiert. |
| 04 | Transponieren, Zonen ergänzen. |
| 06 | Eine Einheit ist nicht nötig, sie kommt aus dem Formular. |
| 08 | Wird wie jede Matrix behandelt. |
| 09 | Die Tabelle bereitet der Benutzer besser vor. Es gibt eine Meldung. |
| Ablage | Der Ordner `_importbeispiele` bleibt im Projektordner. Das Risiko wurde benannt: Er ist nicht durch `.htaccess` gesperrt und kann mitsynchronisiert werden. |

## Regeln (`App\Services\FreightMatrixRuleRecognizer`)

- **R1:** Zonen ohne „Zone N“ werden von links nach rechts nummeriert. Bei gedrehten Tabellen von oben nach unten.
- **R2:** Der Inhalt der Kopfzellen ist die Zonenangabe, auch mehrzeilig in einer Zelle (01) oder über mehrere Kopfzeilen (02).
  - PLZ oder Freitext legt das Feld „Zonenangaben“ fest, wenn es angezeigt wird.
  - Sonst gilt die bestehende Regel vom 09.11.2026: Nur wenn alle Angaben eindeutige PLZ sind, gilt PLZ, sonst Freitext.
- **R3:** Stehen die Staffeln im Kopf („1 IBC“, „bis 3 IBC (je / IBC)“) und die Ziele in den Zeilen, wird die Tabelle gedreht. Zusätze wie „(je IBC)“ entfallen, denn die Preisbasis legt das Formular fest.
- **R4:** Staffeln ohne Einheit („50“) bekommen die Einheit aus dem Formular: bei der Gewichtsmatrix „bis 50 kg“, sonst das Lademittel. Das übernimmt die gemeinsame Zeilenregel.
- **R5:** Nicht importiert werden:
  - Titel und Eckfeld (z. B. „PLZ / EU PAL: 120 x 80 x 170cm“)
  - Fußzeilen (z. B. „Anlieferung: …“)
  - Sammelüberschriften wie „PLZ“, „Empfänger“, „Bundesland“
  - Spalten rechts der Preise

  Land und Lademittel kommen aus dem Formular.
- **R6:** Passt die Tabelle nicht, erscheint eine Meldung statt eines Ergebnisses. Das gilt für:
  - Ziele in Zeilen mit mehreren Bezeichnungsspalten (09: Land + Code)
  - mehrere Preisbereiche
  - unterbrochene Preisspalten
  - keine passende Lademittelzeile
- Fehler aus der gemeinsamen Prüfung nennen die Zelle der Originaltabelle, z. B. „Zone 2, Zelle C2: „10-28, 70-75- 88-94“ ist keine eindeutige PLZ.“
- Die Klasse ermittelt nur Lage und Normalform. Bedeutung, Preise, Zeilenregel, Speicherform und Fehlerprüfung kommen unverändert aus `FreightMatrixLayoutImport`. Gespeichert wird über den vorhandenen `$prevalidated`-Weg von `FreightMatrixImportService::import()`. Vorschau, Angebotsmatrix, PDF und Kalkulation bleiben unverändert.

## Einbindung und Bestandsschutz

- `OfferFreightSaveService` (nur Angebotsimport, E5): Zuerst `FreightMatrixImportSelection::validate()` wie bisher. Nur wenn das Ergebnis nicht `ok` ist, kommt die Regel-Erkennung zum Zug.
  - Erkennt sie die Tabelle, wird dieses Ergebnis gespeichert.
  - Ist sie zuständig, scheitert aber, ersetzt ihre Meldung die alte („Tabellenkopf nicht erkannt“).
  - Ohne Preise bleibt die bisherige Meldung.
- Unverändert:
  - alle bisher erkannten Tabellen (135 von 135 Referenzfällen, Beispiele 03/05/07/08/10)
  - Einstellungsimport
  - „Mit KI erkennen“
  - Formular, Design, Texte
  - Berechtigungen, Mandantengrenzen
- Keine Migration, keine Route, keine Einstellung. Der Rückfallweg macht eine zusätzliche Abfrage (Lademittel nach Code, `LIMIT 1`).
- Gemessen (lokal, je Tabelle, Mittel aus 50 Läufen): Regel-Erkennung 0,2–0,8 ms bei 0,1–1,6 MB Spitze. Der bestehende Parser braucht 0,3–1,1 ms.

## Ergebnis an den 10 Beispielen

| Datei | Ergebnis |
|---|---|
| 01 | 6 PLZ-Zonen aus mehrzeiligen Kopfzellen, 20 Mengenzeilen „1–20 EUP“ |
| 02 | 7 Freitextzonen („Steiermark, südliches Burgenland“ … „Vorarlberg, Osttirol“). Mit Lademittel Europalette die Zeile „Euro Pal“, mit IBC die Zeile „Container“. Mit Palette erscheint eine Meldung. |
| 04 | gedreht: 5 Freitextzonen (Bundesländer), Staffeln „1 IBC / bis 3 IBC / bis 5 IBC / ab 6 IBC“ |
| 06 | Gewichtsmatrix „bis 50 kg“ … „bis 4000 kg“ (31 Zeilen), 6 Zonen. In der Quelle steht der Tippfehler „70-75- 88-94“: Mit „Zonenangaben: PLZ“ kommt eine Meldung mit Zelle C2. Ohne diese Auswahl gilt die bestehende Regel: Die Zonen werden als Freitext übernommen. |
| 09 | Meldung: „… Bitte die Tabelle vorbereiten: je Ziel eine Spalte …“ |
| 03, 05, 07, 08, 10 | wie bisher über die bestehenden Parser. 03/05/07 liefern auch mit der Regel-Erkennung dasselbe Ergebnis. |

## Prüfungen

- `tests/freight_matrix_rule_recognizer_test.php` prüft alle 10 Fälle mit Zonen, Bezeichnungen, PLZ-Zeilen, Preisen, Hinweisen und Fehlermeldungen. Dazu kommen Bestandsschutz, Gleichheit mit den Parsern bei 03/05/07, Lademittelzuordnung und unklare Eingaben.
  - Die Testtabellen liegen in `tests/fixtures/frachtmatrix_regel/` und sind anonymisiert: Alle 881 Beträge sind verfälscht, der Kundenname im Dateinamen entfällt.
  - Aufbau, Regionen und PLZ sind unverändert. Die Struktur wurde gegen die Originale verglichen.
- `tests/freight_matrix_rule_recognizer_storage_test.php` speichert über die isolierte MariaDB `-matrixdest` echt über `OfferFreightSaveService` („Matrix importieren“, ohne KI):
  - 01, 02, 04, 06 und zum Bestand 07: gespeicherte Preise, Zeilen, Zonen, PLZ-Bereiche des Zonenmodells, Preisbasis, Angebotsstand
  - andere Bausteine unverändert
  - 09 und die PLZ-Meldung bei 06 ohne Schreibzugriff, die Eingabe bleibt erhalten
- Beide Tests laufen auch gegen den Serverstand von `FreightMatrixLayoutImport.php`, also ohne das parallele Paket „frachtmatrix-mengen-lademittel“.
- Unverändert grün: `freight_matrix_import_reference_test.php` (135 Fälle), `freight_matrix_ai_layout_storage_test.php`, `composer check` und 101 weitere Fracht-Tests.
- Im ersten Lauf waren 39 weitere Fracht-Tests rot, im unveränderten Ausgangsstand genauso. Nach dem Start der Testinstanzen `-matrix-block`/`-pallettoll` wurden 16 davon grün, darunter die Importtests über `OfferFreightSaveService`. Die übrigen 23 sind auch im Ausgangsstand rot: fehlende Migrationen im Testaufbau (z. B. 431), fehlende Instanzen `-bundle20261020`/`-parcel20261020` sowie PDF- und Ansichtstests ohne Bezug zum Importweg. `monolith_growth_guard_test.php` ist im Ausgangsstand rot (`styles.php`).

**Grenzen:**
- Nicht geprüft wurden Tabellen anderer Frachtführer außerhalb der 10 Beispiele und der Import im Zielsystem.
- Die Hinweise auf nicht importierte Zellen stehen im Ergebnis (`warnings`), werden nach „Matrix importieren“ aber nicht angezeigt. Eine Anzeige wäre eine Designänderung und ist nicht beauftragt.

## Betrieb und Sicherheit

- Laufzeitdateien: `app/Services/FreightMatrixRuleRecognizer.php` (neu) und `app/Services/OfferFreightSaveService.php`.
- NIS2 im betroffenen Umfang:
  - Keine externe Übermittlung (keine KI).
  - Die Eingabegrenzen von `FreightMatrixAiGrid` gelten (1 MB, 2.500 Zeilen, 250 Spalten).
  - Zellinhalte sind nur Daten.
  - Berechtigungs-, CSRF-, Mandanten- und Transaktionsprüfungen des Speicherwegs sind unverändert.
- Sicherung: `../WeConnect-Sicherungen/20261110-frachtmatrix-regel-erkennung/`. Rückweg: `OfferFreightSaveService.php` aus der Sicherung bereitstellen.
- Echte Beispieldateien: `_importbeispiele/` im Projektordner (Nutzerentscheidung). Nicht Teil des Pakets, nicht hochladen.

## Nach dem Upload prüfen

1. Im Angebot unter „Frachtdaten einfügen“ eine der Beispieldateien (z. B. 04) als Excel-Datei einlesen.
2. Preisbasis und Lademittel wählen, „Matrix importieren“.
3. Die Matrix prüfen. Nur in einem Testangebot, kein operatives Angebot überschreiben.
