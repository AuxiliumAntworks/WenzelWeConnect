# Angebotsdetail: gespeicherte Positionen und Frachtzeilen

Stand 07.10.2026: `TenantOfferShowOverview` liefert zusätzlich die bisherigen `items` und `freightLines` in derselben schreibgeschützten Momentaufnahme wie Kopf/Kontakte/Zähler. Isoliert nativ geprüft und im normalen Projektordner zum Nutzerupload bereitgestellt. **Noch keine Routenanbindung oder Aktivierung. Bausteinanzeige und allgemeine Vollständigkeitsprüfung sind nicht Bestandteil dieser fertigen Teilprüfung.** OP-008 bleibt offen.

## Umfang und Bestandsschutz

Normale Angebotspositionen behalten sämtliche gespeicherten Felder und die Sortierung `sort_order,id`. Frachtzeilen behalten ebenfalls sämtliche gespeicherten Werte sowie die bisherigen Anzeigealiase `tariff_name`, `country_code`, `zone_name` und `row_label`. Die bestehende reine Schema-Bereitschaftsprüfung `FreightMatrixCatalogService::tariffReady($pdo)` bleibt maßgeblich.

**Keine Neuberechnung, keine Matrixrekonstruktion und keine Forderung nach einer Angebotsmatrix für diese Zeilenanzeige.** Aktuelle Tarifpreise werden nicht als Ersatz für gespeicherte Nettopreise, Summen, Abschläge oder Mengen verwendet. Doppelte Quellverweise bleiben bestehen. Inaktive Tarifquellen und eigene inaktive Bausteine werden nicht aus der historischen Liste entfernt. Gelöschte Tarif-/Zonen-/Preiszeilen-/Bausteinquellen lassen die gespeicherte Frachtzeile mit den bisherigen leeren Quellen-Anzeigealiasen lesbar; keine automatische Reparatur oder Datenänderung.

Noch vorhandene, tatsächlich angezeigte Tarifquellen einschließlich der Eltern von Zone und Preiszeile benötigen Eigentum oder ausdrückliche Mandantenfreigabe. Ein vorhandener Bausteinbezug muss zum Angebot gehören; vorhandene Zonen-/Preiszeilenbezüge müssen zum gespeicherten Tarif gehören. Bei einem unzulässigen Bezug wird die gesamte Frachtliste zurückgehalten und ein Fehler in `positionErrors` geliefert; die unabhängig gültigen normalen Positionen bleiben verfügbar. Keine fremden Quellenbezeichnungen und keine teilweise veröffentlichte Frachtliste. Die spätere vollständige Seitenkoordination muss `positionErrors` in den vorhandenen Abschnittsfehlerweg aufnehmen; dieser Dienst trifft keine Sendefähigkeitsentscheidung.

Übergeordneter Zugriff bleibt `TenantOfferAccess` mit aktuellem Akteur/Mandanten/Angebot und Leserecht innerhalb der Transaktion. Aktiver globaler Sysadmin ohne Mitgliedschaft darf lesen; Kontosperre und Rollenentzug bleiben wirksam. Berechtigung ersetzt keine gültigen Datensatzbezüge oder Ressourcenfreigaben für die Angebotsverarbeitung.

## Nachweise

- Sieben Serverdateien vor/nach der Umsetzung ausschließlich per SFTP gelesen; identischer Referenzstand. Die bereits vorhandene Testreferenz `OfferShowDataServiceOverviewReference` stimmt bis auf den Klassennamen exakt mit dem gelesenen Serverdienst überein.
- Acht native Vergleiche der vollständigen `items`-/`freightLines`-Datenprojektionen: nicht bereites Tarifschema, leere Listen, gespeicherte Preise mit doppelten Quellverweisen ohne eigene Angebotsmatrix, inaktiver Tarif, inaktiver eigener Baustein, gelöschte Quellen, manuelle Fracht ohne Quellen und ausdrücklich freigegebener fremder Tarif.
- Gespeicherte Preise 20,89/25,76 bleiben erhalten, obwohl der aktuelle synthetische Tarifpreis 999,99 beträgt. Fremde Angebotspositionen erscheinen nicht; Reihenfolge und Felder bleiben gleich.
- Fremder Tarif, fremde Zone/Preiszeile, falsche Zone/Preiszeile innerhalb freigegebener Kataloge und fremder Angebotsbaustein geprüft. Fehler enthalten keine fremden Quellenbezeichnungen. Eigentumswechsel, ausdrückliche Freigabe und deren Entzug geprüft.
- Zwei Datenbankverbindungen ändern gespeicherten Frachtpreis und Tarifnamen gleichzeitig. Der laufende Abruf bleibt konsistent beim alten Stand, erst der nächste zeigt beide neuen Werte. Gespeicherter Angebotsinhalt einschließlich Matrix-/Zelldaten und Kataloge bleibt beim Lesen unverändert.
- Sysadmin ohne Mitgliedschaft, Kontosperre und Rollenentzug geprüft. Elf Kopf-/Versions-, sieben Ansprechpartner- und fünf Zähler-/Vorlagenvergleiche sowie die bestehende Angebots-Workflowkette bestehen ebenfalls. Ausschließlich synthetische Daten auf eigener socketgebundener MariaDB 10.11 ohne Ereignisjobs; vier PHP-Dateien syntaktisch geprüft.
- Wissensgraph nicht erreichbar (`Transport closed`); abgegrenzte Quelltextanalyse verwendet.

Die Referenzprüfung vergleicht hier nur die beiden Positionsprojektionen aus `sections()`, **nicht** deren Bausteine, Vorlagenauswahl oder `check`-Ergebnis. Keine View/CSS/JS/PDF-Änderung und keine Browser-, Desktop-/Mobil- oder Produktivabnahme. Prüfbericht: `_docs/mandantenfaehigkeit/angebotsdetail-positionen-fracht-2026-10-07.json`; Evidenz: `/private/tmp/weconnect-offer-positions-z435mokm/evidence/`.

## Upload und offene nächste Anbindung

Delta: **`app/Tenancy/TenantOfferShowOverview.php` ersetzen.** Drei Testdateien und Dokumentation gehören zum Nachweis. Kumulativer Uploadumfang/Abhängigkeiten: `_manual/angebotsversand-backend-upload.json`. Keine Migration, Einstellung oder Aktivierung in diesem Delta. Den Upload startet der Nutzer; Bereitstellung ist keine Bestätigung des Uploads oder der produktiven Abnahme.

Offen: vollständige Bausteinaufbereitung einschließlich mandantenbezogener Struktur-/Bibliotheksregeln und Prüfergebnis. `OfferBlockOrderingService` nutzt bei der Bestandsaufbereitung globale Strukturregeln; `OfferValidationService::checklist()` liest zusätzlich Bibliotheksdefaults und Einstellungen. Diese Dienste nicht ungeprüft aus der neuen Detailansicht aufrufen. Vor Anschluss gleiche Nummerierung, Reihenfolge, Hinweise und Fachbedingungen unter korrektem Ressourcenzugriff nativ vergleichen. Kommentare/Notizen, Pflegeaktionen, historische Disponentenentscheidung und gesamte Seitenkoordination bleiben ebenfalls offen.

Rückweg vor Anbindung: Klasse ungenutzt lassen oder nur den gesicherten vorherigen Dateistand wiederherstellen. Keine Datenbank-Rücksicherung.
