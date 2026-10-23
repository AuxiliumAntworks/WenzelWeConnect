# Reine Paketleistungen in der Leistungsdatenbank filtern

21.10.2026: isoliert lokal umgesetzt und geprüft; zwei Laufzeitdateien im normalen Projektordner zum Nutzerupload bereitgestellt. Kein Agenten-Upload, keine produktiven Schreibtests. Produktive Abnahme nach Upload offen.

## Bedienung und Umfang

Unter `/system/settings/services` bietet der bestehende Filter **Frachtart** unmittelbar nach „Stückgut“ die Option **Nur Paket**. Sie zeigt ausschließlich Zusatzleistungen/Zuschläge mit Frachtart Stückgut und gespeicherter Zuordnung `piece_goods_scope=parcel`. „Stückgut einschließlich Paket“, Standard-Stückgut und Laufzeiten sind ausgeschlossen. Ein Paketbegriff im Titel oder die Preiseinheit „je Paket“ ersetzt keine Zuordnung. Aktive und inaktive Einträge bleiben wie bisher sichtbar.

Freitext, Typkategorie und Sparte werden kombiniert. Auswahl bleibt beim Aktualisieren, Bearbeiten und nach Speichern/Deaktivieren erhalten; Zurücksetzen entfernt alle Filter. Alias `/system/offers/services` ist ebenfalls berücksichtigt. Stückgut-Gesamtfilter, Zuordnungsformular, verknüpfbare Leistungen und Angebotskopien bleiben unverändert. Paket wird keine neue gespeicherte Frachtart.

Bestehendes `uk-select` im unveränderten Filterraster; keine CSS-/JS-Änderung und keine neue Asset-Version erforderlich. Kopf-Rücksprung bleibt im gemeinsamen Header. Bestehende helle Filterfläche und lokale Radien weichen von neueren allgemeinen Designregeln ab; gemäß Bestandsschutz in diesem reinen Auswahlauftrag nicht umgestaltet.

## Upload und Rückweg

Nur diese Dateien hochladen (SHA-256 in `leistungen-paketfilter-upload.json`):

1. `app/Services/OfferServicesSettingsService.php`
2. `app/Views/settings/services.php`

Service zuerst, danach View; Dateien jeweils vollständig übertragen/atomar ersetzen. Keine neue Migration. Vorhandene Paketzuordnung aus Migration 411 ist Voraussetzung für die sichtbare Option und wurde auf der aktuellen Produktivseite bestätigt. Ohne Spalte wird die Option nicht angeboten; ein direkter `__parcel`-Aufruf liefert keine irreführende Gesamtliste.

Beide Serverdateien vor Umsetzung heruntergeladen und unmittelbar vor Bereitstellung erneut per SHA-256 mit der Ausgangsbasis verglichen: identisch. Lokale parallele Änderungen erhalten. Reguläre Dateisicherung vor Upload; Rückweg durch Wiederherstellen genau dieser beiden Ausgangsdateien, keine Datenbank-Rücksicherung. Bei späterem Upload Serverstand erneut abgleichen. Nutzer startet Upload; danach normal neu laden und Filter mit Zusatzleistungen/Zuschlägen sowie Desktop/Mobil lesend prüfen. Kein operativer Testdatensatz erforderlich.

## Nachweise und Grenzen

Arbeitskopie und Ausgangssicherung: `/private/tmp/weconnect-parcel-filter-20261021/`. Synthetische SQLite-Daten, keine Produktivkonfiguration in der Arbeitskopie.

- `offer_service_parcel_filter_test.php`: exakte Zuordnung, falsche Frachtart/Typ, gemeinsame Zuordnung, aktive/inaktive Einträge, kombinierte Suche/Sparte/Typ, leere Ergebnisse, Bearbeiten/Aktualisieren/Zurücksetzen, Speicher-/Deaktivierungsrückleitung, beide Routen und fehlende Schemaspalte bestanden. Authentifizierungsgrenzen im Filtertest gestubbt.
- `offer_service_search_test.php`, `offer_service_piece_goods_scope_settings_test.php` und `offer_service_piece_goods_scope_access_test.php` bestanden; letzterer prüft echte Auth/SysadminAccess-Grenzen mit Sysadmin ohne Einzelgrant, normalen Benutzern, gesperrtem Konto und Rollenentzug.
- PHP-Syntax bestanden. Grafikrichtlinien-Check: 468 vorhandene Risikosignale vorher/nachher; keine neue Gestaltung.
- `offer_services_settings_new_structure_test.php` scheitert vor und nach dieser Änderung identisch mit „Bausteine filtern Leistungen nicht nach Typkategorie.“ Kein grüner Gesamttestlauf behauptet.
- Produktiven Ausgangszustand lesend aufgenommen. Lokale Browserprüfung 1440 px und 390 px: Filter ausgeführt, lange Bezeichnung und leere Ergebnisse geprüft. Desktop-Filter fluchten bei gleicher Höhe 44 px; mobil gleiche Breite 321 px, einspaltig, kein horizontaler Überlauf. Rücksprung jeweils einmal im Header. Vollständige Leistungsbearbeitung und produktive Zielansicht nach Upload nicht neu abgenommen; keine Änderung an deren Feldern.

Performance: vor/nach weiterhin exakt eine Katalogabfrage je Listenaufruf in den isolierten Prüfungen. Neuer Vergleich nutzt bereits geladene Metadaten ohne zusätzliche Datenbank-, Datei- oder externe Zugriffe. Bestehende vollständige Katalogladung nicht erweitert/umgebaut; keine Laufzeitverbesserung behauptet.

## Sicherheit und NIS2

Reiner Anzeigefilter hinter unveränderten Login-, Modul- und Berechtigungsgrenzen; keine zusätzlichen Datenzugänge, Schreibrechte, Abhängigkeiten oder Runtime-URLs. Bestehende Mandanten-/Sysadmin-/CSRF-Prüfungen bleiben erhalten. Schemaerkennung weiterhin über `DatabaseSchema`. Keine neue Schemaprüfung je Datensatz.

Offizielle Einordnung am 21.10.2026 anhand der [Bundesamt-FAQ](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html) geprüft: NISG 2026 seit 01.10.2026 vollständig in Kraft, Maßnahmen ab diesem Zeitpunkt gefordert. [NIS2-Richtlinie](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) referenziert; Volltextabruf durch JavaScript-Prüfung begrenzt. Konkrete Betreiberbetroffenheit weiterhin organisatorisch zu klären; dieser Filterauftrag entscheidet darüber nicht und behauptet keine Konformität. Betriebszuständigkeiten, Sicherung/Wiederherstellung und Vorfallmeldungen gemäß `07-sicherheit-und-notfall.md`.
