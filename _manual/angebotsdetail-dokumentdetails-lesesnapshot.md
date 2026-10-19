# OP-008: Mandantengebundene Lesedaten der Dokumentendetails

**Stand 16.10.2026: lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Kein Upload, kein neuer HTTP-Einstieg, keine Aktivierung oder produktive Abnahme.**

## Abgegrenztes Paket

`App\Tenancy\TenantOfferCustomerDocumentDetail::data(actor, tenant, offerId, documentId)` liefert die historischen Lesedaten der bestehenden Dokumentendetailseite. Unterstützt werden Anschreiben und hochgeladene Kundendokumente, die dem geprüften Angebot und Mandanten zugeordnet sind. In einer eigenen `REPEATABLE READ, READ ONLY`-Transaktion werden aktuelles Konto, Mandantenzugriff, Betriebsfreigabe, Angebotsobjekt sowie `view` und `documents.view` geprüft. Das Downloadrecht ist für diese Metadatenansicht nicht zusätzlich erforderlich; der spätere Datei-/PDF-Abruf prüft es weiterhin selbst.

Die Hauptzeile wird ausdrücklich über Dokument-, Angebots- und beide Mandantenzuordnungen ausgewählt. Erst danach wird die vorhandene `CustomerDocumentService::document()`-Projektion innerhalb derselben Lesemomentaufnahme verwendet. Jede ursprüngliche Dokumentspalte muss mit dem zuerst geprüften Stand übereinstimmen. Der bestehende Dienst führt im Mandanten-Lesekontext keine Schemaanlage oder Firmenzuordnungs-Nachpflege aus; die ausgeführten SQL-Anweisungen werden im Test kontrolliert.

Zurückgegeben werden `document`, `attachments`, `approvals`, `events`, `downloads`, `documentFeatureWarnings`, `tenantId` und `offerId`. Alle Anlagen müssen existieren, zum selben Mandanten gehören und Uploads sein. Eine fremde, unzugeordnete, fehlende oder als Brief angehängte Anlage sperrt die gesamte Datenantwort; sie wird nicht stillschweigend weggelassen. Historisch abweichende Kundenzuordnungen innerhalb desselben Mandanten bleiben erhalten. Dateien werden für die Metadatenansicht nicht geöffnet.

Freigabeentscheidungen, frühere Prüfer einschließlich inzwischen gesperrter Konten, Ereignisse ehemaliger Benutzer, Downloadhistorie und ihre damaligen Kundenbezüge bleiben unverändert. Die bisherigen Sortierungen und das Limit der letzten 100 Downloads gelten weiter. Fehlende optionale Freigaberegel-/Versions-/PDF-Kennworthistorien-Strukturen erzeugen dieselben Hinweise wie im bisherigen Controller; kein Schema wird beim Lesen eingerichtet. Eine fremde bereits offene Transaktion wird abgewiesen und bleibt dem Aufrufer erhalten. Fehler einer eigenen Abfrage rollen die eigene Transaktion zurück.

Aktive globale Sysadmins benötigen keine Mitgliedschaft oder Einzelgrants. Kontosperre und Rollenentzug werden berücksichtigt; Superadmin erhält dadurch keinen Mandantenzugriff. Während einer bereits laufenden Momentaufnahme bleibt der beim Beginn geprüfte Stand konsistent. Nach zwischenzeitlicher Berechtigungsänderung wird der nächste Abruf neu geprüft. Das ist eine Lesemomentaufnahme, keine Sperre für parallele Benutzer und keine Berechtigung für spätere Schreibaktionen.

## Bestandsabgleich und Prüfungen

Vor Bearbeitung und vor Bereitstellung sechs Dateien ausschließlich per SFTP gelesen: ursprünglicher Dokumentcontroller, Detail-View, Dokumentdienst, Angebotszugriff, Aktionskatalog und Routendatei. Alle entsprechen dem jeweiligen Projekt-Ausgangsstand; zwischen den beiden Abgleichen keine Änderung dieser Referenzen. Der Dokumentdienst enthält inzwischen auch das zuvor vorbereitete Brief-PDF-Backend. Dieser Dateiabgleich belegt weder vollständigen Upload anderer Pakete noch Schalter-/Funktionsabnahme.

48 native synthetische MariaDB-Prüfungen bestanden:

- Tatsächlicher frisch gelesener Bestandscontroller mit unveränderter Datenverarbeitung und injizierter Test-View zur Erfassung seiner Variablen: identische historische Detaildaten für sechs Briefstatus mit beiden Freigaberegeln sowie für einen Upload. Der Klassennamenwechsel der isolierten Referenz ist die einzige Referenzänderung.
- Gleiche Anlagenreihenfolge, historischer Kundenbezug, gesperrter früherer Prüfer, Ereignis eines nicht mehr vorhandenen Benutzers und exakt die letzten 100 von 105 Downloads. Fremde Dokumenthistorien gelangen nicht in das Ergebnis.
- Falscher/fremder/fehlender Angebots-, Mandanten- oder Dokumentbezug, fehlende IDs, Rechteentzug, Kontosperre, Mitgliedschaftsentzug, fehlende Betriebsfreigabe, verborgenes Angebot, Sysadmin ohne Grants und nach Rollen-/Kontosperre, Superadmin ohne Freigabe sowie ungültige Anlagen geprüft.
- Ausgeschalteter Pilot und Produktionsumgebung sperren den Einstieg. Leseberechtigung ohne Downloadrecht funktioniert. Fehlende optionale Strukturen erhalten die bisherigen Warnungen; fehlende Firmenzuordnung bleibt unverändert; keine physischen Dateien erforderlich. Abfragefehler und bereits offene Aufrufertransaktion geprüft.
- Zwei echte Verbindungen: parallele Änderung von Dokument, Anlage, Freigabekommentar, Ereignis, Download und Mitgliedschaft. Laufende Abfrage bleibt vollständig beim vorherigen Stand; nächste Abfrage erkennt den Entzug; nach Wiederfreigabe werden die inzwischen gespeicherten Änderungen gelesen.
- Alle erfassten SQL-Anweisungen des neuen Wegs ausschließlich SELECT/SHOW/SET TRANSACTION. Normale Vergleiche und Ablehnungen verändern keine Tabellendaten. Fünf PHP-Syntaxprüfungen bestanden.

