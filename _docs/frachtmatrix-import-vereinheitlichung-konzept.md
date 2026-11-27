# Frachtmatrix-Import vereinheitlichen – Konzept

Stand: 09.11.2026 · Status: **Konzept, nicht umgesetzt** · Nutzerauftrag 09.11.2026: bessere Erkennung importierter Frachtmatrizen durch Standardisierung.

## 1. Ausgangslage (lokaler Code, Stand 09.11.2026)

- Erkennung und Prüfung stecken in rund zwölf Parserklassen (`app/Services/FreightMatrix*Parser.php`, `FreightMatrixPalletToll`). `FreightMatrixImportSelection::validate()` probiert sie in fester Reihenfolge, der erste Treffer gewinnt. Die Formate werden an exakten Schreibweisen erkannt („Maut Inl.“, „Preise pro Europalette“, „bis N Pal.“, „EWP – N kg“ …). Preis-, PLZ-, Zonen- und Hinweisprüfung sind in jeder Klasse fast gleich wiederholt.
- Der KI-Weg (`FreightMatrixAiService`) liefert bereits eine Strukturbeschreibung mit Zellverweisen (`FreightMatrixAiSchema`) und keine abgeschriebenen Werte. `FreightMatrixAiValidation::canonical()` setzt daraus aber wieder einen Tabellentext zusammen und schickt ihn durch die Regex-Erkennung. Was die KI erkennt, lässt sich deshalb nur speichern, wenn es in eines der vorhandenen Textformate passt.
- Freitext oder PLZ: Ist auch nur eine Zonenangabe keine eindeutige PLZ, wird die ganze Tabelle als Freitext übernommen und die PLZ-Zeilen werden verworfen (`FreightMatrixZoneText`, Regel vom 09.11.2026).
- Angebotsimport (`OfferFreightSaveService` → `FreightMatrixImportSelection` → `FreightMatrixImportService::createTariffSet()/import()`) und zentrale Matrixpflege in den Einstellungen nutzen dieselben Klassen.

## 2. Nutzerentscheidungen (09.11.2026)

