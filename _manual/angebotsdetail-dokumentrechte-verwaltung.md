# OP-008: Verwaltung eigener Dokumentrechte – Backend

**Stand 16.10.2026: isoliert geprüft und im Projektordner zum Nutzerupload bereitgestellt. Keine HTTP-/Oberflächenanbindung, kein Upload, keine produktive Migration, Rechtevergabe oder Aktivierung durch den Agenten.**

## Umfang und Bestandsschutz

Die bestätigten zehn eigenen Dokumentrechte können mit `TenantOfferCustomerDocumentAdministration` je Mandant für eine Rolle oder als persönliche Ausnahme gelesen und gespeichert werden. Zulässige Werte sind `inherit`, `allow` und `deny`; exakt die zehn Dokumentkennungen sind erforderlich. Die vorhandenen 39 Angebotsrechte, Rollenentwürfe, Datenstufen und Objektumfänge bleiben unverändert. Die Auswahl neuer Prüfer und interner Empfänger bleibt nach Nutzerentscheidung auf Benutzer mit Zugriff auf das konkrete Angebot einschließlich aktiver globaler Sysadmins begrenzt; dieses Paket ändert diese Auswahl nicht.

Die Verwaltung verwendet dieselbe Angebotsdelegation mit Verwaltungsstufe 3 wie `OfferActionAdministration`. Normale delegierte Administratoren dürfen weder eigene Ausnahmen noch eigene zugewiesene Rollen ändern. Aktive globale Sysadmins können alle Mandanten einschließlich eigener Rollen administrieren, ohne zusätzliche Mitgliedschaft oder Delegation. Konto-, Rollen-, Mitgliedschafts- und Delegationsentzug werden beim Speichern innerhalb der Transaktion geprüft. Nichtmitgliedern werden keine Mitgliedschaften angelegt. Vorhandene Aktions-/Daten-/Objekt- und Betriebsprüfungen werden durch eine Festlegung nicht ersetzt.

Der neue Dienst übernimmt die gemeinsame Ziel-/Verwaltungsprüfung aus `OfferActionAdministration`; er erweitert deren bisherigen 39-Aktionen-Speicherweg nicht. Ein eigener Dokumentversionswert verbindet die zehn Festlegungen mit dem letzten Dokumentaudit. Zwei geöffnete Dokumentformulare dürfen einander nicht überschreiben; auch zwischenzeitlich geänderte und wieder zurückgesetzte Werte führen zum Konflikt. Unveränderte Festlegungen verursachen keinen neuen Dokumentaudit. Änderungen nur an den bisherigen 39 Rechten machen Dokumentformulare nicht ungültig und umgekehrt. Keine automatischen Rollenstandards oder Übernahme aus `customers.edit`.

## Atomare Protokollierung und Migration 453

`453_tenant_document_action_permission_audit.sql` legt ausschließlich `tenant_document_action_permission_audit` an. Die neue, zunächst leere Tabelle speichert Mandant, Zielart/-ID, tatsächlichen Akteur, vorherige/nachherige zehn Festlegungen und UTC-Zeit. Der Akteur verweist auf das globale Benutzerkonto, damit Sysadmins ohne Mitgliedschaft protokolliert werden können. Die Historie der bisherigen Angebotsrechte wird weder ergänzt noch verdrängt. Die neue Ansichtsdatenantwort enthält maximal 20 Dokumentänderungen, neueste zuerst.

Grantänderung und Audit werden gemeinsam bestätigt oder vollständig zurückgerollt. Das gilt auch für erstmals benötigte, weiterhin deaktivierte Angebotsbereichs-/Aktionsrichtlinien bei Sysadmin-Einrichtung. Eine bestehende Betriebsfreigabe wird nicht verändert. Lesen läuft in einer eigenen READ-ONLY-Momentaufnahme und legt keine Einstellungen an. Aufruf in einer fremden Transaktion wird vor Zugriff abgewiesen; der Dienst schließt diese fremde Transaktion nicht.

Migration ist additiv, ohne Kopieren oder Aktualisieren bestehender Geschäftsdaten, und wiederholbar. Direkte Wiederholung sowie Einmal-Erfassung/Wiederholung durch `MigrationRunner` sind synthetisch geprüft. Es gibt keinen Bestandsdatenlauf. CREATE TABLE benötigt Metadatenzugriffe auf die referenzierten Tabellen; produktive Sperrzeiten und Last wurden nicht gemessen. Vor produktiver Ausführung vorhandenen Migrationsstand und laufende DDL prüfen, bei Sperrkonflikten abbrechen/erneut einplanen. Keine allgemeine Schreibsperre oder Datenbankrücksicherung als Einführungsweg.

