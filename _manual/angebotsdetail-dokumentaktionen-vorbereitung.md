# OP-008: Dokumentrechte, Personenauswahl und Formularbindung

**Stand 16.10.2026: Backend lokal geprüft und zum Nutzerupload bereitgestellt. Keine Rechtevergabe, kein Upload, keine HTTP-/Verwaltungsanbindung, keine Aktivierung oder produktive Abnahme.**

## Bestätigte Entscheidungen

Der Nutzer hat am 16.10.2026 für die angebotsgebundenen Kundendokumente entschieden:

- Neue Prüfer und interne Empfänger müssen Zugriff auf das konkrete Angebot haben; aktive globale Sysadmins sind eingeschlossen.
- Dokumentaktionen erhalten eigene Rechte je Aktion. Das bisherige `customers.edit` und normale Angebotsrechte sind keine automatische Vergabe dieser Dokumentrechte.

Diese Entscheidungen gelten weiter und müssen beim nächsten Arbeitspaket nicht erneut erfragt werden. Historische Prüfer, Entscheider und Empfänger bleiben unabhängig von der neuen Auswahlliste erhalten. Externe Empfänger werden durch dieses interne Auswahlpaket nicht neu festgelegt.

## Rechtekatalog

`TenantOfferCustomerDocumentActionCatalog` definiert zehn getrennte Schreibrechte im vorhandenen Mandanten-/Angebotsberechtigungsmodell (`action.offers.` vor jedem Schlüssel):

| Schlüssel | Funktion |
| --- | --- |
| `documents.upload` | Kundendokument hochladen |
| `documents.edit` | Kundendokument bearbeiten |
| `documents.version.restore` | Dokumentversion wiederherstellen |
| `documents.approval.request` | Interne Prüfung anfordern |
| `documents.approval.approve` | Dokument freigeben |
| `documents.approval.reject` | Dokument ablehnen |
| `documents.release` | Öffentlich freigeben |
| `documents.revoke` | Öffentliche Freigabe widerrufen |
| `documents.send.external` | Extern senden |
| `documents.send.internal` | Intern senden |

Die bestehende kombinierte Aktion `release_and_send` benötigt sowohl `documents.release` als auch `documents.send.external`. Die anderen acht vorhandenen `document_action`-Werte werden eindeutig einem Einzelrecht zugeordnet. `documents.view`, `documents.download` und `documents.remove` bleiben die vorhandenen eigenständigen Dokumentrechte; keine parallelen Kennungen.

`OfferActionCatalog::requiredLevel()` erkennt die separaten Dokumentkennungen und verlangt Schreibdatenstufe 3. Die gemeinsamen Resolver prüfen damit weiterhin Rollen-/Benutzergrants, persönliche Verweigerung, Objektumfang, Mandant, aktives Konto und globale Sysadmin-Ausnahme. Unbekannte Kennungen bleiben ungültig. Es werden keine Grants, Mitgliedschaften oder Rollenstandards angelegt/geändert.

Der bestätigte ursprüngliche 39-Aktionen-Katalog, seine Entwürfe und seine Verwaltung bleiben unverändert. **Die zehn neuen Rechte erscheinen noch nicht in einer Verwaltungsoberfläche.** Die gesonderte wartbare Vergabe einschließlich eigener Formular-/Versionsbindung und Audit ist das nächste erforderliche Teilpaket. Vor diesem Anschluss keine manuellen Datenbankgrants als Einführungsweg verwenden und keine Dokumentaktionen freischalten. Dadurch bleiben auch bereits offene Formulare der bisherigen 39-Aktionen-Verwaltung unverändert verwendbar.

## Auswahl und Formularbindung