Wiederholbar in einer isolierten Kopie mit `php tests/tenant_offer_customer_document_detail_mariadb_test.php` und der synthetischen, nur per lokalem Socket erreichbaren MariaDB aus `tools/local-test/mariadb.sh`. Optional `WECONNECT_DOCUMENT_DETAIL_REFERENCE` auf den isoliert umbenannten Originalcontroller setzen. Kein Produktionsbootstrap, keine echten Dokumente, keine Freigabe-/Versandaktion. Die bereits laufende synthetische Datenbankinstanz wurde mitbenutzt und nicht gestoppt; die Testdatenbank wird im `finally` entfernt.

Nachweise: `_docs/pruefnachweise/angebots-dokumentdetails-lesesnapshot/`. Arbeitskopie: `/private/tmp/weconnect-document-detail-snapshot-20261016`. Die breiten, früher dokumentierten Bestands-Testfehler wurden nicht erneut ausgeführt oder als behoben behauptet.

## Bewusst noch nicht angeschlossen

Die bestehende Detailseite enthält Bearbeitung, Freigaben, externe Links und Versand sowie eine globale aktive Benutzerauswahl. Dieses Paket liefert ausschließlich ihre historischen Lesedaten. Auswahl zulässiger neuer Prüfer/Empfänger, aktuelle Aktionsrechte, signierte Formulare und sämtliche Schreib-/Versandwege müssen gemeinsam angebunden werden, bevor die Seite freigegeben wird. Historische Akteure sind keine automatisch zulässigen neuen Empfänger.

Keine neue Route, kein verändertes Linkziel und keine reduzierte Ersatzansicht. Die vorhandene Detail-View einschließlich Layout, Beschriftungen, Formularen und Rücksprung wurde nicht geändert. Deshalb keine neue Desktop-/Mobil-/PDF-Sichtprüfung in diesem reinen Datenpaket; sie bleibt für den späteren vollständigen Seitenanschluss erforderlich. Auch die vorhandene doppelte Übersichtsaktion im Aktionsbereich ist hier unverändert und vor einer späteren Oberflächenbearbeitung gegen Bestandsschutz und Rücksprungregel gezielt zu klären.

`GET /system/offers/documents` bleibt im Mandantenmodus gesperrt. HTTP-/Anmeldungs-/Sitzungsnachweis für diesen Detaildatenweg, vollständige Dokumenten- und Angebotsbedienung, Zweitmandantenkonfiguration und Zielsystemabnahme bleiben offen. Kein Produktionsschalter geändert. Der aktuelle zusammengeführte Ausgangsstand hat 137 Angebotsdeklarationen, davon 70 mit `tenantReady` und 67 offen; dieses Paket ändert diese Zahl nicht.

## Nutzerupload und Rückweg

Eine neue Laufzeitdatei: `app/Tenancy/TenantOfferCustomerDocumentDetail.php`. Exakter Pfad und SHA-256 in `angebotsdetail-dokumentdetails-lesesnapshot-upload.json`. Die dort aufgeführten unveränderten Dienste sind Voraussetzungen; ihre Serverstände wurden bestätigt. Kein Gesamtordnerupload, keine Migration und keine Aktivierung. Tests, Referenz-View und Dokumentation sind keine Laufzeitvoraussetzungen. Der Nutzer startet den Upload selbst.

Vor Upload das bisherige Nichtvorhandensein der neuen Klasse festhalten. Solange sie noch nicht geroutet/verwendet wird, besteht der Rückweg im Entfernen dieser einen Datei. Keine Datenbankrücksicherung. Nach einer späteren Seitenanbindung ist ein gemeinsam geprüfter Dateirückweg erforderlich; kein ungeprüfter Legacy-Zugriff als Umgehung der Mandantentrennung.

## Sicherheit und Betrieb

Technischer Beitrag zur NIS2-Arbeit: ausdrückliche Mandanten-/Objektprüfung, aktuelle globale Sysadmin-Regel, konsistente schreibfreie Verarbeitung, Erhalt historischer Nachweise, negative Tests und begrenzter Rückweg. Keine neuen Secrets, externen Dienste oder Abhängigkeiten. Anmeldung/MFA/Geräteprüfung und Fehlerprotokollierung sind beim späteren HTTP-Anschluss mit den gemeinsamen Regeln nachzuweisen. Vorfallbehandlung, Sicherung/Wiederherstellung und Zuständigkeiten bleiben nach `_manual/07-sicherheit-und-notfall.md` zu führen. Die zuvor dokumentierten offiziellen Grundlagen gelten weiter; organisatorische/rechtliche Betroffenheit wird durch dieses Datenpaket nicht geklärt und NIS2-Konformität nicht behauptet.