## Formularvertrag für den nächsten HTTP-Anschluss

`TenantOfferCustomerDocumentRightsForm` verwendet den bestehenden `PermissionFormContext` mit Sitzungsschlüssel und einer Stunde Gültigkeit. Signiert sind Akteur, Mandant, Rollen-/Benutzerziel, erwarteter Dokumentrechteversionstand und die zehn gültigen Katalogschlüssel. Alte Angebotsrechteformulare und Dokumentaktionsformulare werden als falscher Formulartyp abgewiesen. Nicht signierte Zielangaben werden ignoriert; Ziel und Version stammen ausschließlich aus dem geprüften Kontext. Die Entscheidungen selbst werden im Schreibdienst exakt validiert.

Die Signatur ist keine Verwaltungsfreigabe und keine CSRF-Prüfung. Der zukünftige Controller muss weiterhin Anmeldung, Geräte-/MFA-Regeln, eigene Rollenansicht (kein View-as/Impersonation), `TenantAdministrationAvailability`, CSRF und aktuelle Verwaltungsberechtigung durchsetzen. Er muss den geprüften Formularkontext an `save()` übergeben und Konflikte als solche anzeigen. Kein neuer HTTP-Pfad, Menüeintrag, Layout, Rücksprung, PDF oder vorhandenes Formular wurde geändert. Daher keine neue visuelle oder produktive Abnahme.

## Prüfnachweise

- 61 native MariaDB-Prüfungen: jede der zehn Einzelvergaben, persönliche Verweigerung/Vererbung, Datenstufe, fremde Mandanten/Rollen, Schutz eigener Rechte, aktuelle Entzüge, Sysadmin ohne Mitgliedschaft, eigene Sysadminrechte, Rollenentzug und Kontosperre; Änderungen aus einer zweiten Datenbankverbindung, Versionskonflikte einschließlich Rückänderung; unveränderte offene 39-Aktionen-Formulare und Historie; Auditfehler mit vollständigem Rollback einschließlich neuer deaktivierter Bereichs-/Aktionsrichtlinien; additive Migration und MigrationRunner-Wiederholung.
- 35 Formularprüfungen: Rolle/Benutzer, HMAC-Manipulation, anderer Akteur/Sitzungsschlüssel, Typ-/Katalogwechsel, ungültige IDs/Datentypen/Versionen, Ablauf, übergroßer Kontext, ignorierte nicht signierte Zielangaben.
- Vier PHP-Dateien ohne Syntaxfehler. Gemeinsame Laufzeitdateien wurden in diesem Paket nicht verändert; bestehende 39-Aktionen-Speicherung wird im neuen Integrationstest konkret mitgeprüft.
- Neun Serverreferenzen vor/nach Vorbereitung lesend per SFTP abgeglichen: sieben unverändert zum Projekt identisch. `OfferActionCatalog` enthält auf dem Server noch den bekannten Vorpaketstand; der neue Dokumentkatalog ist dort nicht bestätigt. Diese zwei Vorpaketdateien sind deshalb in der kumulativen Uploadliste enthalten. Kein zwischenzeitlicher Referenzwechsel.

Tests: `php tests/tenant_offer_document_rights_administration_mariadb_test.php` und `php tests/tenant_offer_document_rights_form_test.php`. MariaDB ausschließlich auf der markierten lokalen Socket-Instanz mit deaktiviertem Netzwerk/Ereignisplaner; zufällige eigene Testdatenbank anschließend entfernt. Die bereits laufende gemeinsame Testinstanz bleibt bestehen. Nachweise: `_docs/pruefnachweise/angebots-dokumentrechte-verwaltung/`. Isolierte Arbeitskopie: `/private/tmp/weconnect-document-rights-admin-20261016`.

## Nutzerupload und Rückweg

Neu in diesem Paket: zwei PHP-Dienste und Migration 453. Kumulativ mit den zwei noch benötigten Katalogdateien aus dem Vorpaket sind **fünf Dateien** erforderlich, in dieser Reihenfolge:

