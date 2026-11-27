# Shipping.net-Unternehmensabgleich: nur Unternehmen mit Umsatz seit 2022

Stand 20.11.2026:
- **Stufe 1** („false“ → Ausgeschlossen): hochgeladen (Hashabgleich 20.11.2026, alle 15 Dateien = lokal), Testlauf am Server: Alle 4.448, Zugeordnet 352, Niederlassungsvorschlag 240, Manuell 1.022, Ausgeschlossen 2.809, Fehlerhaft 25 – lokal exakt nachgerechnet.
- **Stufe 2** (Zeilen ohne Umsatz nicht anzeigen) und **Stufe 3** (UID-Regel): hochgeladen (Hashabgleich 20.11.2026).
- **Stufe 4** (VIES bei fehlerhaften Zeilen): hochgeladen (Hashabgleich 21.11.2026).
- **Stufen 5 und 6** (mehrere Nummern, Adresse ohne Ort, VIES-Name, Niederlassungen): **lokal geprüft und bereitgestellt, nicht hochgeladen.** Geändert gegenüber Stufe 1: `ShippingnetAddressMatcher.php`, `tests/shippingnet_sales_volume_test.php`, Handbuch 21, CHANGELOG, diese Notiz, Manifest.

## Stufe 6 – Mehrere SN-Nummern je Kunde, Niederlassungen (Nutzer 21.11.2026, bereitgestellt, nicht hochgeladen)

Anlass: SN 13428 Profine „Manuelle Zuordnung“. Lesend geprüft: Zuordnung 45 hängt an der Hauptadresse von K00129 (Wollsdorf 180 = VIES); Shipping.net liefert die Grazer Adresse; WeConnect hat zwei gleiche Niederlassungen (33 „Graz“ ohne Verwendung, 1281 „Graz-St. Peter“ mit SN 24491 und TL 208648).

Entscheidungen 21.11.2026 (ersetzen die Zwischenstände „Hauptadresse = VIES“ / „die mit Zuordnungen“ / „Hauptadressen-Tausch“): „Auf einen Kunden in WeConnect können mehrere SN-Nummern kommen. Niederlassung anlegen“ für (1) gleiche neue Adresse → eine Niederlassung für alle Nummern, (2) Hauptadresse ≠ VIES → SN-Adresse als Niederlassung, Hauptadresse unverändert, (3) gleiche Niederlassungen → die älteste, bei TL-Verbindung neue Niederlassung. „TL hat Priorität 1, TL sollte gleich sein mit VIES“. Beide SN-Nummern bleiben am Kunden.

Umgesetzt: Aktionen `move_branch`/`move_new_branch`, gemeinsame Niederlassung über `branch_key`, Snapshot `leading_branches` (neu `ShippingnetLeadingSourceLinks`, hält die TL-Abfrage aus den `ShippingnetAddress*`-Diensten heraus, Architekturtest unverändert). Keine VIES-Abfrage vor dem Abgleich mehr. Erwartung Profine: 1281 hat TL → 13428 bekommt eine neue Niederlassung „Styriastrasse 15, 8042 Graz“ (eine weitere gleiche Adresse neben 33 und 1281); 24491 bleibt an 1281. Entscheidung 23.11.2026 zur Rückfrage „Gilt TL-Verbindung → neue Niederlassung auch bei nur einer passenden Niederlassung mit TL?“: „Nein, wenn die Zuordnung wirklich eindeutig gemacht werden kann, dann zuordnen“. Eine einzelne passende Niederlassung wird daher immer verwendet, auch mit TL-Verbindung; die neue Niederlassung entsteht nur bei mehreren gleichen Niederlassungen, von denen eine TL hat (Test `tests/shippingnet_main_branch_test.php`).

## Stufe 5 – Mehrere Nummern, Adresse ohne Ort, VIES-Name (Nutzer 20./21.11.2026, bereitgestellt, nicht hochgeladen)

Entscheidungen: Legero-Fall Option 1 „beide Nummern an die Hauptadresse“, nur verknüpfen, nichts ergänzen. VIES-Name in Kundenname und Rechtlichen Namen, „wenn so eindeutig“: UID gültig, genau ein Unternehmen mit der UID, Hauptadresse wie VIES; Abfrage im echten Lauf; nur Groß-/Kleinschreibung anders → WeConnect-Schreibweise; alle zugeordneten Unternehmen; **aktive TL-Zuordnung → Name in WeConnect lassen**. Gleiche Adresse = Straße + PLZ + Land (Ort nicht verglichen), weil sonst „Feldkirchen bei Graz“ ≠ „Feldkirchen b.Graz“ Legero als neue Niederlassung angelegt hätte.