`TenantOfferCustomerDocumentPeople::data()` prüft den handelnden Benutzer mit `view`/`documents.view` und den ausdrücklichen Dokument-/Angebots-/Mandantenbezug. Innerhalb einer eigenen READ-ONLY-Momentaufnahme werden nur aktive Benutzer zurückgegeben, denen der gemeinsame Zugriffsdienst das konkrete Angebot zum Lesen freigibt. Eine Mitgliedschaft oder gleiche Rolle allein genügt bei fehlendem Objektzugriff nicht. Globale Sysadmins benötigen keine Mitgliedschaft oder Einzelgrants; Konto-/Rollenentzug wirken bei der nächsten Abfrage. Die bestehenden Felder für Name, strukturierte Namen und E-Mail sowie die Namenssortierung bleiben erhalten.

Auswahl ist keine Freigabeentscheidung und keine Rechtevergabe. Ein auswählbarer Benutzer erhält dadurch weder Dokument-Schreibrechte noch automatisch den Status eines Prüfers. Die spätere schreibende Aktion muss übermittelte Empfänger erneut in ihrem aktuellen Transaktionskontext prüfen. Die historische Detailmomentaufnahme wird nicht mit der neuen Kandidatenliste gefiltert.

`TenantOfferCustomerDocumentForm` verwendet den vorhandenen `PermissionFormContext`. Die Signatur bindet Benutzer, Mandant, Angebot, Dokument, konkrete bestehende Dokumentaktion, Arbeitsbereichsrevision, erwarteten Dokumentstand und eine neue Anfragekennung. Veränderte IDs/Aktion, ein anderer Sitzungsschlüssel, ein gewechselter Arbeitsbereich, abgelaufene oder beschädigte Kontexte werden abgewiesen. Die bestehende Gültigkeitsdauer des gemeinsamen Bausteins beträgt eine Stunde.

Der Formularbaustein ist ausschließlich eine Integritätsprüfung. Er ersetzt keine Anmeldung/MFA/Geräteprüfung, CSRF-Prüfung, aktuelle Berechtigungsprüfung, Dokument-/PDF-Integrität, fachlichen Zustandsregeln oder atomare Protokollierung. Die Anfragekennung ist für spätere dauerhafte Wiederholungsbehandlung vorbereitet; die Signaturprüfung allein verhindert keinen wiederholten Versand. Der erwartete Stand muss später aus dem vollständigen fachlichen Snapshot berechnet und beim Schreiben verglichen werden. Keine bestehenden Formulare wurden geändert oder nachträglich ungültig gemacht.

## Prüfungen

- 30 native synthetische MariaDB-Prüffälle: alle zehn Rechte standardmäßig nicht vergeben; ausdrückliche Einzelvergabe, Datenstufe, persönliche Verweigerung, Mandanten-/Objektgrenzen; globale Sysadmins ohne Mitgliedschaft, Konto-/Rollenentzug und keine Superadmin-Vererbung. Der unveränderte 39-Aktionen-Rollenstandard vergibt keine der neuen Rechte.
- Kandidaten mit und ohne Angebotszugriff, Zuweisung, strukturierten Namen, Entzug von Angebotssicht/Mitgliedschaft/Konto/Sysadminrolle und falschen Dokumentbezügen geprüft. Historische gesperrte Prüfer bleiben in der Detailhistorie erhalten. Die Auswahl führt ausschließlich SELECT/SHOW/SET TRANSACTION aus und verändert keine Tabellen; eigene Transaktionen werden geschlossen.
- 40 Formularprüfungen: alle neun bisherigen Aktionen, manipulierte/falsche/fehlende IDs und Parameter, Arrayeingaben, andere Sitzung, anderer Benutzer/Mandant/Angebot/Dokument/Arbeitsbereich, falscher Formulartyp, ungültiger erwarteter Stand/Anfragekennung, Ablauf, übergroßer Kontext und schwacher/fehlender Schlüssel. Neue Formulare erhalten unterschiedliche Anfragekennungen; Verifikation hat bewusst keine dauerhafte Wiederholungszustandswirkung.
- Bestehende Angebotsrechte-Regression mit 195 Rollen-/Aktionskombinationen bestanden. Bestehende Rollenentwurfsregression mit Delegation, Selbstschutz, Widerruf, Versionskonflikt, Audit und Rollback bestanden. Acht PHP-Syntaxprüfungen bestanden.
- Neun unveränderte Serverreferenzen vor Bearbeitung und vor Übergabe ausschließlich lesend per SFTP abgeglichen; keine zwischenzeitliche Abweichung. Keine produktiven Daten/Grants/Schalter abgefragt oder geändert.

