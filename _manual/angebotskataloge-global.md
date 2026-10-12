# Globale Angebotskataloge verwenden

Stand 07.10.2026: Nutzerentscheidung umgesetzt und isoliert geprüft. Zwei Laufzeitdateien liegen im Projektordner zum Nutzerupload. **Nicht durch diesen Arbeitsschritt hochgeladen, nicht produktiv abgenommen.** Keine neue Route, Migration, Einstellung oder zusätzliche Betriebsfreigabe. Nach Upload gilt die bestätigte Katalognutzung in bereits freigegebenen Angebotswegen; die vollständige Angebotsdetailanbindung bleibt offen.

## Verbindliche Trennung

| Verwendung | Kataloge / Ressourcenarten |
| --- | --- |
| Für alle Mandanten unmittelbar verwendbar, ohne Einzelfreigabe | Leistungen (`service`), Bausteine (`block`), Bausteinvorlagen (`block_template`), Angebotsstruktur (`structure_rule`) |
| Weiterhin Eigentum oder ausdrückliche Mandantenfreigabe erforderlich | Aussteller (`company`), sonstige Angebotsvorlagen (`template`), Textvorlagen (`text_template`), Tarifmatrizen (`tariff`), Zonenmodelle (`zone_model`) |

Die gemeinsame `TenantOfferResources` verwendet eine ausdrückliche Positivliste. Unbekannte Arten erhalten keinen globalen Rückfall. Globale Einträge müssen tatsächlich im Quellkatalog vorhanden sein; auch der übergebene Mandant muss existieren. Alte Eigentums-/Freigabezeilen werden ignoriert, aber nicht gelöscht oder umgeschrieben. Sortierung, übergebene Datenfelder und Stapelabfragen bleiben erhalten. Die Ressourcenschicht erteilt keine Aktionsrechte: Anmeldung, Benutzer-/Sysadmin-Prüfung, Angebotszugriff, Bearbeitungsrecht, Betriebsfreigaben und Zustandsprüfungen bleiben bei den bestehenden Aufrufern. Aktivitätsfilter verbleiben ebenfalls dort; historische Referenzen auf inaktive vorhandene Katalogeinträge werden nicht pauschal gesperrt.

Damit verwenden Formularaufbereitung, Anlage/Bearbeitung, Kopieren/Versionieren, automatische Einleitung/Struktur, Baustein-/Vorlagenauswahl und PDF-Aufbereitung dieselbe Regel, soweit sie bereits diese gemeinsame Prüfung aufrufen. Direkte Ressourcen-SQL außerhalb dieses Dienstes betrifft weiterhin Aussteller oder Textvorlagen und wurde nicht globalisiert. Globale Prüfgrundregeln, Kategorien und Länder behalten ihre bereits dokumentierte gemeinsame Geltung.

Ein globaler Baustein macht seine Tarif-/Zonen-/Textvorlagenverweise nicht global: Die bestehenden transitiven Einzelprüfungen bleiben erhalten. Gespeicherte Preise, operative Angebotsdatensätze, Kundenkontakte im Angebotskontext, Freigaben und Archive bleiben unverändert mandantenbezogen.

## Übernahmetool

`TenantOfferResourceOwnership` inventarisiert die vier globalen Kataloge separat unter `global_catalogs`. Die bisherigen Summen und Zuordnungen betreffen nur die fünf geschützten Ressourcenarten. Globale Einträge werden nicht neu Wenzel zugeordnet; bestehende Registrierungen und Freigaben bleiben unverändert. Konfliktprüfung, Sperre bei aktivem Arbeitsbereich und Wiederholbarkeit für die geschützten Arten bleiben wirksam. **Für dieses Paket ist kein Lauf des Übernahmetools erforderlich.** Keine Datenmigration oder Bestandsbereinigung ausführen.

## Nachweise

