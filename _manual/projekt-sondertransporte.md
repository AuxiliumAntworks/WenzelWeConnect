# Angebotsbaustein „Projekt- u. Sondertransporte“

Nutzerauftrag 26.11.2026: neuer Baustein für Schwer- und Sondertransporte nach der Word-Vorlage
`_importbeispiele/Angebot Sonder.docx` (ausgefülltes Beispiel: `Angebot Pontons.docx`).

Upload-Manifeste:
- Paket 1 mit Migration 560, hochgeladen und ausgeführt 26.11.2026 14:41 UTC: `_manual/projekt-sondertransporte-upload.json`
- Paket 2 (Nachbesserung), hochgeladen 26.11.2026 15:20 UTC (Hash bestätigt): `_manual/projekt-sondertransporte-2-upload.json`
- Paket 3 (Lade-/Entladestelle kompakt), hochgeladen (Hash bestätigt): `_manual/projekt-sondertransporte-3-upload.json`
- Paket 4 (Listen wie Zusatzleistungen), hochgeladen (Hash bestätigt): `_manual/projekt-sondertransporte-4-upload.json`
- Paket 5 (Aufzählung im PDF), hochgeladen (Hash bestätigt): `_manual/projekt-sondertransporte-5-upload.json`
- Paket 6 (Einheiten des Aufpreises), hochgeladen (Hash bestätigt): `_manual/projekt-sondertransporte-6-upload.json`
- Paket 7 (Bausteinstandard ohne Preise laden), bereitgestellt: `_manual/projekt-sondertransporte-7-upload.json`

## Entscheidungen (Nutzerantworten 26.11.2026)

- **Mandanten:** alle. Baustein, Strukturregel und Katalog sind global, also für alle Mandanten gleich.
- **Umfang:** nur der Kern des Word-Angebots, also Eckdaten, Preis und die Listen „In der Frachtpauschale
  inkludiert / nicht inkludiert“. Für Einleitung, Zahlungskonditionen, Gültigkeit, Dispozeit,
  Bedingungen, Kontakt und Unterschrift gibt es vorhandene Bausteine bzw. Freitextbausteine.
- **Mehrere Transporte je Baustein.** Jeder Transport hat:
  - **Lade-/Entladestelle** mit Standortname, Straße, PLZ, Ort und Land als Freitext (Paket 2).
    - Belegbar über „Adresse übernehmen“ in der gemeinsamen Livesuche. Ohne Suchbegriff erscheinen die Adressen des
      Angebotskunden, mit Suchbegriff zusätzlich alle Unternehmen.
    - Übernommene Werte bleiben frei änderbar. Es wird kein Adressbezug gespeichert.
    - Darstellung (Paket 3): auf dem Desktop Lade- und Entladestelle nebeneinander, je Stelle Adresssuche, Standortname, Straße und PLZ | Ort | Land in einer Zeile, ohne Hinweistext; mobil untereinander.
  - Ladedatum, Entladedatum und Genehmigungsdauer.
  - **Transportgut** als Editor.js mit Variablen (Paket 2). Anzahl, Gewicht je Stück (t) sowie Länge, Breite
    und Höhe (m) bleiben Einzelfelder.
  - **Preis** aus Preisbezeichnung („Frachtpreis“ oder „Preisindikation lt. heutigem Kostenniveau“), Betrag in € und Zusatz.
  - **Hinweis** als Editor.js mit Variablen.