| # | Entscheidung |
|---|---|
| E1 | Die **Preisbasis** wählt der Benutzer wie bisher (Palettenpreise FP, Sendungspreise VP, Paketpreise PP, gewichtsabhängig GW). |
| E2 | **Kein Feld „Staffelart“.** Zeilenbezeichnung und Preisbasis legen die Bedeutung eindeutig fest (Abschnitt 3.2). |
| E3 | **LDM ist ein normales Lademittel**, auch mit `bis`/`ab` und Dezimalzahlen. Die bisherige LDM-Sonderbehandlung entfällt. Die Regel „ist kein Lademittel“ vom 09.11.2026 gilt danach nur noch für kg, t, m, cbm und Währungen. |
| E4 | Neues Pflichtfeld **„Zonenangaben“** mit den Werten **PLZ**, **Freitext** und **keine Zonenangaben**, ohne Vorbelegung („Bitte auswählen“). |
| E5 | Umfang: nur der **Import im Angebot** (`/system/offers/freight`). Der Import in den Einstellungen bleibt unverändert. |
| E6 | **KI zuerst:** Im Angebotsimport ermittelt die KI die Lage (welche Zellen Zonenköpfe, Zonenangaben, Zeilenbezeichnungen und Preise sind). Die Bedeutung kommt aus dem Formular und der Zeilenregel in PHP. Es wird **keine** neue Regel-Lageerkennung gebaut. |
| E7 | **Bedienung unverändert:** „Mit KI erkennen“ und „Matrix importieren“ bleiben. Der neue Ablauf wirkt nur hinter „Mit KI erkennen“. „Matrix importieren“ nutzt weiter die bestehenden Parser. |
| E9 | Die neue Standardanweisung für die Lageerkennung ist **in den KI-Einstellungen bearbeitbar**, als eigenes Feld neben der bisherigen Anweisung (Nutzerentscheidung 09.11.2026). Gestaltung und Editor werden vor der Umsetzung freigegeben. |
| E10 | Freigabe 09.11.2026: Feld „Anweisung Lageerkennung (neuer Importablauf)“ als Akkordeon in der Karte „Frachtmatrizenimport“ der KI-Einstellungen, versioniert mit der bisherigen Anweisung. **Reiner Text ohne Editor und ohne Variablenauswahl** (bewusste Ausnahme von der Textarea-Regel: die Anweisung geht als Klartext an die KI). Der Testschalter „Neuen Importablauf verwenden“ liegt in den KI-Einstellungen dieser Karte. |
| E11 | Der Schalter „Neuen Importablauf verwenden“ gilt für **alle Benutzer** (Nutzerentscheidung 09.11.2026). |
| E8 | **Mehrere Abschnitte in einer Tabelle** (z. B. Paketpreise und Palettenpreise mit gemeinsamen Zonenköpfen): Der Benutzer importiert jeden Abschnitt einzeln. Die gewählte Preisbasis bestimmt den Abschnitt (PP → Abschnitt mit kg-Staffeln je Paket, FP/VP → Abschnitt mit Lademittelstaffeln). Die Zonenköpfe gelten für alle Abschnitte. Andere Abschnitte werden ignoriert und in der Vorschau als „nicht importiert“ genannt. Passt kein Abschnitt oder passen mehrere eindeutig zur Preisbasis, gibt es eine Fehlermeldung statt einer Auswahl durch die KI. |
| E12 | **Zeilenbezeichnungen nur „x Lademittel“, „bis x Lademittel“, „ab x Lademittel“** (Nutzerentscheidung 10.11.2026). „x Lademittel“ ist auch in Staffeltabellen für jede Menge zulässig (genau diese Menge, z. B. „2 FP“ … „10 FP“ vor „bis 15 FP“) – in „Matrix importieren“ und im KI-Weg. Nichts wird umgeschrieben, keine neuen Texte (Info-Text leer wie bei Mengenzeilen ohne Staffel). „bis 15 FP“ nach „10 FP“ bedeutet 11–15 FP. |
| E13 | **Preisbedeutung und Lademittel aus dem Formular** (10.11.2026): Preise bleiben gemäß Preisbasis unverändert (Sendungspreis einer „x Lademittel“-Zeile wird nicht mit x multipliziert). Hat die Matrix ein Lademittel, wird die Einheit in der Tabelle („FP“) nicht ausgewertet; die Zeilen erhalten das Lademittel der Matrix. Eine Matrix „Sonderformat“ oder ohne Lademittel behält das bisherige Verhalten. |
| E14 | **Mehrzeilige Zonentexte einheitlich mit „, “** verbinden, auch im Gewichtsimport von „Matrix importieren“ (bisher „ / “; 10.11.2026). Der bisherige KI-Weg (`FreightMatrixAiValidation`, nur bei ausgeschaltetem neuen Importablauf) ist nicht angepasst. Bereits importierte Zonennamen bleiben unverändert. Keine Option „PLZ, sonst Freitext je Zone“. |
| E15 | **„10..-12..“ ist der PLZ-Bereich 10–12** (10.11.2026; gemeinsame PLZ-Lesung `ZoneModelService::parsePostalCodeCell`). |
| E16 | **Punkte als PLZ-Platzhalter** (10.11.2026): „80..“, „10..-12..“ sind PLZ – in „Matrix importieren“ und im KI-Weg (`FreightMatrixZoneText::isPostal`, Staffel-PLZ-Zeile). Eine Zonenzeile mit Text bleibt insgesamt Freitext (keine gemischte Option). |
| E17 | **Zeilenumbruch in einer Zelle** wird in Zonentexten wie eine eigene Zeile mit „, “ verbunden (10.11.2026, `FreightMatrixZoneText::label`); kein doppeltes Komma, wenn die Zeile schon mit „,“, „;“ oder „/“ endet. |

## 3. Zielbild

```
„Mit KI erkennen“                                   „Matrix importieren“
Quelle (Text / Screenshot)                          Text / Datei
   │  Screenshot: KI schreibt nur ab (unverändert)     │
   ▼                                                   ▼
Zellraster (Zeile, Spalte, Text)                    bestehende Parser (unverändert)
   │                                                   │
KI-Lageerkennung (verkleinertes Schema,                │
Formularangaben als Kontext, nur Zellverweise)         │
   ▼                                                   │
Gemeinsame Prüfung in PHP: Zeilen- und Zonenregel,     │
Preise, Lademittel, Hinweise                           │
   ▼                                                   ▼
Importergebnis → bestehende Vorschau und Speicherung (FreightMatrixImportService)
```

