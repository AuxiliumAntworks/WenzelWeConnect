# Angebotsprüfliste im Mandantenzugriff

Stand 07.10.2026: isoliert geprüft und im Projektordner für den Nutzerupload bereitgestellt. Zwei Laufzeitdateien; keine Migration, keine neue Route und keine Aktivierung. **Nicht durch diesen Arbeitsschritt hochgeladen oder produktiv abgenommen.** Die vollständige bestehende Angebotsseite ist weiterhin nicht an den vorbereiteten Datenkoordinator angeschlossen.

## Verhalten und Grenzen

`TenantOfferChecklist::data()` verlangt eine laufende konsistente Lesetransaktion und prüft Betriebsfreigabe, aktiven Akteur, Mandant und Angebotsleserecht über `TenantOfferAccess`. Aussteller bleiben eigentums-/freigabegebunden; der Hauptkontakt muss zum Angebotsunternehmen gehören. Die bereits bestehende Objektsperre für Angebote ohne Unternehmen bleibt bestehen. Sie wird nicht durch abschaltbare fachliche Prüflistenregeln aufgehoben.

Die vorhandene `OfferValidationService` erhält einen frisch erfassten `OfferValidationSnapshot`: gemeinsame Struktur, Prüfgrundregeln und Länder, sichtbare aktive interne Kontakte des Angebotsmandanten sowie die bestehende Treibstoffstaffel. Sichtbarkeit verwendet weiterhin `show_on_pdf` mit dem bisherigen `show_on_offer`-Rückfall. Fremde, inaktive oder nicht mehr zugeordnete interne Kontakte erfüllen die Prüfung nicht. Ein aktiver globaler Sysadmin benötigt weder Mitgliedschaft noch Einzelgrant; Datensatzbezug, Mandantenkontext und technische Freigabe bleiben verbindlich.

Bausteine, Kategorien und Struktur sind global. Treibstoff nutzt unverändert zuerst die Bibliotheksstaffel und anschließend gespeicherte Angebotsinstanzen. Die Prüfung zählt gespeicherte Frachtpositionen und liest keine Tarif-/Zonenpreise nach: weder eine aktuelle Matrix noch eine historische Matrixverknüpfung wird als neue Pflicht verlangt. Private Tarifgrenzen bleiben in den tatsächlich Tarifdaten lesenden Positions-/PDF-/Kalkulationsdiensten erhalten. Diese Prüfliste ersetzt deren Integritätsprüfungen nicht.

`TenantOfferShowOverview` liefert zusätzlich `check`, `issueGroupCandidates` und `validationErrors` aus seiner bestehenden REPEATABLE-READ/READ-ONLY-Transaktion. Prüfmeldungen, Reihenfolge, Stufen, Module, Aktionsziele und Bausteinvorschläge bleiben erhalten. Kandidaten verleihen kein Bearbeitungsrecht. Bei einer fehlgeschlagenen Auswertung gilt `check=null`, keine Teilkandidaten und ein expliziter Fehler; ein späterer Seitenaufrufer darf daraus keine Freigabe ableiten. Fehlerdaten sind interne Koordinatordaten, keine neu veröffentlichte HTTP-Ausgabe.

## Nachweise

- Neun relevante Serverdateien vor und nach der Umsetzung ausschließlich lesend per SFTP verglichen, unverändert. Wissensgraph nicht erreichbar (`Transport closed`); begrenzte Quelltextanalyse als Rückfall.
- Native isolierte MariaDB: vorhandene Workflow-, Kopf-, Kontakt-, Zähler-, Positions-, Baustein- und Katalogregressionen bestanden. 23 vollständige bestehende Prüflistenreferenzen und zwölf Tagespreisprojektionen weiterhin identisch.
- Neuer Adapter: 21 exakt gleiche vollständige Prüflisten einschließlich Kandidaten; zwei absichtlich unternehmenslose Fälle durch die bestehende Objektgrenze abgewiesen. Konfigurierbare Regelaktivierung und Warnstufe zusätzlich mit gültigem Unternehmensbezug geprüft.
- Interne Kontakte: Sichtbarkeitsvorrang, alte Sichtbarkeit, fremde/inaktive Kontakte, ausdrückliche Zuordnung und deren Entzug. Ausstellerfreigabe/-entzug, Hauptkontaktbezug, fremde/verborgene Angebote, Betriebsflag, Rechteentzug, Sysadmin trotz individueller Verweigerung/fehlender Mitgliedschaft, gesperrtes Konto und Sysadmin-Rollenentzug geprüft.
- Parallel über eine zweite Verbindung geänderte Rechte, Kontakte und Prüfregeln bleiben innerhalb der Seite konsistent; der nächste Zugriff sieht die Änderungen. Kein globaler PDO-Rückfall, keine Daten-/Schemaänderung, keine Rekonstruktion von Preisen. Technischer Fehler liefert keine positive oder teilweise Prüfung.
- Sechs geänderte/neue PHP-Dateien syntaktisch geprüft. Keine Oberfläche, Beschriftung, CSS, JavaScript oder PDF geändert. Kein Echtversand, keine operative Teständerung. Browser-/Produktivabnahme der Gesamtseite bleibt offen.

Evidenz: `/private/tmp/weconnect-offer-checklist-67bra01e/evidence/`. Maschinenbericht: `_docs/mandantenfaehigkeit/angebotspruefung-mandantenzugriff-2026-10-07.json`.

## Nutzerupload und Rückweg

Diese zwei zusammengehörigen Laufzeitdateien in dieser Reihenfolge hochladen:

1. `app/Tenancy/TenantOfferChecklist.php`
2. `app/Tenancy/TenantOfferShowOverview.php`

Voraussetzung sind die bereits bereitgestellten Snapshot-/Struktur-/Katalogdienste und die bestätigte globale Katalogregel; deren relevante Serverdateien wurden bei diesem Paket als mit dem Projekt identisch festgestellt. Vier Regressionstestdateien und Dokumentation sind ebenfalls im Projektordner enthalten. Kein Schema-/Datenlauf und keine Flagänderung erforderlich. Keine automatische Aktivierung der vollständigen Detailseite vornehmen.

Vor Upload die vorhandene Übersichtdatei sichern; bei Rücknahme zuerst deren gesicherten Stand wiederherstellen. Die neue, dann unbenutzte Prüflistenklasse kann verbleiben. Keine Datenbank zurückspielen. Zwischenzeitliche Änderungen an der Übersicht vor einer Rücknahme abgleichen.

Das kumulative Manifest `_manual/angebotsversand-backend-upload.json` bleibt für einen pauschalen Komplettupload gesperrt: die bereits dokumentierte Herkunftsprüfung zweier anderer Dateiabweichungen ist separat offen. Dieses abgegrenzte Delta erfordert keinen Komplettupload.

## Offen / nächster Abschluss

Die Prüflistendaten sind an den vorbereiteten Detailkoordinator angeschlossen. Offen sind die vollständige Anbindung der bestehenden Ansicht einschließlich Kommentare/Notizen, weiterer Aktionen, Portallinks und Freigabedaten sowie Desktop-/Mobil-/Produktivabnahme. Die noch unbeantwortete historische Disponentenanzeige bleibt gesondert offen. Es wird kein neuer Freigabe- oder Versandweg aktiviert.
