# Frachttabelle erzeugen (Generator für leere Frachttabellen)

Nutzerauftrag 25.11.2026: Generator für leere Frachttabellen in WeConnect. Die Datei wird an Frachtführer gegeben,
ausgefüllt zurückgeschickt und über den bestehenden Frachtmatrix-Import im Angebot eingelesen.

## Entscheidungen (Nutzer, 25.11.2026)

| Punkt | Entscheidung |
| --- | --- |
| Ort | In WeConnect erzeugen, Download als Excel (.xlsx). Eigene Seite im Menü **Preisanfragen → Frachttabelle erzeugen** (`/system/offers/price-requests/freight-table`). |
| Mandanten | Alle Mandanten (gemeinsamer Code, Lademittel global, Vorlagen je Mandant). |
| Parameter | Preisart (FP/VP/PP/GW), Lademittel, Gewicht von/bis, Höhe; Anzahl Zonen (1–30); Zonenangaben PLZ/Freitext/keine; Zeilen Zonenangaben (1–10); Anzahl Zeilen (1–50); GW/PP: erste Gewichtsstufe und Schrittweite („bis N kg“), bei GW optional Schlusszeile „je weitere 100 kg“; FP/VP: Startmenge, Schrittweite, Zeilenform „x“ oder „bis x“, optional Schlusszeile „ab“; optional Hinweisspalte. |
| Notiz | Editor.js mit Variablenauswahl, Variablen nur Benutzer (`{user.name}`, `{user.email}` des erzeugenden Benutzers). In Excel als einfacher Text. |
| Speichern | Benannte Vorlagen je Mandant (Einstellungen + Notiz), für alle Benutzer des Mandanten ladbar; gleicher Name aktualisiert. |
| Excel-Aufbau | Angabenblock über der Tabelle: A1 Kennung „WeConnect-Frachttabelle“, darunter Preisart, Lademittel, Gewicht von/bis, Höhe, Notiz; Tabelle ab Zeile 8. |
| Zellsperre | Blattschutz **ohne Kennwort**; bearbeitbar (gelb) nur Preiszellen, Zonenangaben, Hinweisspalte. |
| Import | Beim Einlesen der ausgefüllten Datei belegt der Import Preisart, Lademittel, Gewicht von/bis und Höhe vor (ändert die Entscheidung vom 10.11.2026, dass Excel-Inhalte nicht übernommen werden – nur für Generator-Dateien). |
| Rechte | Nutzen: `offers.view` + Mandantenaktion `price_requests.view` (wie die Preisanfragen-Liste); Vorlagen speichern/löschen zusätzlich `offers.edit`; Sysadmin immer. |
| Design | Seitenaufbau und Excel-Aufbau vom Nutzer freigegeben (25.11.2026). |

Zurückgestellt: die zuvor begonnene „Excel-Verknüpfung der Lademittelliste“ (Power Query mit Token) – laut Nutzer
nicht mehr notwendig. Nichts davon ist im Projektordner.

## Umsetzung

- `App\Services\FreightTableGeneratorService` – Eingabeprüfung, Grenzen, Zeilenbezeichnungen, Angabenblock.
  Kombinationen, die der bestehende Import nicht vollständig übernimmt, werden am Feld gemeldet statt erzeugt:
  „bis x“ bzw. Schlusszeile „ab“ ohne Zonenangaben (Import: „Mengenstaffeln benötigt PLZ- oder Freitextzonen“) und
  Hinweisspalte bei GW/PP ohne Zonenangaben (Import-Rückfallweg übernimmt keine Hinweisspalte). **Zur Bestätigung durch den Nutzer offen.**
- `App\Services\FreightTableXlsxWriter` – eigene .xlsx (ZipArchive, keine neue Bibliothek), Blattschutz ohne Kennwort,
  gelbe freie Zellen, Zonenangaben im Textformat (führende Nullen bleiben), Preise im Zahlenformat, fixierter Kopf.
