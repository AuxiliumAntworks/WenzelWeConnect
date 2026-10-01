# Angebotsliste: Freigaben und Statusmetadaten – isoliert geprüft

Stand: 01.10.2026. **Nicht bereitgestellt und nicht aktiviert.** Laufzeitänderungen ausschließlich in `/private/tmp/weconnect-offer-list-yg8gz05h`, außerhalb des uploadfähigen Projektordners. Die produktiv bereits hinterlegten Angebots-Rollenstandards bleiben inaktiv. Kein Produktivzugriff oder Produktivschreiben in diesem Arbeitspaket.

## Umsetzung

- Vorhandenen Filter „Meine Freigaben“ im Mandantenpfad der gemeinsamen Angebotsliste wieder angeschlossen. Auswertung von `approval.view` zusätzlich zu Angebotsleserecht, aktuellem Konto, technischem Bereichsschalter und Objektumfang. Zählung, Suche und Filter verwenden denselben SQL-Scope. Bestehende Kontakt-/E-Mail-Zuordnung für die persönliche Freigabeliste bleibt erhalten.
- Bestehende Freigabetooltips und Downloadzeitpunkte werden über `TenantOfferListMetadata` nur für die sichtbaren, erlaubten Angebots-IDs geladen. Freigabedetails benötigen `approval.view`, Downloadzeitpunkte `download_log.view`. Bereits übergebene geschützte Metadaten werden zunächst entfernt. Kein Zugriff auf fremde/verborgene Angebote. Annahmezeitpunkt und vorhandener Kundenantwort-Fallback bleiben verfügbar.
- Vorhandene Desktop- und Mobilaktionen „Freigabe prüfen“ erhalten den Mandantenparameter; die bisherige pauschale Ausblendung entfällt für diese Aktion. Markup, Klassen, Platzierung und Beschriftungen stammen unverändert aus `app/Views/offers/index.php`; keine CSS-/JavaScript- oder Workflowänderung.

## Nachweise

- Synthetische MariaDB: `tenant_offer_list_metadata_mariadb_test.php` bestanden. Eigene/alle Angebote, Suche/Zählung, fremde und versteckte IDs, individuelle Verweigerung, globaler Sysadmin ohne Mitgliedschaft, Kontosperre, Rollenentzug und ausgeschaltete Policy. Listenaufrufe in echten READ-ONLY-Transaktionen.
- Bestehende `tenant_offer_scope_mariadb_test.php` bestanden: drei Objektmodi, beide Eigen-Kriterien, mehrere Rollen und Rechteentzug.
- `tenant_offer_list_view_test.php`, bestehende Freigabetooltip-/Downloadtests und PHP-Syntax aller sechs Paketdateien bestanden. Zwei anfänglich zu breite XPath-Prüfungen auf Navigation bzw. konkretes Filterformular begrenzt; fachliche Erwartungen unverändert.
- Fünf Bestands-Renderfälle vor/nach der Änderung bytegleich: normale Liste, persönliche Freigaben, Downloadanzeige, leere Liste, persönliche Suche. Nachweis `evidence/legacy-parity.json`.
- Chrome-Sichtprüfung der realen View mit synthetischen Daten und vorhandenen Assets: Desktop 1440×1000, mobil 390×844, Freigabefilter/-aktion, langer Titel, Downloadstatus und leere Desktopliste. Bestandskarte und Mandantenkarte verglichen. Kein horizontaler Überlauf im Freigabefall; mobile Freigabeaktion 44 px hoch. Keine neue Gestaltung.
- Design-Audit meldet weiterhin genau den bestehenden Inline-Style der Sammelzuordnungsaktion (Zeile 65); Grafikcheck 456 vorhandene projektweite Risikosignale. Beide Ausgaben gegen den unveränderten View-Vorstand identisch, keine neuen Meldungen. Diese vorhandenen Stellen werden im Bestandsschutz nicht beiläufig umgebaut.

## Offene Abnahme und nächster Schritt

Die Angebotsliste ist damit **noch nicht vollständig auf Betriebsparität**. Der bisherige Pilot blendet weiterhin PDF-/Bearbeitungsaktionen, Potential, Auswertungen und Verwaltungsaktionen aus; individuelle Statusdefinitionen sind im Mandantenpfad noch abzugleichen. Detail- und Freigabeaufrufe führen noch zu reduzierten Pilotansichten. Der direkte Freigabe-Leseaufruf verwendet dort derzeit das allgemeine Angebotsleserecht und zusätzlich das alte `offers.edit`; die Gleichheit mit `approval.view` ist vor Anschluss gesondert herzustellen. Der geprüfte Listenlink ist kein Nachweis für diesen nachfolgenden Ablauf.

Als nächstes diese bestehenden Detail-/Freigabewege einschließlich Rechten, sichtbaren Funktionen und historischen Freigabeständen aufnehmen und anpassen. Keine Aktivierung des bisherigen Piloten, keine Produktivabnahme behaupten. Rechtegates und produktive Workflows bleiben unverändert. Keine tatsächliche Freigabe, Nachricht, PDF-Erzeugung oder Angebotsänderung zur Prüfung ausgelöst.

## Paket und Rückweg

Sechs Quelldateien in `offer-list-reviewed.zip`; `offer-list.patch`, `baseline.json`, `manifest.json` und lokale Nachweise im Arbeitsordner. Vor späterer Übernahme aktuellen Projekt-/Serverstand mit den Baselines vergleichen und Paralleländerungen erhalten. Das Paket ist ein geprüfter Zwischenstand für die weitere isolierte Anbindung, kein Aktivierungspaket. Keine Datenbankmigration. Rückweg derzeit: isolierte Quellen verwerfen; kein Datenbank-Restore. Im uploadfähigen Projektordner wurden in diesem Schritt nur Projektunterlagen und Betriebshandbuch ergänzt.

Paket-SHA-256: `42b65913c16154d059fa502a75e3a4493428eccbeddfbd739664d540fea09057`.
