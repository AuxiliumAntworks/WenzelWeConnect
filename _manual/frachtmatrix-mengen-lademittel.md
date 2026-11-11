# Frachtmatrix-Import: „x Lademittel“ in Staffeln, Lademittel aus dem Formular, Zonentexte, PLZ-Bereich

Stand 10.11.2026: lokal geprüft und im Projektordner bereitgestellt. Nicht hochgeladen und nicht produktiv abgenommen.
Konzept: `_docs/frachtmatrix-import-vereinheitlichung-konzept.md`, Entscheidungen E12–E15.

## Anlass und Nutzerentscheidungen (10.11.2026)

Der Nutzer hat zwei Beispieltabellen geliefert. Aufbau: Zeile 1 „Zone 1 … Zone 8“, Zeilen 2–3 Zonentexte bzw. PLZ, ab Zeile 4 Preise, Spalte A die Menge.

- **Tabelle 1** hat die Zeilen „1 FP … 10 FP“ und danach „bis 15 FP … bis 34 FP“. Bisher hat „Matrix importieren“ die Zeilen „2 FP“ bis „10 FP“ abgelehnt: Ohne „bis“ war nur die Menge 1 zulässig. Der KI-Weg hat sie ebenfalls abgelehnt.
- **Tabelle 2** ist eine Gewichtsstaffel „bis 50/100/150 kg“. Sie wurde schon bisher erkannt, die zweizeiligen Zonentexte aber je nach Preisbasis mit „ / “ oder „, “ verbunden.

Entschieden:

1. **Zeilenformen:** Es gibt nur „x Lademittel“, „bis x Lademittel“ und „ab x Lademittel“. „x Lademittel“ ist auch in Staffeltabellen für jede Menge zulässig, gemeint ist genau diese Menge. Es wird nichts umgeschrieben und kein neuer Text erfunden. „bis 15 FP“ nach „10 FP“ bedeutet 11–15 FP, also die bestehende „bis“-Regel.
2. **Preisbedeutung aus dem Formular (Preisbasis):** Preise bleiben unverändert. Bei „Sendungspreise“ wird der Preis einer „x Lademittel“-Zeile nicht mit x multipliziert.
3. **Lademittel aus dem Formular:** Hat die Matrix ein Lademittel, wird die Einheit in der Tabelle (z. B. „FP“) nicht ausgewertet. Die Zeilen erhalten das Lademittel der Matrix, z. B. „2 IBC“.
4. Mehrzeilige Zonentexte werden einheitlich mit „, “ verbunden. Es gibt keine Option „PLZ, sonst Freitext je Zone“.
5. „10..-12..“ ist der PLZ-Bereich 10–12.

## Änderung (fünf Laufzeitdateien, keine Migration, keine Oberfläche)

| Datei | Änderung |
|---|---|
| `app/Services/FreightMatrixPalletTierParser.php` | „Matrix importieren“ mit Palettenpreisen oder Sendungspreisen: „x Lademittel“ mit x > 1 wird als Menge angenommen. Pallet count = x, Preis unverändert, Info-Text leer wie bei Mengenzeilen ohne Staffel. Die Reihenfolge muss weiter aufsteigend sein, „ab“ und Komplett stehen nur am Ende. |
| `app/Services/FreightMatrixLayoutImport.php` | Gleiche Regel im KI-Weg „Mit KI erkennen“ (neuer Importablauf). Er liefert für Tabelle 1 dasselbe Ergebnis wie der direkte Import. |
| `app/Services/FreightMatrixTierUnit.php` | Matrix mit Lademittel: Die Tabelleneinheit wird ignoriert, die Zeilen erhalten das Lademittel der Matrix. Bisher wurde eine abweichende Einheit abgewiesen („… passt nicht zum Lademittel der Matrix“). Unverändert bleiben eine Matrix **ohne** Lademittel (übernimmt die erkannte Einheit) und eine Matrix **„Sonderformat“** (behält die Tabellenbezeichnung, z. B. „Kanister“). |
| `app/Services/FreightMatrixWeightParser.php` | Gewichtsimport mit Textzonen: Folgezeilen werden mit „, “ statt „ / “ verbunden. „Rest“ wird wie bisher mit Leerzeichen angehängt. |
| `app/Services/ZoneModelService.php` | Gemeinsame PLZ-Lesung: Punkte nach einer PLZ-Angabe („10..“) stehen dem Bindestrich nicht mehr im Weg. „10..-12..“ ergibt 10–12 statt bisher „10“ und „12“. „80..“, „80xx“, „8000-8999“, „4.,5.“ und „10..,12..“ ergeben unverändert dasselbe. |