- **Listen (Paket 2, Darstellung Paket 4):**
  - Darstellung wie die Zusatzleistungen: je Punkt ein eingeklapptes `wc-accordion` mit Sortiergriff (Reihenfolge wird gespeichert). Der Kopf zeigt Haken, Bezeichnung, Aufpreis und Zustand („nicht im PDF“ / „kein Standard“). Ausdrücklich gewählte Ausnahme: Der Haken steht im Kopf und ist auch eingeklappt bedienbar. Neue Punkte und Punkte mit Prüfungsfehler sind aufgeklappt.
  - PDF wie die Zusatzleistungen: Tabelle mit Kopf „Listentitel | Aufpreis“ und Linie, Bezeichnung fett, Text klein und grau darunter, Aufpreis rechtsbündig. Schriftgrößen wie die Zusatzleistungen (Basis −0,3 pt, Beschreibung −0,2 pt). Paket 5: Aufzählung mit dem zentralen Listen-Icon je Punkt, Bezeichnung und Beschreibung bündig in derselben eingerückten Spalte.
  - Jeder Punkt hat Bezeichnung, Text (Editor.js mit Variablen) und Aufpreis in € oder %. Der Aufpreis ist nur ein Anzeigewert und optional.
  - Im Katalog legt der Haken „Standard“ fest, ob der Punkt in neuen Bausteinen angehakt ist.
  - Im Angebot gibt es den Haken „Im PDF“; Bezeichnung, Text und Aufpreis gelten je Angebot. Eigene Punkte lassen sich ergänzen und entfernen, Katalogpunkte nur abwählen.
  - Der Katalog ist global und wird unter **Einstellungen → Bausteine & Preise → „Projekt- u. Sondertransporte“**
    gepflegt (nach „Intermodal-Umschlagplätze“).
    - Zugriffsregel wie die Bausteinpflege: Recht `offers.blocks`, Grundmandant-Katalog nach GM1-E1.
    - Gespeichert wird in `default_data_json` des Bausteins. Die Bausteinpflege verweist nur noch auf die Seite und lässt den Katalog unverändert.
  - Grundwerte stammen aus der Leervorlage (6 Punkte inkludiert, 14 nicht inkludiert, alle Standard). Tippfehler sind korrigiert
    („TL2“ → „T2“, „Spediteurs Kosten“ → „Speditionskosten“, „zuaetzlich“ → „zusätzlich“).
    - Standgeld: Text „je angefangene Stunde € …,-- bzw. max. € …,-- je Tag und Fahrzeug“.
    - Überwurfplane: Text „€ …“.
  - Übernahme des Stands aus Paket 1 geschieht beim Lesen, ohne Migration: bisheriger Text → Bezeichnung, bisheriger Wert → Text, Aufpreis leer.
    Die alte Lade-/Entladestelle (ein Text) wird zum Standortnamen.
- **PDF:** ein Layout für alle Vorlagen.
  - Beschriftung steht links, der Wert rechts daneben.
  - Die Adresse erscheint als „Standortname, Straße, PLZ Ort, Land“ mit ausgeschriebenem Land.
  - Das Transportgut wird zu einer Zeile zusammengesetzt („4 × Ponton + Zubehör je 17 t, L×B×H 20 × 3 × 1,6 m“, Inline-Formatierung bleibt).
  - Der Betrag steht rechtsbündig (pdf.table.numeric).
  - Bei mehreren Transporten erscheint „TRANSPORT 01“ usw.
  - Listen: Tabelle wie die Zusatzleistungen (siehe oben, Paket 4).
- **Struktur:** eigener nummerierter Bereich `special_transport` unter „Logistik-Bausteine“, direkt nach Seefracht
  (Migration 560: Sortierung der Seefracht + 5). Änderbar unter Einstellungen → Angebotsstruktur.

## Bausteinstandard ohne Preise laden (Paket 7, Nutzerentscheidungen 26.11.2026)

- Im Angebot hat jeder der beiden Bereiche die Schaltfläche „Bausteinstandard ohne Preise laden“. Sie fragt nach einer Bestätigung.
- Übernommen werden die Punkte des **aktuellen** Katalogs aus den Einstellungen: Bezeichnung, Text, Einheit und Standard-Haken.
- Bei Punkten mit eingetragenem Aufpreis bleiben Betrag und Einheit des Angebots erhalten (Zuordnung über den Punktcode).
- Eigene Punkte bleiben am Ende stehen. Transporte und der andere Bereich bleiben unberührt.
- Gespeichert wird erst mit den Speichern-Aktionen. Ohne Speichern bleibt der bisherige Stand.
- Unterschied zu „Bausteinstandard laden“ oben in der Leiste: Diese Aktion ersetzt den ganzen Baustein einschließlich der Transporte.

## Einheiten des Aufpreises (Paket 6, Nutzerentscheidungen 26.11.2026)

- Eigene globale Liste auf der Einstellungsseite „Projekt- u. Sondertransporte“, getrennt von den Leistungsparametern der Zusatzleistungen.
- Je Einheit gibt es eine Bezeichnung (für die Auswahl) und einen Ausgabetext mit `{betrag}`. Ohne `{betrag}` (z. B. „auf Anfrage“) erscheint der Text auch ohne Betrag.
- Grundwerte: € pauschal („€ {betrag}“), % („{betrag} %“), je Std. und Fahrzeug, je Tag und Fahrzeug. Ohne gespeicherte Liste gelten sie; die bisherigen Einheiten € und % passen weiter.
- Beim Speichern des Katalogs wird geprüft: Ausgabetext vorhanden, mindestens eine Einheit, keine entfernte Einheit noch in Verwendung.
- Angebote speichern den Ausgabetext beim Speichern als Kopie, spätere Änderungen der Liste ändern gespeicherte Angebote nicht. Eine nicht mehr vorhandene Einheit bleibt dort als „(gespeichert)“ wählbar.
- PDF: in der Spalte „Aufpreis“ rechts der Betrag fett, darunter klein die Einheit. Der beschreibende Text unter der Bezeichnung ist ausdrücklich nicht fett.