### 3.1 Formularangaben (Bedeutung kommt vom Benutzer)

Die vorhandenen Felder bleiben: Frachtart, Preisbasis, Absenderland, Absender-PLZ, Absenderort, Lademittel, Stapelbar, Bestimmungsland, Tabellentext.
Neu ist nur das Feld **Zonenangaben** (E4). Was die Tabelle über Land oder Lademittel aussagt, wird wie bisher nicht übernommen, sondern nur abgeglichen.

### 3.2 Gemeinsame Zeilenregel

| Bezeichnung | Bedeutung |
|---|---|
| `N [Einheit]` | Menge |
| `bis N [Einheit]` | Obergrenze |
| `ab N [Einheit]` | ab Menge |
| `Komplett` / `Komplettladung` | Komplettladung |
| `je weitere 100 kg` | Zuschlag je weitere 100 kg (nur GW) |

- Einheit = Lademittel aus dem Katalog (`freight_pallet_types`, einschließlich LDM mit Dezimalzahl, E3) oder `kg` (nur bei PP/GW).
- Ohne Einheit gilt bei PP/GW `kg`, sonst das im Formular gewählte Lademittel.
- Eine Einheit, die nicht im Katalog steht oder nicht zum gewählten Lademittel passt, ist ein Fehler. Das ist der bestehende Abgleich in `FreightMatrixTierUnit`.
- Preise werden unverändert übernommen. Seit dem 14.10.2026 teilt kein Importformat mehr (siehe `_manual/CHANGELOG.md`, „Sendungspreise unverändert“).

### 3.3 Gemeinsame Zonenregel (E4)

| Auswahl | Verhalten |
|---|---|
| PLZ | Jede Angabe unter den Zonen muss eine eindeutige PLZ sein (Definition `FreightMatrixZoneText::isPostal`). Eine unklare Angabe ist ein Fehler mit Zeile und Spalte, es gibt keine Umwandlung in Freitext. Ist keine PLZ-Zeile vorhanden, ist das ebenfalls ein Fehler. |
| Freitext | Die Angaben werden unverändert als Zonenbezeichnung übernommen, mehrere Zeilen werden mit Komma verbunden. Es gibt keine PLZ-Zuordnung. |
| keine Zonenangaben | Unter den Zonen darf nichts stehen, z. B. bei einer unbenannten Einzelzone oder bei „komplett Österreich“. Formate mit Orten oder Ländern **als Zeilen** (Ortsmatrix mit Zielen wie „CH-6030“ je Zeile und Mengen in den Spalten, Paket-Ländermatrix) laufen ebenfalls unter dieser Auswahl. |

### 3.4 Lageerkennung durch die KI (E6)

- **Kontext an die KI:** Preisbasis, Lademittel, Land und Zonenangaben aus dem Formular. Heute werden schon `selected_price_basis` und `selected_matrix` übergeben, neu kommt die Zonenangabe dazu.
- **Verkleinertes Antwortschema:** `table_range`, Zellverweise für Zonenköpfe, Zonenangaben, Zeilenbezeichnungen, Preise und optional die Spalten „Hinweis“/„Info“. Die Felder für die Bedeutung (`matrix_type`, `source_price_meaning`, Art der Zonen, Staffelart) entfallen. PHP leitet die Bedeutung aus dem Formular und aus dem Text der Zeilenbezeichnung ab (3.2, 3.3).
- **Unverändert:** Die KI liefert nur Zellverweise, keine Werte. Es gibt eine Korrekturrunde, Zelltexte sind Daten und keine Anweisungen, PHP prüft Quellbezug, Vollständigkeit und Preise. Die Fracht-/Mautmatrix wird weiter ohne KI erkannt (`FreightMatrixPalletToll::recognized`).
- **Neu:** Die Strukturbeschreibung geht direkt in die gemeinsame Prüfung. Der Umweg über `canonical()`-Text und die Regex-Parser entfällt.
- **Ohne KI** (nicht aktiviert oder OpenAI nicht erreichbar): eine verständliche Meldung. „Matrix importieren“ bleibt mit den bestehenden Parsern nutzbar (E7).

## 4. Abgrenzung und Bestandsschutz