Nachweise: `_docs/pruefnachweise/angebots-dokumentaktionen-vorbereitung/`. Arbeitskopie: `/private/tmp/weconnect-document-action-form-20261016`. Tests: `php tests/tenant_offer_customer_document_form_test.php`, `php tests/tenant_offer_customer_document_actions_mariadb_test.php`, `php tests/offer_action_permissions_mariadb_test.php` und `php tests/offer_role_draft_mariadb_test.php`. Datenbanktests ausschließlich mit der synthetischen lokalen Socket-Instanz; eigene Testdatenbanken werden entfernt. Keine Nachrichten, Freigaben oder öffentlichen Links ausgelöst.

## Nutzerupload und offene Schritte

Vier Laufzeitdateien in der Manifestreihenfolge (`angebotsdetail-dokumentaktionen-vorbereitung-upload.json`):

1. `app/Tenancy/TenantOfferCustomerDocumentActionCatalog.php`
2. `app/Tenancy/OfferActionCatalog.php`
3. `app/Tenancy/TenantOfferCustomerDocumentPeople.php`
4. `app/Tenancy/TenantOfferCustomerDocumentForm.php`

Zuerst den neuen Dokumentkatalog hochladen, danach den um dessen Auflösung erweiterten gemeinsamen Katalog. Keine Migration, keine neuen Rollen-/Benutzergrants und keine Schalteränderung. Der Nutzer startet den Upload selbst. Vor Upload den bisherigen gemeinsamen Katalog sichern und das Nichtvorhandensein der neuen Klassen festhalten. Rückweg vor späterer Anbindung: gemeinsamen Katalog wiederherstellen und ungenutzte neue Klassen entfernen. Keine Datenbankrücksicherung. Tests, Dokumentation und Nachweise sind keine Laufzeitvoraussetzungen.

Offen: wartbare Vergabe der eigenen Dokumentrechte; gemeinsame Seitendaten und aktuelle Aktionsanzeige; signierte vorhandene Formulare; transaktionales Speichern/Freigeben/Wiederherstellen einschließlich aktueller Empfängerprüfung; idempotenter Versand, externe Links und Fehlernachweise; vollständige HTTP-/Desktop-/Mobil-/Zielsystemabnahme. Die bestehende Detailseite und Dokumentenroute werden durch dieses Paket nicht angeschlossen. Kein Design, Layout, Rücksprung, Auswahlbedienelement, Textarea oder PDF geändert; keine neue visuelle Abnahme behauptet.

## Sicherheit und Betrieb

Beitrag zur NIS2-Arbeit: getrennte explizite Aktionen ohne automatische Rechtevergabe, aktuelle Mandanten-/Objekt-/Sysadminprüfung, Empfängerkreis nach bestätigtem Angebotszugriff, schreibfreie Auswahl und signierte Kontextbindung. Keine neuen Secrets, externen Runtime-URLs oder Abhängigkeiten. Gemeinsame Anmeldung/Geräte-/MFA-Regeln, atomare Auditierung, Vorfallbehandlung und Wiederherstellung bleiben beim späteren HTTP-/Schreibanschluss nach `_manual/07-sicherheit-und-notfall.md` nachzuweisen. Rechtliche Betroffenheit und organisatorische Pflichten bleiben gesondert; keine NIS2-Konformitätsbehauptung.