- `App\Services\FreightTableHeaderBlock` – erkennt die Kennung, liefert die Vorbelegungswerte und entfernt den Block vor
  dem Parsen; leert dabei nur die Beschriftung „PLZ“/„Region“ der Zonenangaben-Zeilen in Spalte A (die Parser erwarten
  dort eine leere Zelle). Eingebaut an der einzigen Lesestelle von `excel_matrix_data` in `OfferFreightSaveService`
  („Matrix importieren“) und vor der Erkennung in `FreightMatrixAiImportController` („Mit KI erkennen“). Texte ohne
  Kennung bleiben unverändert.
- `public/assets/admin/freight-matrix-ai-import.js` – beim Einlesen einer Generator-Datei werden die Formularfelder
  vorbelegt; Hinweis in der Statuszeile („Angaben aus der Frachttabelle übernommen … – bitte prüfen“). Der Angabenblock
  bleibt im Tabellenfeld sichtbar und wird serverseitig entfernt (eine Auswertung für beide Importwege).
- `App\Services\FreightTableTemplateStore`, Migration `543_freight_table_templates.sql` – Vorlagen je Mandant
  (Mandant = aktueller Arbeitsmandant aus `TenantPriceRequestAccess`, bisheriger Weg = Bestandsmandant).
- `FreightTableGeneratorController`, View `offers/freight-table-generator.php`, Assets `freight-table-generator.{js,css}`
  (Inhalts-Hash als Version). Live-Vorschau über `…/freight-table/preview` mit derselben Prüfung wie die Datei.
- Routen in `app/Http/routes.php` (alle `tenantReady`), Menüeintrag in `NavigationCatalog` (Gruppe „Preisanfragen“).
- Audit: `freight_table.generated` je erzeugter Datei; Vorlagenänderungen über das zentrale Änderungsprotokoll.

## Prüfungen (lokal)

- `tests/freight_table_generator_test.php`: Eingabeprüfung/Grenzen; **72 Rundlauffälle** (alle Preisarten × PLZ/Freitext/
  keine × 1/3 Zeilen Zonenangaben × mit/ohne Hinweis/Schlusszeile × 2 Lademittel) durch den echten Importweg;
  Vorbelegungswerte; Text ohne Kennung unverändert; Blattschutz/gesperrte und freie Zellen. Grün.
- `tests/freight_table_templates_mariadb_test.php` (isolierte MariaDB 10.11, AuditedPDO, native Prepares, Produktions-sql_mode):
  Migration 543 zweimal, IDs, Aktualisieren unter gleichem Namen, Mandantentrennung Lesen/Löschen, Fremdschlüssel,
  Änderungsprotokoll. Grün (eigene Instanz, Socket über `WC_TEST_MARIADB_RUNTIME`).
- `tests/freight_table_generator_browser_test.cjs` (Chromium, 1280 und 390 px): Feldgruppen je Preisart, Live-Vorschau,
  fluchtende Feldpaare, kein waagrechtes Scrollen, Pflichtfeldfehler (rot, Meldung am Feld, Fokus, Entfernen nach Korrektur),
  geladene Vorlage, ohne `offers.edit`; Download über „Excel erzeugen“, Zellen wie in Excel ausgefüllt, Einlesen in der
  echten Import-Ansicht (`offers/freight.php`) mit Vorbelegung und Importweg (5 Zonen, 2 Zeilen Zonenangaben,
  „je weitere 100 kg“, Hinweis). Grün. Bildschirmfotos visuell geprüft.
- Excel (Microsoft Excel für Mac, lokal): erzeugte Datei öffnet ohne Reparatur; Blattschutz aktiv; B9/B12/J12 frei, A12 gesperrt; Notiz mehrzeilig.
- Regression: siehe Upload-Manifest.

Nicht geprüft: Excel unter Windows; Darstellung im Zielsystem nach Upload; Seitenaufruf mit echter Datenbank und
Anmeldung (lokal nur isolierte Testseite mit echter View und Seitenkopf).

## Paket 2 (26.11.2026): „ab“ in jeder Zeile, „je Lademittel“, Zeilenliste

