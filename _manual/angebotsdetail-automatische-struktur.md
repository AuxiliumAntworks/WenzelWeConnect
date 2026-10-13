# Angebotsdetail: automatische Strukturpflege je Mandant

**Fortschreibung 12.10.2026:** Interner Pflegekoordinator und aktuelle Leistungsgruppenregeln lokal geprüft und bereitgestellt; vollständige Route weiterhin nicht angeschlossen. Referenzklassen auf den am 12.10.2026 gelesenen Serverstand aktualisiert. Maßgeblich für das aktuelle Delta: [automatische Pflege](angebotsdetail-automatische-pflege.md). Die folgenden Angaben dokumentieren den früheren Einzelbausteinstand.

Stand 07.10.2026: `TenantOfferAutomaticStructure` isoliert implementiert, mit synthetischen Daten gegen den gelesenen Servercode geprüft und zum Nutzerupload bereitgestellt. **Noch nicht an eine Route angeschlossen.** Keine Produktivänderung durch den Agenten. Die vollständige Mandanten-Anbindung der bestehenden Angebotsdetailansicht ist weiterhin offen (OP-008).

## Verhalten und Grenzen

Der Dienst erhält die bisherigen Regeln von `OfferStructureService::applyAuto(..., false)`: aktive Instanzen, Lagerlogistik-Parentreparatur, explizite/alte Kontakt- und Logistikzuordnungen, manuelle Reihung innerhalb der Bereiche, Nummerierung, nicht nummerierte Einleitungen und verwaiste Zusatzleistungen. Titel, Inhalte, JSON, Bearbeitungszustand, deaktivierte Instanzen und fremde Angebote bleiben unverändert. Der bestehende Seitenablauf selbst ist mit diesem neuen Dienst noch nicht umgeschaltet.

Gemäß Nutzerentscheidung vom 07.10.2026 ist das aktuelle **Bearbeitungsrecht** erforderlich. `TenantOfferAccess` prüft Akteur, Mandant, technische Freigabe, Objektbereich und Aktion innerhalb derselben Transaktion. Das Angebot und aktive Instanzen werden gesperrt; vor Commit wird das Recht erneut geprüft. Aktiver globaler Sysadmin ohne Mitgliedschaft/Einzelgrant bleibt gemäß gemeinsamer Berechtigungsprüfung erlaubt. Kontosperre und Rollenentzug bleiben wirksam. `OfferEditLockService` bleibt die unveränderte fachliche Sperrregel; kein zusätzlicher Freigabestatus wird zur Sperre erklärt.

Instanzbibliotheken und benötigte Strukturregeln müssen dem Mandanten gehören oder ausdrücklich freigegeben sein. Bei fehlender benötigter Regel gibt es keine stillschweigende Umnummerierung auf die generische Ersatznummer 8500. Systemvorgaben werden nur für ausdrücklich zugeordnete/freigegebene Regelzeilen berücksichtigt; inaktive bekannte Systembereiche erhalten die bisherige Default-Semantik. Die vorhandene Hierarchie- und Reihenfolgennormalisierung läuft im Speicher auf dem freigegebenen Regelsatz, ohne globale Tabellen zu reparieren. Gleiche Wenzel-Regelbasis ist durch native Vergleiche abgesichert; Konfigurationen weiterer Mandanten benötigen ihre gesonderte operative Abnahme.

Parentreparatur, Löschen alter Nummern und neue Reihenfolge gehören jetzt zu einer einzigen serialisierbaren Transaktion. Ein Fehler oder ein während des Schreibens festgestellter Rechteentzug rollt alles zurück. Kein Schema-Ensure, keine Kataloganlage, keine automatische Freigabe, kein Versand, kein PDF-/Tokenvorgang. Der Dienst akzeptiert keine bereits offene Aufrufertransaktion. Die vorhandenen Strukturspalten müssen vor Aufruf vorhanden sein.

## Nachweise