**Nicht geändert:** die Bedeutung gespeicherter Zeilenbezeichnungen (`FreightMatrixShipmentTierService::definition()`), damit bestehende Angebotszeilen wie „2 Pal.“ nicht neu interpretiert werden. Ebenfalls unverändert sind Formular, Beschriftungen, PDF, Routen und Berechtigungen. Der bisherige KI-Weg (`FreightMatrixAiValidation`, nur bei ausgeschaltetem Schalter „Neuen Importablauf verwenden“) ist nicht angepasst. Bereits importierte Matrizen und Angebote bleiben unverändert.

**Wirkung auf bestehende Abläufe:**
- Tabellen, die bisher mit „Erwartet wird eine Mengenstaffel …“ abgewiesen wurden, sind jetzt importfähig.
- Gewichtsmatrizen mit mehrzeiligen Textzonen erhalten bei einem neuen Import Zonennamen mit „, “.
- Ein Import in eine Matrix mit Lademittel bricht bei abweichender Tabelleneinheit nicht mehr ab.
- Die PLZ-Regel wirkt überall, wo `parsePostalCodeCell()` gelesen wird, auch im Zonenmodell- und Einstellungsimport.

## Prüfungen (lokal, isolierte Arbeitskopie `/private/tmp/weconnect-fm-tiers-20261110`)

- Neuer Test `tests/freight_matrix_user_tables_20261110_test.php` mit 92 Prüfungen: Nutzertabelle 1 mit „Palettenpreise“ und „Sendungspreise“ (Bezeichnungen, Mengen, unveränderte Preise, Info-Texte, Wiederholung, unzulässige Reihenfolgen), KI-Weg gleich dem direkten Import, Tabelle 2 mit „Gewichtsabhängige Frachtmatrix“ und „Paketpreise“, PLZ-Schreibweisen. Im unveränderten Stand rot (8 Fehler), danach grün.
- Testdateien `tests/fixtures/freight_matrix_user_fp_tiers_20261110.tsv` und `…_user_kg_text_20261110.tsv`: Werte aus den Screenshots. Zusammengeführte Zellen sind wie in Excel nur in der linken oberen Zelle eingetragen.
- Angepasste Bestandstests mit bewusster Verhaltensänderung:
  - `freight_matrix_pallet_tiers_test.php` und `freight_matrix_ibc_tiers_test.php`: „3 Pal.“ bzw. „3 IBC“ statt „bis 3“ ist jetzt gültig, mit Positivprüfung.
  - `freight_matrix_weight_regions_test.php`: „, “.
  - `freight_matrix_ibc_tiers_storage_test.php` (MariaDB): Die Tabelleneinheit wird ignoriert, einschließlich „3 FP“ in einer IBC-Matrix. Eine „x Lademittel“-Zeile mit Sendungspreis wird unverändert gespeichert. Beides in zurückgerollter Transaktion.
  - `freight_matrix_layout_import_test.php`: vier Fälle mit den Nutzertabellen.
  - Referenz `tests/fixtures/freight_matrix_import_reference.json` neu geschrieben: einzige Änderung an bestehenden Fällen ist `freight_matrix_weight_regions.tsv|GW` mit „, “, dazu 10 neue Fälle der Nutzertabellen.