- Zwölf betroffene Serverdateien vor und nach der Umsetzung ausschließlich lesend per SFTP abgeglichen; unveränderte Referenz. Wissensgraph wegen `Transport closed` nicht verfügbar, deshalb begrenzte Quelltext-/Aufruferanalyse.
- Native MariaDB: bestehende Angebots-Workflowkette, vollständige Kopf-/Kontakt-/Zähler-/Positions-/Baustein-/Katalogvergleiche sowie 23 vollständige Prüflistenreferenzen und zwölf Tagespreisprojektionen bestanden. Bestehende private Tarif-/Zonen-, Fremdangebots-, Rollen-, Kontosperr- und Sysadmin-Grenzen bleiben geprüft.
- Globale Auswahl unabhängig von fehlender Registrierung, anderem früherem Eigentümer sowie vorhandener/entzogener Altfreigabe; Aktivität, 50er-Trefferlimit und Kontakt-Platzhaltervorrang bleiben erhalten. Neue Snapshots sehen Katalogänderungen, laufende Lesetransaktionen bleiben konsistent.
- Automatische Einleitung und neun native Strukturreferenzen bestanden, einschließlich fehlendem Bearbeitungsrecht, fremdem Angebot, Statussperren und atomarem Rückrollen bei Fehlern/Rechteentzug. Nur die ausdrücklich überholten Katalog-Freigabeerwartungen wurden in den Regressionen ersetzt.
- Native Übernahmeprüfung: nur fünf geschützte Arten, vier globale Kataloge ohne Neuregistrierung, Wiederholung ohne zusätzliche Änderungen, private Eigentumskonflikte und Erhalt alter globaler Registrierungen. Zusätzlicher PDF-Test: globaler Baustein mit fremdem Tarif bleibt für dessen nicht berechtigten Mandanten gesperrt; explizite Tariffreigabe und Entzug wirken weiterhin.
- Eigenständige Positiv-/Negativprüfung aller neun Ressourcenarten, fehlender Quellzeilen und unbekanntem Mandanten; 1.101 globale Einträge in drei Stapelabfragen. Vier eigenständige Regressionen und zehn PHP-Syntaxprüfungen bestanden.
- Ausschließlich synthetische Daten in eigener socketgebundener MariaDB 10.11, keine Ereignisjobs und kein Echtversand. Keine Views, CSS, JavaScript, PDF-Inhalte oder Layouts geändert. Datenvergleiche ersetzen keine spätere Browser-/Produktivabnahme der Gesamtanbindung.

Evidenz: `/private/tmp/weconnect-global-catalogs-g49zn71w/evidence/`. Bericht: `_docs/mandantenfaehigkeit/angebotskataloge-global-2026-10-07.json`.

## Nutzerupload

Nur diese zwei zusammengehörigen Laufzeitdateien in dieser Reihenfolge hochladen:

1. `app/Tenancy/TenantOfferResources.php`
2. `app/Tenancy/TenantOfferResourceOwnership.php`

Acht Testdateien und Dokumentation sind zusätzlich im Projekt bereitgestellt. Kumulatives Manifest: `_manual/angebotsversand-backend-upload.json`; dessen bereits dokumentierte Herkunftsprüfung zweier älterer Dateiabweichungen bleibt vor einem Komplettupload offen. Dieses Delta erfordert keinen Komplettupload.

Bestehende zwei Serverdateien sichern. Ein Rückweg auf die alte Zugriffspolitik ist nur vor neuer Nutzung globaler Kataloge durch weitere Mandanten ohne neue Einschränkungen möglich. Nach solcher Nutzung würde die alte Prüfung neu entstandene, fachlich gültige Bezüge sperren: dann vorwärts korrigieren bzw. konkrete zwischenzeitliche Bezüge prüfen, nicht blind zurückrollen oder die Datenbank zurückspielen.

## Nächster Abschluss

Die Katalogentscheidung ist in der gemeinsamen Ressourcenprüfung umgesetzt. Offen: den vorbereiteten vollständigen Prüflisten-Snapshot mit aktuellem Angebots-/Akteurzugriff, mandantenbezogenen internen Kontakten und geschützten Tarifbezügen koordinieren und `check`/Prüfkandidaten in die bestehende Gesamtseite integrieren. Historische Disponentenanzeige, Kommentare/Notizen, weitere Seitenaktionen und produktive Desktop-/Mobilabnahme bleiben in OP-008 geführt.