Entscheidungen (Nutzer, 25./26.11.2026): Ab-Preise als Lademittelpreise kennzeichnen (Haken je „ab“-Zeile, in Excel
„ab N X je X“); „ab“/„bis“ in jeder Zeile, „ab N“ gilt bis zur nächsten Zeile; Eingabe als Zeilenliste mit Vorbelegung
(Gestaltung freigegeben); Excel Spalte A bei Mengen (FP/VP) bearbeitbar, bei Gewicht (GW/PP) gesperrt; VP: enthält die
Tabelle „je“, gilt nur das, sonst weiter E15; „Nach Bezeichnung sortieren“ nach Menge; KI-Weg wertet „je“ aus; alle Mandanten.

Fakten (Code, 26.11.2026): Keine Stelle berechnet aus der Matrix einen Preis für eine Menge; ab/bis/je stehen nur in der
Zeilenbezeichnung (`offer_freight_tariff_lines.from_text`), PDF und Mandanten-PDF übernehmen sie unverändert.

Umsetzung:
- `FreightMatrixRowRule` (Zusatz „je …“, Feld `per_unit`), `FreightMatrixPalletTierParser` und
  `FreightMatrixLayoutImport::tierRows` („ab“ nicht mehr nur am Ende; ausdrückliche Kennzeichnung), Info-Text
  „Sendungspreis ab der angegebenen Menge“ für VP-„ab“ ohne „je“ in Tabellen mit „je“.
- `FreightMatrixTierUnit::apply`: erhält „je …“ beim Ersetzen der Quellschreibweise durch das Katalog-Lademittel.
  **Bestehender Fehler behoben:** Bisher wurde „ab 6 IBC je IBC“ (E15) bei Lademitteln außer „Pal.“ als „ab 6 IBC“ gespeichert.
- KI-Zuordnungsweg (`FreightMatrixAiValidation`, `FreightMatrixAiDraft::recordWrite`): „je“ aus der Quellbeschriftung in
  Vorschau und gespeicherter Kennzeichnung; KI-Layoutweg über `FreightMatrixLayoutImport`.
- `FreightMatrixCatalogService::rowSortToken/compareRows`: Sortierung nach Menge; Gewichtszeilen dadurch ebenfalls
  numerisch („bis 200 kg“ vor „bis 1000 kg“, bisher Textsortierung).
- Generator: Zeilenliste `quantity_rows` (Form x/ab/bis, Menge, „je“ nur bei „ab“; „Liste neu erzeugen“ mit Rückfrage,
  Zeile hinzufügen/entfernen, mobil Karten), Prüfung am Feld (aufsteigend, 1–50 Zeilen, ab/bis nur mit Zonenangaben);
  ältere Eingaben (einheitliche Form/Schlusszeile) werden weiter verstanden. Excel: Spalte A bei FP/VP gelb/bearbeitbar.

Prüfungen (lokal): `freight_matrix_tiers_anywhere_test.php` (neu; Parser und Regelweg, E15 ohne „je“, Ablehnungen,
Speichern, Sortierung – scheitert am Ausgangsstand, grün mit Paket), `freight_matrix_ai_storage_test.php` um „je“ ergänzt
(MariaDB; scheitert am Ausgangsstand, grün mit Paket), `freight_table_generator_test.php` (Zeilenliste, Rundlauf 8 Listenfälle),
`freight_table_generator_browser_test.cjs` (Zeilenliste bedienen, FP-Datei mit ab/je über den Import, Desktop/Mobil),
`freight_matrix_ibc_tiers_test.php` an die neue Regel angepasst (2 bisher ungültige Fälle jetzt gültig, Bezeichnungen geprüft).
Regression 87 Tests: keine Abweichung außer den beabsichtigten; Speichertests mit Instanzen matrix-block/matrixdest in beiden
Ständen grün; `offer_save_dock_pdf_browser_test.js` wackelt in beiden Ständen (unabhängig). Monolith-Wächter: dieselben 12 Altbefunde.
Nicht geprüft: Zielsystem, Excel unter Windows, KI-Erkennung mit echtem Modellaufruf.

Upload: `_manual/frachttabelle-staffeln-upload.json` (keine Migration).

## Upload und Aktivierung

Siehe `_manual/frachttabelle-generator-upload.json`. Migration 543 einzeln ausführen (Inhalt der Datei), nicht `migrate`.
Ohne Migration funktioniert das Erzeugen; Vorlagen zeigen dann den Hinweis auf die fehlende Migration.