Erwartung Legero (Prod-Daten lesend 20.11.2026: Kunde K15799 = VIES, keine Niederlassungen, aktive TL-Nr. 200019): 3512 und 6388 werden an der Hauptadresse verknüpft, „nur Verknüpfung“; Name bleibt wegen TL-Zuordnung.

Geändert: `ShippingnetAddressIdentityMatcher.php`, `ShippingnetAddressMatcher.php`, `ShippingnetAddressRepository.php` (link_only), `ShippingnetAddressImportService.php` (VIES-Schritt nach Archivierung), neu `ShippingnetViesNameService.php`; Tests `shippingnet_address_identity_test.php`, `shippingnet_sales_volume_test.php`, neu `shippingnet_vies_name_test.php`, `tests/support/shippingnet_address_bootstrap.php` (APP_ENV=local). Laufzeit: echter Lauf dauert um die VIES-Abfragen länger (je UID ca. 1 s, Timeout 18 s), nur im CLI-Worker ohne Zeitlimit. Testlauf unverändert ohne VIES-Abfragen.

## Stufe 4 – VIES bei „Zeile fehlerhaft“ (Nutzer 20.11.2026, bereitgestellt, nicht hochgeladen)

Stufen 2+3 laut Hashabgleich 20.11.2026 hochgeladen. Hinweis „Der VIES Abgleich fehlt“ (Zeile 91, SN 3512 Legero): Die Live-Prüfung war per Ansicht (`comparison.php`) und Dienst (`ShippingnetViesService::checkRow`) auf matched/manual/branch beschränkt. Jetzt auch für `error`-Zeilen mit Daten; Übernahme-Buttons weiterhin nur bei zuordenbaren Zeilen. Gleiche Komponente (`vies.php`, `shippingnet-vies.js` unverändert). Visuell geprüft Desktop/Mobil (`vies-fehlerzeile-*.png`).

Zur Legero-Zeile selbst: Shipping.net führt zwei Nummern mit gleicher UID ATU27497900 und Adresse (3512 „Legero“ / „Schuhfabrik GmbH“ in Zeile 91 und 6388 „LEGERO Schuhfabrik Gesellschaft m.b.H.“ in Zeile 2833, beide mit Umsatz). Beide zeigen auf denselben WeConnect-Kunden → Konfliktregel, beide fehlerhaft, keine Änderung. Bereinigung in Shipping.net oder bewusste Entscheidung nötig.

## Stufe 3 – Zuordnung über die UID (Nutzer 20.11.2026, bereitgestellt, nicht hochgeladen)

Anlass: Niederlassungsvorschlag HOLZ-HER Maschinenbau (SN 14029, ATU65565113, Voitsberg) → Hauser Maschinenbau (Kunde 16678, ATU68428999, Knittelfeld); nachgerechnet: Name 84 %, PLZ 75 %, Ort 30 %, Gesamt 80 = Schwelle. HOLZ-HER existiert in WeConnect nicht.

Entscheidungen: „Andere UID bedeutet andere Firma“; TL nicht verwenden (`DebitorAccountNumber` = TL-Nummer, bewusst ignoriert); gleiche UID → automatisch, neue Adresse → neue Niederlassung; Ähnlichkeit nur, wenn eine UID fehlt; Widerspruch (bestehende Zuordnung, andere UID) → Zeile fehlerhaft, nichts ändern. Ohne UID und ohne Shipping.net-Nummer bleibt nur der Ähnlichkeitsvorschlag (nie automatisch) bzw. „Manuelle Zuordnung“.

Geändert: `ShippingnetAddressIdentityMatcher.php` (UID-Regel), `ShippingnetAddressMatcher.php`, `ShippingnetAddressRepository.php` (Aktion `auto_branch`, Meldungstexte), Tests `shippingnet_address_identity_test.php`, `shippingnet_address_browser_test.js`. Die Kategoriezahlen ändern sich; lokale Vorausberechnung nicht möglich (keine Produktiv-Kundendaten lokal) – neuer Testlauf am Server.

## Stufe 2 – Entscheidung Nutzer 20.11.2026

„HasSalesVolumeSince2022 = false: nicht anzeigen, verwirrt“. Gewählt: ganz weglassen, ohne Hinweiszeile (Zeilenzahl und „Alle“ zählen nur angezeigte Zeilen). Auch Zeilen ohne Umsatz mit Formatfehler (UID/Land) werden nicht angezeigt; dafür läuft der Filter vor der Formatprüfung. Doppelte Kundennummern bleiben Fehler.

