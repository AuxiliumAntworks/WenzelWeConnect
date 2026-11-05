# Angebote für weitere Mandanten (Paket C-I)

Stand 04.11.2026. Lokal isoliert geprüft, **hochgeladen und lesend nachgeprüft** (38/38 hashgleich, Schalter unverändert aus, keine Fehlerlogtreffer). Nicht aktiviert. Sichtprüfung Wenzel vom Nutzer am 04.11.2026 bestätigt (unverändert). Konzept und Nutzerentscheidungen C1–C14: `_docs/mandantenfaehigkeit/paket-c-angebote-konzept-2026-11-03.md`.

## Was das Paket kann

Ein weiterer Mandant (zuerst Global Mind) bearbeitet Angebote auf den bestehenden Wenzel-Seiten, mit eigener Daten- und Rechtetrennung:

- **Ablauf:** Anlage mit eigenem anbietenden Unternehmen und Nummernkreis; volle Detailansicht; Vorlage einfügen; alle Bausteine im bisherigen Editor; Fracht aus freigegebenen Tarifsätzen; Freigabe anfordern und erteilen; Mandanten-PDF und Archiv.
- **Schutz:** Die zentrale Prüfstelle `App\Tenancy\LegacyOfferTenantGate` prüft bei jedem Kalkulations- und Bausteinweg Mandant, Aktionsrecht und Angebot. Fremde Angebote, nicht freigegebene Tarifsätze und Aufrufe ohne Angebot werden mit 403 abgelehnt. Gemeinsame Tarifsätze sind nur lesbar (C5).
- **Gemeinsame Kataloge:** Leistungen, Laufzeiten, Bausteine, Bausteinvorlagen, Strukturregeln und seit C14 auch Zonenmodelle gelten für alle Mandanten.
- **PDF:** Laufzeiten und noch nicht übernommene Zusatzleistungen werden beim Erzeugen wie im Wenzel-PDF aus dem Leistungskatalog aufgelöst und im PDF-Stand festgehalten (C11, `TenantOfferPdfServiceResolution`). Ein Frachtbaustein ohne Matrix zeigt wie bei Wenzel „Keine Frachtkosten-Matrix vorhanden.“
- **Noch nicht freigegeben, deaktiviert mit Schloss und Hinweis (C4/C7):** Versand per Mail und Kundenlink, interne Mail, Kooperationsvereinbarung, Preis-/Spot-Anfragen an Disponenten, KI-Erkennung (Adresse, Ladung, Frachtmatrix), Logistik übernehmen, Dokumente, Vorlagen administrieren, Kontakt aus dem Angebot anlegen.
- **Wenzel:** unverändert auf dem bisherigen Weg. Wenzel kann Angebote auf der Seite „Mandantenfreigaben“ nicht freischalten (`LEGACY_OWNER_PENDING`).

## Konfiguration

- `TENANT_OFFER_READS` – globaler Notschalter für den Angebotsweg weiterer Mandanten (bestehend). Produktiv nicht gesetzt (geprüft 04.11.2026). Ohne ihn hat das Paket keine Wirkung auf den Angebotsbetrieb.
- `TENANT_OFFER_DELIVERY` – **neu**, standardmäßig aus. Öffnet später den Versand für weitere Mandanten (C3 Schritt 2). Nicht setzen, solange der Versandschritt nicht geprüft und freigegeben ist.
- Keine Migration. Kein neues Secret.

## Upload

Uploadliste mit SHA-256: `angebote-mandanten-c1-upload.json` (38 Laufzeitdateien, 2 neu, 36 geändert). Sicherung: `../WeConnect-Sicherungen/20261104-angebote-mandanten-c1/` (43 Dateien, hashgleich mit dem Server, mit Rücksicherungsanleitung).

1. Zuerst `app/Tenancy/LegacyOfferTenantGate.php` und `app/Tenancy/TenantOfferPdfServiceResolution.php`, dann die 36 geänderten Dateien hochladen.
2. Danach lesende Nachprüfung durch den Agenten (Hashes, Schalter, Fehlerlog).
3. Sichtprüfung durch den Nutzer: Wenzel-Angebotsliste, ein Wenzel-Angebot, Baustein-Editor und Frachtseite sehen unverändert aus; PDF eines Wenzel-Angebots öffnet wie bisher.

**Sichtbare Änderung nur auf „Mandantenfreigaben“:** Die Grundausstattung zeigt zusätzlich die Punkte „Bereich und Richtlinie Angebote“, „Rollenstandards Angebote“ und „Lagerlogistik-Katalog“ und gilt bis zum Anwenden als unvollständig. „Grundausstattung anwenden“ ergänzt nur fehlende Zeilen (`INSERT IGNORE`); bestehende Rechte, auch die Wenzel-Angebotsrechte, bleiben unverändert.

## Freischaltung Global Mind (gesonderter Schritt, nicht Teil des Uploads)

Lesend festgestellt (04.11.2026): Global Mind hat live kein eigenes anbietendes Unternehmen, keine Vorlagen- oder Tariffreigaben und keinen Lagerlogistik-Katalog; ein Designprofil ist vorhanden; 129 von 172 Tarifsätzen sind noch nicht als Ressource registriert und damit nicht freigebbar. Vor einer Freischaltung festzulegen und freizugeben: Unternehmen, Vorlage, Tariffreigaben, Prüfung des Designs, Grundausstattung, Schalter `TENANT_OFFER_READS` (wirkt global als Notschalter, die Freigabe gilt je Mandant), Freigabe „Angebote“.

## Prüfungen (lokal, isoliert)

- **Ablauftest** `tests/tenant_offer_paket_c_browser_test.js`, mehrfach hintereinander grün: Anlage, Vorlage, 13 Bausteine gespeichert, Fracht aus freigegebenem Satz, fremder Satz 403, KI deaktiviert, PDF mit aufgelöster Laufzeit, Freigabe anfordern und erteilen (Sysadmin ohne fingierte Prüferzustimmung), fremdes Angebot 403, Mobil ohne seitliches Scrollen, keine JavaScript-Fehler.
- **Wenzel unverändert** (Schalter aus): Liste, Detail, Formular, Neuanlage, Fracht und 13 Baustein-Editoren mit gleichem Text und gleichen Bedienelementen wie im Ausgangsstand; Wenzel-PDF textgleich, alle Seiten pixelgleich.
- **Regressionen:** 670 von 671 betroffenen Tests gleich wie im Ausgangsstand; einziger Unterschied ist der neue Test `tenant_offer_pdf_service_resolution_test.php` (grün). `monolith_growth_guard` und `router_declarative_permissions` waren schon vorher rot. Klassenimporte auflösbar.
- Nachweise: `nachweise/angebote-mandanten-c1-20261104/`.

## Bekannte Grenzen und offene Punkte

- Versand für weitere Mandanten (C3 Schritt 2).
- Öffentlicher Kundenlink: die Leistungsauflösung (C11) gilt nur für angemeldete Aufrufe; beim Versandschritt erneut prüfen.
- Startwerte neuer Mandanten aus Wenzel-Vorlagen, -Texten, -Design und -Lagerlogistik (C13/C14), eigenes Paket.
- Wenzel-Umschaltung (Kunden B-II-b, Angebote), eigene Bestandsaufnahme.
- Unterschiede Mandanten-PDF zu Wenzel-PDF: Mandantendesign (Linien, Ränder), kein Rückfall auf globale Fußtexte, Länder ohne ISO-Kürzel.