- Neun Referenzdateien vor und nach Umsetzung ausschließlich per SFTP gelesen; unveränderter Serverstand. Die neue Strukturklasse fehlt dort weiterhin. Die im vorherigen Paket bereitgestellte Bearbeitungsprüfung in `OfferShowMaintenanceService` war beim aktuellen Serverabgleich ebenfalls noch nicht vorhanden.
- `tests/tenant_offer_automatic_structure_mariadb_test.php`: isolierte MariaDB 10.11, Unix-Socket ohne Netzwerk, Ereignisjobs aus, synthetische Datenbank anschließend entfernt. Native Angebots-Workflowkette einschließlich sieben Einleitungsvergleichen bestanden.
- Neun vollständige Vergleiche gespeicherter Instanzen mit einer Kopie des gelesenen `OfferStructureService` (nur Klassenname geändert): gewöhnliche Struktur, explizite Parents, fremder gespeicherter Parent, Children vor Parents, fehlende Parents, manuelle Reihenfolge, historische Child-Listen, inaktive Systemregel sowie abweichende Kataloghierarchie/Nummerierungswerte. Kataloge werden für den Vorher-/Nachhervergleich kontrolliert vorbereitet bzw. wiederhergestellt; der neue Dienst selbst verändert sie nicht.
- Lese-/Bearbeitungsrecht, fremder Kontext, Sysadmin ohne Mitgliedschaft trotz Einzelverweigerung, gesperrtes Konto, Rollenentzug, vorhandene Sperrzustände, eigene/freigegebene/entzogene Bibliotheks- und Regelressourcen geprüft. Triggerfehler nach bereits erfolgter Parentreparatur/Nummernänderung und Rechteentzug während des Schreibens weisen atomaren Rollback nach.
- Wiederholung mit eingefrorener Datenbankzeit, Erhalt aller übrigen Instanzfelder und fünf PHP-Syntaxprüfungen bestanden. Keine View-, CSS-, JS- oder PDF-Datei geändert; kein neuer visueller Nachweis.

Dauerhafter Prüfbericht: `_docs/mandantenfaehigkeit/angebotsdetail-automatische-struktur-2026-10-07.json`. Lokale Evidenz: `/private/tmp/weconnect-offer-structure-syzitzv9/evidence/native-structure-final.log`, `lint.json`, Serververgleiche und Übergabe-Rückleseprüfung.

## Upload, Aktivierung und Rückweg

**Delta: eine neue Laufzeitdatei `app/Tenancy/TenantOfferAutomaticStructure.php`.** Sie liegt am vorgesehenen relativen Pfad im normalen Projektordner. Vier Testdateien sowie Dokumentation gehören zum Nachweis, nicht in einen öffentlichen Webordner. Abhängigkeiten und kumulativer Uploadstand: `_manual/angebotsversand-backend-upload.json`. Keine neue Migration in diesem Delta; kumulative Voraussetzungen bleiben bestehen. Upload durch den Nutzer. Keine Route oder Mandantenfunktion aktivieren.

Der neue Dienst wird noch nicht aufgerufen; allein sein Upload löst keine Angebotsänderung aus. Bereits vorbereitete Dateien früherer Pakete sind davon getrennt zu betrachten, insbesondere die wirksame Bearbeitungsprüfung im bestehenden Detailaufruf. Bei späterer Integration sind Daten-/Rechteprüfung und normale Fehlerrückmeldung im vollständigen Seitenaufruf zu erhalten. Ein kompatibler Codefix ist der Rückweg; kein Datenbank-Gesamtrestore und kein Rücksetzen inzwischen bearbeiteter Angebote.

## Offen – OP-008

Die vollständige Seite ist **nicht fertig**: Kontakt-/Buchungskatalogpflege abgrenzen, volle Datenaufbereitung und alle bisherigen Aktionen der vorhandenen `offers/show`-Ansicht an die Mandantenpfade anbinden. Fehlendes Bearbeitungsrecht muss im späteren Seitenkoordinator Struktur- und Einleitungspflege überspringen, nicht die Leseansicht sperren.

Vor Aktivierung fehlen Last-/Sperrzeitprüfung mit repräsentativem Umfang, parallele Browserbearbeitung/offene Formulare, durchgängige Browser-/POST-Prüfung, Desktop-/Mobilvergleich der vollständigen Ansicht und autorisierte operative Abnahme. Keine pauschale Produktiv- oder Designabnahme aus diesen Backendtests ableiten.