- Gespeicherte Matrizen, Angebotskopien, PDFs und Preise bleiben unverändert. Es gibt keine Datenmigration für Bestandsdaten.
- Der Einstellungsimport (E5) und „Matrix importieren“ im Angebot (E7) behalten die bisherigen Parser **unverändert**. Damit gibt es **zwei Erkennungswege**: KI mit gemeinsamer Prüfung hinter „Mit KI erkennen“, Regex-Parser für den Direktimport.
- Folge aus E3 und E7: Die Zeilenregel mit LDM als Lademittel gilt zunächst nur im KI-Weg. Ob die bestehenden Parser für den Direktimport angepasst werden (`NOT_A_UNIT`, Dezimalmengen), entscheidet der Nutzer gesondert (O5).
- Die Ergebnisstruktur (Schemas, `metadata`, Zeilenbeschriftungen) bleibt zu `FreightMatrixImportService` kompatibel, damit Speicherung, Vorschau und PDF unverändert bleiben.
- Neues Formularfeld: Gestaltung nach `_docs/grafik-und-designregeln.md`, im bestehenden `wc-form-grid` neben „Preisbasis“, Pflichtfeldfehler nach der globalen Regel. Die genaue Platzierung wird vor der Umsetzung mit Vorschau vorgelegt.

## 5. Umsetzung in Schritten

1. **Referenzen festhalten:** Für die 34 Beispieldateien in `tests/fixtures/` die heutigen Importergebnisse (Zeilen, Zonen, Preise, Beschriftungen) als erwartete Werte speichern.
2. **Gemeinsame Prüfung:** Zeilenregel (3.2, LDM als Lademittel nach E3) und Zonenregel (3.3) als eigene Klasse. Sie erzeugt das Importergebnis direkt aus Zellverweisen, ohne `canonical()`-Text. Tests mit festen KI-Antworten (die vorhandene Transport-Attrappe von `FreightMatrixAiService`), kein API-Aufruf.
3. **Verkleinertes KI-Schema und Anweisung** (3.4) mit Formularkontext. Die Standardanweisung `app/Resources/ai/freight-matrix-instructions.txt` wird angepasst. Gespeicherte eigene Anweisungen bleiben nach der vorhandenen Hash-Regel erhalten. Ob die Anpassung sie betrifft, wird bei der Umsetzung geprüft und gemeldet.
4. **Formularfeld „Zonenangaben“** im Angebot (Designvorlage zur Freigabe, Pflichtfeldfehler, Desktop und Mobil). Es geht als Kontext an die KI und wird beim Speichern erneut geprüft. Ob das Feld auch beim Direktimport ausgewertet wird, hängt von O5 ab.
5. **Messung:** Laufzeit, Trefferquote und Korrekturrunden mit altem und neuem Schema an den Beispieltabellen und an den Problemtabellen aus O2. Echte API-Aufrufe nur mit synthetischen bzw. vom Nutzer bereitgestellten Tabellen und nach Rückfrage wegen der Kosten.
6. **Umschalten:** Der neue KI-Ablauf ersetzt den bisherigen hinter „Mit KI erkennen“. Der alte Ablauf bleibt bis zur produktiven Abnahme abschaltbar als Rückweg.

**Stand 09.11.2026:**
- Schritt 1 und 2 umgesetzt und lokal geprüft (`_manual/frachtmatrix-gemeinsame-pruefung.md`), noch nicht eingebunden.
- Schritt 3 umgesetzt und lokal geprüft (`_manual/frachtmatrix-lageerkennung.md`): Antwortformat mit Zellkennungen, `extractLayout()`/`extractLayoutImage()`, Anweisungsfeld und Testschalter in den KI-Einstellungen. Noch nicht eingebunden (Schritt 6). Schalter gilt für alle Benutzer (E11).
- Schritt 4 umgesetzt und lokal geprüft (`_manual/frachtmatrix-zonenangaben.md`): Feld „Zonenangaben“ als Variante B (Drittel neben Bestimmungsland), nur bei eingeschaltetem Schalter, Pflicht nur für „Mit KI erkennen“. Texte und Sichtbarkeit bestätigt 09.11.2026.
- Die gemeinsame Prüfung deckt Zonen als Spalten ab: Mengen, Staffeln, LDM, Gewicht, Paket sowie Lademittel mit Gewichtsgrenze.
- Noch offen für den KI-Weg: Zielorte/Länder als Zeilen, Zonenblöcke, Bund-/Pakettarif. Diese laufen bis dahin über den bisherigen KI-Weg.