Erwartung nur für Stufe 2 allein (durch Stufe 3 überholt, Zahlen verschieben sich zwischen Zugeordnet/Niederlassungsvorschlag/Manuell/Fehlerhaft) – Testlauf mit `addresses.20261116133058.csv` (lokal mit Datei und den 340 produktiv zugeordneten Nummern gerechnet): Alle 1.710, Zugeordnet 352, Niederlassungsvorschlag 240, Manuell 1.022, Ausgeschlossen 76, Fehlerhaft 20. Übersprungen: 2.738 (2.699 ohne Umsatz, 5 davon mit Formatfehler, 34 WENZEL ILV ohne Umsatz).

## Auftrag und Entscheidungen (Nutzer 20.11.2026)

- „Nur Unternehmen einlesen mit HasSalesVolumeSince2022=1“.
- Mandanten: gemeinsamer Abgleich, gilt für alle Mandanten (Shipping.net nutzt aktuell nur Wenzel).
- Stufe 1: `false` → Kategorie „Ausgeschlossen“. Stufe 2: nicht anzeigen (siehe oben).
- Bereits zugeordnete Shipping.net-Nummern (Zuordnung oder Altfeld `external_customer_id`) werden unabhängig vom Wert weiter aktualisiert.
- Schalter in den Einstellungen, Standard an. Fehlt die Spalte bei aktivem Schalter, wird die Datei abgelehnt.

## Umsetzung

- `ShippingnetAddressSettings`: Schlüssel `sales_volume_only` (Standard `true`) im bestehenden JSON `shippingnet_companies_config`. Keine Migration.
- `ShippingnetAddressMatcher`: Filter nach Zeilen-/Duplikat-/ILV-Prüfung, nur für nicht zugeordnete Nummern. Werte `true`/`false` (Groß-/Kleinschreibung, Leerzeichen egal), sonst Zeilenfehler.
- `ShippingnetAddressImportService`: Spaltenpflicht bei aktivem Filter. Testlauf → Fehlermeldung; echter Lauf → Lauf „invalid“, Datei nach `error/`. Einstellungen im Testlauf nur noch einmal geladen.
- View/Controller: Checkbox „Nur Unternehmen mit Umsatz seit 2022 einlesen (HasSalesVolumeSince2022)“ vor „Automatischen Unternehmensabgleich aktivieren“, gleiches Muster.

## Wirkung nach Upload

Die Einstellungen wurden produktiv nie gespeichert (Prüfung 20.11.2026), daher ist der Filter **sofort aktiv**. Testdatei `addresses.20261116133058.csv`: 4.448 Zeilen, 2.850 `false`, 1.598 `true`; 106 der `false`-Nummern sind bereits zugeordnet und werden weiter aktualisiert. Die übrigen `false`-Zeilen werden ausgeschlossen, soweit sie nicht schon vorher als fehlerhaft, doppelt oder WENZEL ILV eingestuft sind. Die genauen Kategoriezahlen ergibt erst ein neuer Testlauf am Server (nicht lokal prüfbar ohne Produktiv-Kundendaten). Beispiel Zeile 46: 10385 (`false`) wird ausgeschlossen, 20094 (`true`) dadurch eindeutig zugeordnet statt beide fehlerhaft.

## Prüfungen

- Alle 20 PHP-Tests `tests/shippingnet_*_test.php` und 4 Browsertests grün (`_manual/nachweise/shippingnet-umsatzfilter-20261120/testlauf.txt`).
- Neuer Test `tests/shippingnet_sales_volume_test.php`: Standard/Speichern, Ausschluss, Bestand (Mapping und Altfeld) weiter `sync`, ungültiger Wert, Spalte fehlt (Testlauf, echter Lauf mit `error/`-Archiv, keine Schreibzugriffe), Filter aus, Auflösung des Duplikatkonflikts.
- Bestehende Testdaten um die Spalte ergänzt (`true`); Testseite verwendet den echten Standard.
- Visuelle Prüfung des Einstellungsbereichs Desktop 1440 px und Mobil 390 px, kein horizontaler Überlauf (Screenshots im Nachweisordner).
- `tests/monolith_growth_guard_test.php` ist rot wegen „Status-/Sperrdienste …“ (Angebotsdienste, unverändert, nicht Teil dieses Pakets).
- Nicht geprüft: Darstellung und Ergebnis am Produktivsystem.

## Sicherung

`/Users/wernermoritz/weconnect-backups/shippingnet-umsatzfilter-20261120/` (SHA256SUMS, RESTORE.md). Serverstand vor Stufe 1 = HEAD (Hashabgleich 20.11.2026). Stand vor Stufe 2 = hochgeladene Stufe 1, lesend vom Server geholt nach `stufe1-hochgeladen/`.