## Leistungsart (Nachtrag 26.11.2026)

- Neue Leistungsart „Projekt- u. Sondertransporte“ (technisch `special_transport`) für alle Mandanten, Kürzel „PS1“, „PS2“ usw.
- Der Baustein bleibt in jeder Leistungsgruppe zuordenbar. Es ist eine reine Codeänderung, es gibt keine Migration.

## Technik

- Daten unter `data_json.special_transport` (`App\Services\SpecialTransportOfferService`).
- Beim Einfügen übernimmt die Instanz den Katalog der Vorlage. Nach dem ersten Speichern gilt der Angebotsstand
  (Merker `lists_saved`). Spätere Katalogänderungen verändern gespeicherte Angebote nicht.
- Zahlen werden kanonisch gespeichert: Komma ist Dezimalzeichen, „5.450“ wird als Tausendertrennung gelesen.
- Ungültige Zahlen (Transport oder Aufpreis) lehnt der Server mit `SpecialTransportValidationException` ab.
  - Angebotsmaske und Einstellungsseite bleiben mit allen Eingaben stehen. Das Feld wird rot markiert und fokussiert.
- PDF: `App\Views\SpecialTransportPdfRenderer` für Wenzel und Mandanten (Mandantenweg über
  `App\Tenancy\TenantOfferPdfSpecialTransport` mit Größen- und Typprüfung).
  - Alle Editor-Texte eines Bausteins (Transportgut, Hinweise, Punkttexte) laufen in **einem** Aufruf des
    Variablen-Textrenderers, getrennt durch Markierungsabsätze, und werden danach aufgeteilt. So laufen
    Variablenersetzung und Signaturprüfung nicht je Punkt erneut.
  - Das Listen-Icon wird aus derselben Ausgabe übernommen, Quelle und Größe kommen also aus den PDF-Einstellungen.
  - Gelingt die Trennung nicht, wird jeder Text einzeln gerendert, und statt des Icons steht ein Aufzählungszeichen.
- Adressübernahme über den vorhandenen Endpunkt `/system/customer-addresses/search`. Rechte und Mandantenprüfung sind dort unverändert, es gibt keinen neuen Endpunkt.
- Einstellungsseite: `SpecialTransportSettingsController`, `SpecialTransportSettingsService`, `app/Views/settings/special-transport.php`.
  - Speichern mit Änderungsschutz (Revision und Vergleich des geladenen JSON) und Protokoll `offer.block.special_transport.catalog.updated`.
- Strukturregel `special_transport` wird nur über Migration 560 angelegt. Der Laufzeit-Abgleich der Standardregeln überspringt sie.
- Maske: `app/Views/offers/special-transport/` (`form`, `transport`, `items`, `item-row`) mit `wc-section`, `wc-accordion` je Transport,
  `wc-form-grid`/`wc-field`, gemeinsamer Firmenauswahl (Adresse) und Länderauswahl. Skript und CSS liegen in
  `public/assets/admin/special-transport.js`/`.css`, Version per Inhalts-Hash.

## Prüfung (lokal, 26.11.2026, Paket 2)

- `tests/special_transport_offer_test.php` und `tests/special_transport_browser_test.js` sind grün. Geprüft wurden:
  Adressübernahme (Kunde und alle Unternehmen), Editoren in neuen und duplizierten Transporten und Punkten, Aufpreis/Einheit,
  Speichern, Altdaten, Fehlerfeld an Transport und Punkt, Katalogseite, Desktop 1280 und Mobil 390.
- `tests/settings_tenant_navigation_test.php` ist grün: Einstellungsübersicht und beide Menüvarianten stimmen überein.
- 324 betroffene vorhandene Tests zeigen keine neue Rotmeldung gegenüber dem Ausgangsstand. Routen- und Bereichstests liefen mit leerer Test-DB identisch.
- Nicht lokal geprüft: der echte Angebots-PDF-Lauf mit Datenbank und die Seiten in der laufenden Anwendung. Das ist Teil der Abnahme.

## Offen

- **Ansprechpartner-Filter:** Der Bereich `special_transport` setzt kein Straßen-Profil. Welche Kontakte erscheinen sollen, ist nicht entschieden.
- **Auswertung Angebotsarten:** Der Baustein wird nicht eigens gezählt und fällt unter „Allgemein / Straße“.
- Auf dem Server liegt noch die nicht mehr verwendete Datei `app/Views/offers/special-transport/catalog-settings.php`; sie kann entfernt werden.
