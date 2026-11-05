# Mautrechner: Maut-Richtwert für Belgien und Niederlande (04.11.2026)

Erstes Arbeitspaket des eigenen europäischen Mautmodells (Berechnungsmodell: [maut-richtwert-europa.md](maut-richtwert-europa.md)). Der Streckenrechner `/system/tools/route-distance` zeigt nach der Berechnung zusätzlich den Bereich **„Mautkosten (Richtwert)“**.

## Nutzerentscheidungen (04.11.2026)

| Frage | Entscheidung |
|---|---|
| Externer Mautdienst oder eigenes Modell | Eigenes Modell (kein externer Anbieter vorhanden). Google Routes API geprüft: Maut nur für `DRIVE`/`TWO_WHEELER`, nicht gewerbliche Fahrzeuge, keine Gewichts-/Achsangaben → für Lkw ungeeignet. |
| Routing | Vorerst bestehende OSRM-Route (Pkw-Profil, öffentlicher Demoserver), im Ergebnis gekennzeichnet. Eigener Lkw-Routingserver als späteres Paket. |
| Lücken | „Vorsichtig hoch“: nicht sicher dem Mautnetz zugeordnete Kilometer eines Gebiets mit Tarif werden voll bewertet; Spanne von „nur amtliches Mautnetz“ bis zu diesem Wert. Länder ohne Tarif „offen“, Summe „unvollständig“. |
| Anzeige | Neuer Bereich unter „Straßenabschnitte nach Mautstatus“ im bestehenden Tabellenstil (Entwurf freigegeben). |
| Interne NL-Korrektur | Vorerst weggelassen (Rechner kennt keinen Mandanten). |
| Reihenfolge | BE + NL (dieses Paket) → AT + DE → Osteuropa → West-/Südeuropa. |

## Rechenweg

1. Distanzbasis ist ausschließlich die bestehende Abschnittsprüfung (`TollNetwork\RouteAnalysis`) je Mautgebiet: amtliches Mautnetz, interne Mautannahme, Nulltarif, ungeklärt.
2. `Toll\KilometreTariffs` wählt genau einen amtlichen Satz: Fahrtdatum (Tarifzeitraum), technisch zulässige Gesamtmasse der Kombination (ohne Angabe: Lkw), Euro-Norm, CO₂-Klasse.
   - Flandern, Wallonien, Brüssel: Viapass-Tabelle (`be`). CO₂-Klasse 5 → Zeile ZEV; CO₂-Klassen 2–4 gibt es dort nur für Euro VI.
   - Brüssel: Autobahn-/Stadtstraßensatz nach der vorhandenen Straßenartzuordnung, unbekannte Straßenart mit dem höheren Satz.
   - Niederlande: RDW-Zeiträume `nl-rdw-2026-base`, `nl-rdw-2026-reduced`, `nl-rdw-2027`. Die Staatscourant-Tabelle ist eine alternative Veröffentlichung mit identischen Werten für alle wählbaren Fahrzeuge und wird nicht addiert.
3. `Toll\RouteTollEstimate`: Betrag = (Mautnetz + interne Annahme + ungeklärt) × Satz; Nulltarif wird nie bewertet. Untergrenze = nur amtliches Mautnetz. Rundung je Gebiet auf Cent, Summe aus gerundeten Gebietsbeträgen.
4. Offen statt 0 €: fehlende Fahrzeugangaben, EEV (nicht in den Tabellen), nicht aufgeführte Kombinationen, fehlender/defekter Tarif, kein Tarif zum Fahrtdatum, Länder ohne Berechnung, nicht zugeordnete Grenzabschnitte. Bis 3,5 t: 0 € mit Hinweis (Tabellen beginnen über 3,5 t).
5. Steuer je Zeile wie veröffentlicht: Wallonien „zzgl. MwSt.“, Flandern/Brüssel „nicht MwSt.-pflichtig“, NL „MwSt. laut Quelle nicht angegeben“.

Referenzbeispiel aus dem Berechnungsmodell (30 t, Euro VI, CO₂ 5, 47,102 km Flandern + 115,449 km NL am 29.10.2026) ergibt im Test 1,46 € + 3,23 € = **4,69 €**.