1. `app/Tenancy/TenantOfferCustomerDocumentActionCatalog.php` – Vorpaket, neuer Katalog zuerst.
2. `app/Tenancy/OfferActionCatalog.php` – Vorpaket, erkennt die neuen Kennungen.
3. `_database/migrations/453_tenant_document_action_permission_audit.sql` – vor dem ersten Aufruf des Verwaltungsdienstes anwenden.
4. `app/Tenancy/TenantOfferCustomerDocumentRightsForm.php`.
5. `app/Tenancy/TenantOfferCustomerDocumentAdministration.php`.

SHA-256 und Abgrenzung: `angebotsdetail-dokumentrechte-verwaltung-upload.json`. Der Nutzer startet Upload und kontrollierte Migration. Vor Migration die bestehenden Grundlagen 340/343 und den tatsächlichen Migrationsstand prüfen; keine anderen ausstehenden Migrationen ungeprüft mitausführen. Sicherung gemäß bestehendem Betriebsverfahren vorhalten. Es werden keine Betriebsfreigaben aktiviert; auch nach Upload ist noch keine Verwaltungsseite angeschlossen. Tests/Dokumentation sind keine Laufzeitvoraussetzungen.

Rückweg vor Anschluss: neue ungenutzte PHP-Dienste können zurückgenommen werden; die additive Tabelle darf bestehen bleiben. Bereits vorhandene Historie oder später ausdrücklich gespeicherte Grants nicht pauschal löschen. Sobald der Dienst verwendet wird, Rechtekorrekturen ausschließlich als neue geprüfte, protokollierte Änderung durchführen. Keine gesamte Datenbank auf einen älteren Stand zurückspielen. Die zwei Vorpaket-Katalogdateien nur dann zurücksetzen, wenn keine andere angebundene Dokumentfunktion sie benötigt.

## Offene Abschlusskriterien

Der Backend-Schreibweg ist lokal geprüft. Die **wartbare Vergabe über die Oberfläche bleibt offen**: Controller/Route, signierte eigene Formularsektion, unveränderte bestehende Rechteansicht, aktuelle Ergebnisanzeige, Dokumenthistorie sowie HTTP-/Desktop-/Mobil-/Zielsystemprüfung anschließen. Vor einer Oberflächenbearbeitung ist der vorhandene Rücksprung in `app/Views/tenancy/actions.php` zu klären: Er liegt derzeit im Inhaltsbereich. Eine Verlagerung in den gemeinsamen Seitenkopf berührt den geschützten Bestand und ist durch dieses Backendpaket nicht genehmigt oder umgesetzt. Keine reduzierte Ersatzansicht einführen.

Danach bleiben die tatsächlichen Dokumentaktionen mit aktueller Empfängerprüfung, Fach-/Versionsintegrität und dauerhaftem Versandschutz anzuschließen. Die bestätigten Rechte- und Empfängerentscheidungen nicht erneut erfragen. Die vollständige Angebots-Mandantenumschaltung bleibt gesperrt; dieses Paket erteilt keine Produktivfreigabe.

## Sicherheit und Betrieb

NIS2-bezogene Maßnahmen in diesem Umfang: getrennte explizite Rechte, aktuelle Verwaltungs-/Sysadminprüfungen, Integrität der Formularziele, Versionskonflikte und atomare tatsächliche Akteursprotokollierung mit getesteter Wiederherstellung durch Rollback. Keine neuen Secrets, externen Laufzeitquellen oder Abhängigkeiten. Neue Audittabelle künftig in das bestehende Backup-/Restore- und Berechtigungskonzept aufnehmen; Logzugriff und Aufbewahrung durch Betriebsverantwortliche festlegen. Vorfallbewertung und Meldeprozesse bleiben im Betriebshandbuch `_manual/07-sicherheit-und-notfall.md` verankert, nicht im Code ersetzt.

Offizielle Quellenprüfung 16.10.2026: [NISG 2026 im RIS](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), insbesondere §§ 24–28 zur Einordnung sowie § 51 zu Inkrafttreten/Übergang. § 51 knüpft das allgemeine Inkrafttreten an neun Monate nach Kundmachung und den folgenden Monatsersten; Sonder-/Übergangsvorschriften sind gesondert zu beachten. Die konkrete Betreiberbetroffenheit bleibt mangels geprüfter Unternehmens-/Sektordaten offen. Die [EU-Richtlinie 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) bleibt Projektgrundlage; ihr erneuter automatisierter Abruf wurde durch die Quellseite technisch blockiert. Keine neue rechtliche Einstufung oder NIS2-Konformitätsbehauptung.