- Schritt 6 umgesetzt und lokal geprüft (`_manual/frachtmatrix-einbindung.md`). Offen: Schritt 5 (Messung mit echten KI-Aufrufen) und die Abnahme im Zielsystem.

**Schritt 6 – Arbeitsplan (Stand 09.11.2026, Befund aus dem Code):** Vorschau, Entwurf und Speichern des KI-Imports hängen heute am alten Antwortformat (`mapping.matrix_type`, `tiers`, `canonical`). Für den neuen Ablauf nötig:
1. `FreightMatrixAiImportController`: Zonenangabe übernehmen, bei eingeschaltetem Schalter `extractLayout()`/`extractLayoutImage()` aufrufen; Bestätigung ohne `canonical`.
2. `FreightMatrixAiDraft::assertForWrite()`/`recordWrite()`: Vertragsversion 3, beim Speichern die Lage mit `FreightMatrixLayoutImport` erneut prüfen und mit der Vorschau vergleichen.
3. `OfferFreightSaveService` und `FreightMatrixImportService::import()`: geprüftes Importergebnis direkt übernehmen statt Tabellentext erneut zu parsen (optionaler Parameter, bisheriger Weg unverändert).
4. `offers/freight-ai-preview.php` und `FreightMatrixAiPricePreview`: gleiche Darstellung aus dem neuen Ergebnis (Zonenbezeichnungen aus PLZ/Freitext, Staffeln aus den Zeilen), ohne Designänderung.
5. Integrationstest des Speicherns gegen die isolierte MariaDB, Browserprüfung der Vorschau.

Jeder Schritt ist ein eigenes Paket mit Upload-Manifest. Keine Migration erwartet. Falls das Feld „Zonenangaben“ für Entwürfe oder Protokoll gespeichert werden muss, wird eine Migration nachgereicht.

**Ergänzung 10.11.2026 – Excel-Datei als Quelle:** Im Angebotsimport kann eine `.xlsx` gewählt werden. Der Browser liest sie und füllt das Tabellenfeld wie ein Einfügen, also als Quelle für beide Knöpfe (E7 bleibt). Die Bedeutung kommt weiter aus dem Formular (3.1). Der Einstellungsimport bleibt unverändert (E5). Entscheidungen und Nachweis: `_manual/frachtmatrix-excel-datei.md`.

**Ergänzung 10.11.2026 – Regel-Erkennung (E12–E14):** E12: Für „Matrix importieren“ im Angebot erkennen feste Regeln in PHP (ohne KI) Tabellen, an denen die bestehenden Parser scheitern. Für diesen Weg ersetzt das E6. E13: Bei Zeilen mit verschiedenen Lademitteln wird nur die Zeile zum gewählten Lademittel importiert. E14: Tabellen wie die Paket-Ländermatrix mit Land und Code bereitet der Benutzer vor, sie erhalten eine Meldung. Regeln R1–R6 und Nachweis: `_manual/frachtmatrix-regel-erkennung.md`.

**Ergänzung 10.11.2026 – „ab …“ bei Sendungspreisen (E15):** Beim Import mit Sendungspreisen (VP) sind „ab N“-Zeilen zulässig. Sie gelten je Lademittel, bleiben unverändert und werden als „je Lademittel“ markiert. Im Matrix-Editor ist die Markierung per Checkbox änderbar, nur zur Darstellung. Details: `_manual/frachtmatrix-je-lademittel.md`.

**Ergänzung 26.11.2026 – „ab“ in jeder Zeile und „je <Lademittel>“ (Frachttabellen-Generator, `_manual/frachttabelle-generator.md`):** „ab N“ darf in jeder Zeile stehen und gilt bis zur nächsten Grenze; Mengen bleiben streng aufsteigend, Komplettladung nur am Ende. Der Zusatz „je <Lademittel>“ in der Zeilenbezeichnung wird angenommen (gleiches Lademittel wie die Zeile, nicht bei Gewicht/LDM). Enthält eine Tabelle irgendwo „je“, gilt nur diese ausdrückliche Kennzeichnung („ab N“ ohne „je“ = Sendungspreis ab N); Tabellen ohne „je“ bleiben bei E15. Gilt für „Matrix importieren“, Regel-Erkennung und beide KI-Wege. Es gibt keine Mengen-Preis-Berechnung aus der Matrix; die Bedeutung zeigt sich nur in Bezeichnung und Info-Text. „Nach Bezeichnung sortieren“ sortiert nach Menge (ab/bis ignoriert, gleiche Menge: exakt, bis, ab).