## Grenzen

- Richtwert, kein Betreiber-/OBU-Abrechnungsbetrag. Pkw-Route ohne Lkw-Beschränkungen.
- Mautnetzstand nur 28.10.–31.12.2026 für Flandern/NL; Wallonien und Brüssel ohne Netz (alles „ungeklärt, voll bewertet“, Untergrenze 0 €). Für andere Daten sind alle Kilometer ungeklärt.
- Viapass-Tarif ab 01.07.2026 ohne veröffentlichtes Enddatum im Datenstand; spätere Indexierungen sind erst nach Tarifimport berücksichtigt.
- Sondermaut, Brücken, Tunnel, Befreiungen, interne Mandantenkorrektur: nicht enthalten. Gespeicherte Kundenrouten speichern keinen Mautbetrag (unverändert).
- Alle übrigen Länder: „offen“.

## Geänderte Dateien

Neu: `app/Services/Toll/KilometreTariffs.php`, `app/Services/Toll/RouteTollEstimate.php`. Geändert: `RouteDistanceService.php` (optionale Fahrzeugangaben → `toll_estimate`), `RouteDistanceController.php` (übergibt Fahrzeugangaben), `Views/tools/route-distance.php` (neuer Bereich; CSS jetzt mit Inhalts-Hash statt `?v=1`), `Views/tools/toll-vehicle.php` (Hinweistext statt „Eine automatische Mautberechnung ist noch nicht verfügbar“), `route-distance.js`, `route-distance.css` (Mobil: Maut-km und Satz als Zeile in der ersten Spalte). Keine Migration, keine Route, keine Rechteänderung (`customers.view` wie bisher).

## Prüfungen (lokal, isolierte Kopie `/private/tmp/weconnect-toll-estimate-20261104`)

- `tests/route_toll_estimate_test.php`: 27 Prüfungen (Referenzbeispiel, Spanne, Wallonien/Brüssel, offene Länder, Fahrzeugfälle, Gewichtsgrenzen, Tarifzeiträume, defekte Tarife).
- Unverändert grün: `toll_network_test` (46), `toll_import_test` (168), `route_areas_geometry_test` (30), `route_areas_service_test` (14), `toll_vehicle_test` (30), `official_toll_tariffs_test` (46), `toll_settings_test` (43).
- `monolith_growth_guard_test` schlägt im unveränderten Stand bereits fehl (`app/Views/offers/pdf/styles.php`), nicht durch dieses Paket.
- Echte lokale Geo-/Mautnetzdaten mit Fixture-Routen DE-BE-FR, Brüssel, AT-SI-IT: Rechenkern 1–3 ms zusätzlich je Berechnung, höchstens zwei Tarifdateien je Anfrage, keine externen Aufrufe.
- Browser (Chrome, 1440 px und 390 px): Kopf/Adressbereich positionsgleich zum Vorher-Stand, genau ein Rücksprung im Kopf, keine horizontale Verschiebung, Zustände „unvollständig“, „Kalkulationssumme“, „Brüssel nach Straßenart“, „ohne Fahrtdatum“. Nachweise: `_manual/nachweise/mautrechner-be-nl-20261104/`.
- Nicht geprüft: Produktivserver, echte OSRM-/Nominatim-Antworten, Darstellung nach Upload.

## Upload

Uploadliste mit SHA-256: [mautrechner-be-nl-upload.json](mautrechner-be-nl-upload.json). Sicherung der überschriebenen Dateien (Serverstand per Hash = HEAD): `…/Programmierung/_sicherungen/mautrechner-be-nl-20261104` außerhalb des Projektordners. Nach dem Upload: Hashabgleich, Seite normal neu laden und neue `?v=`-Werte von JS/CSS prüfen, eine BE/NL-Relation mit Fahrtdatum und Fahrzeugangaben berechnen.

## Nächster Schritt

AT + DE: Tarifadapter (Toll Collect, ASFINAG inkl. Sondermautstrecken) und Mautnetz-Zuordnung (DE Autobahnen + Bundesstraßen, AT Autobahnen/Schnellstraßen). Vorher prüfen: Aktualität des DE-Tarifs (Datenstand ab 01.07.2024).