- Regressionsvergleich vorher/nachher über 161 Fracht-, Zonen- und Mandanten-PDF-Tests einschließlich `monolith_growth_guard_test.php` und `database_schema_request_cache_test.php`, mit den MariaDB-Testinstanzen `matrix-block`, `matrixdest`, `pallettoll`, `bundle20261020` und `parcel20261020`: Dieselben 25 Tests sind schon im unveränderten Stand rot, es gibt keine neue Abweichung. Ursachen der vorbestehenden Fehler sind unter anderem fehlende Migration 431 im Testaufbau (`freight_matrix_pallet_tiers_storage_test`, `offer_freight_pallet_tiers_test`), `styles.php` im Monolith-Wächter und fehlende Testinstanzen.
- `node tests/freight_matrix_xlsx_reader_browser_test.cjs`: 29 Arbeitsmappen, darunter beide Nutzertabellen als echte `.xlsx`, werden zellgenau gelesen, 145 von 145 Parserfällen wie die Referenz. `freight_matrix_xlsx_import_browser_test.cjs` ist grün.
- `composer check` und `php -l` aller geänderten Dateien sind grün.

**Nicht geprüft oder offen:**
- Kein Import über die echte Frachtseite mit Speichern im Browser. Die Speicherung ist über den MariaDB-Speichertest abgesichert.
- Keine PDF-Sichtprüfung: Das PDF ist nicht geändert, die Zeilen erscheinen mit ihrer Bezeichnung wie „1 Pal.“.
- Kein Zielsystem.
- Zusammengeführte Zellen als echte Excel-Zusammenführung (`mergeCells`) sind nicht eigens getestet. Der Excel-Leser gibt wie Excel nur die linke obere Zelle aus.
- Steht ein Zonentext mit Zeilenumbruch in **einer** Zelle („Steiermark⏎Süd-Burgenland“), wird er wie bisher mit Leerzeichen verbunden (gemeinsame Zellbereinigung), nicht mit „, “.
- Die Punkt-Schreibweise („80..“, „10..-12..“) wird in Staffeltabellen („Matrix importieren“) weiterhin als Text gelesen, nicht als PLZ. Im KI-Weg mit „Zonenangaben: PLZ“ wird sie als „keine eindeutige PLZ“ abgewiesen. Beides war schon so. Eine Erweiterung ist offen, siehe Übergabe.

## Betrieb, Sicherheit, Performance

Keine Migration, keine Einstellung, keine neue Abhängigkeit, keine Route, keine Oberfläche. Mehraufwand: je Tabellenzeile eine zusätzliche Bedingung bzw. ein geänderter regulärer Ausdruck, keine zusätzliche Datenbankabfrage. Die Lademittelauflösung liest den Lademittelkatalog wie bisher einmal je Import.

NIS2 im betroffenen Umfang: Zugriffsschutz, Mandantentrennung, CSRF, Prüfung der Preise und Zonentexte (Länge, unzulässige Zeichen) sowie atomare Speicherung bleiben unverändert. Ohne Lademittel-Abweichungsfehler übernimmt der Import das Lademittel der Matrix. Die Matrix-Zuordnung bleibt wie bisher in der Transaktion. Keine Konformitätsaussage.

## Upload und Rückweg

- Hochzuladen: die fünf Dateien aus `frachtmatrix-mengen-lademittel-upload.json`. Tests und Dokumentation werden auf dem Server nicht benötigt.
- Unabhängig vom noch nicht hochgeladenen Paket `frachtmatrix-excel-datei`, keine gemeinsamen Laufzeitdateien. Beide Pakete zusammen sind lokal geprüft (Excel-Browsertests grün).
- Nach dem Upload Ihre Tabelle 1 im Angebot mit „Palettenpreise“ und „Matrix importieren“ einfügen. Zu prüfen: kein Fehler, Zeilen „1 … 10“ und „bis 15 … bis 34“ mit dem gewählten Lademittel, Preise wie in der Tabelle. Dafür kein operatives Angebot verwenden.
- Sicherung: `../WeConnect-Sicherungen/20261110-frachtmatrix-mengen-lademittel/`. Projekt- und Serverstand der fünf Dateien sind per Hashvergleich identisch, mit SHA-256-Liste und Rücksicherungsanleitung. Rückweg: die fünf Dateien zurückkopieren und hochladen, keine Datenbankrücksicherung.