## 6. Offene Punkte

| ID | Punkt | Status |
|---|---|---|
| O1 | Hilfetext im Einstellungsimport (`app/Views/settings/tariff-matrix-import-options.php`) sagt „Sendungspreise werden durch die jeweilige Palettenanzahl geteilt“. Der Code teilt seit dem 14.10.2026 nicht mehr (`FreightMatrixImportService::import()` speichert `net_price` unverändert). Der Text ist veraltet. | erledigt 09.11.2026: Text korrigiert, `_manual/matrix-import-hilfetext-sendungspreise.md` |
| O2 | Bitte 2–3 Beispieltabellen liefern, die heute scheitern oder falsch erkannt werden. Sie sind die Grundlage für den Nachweis, dass die Erkennung wirklich besser wird. | 1. Beispiel erhalten (Screenshot 09.11.2026, siehe O6/O7); 10.11.2026 zwei weitere (Mengenstaffel „1–10 FP, bis 15–34 FP“ und Gewichtsstaffel „bis 50/100/150 kg“, Textzonen in Zeile 2–3) als Testdateien `tests/fixtures/freight_matrix_user_*_20261110.tsv` aufgenommen (E12–E15) |
| O6 | **Mehrere Abschnitte in einer Tabelle** (Beispiel 1: „Paket Preise“ mit kg-Staffeln je Paket und „Euro Paletten … je Palette“ mit Mengenstaffeln, gemeinsame PLZ-Zonenköpfe ohne „Zone N“, letzte Spalte „je Paket“/„per Palette*“). Ein Import hat genau eine Preisbasis. Die Preisbasis wählt den Abschnitt (PP → Paketabschnitt, FP → Palettenabschnitt). | erledigt: E8 |
| O7 | Beispiel 1, Palettenabschnitt: Die Zeilenbezeichnungen sind im Screenshot nicht eindeutig lesbar („1 Pal.“ scheint zweimal vorzukommen, die Preisspalten haben 10 Werte). Eine doppelte Bezeichnung wäre nach der Zeilenregel ein Fehler. Der Stern bei „per Palette*“ verweist auf eine Fußnote, die nicht im Bild ist. | Klärung mit Originaldatei offen |
| O8 | „bis/ab N LDM“ (E3): Die Zeilenregel erkennt es. Speicherung und Angebotsberechnung kennen LDM bisher nur als Mengen wie „0,5 LDM“. Die Übernahme wird deshalb abgewiesen, bis der Weg über Speicherung, Angebot und PDF geprüft ist. | technische Prüfung offen (Agent) |
| O9 | Textzonen mit mehreren Zeilen werden im neuen Weg mit Komma verbunden (Regel vom 09.11.2026). Der bisherige Gewichtsimport verbindet mit Leerzeichen bzw. „ / “. Neu importierte Matrizen erhalten damit andere Zonennamen als bisher importierte. | entschieden 10.11.2026 (E14): einheitlich „, “; „Rest“ wird weiter mit Leerzeichen angehängt; Bestand unverändert |
| O10 | Mengenzeilen ohne „bis/ab“ (z. B. „1 Pal.“, „1 HP“) werden wie im bisherigen Import nicht gegen das gewählte Lademittel geprüft. Konzept 3.2 sieht die Prüfung vor. | entschieden 10.11.2026 (E13): keine Prüfung, das Lademittel kommt aus dem Formular; die Tabelleneinheit wird nicht ausgewertet |
| O3 | KI automatisch oder auf Knopfdruck | erledigt: nur auf Knopfdruck über „Mit KI erkennen“ (E6, E7) |
| O4 | Importprofile (bestätigte Zuordnungen wiederverwenden) | zurückgestellt |
| O5 | Sollen LDM als Lademittel (E3) und das Feld „Zonenangaben“ auch für „Matrix importieren“ (bestehende Parser) gelten? Ohne Anpassung verhalten sich Direktimport und KI-Weg bei LDM-Staffeln und unklaren PLZ unterschiedlich. | offen |
