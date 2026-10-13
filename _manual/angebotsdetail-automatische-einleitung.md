# Angebotsdetail: automatische Einleitung je Mandant

**Fortschreibung 12.10.2026:** Interner Pflegekoordinator und aktuelle Leistungsgruppenregeln lokal geprüft und bereitgestellt; vollständige Route weiterhin nicht angeschlossen. Referenzklassen auf den am 12.10.2026 gelesenen Serverstand aktualisiert. Maßgeblich für das aktuelle Delta: [automatische Pflege](angebotsdetail-automatische-pflege.md). Die folgenden Angaben dokumentieren den früheren Einzelbausteinstand.

Stand 07.10.2026: eigenständiger Backendbaustein isoliert implementiert, nativ geprüft und im normalen Projektordner zum Nutzerupload bereitgestellt. **Der neue Einleitungsdienst ist noch an keine Route angeschlossen.** Zusätzlich ist die ausdrücklich beauftragte Bearbeitungsprüfung im bestehenden Detailaufruf vorbereitet; sie wirkt nach Nutzerupload. Keine produktive Änderung, Aktivierung, Migration oder echte Nachricht durch den Agenten. Die vollständige Angebotsdetailansicht bleibt ein offener Auftrag.

## Erhaltenes Bestandsverhalten

`TenantOfferAutomaticIntro::apply()` bereitet die bestehende automatische Einleitung für die spätere vollständige Detailanbindung vor. Die aktuellen Serverfassungen der Einleitungspflege, Profilermittlung und Bearbeitungssperre wurden als Referenz gelesen.

- Unveränderte Auswahl zwischen „Einleitung * Standard“ und „Einleitung * Tagespreis“. Die bestehende Erkennung des primären Tagespreisbausteins verwendet ausdrücklich Bibliothekseintrag **45**. Keine stillschweigende Erweiterung auf andere Spot-Bausteine oder eine neue Typklassifikation.
- Innerhalb desselben gespeicherten Profils bleiben spätere manuelle Texte erhalten. Ein Wechsel Standard/Tagespreis übernimmt die passende Vorlage mit den bestehenden Metadaten und der vorhandenen Ausrichtungsnormalisierung. Das historische Tagespreis-Merkmal wird wie bisher berücksichtigt.
- Reine Tagespreisangebote markieren Einleitung und Ansprechpartner nach den bisherigen SQL-Prädikaten als fertig. Das gilt wie im Bestand auch ohne verfügbare Einleitungsvorlage; fehlende oder leere Vorlagen erzeugen keinen Ersatztext.
- Gesperrte Angebote bleiben unverändert. Maßgeblich ist die vorhandene `OfferEditLockService`-Regel; Statusnamen werden nicht eigenmächtig als neue Sperre interpretiert. Keine zusätzliche Freigabe- oder Pflichtbedingung.

## Mandantengrenze und Schreiben

Der Dienst verlangt den unveränderten lokalen `OfferReadMode` und das aktuelle Bearbeitungsrecht im ausdrücklichen Akteurs-/Mandanten-/Angebotskontext. Er besitzt eine eigene serialisierbare Transaktion, sperrt das Angebot und seine aktiven Instanzen, prüft das Recht innerhalb der Transaktion erneut und schreibt nur in die eigenen aktiven Instanzen. Er akzeptiert keine fremde Aufrufertransaktion.

Die Profilermittlung verwendet vorhandene reine Klassifikationshelfer mit ausdrücklich freigegebenen Strukturregeln. Sie ruft keine globale Strukturreparatur auf. Bausteinreferenzen müssen dem Mandanten gehören oder ausdrücklich freigegeben sein. Textvorlagen werden **vor** Sortierung und Limitierung nach Eigentum/Freigabe eingeschränkt; die bestehende Priorität (Bausteinbezug, Standardmarkierung, Reihenfolge, ID) bleibt erhalten. Ein fremder höher priorisierter Eintrag verdrängt somit keine zulässige Vorlage. Ein referenzierter Bibliotheksbaustein muss ebenfalls zulässig sein.

Der aktive globale Sysadmin umgeht fehlende Mitgliedschaft und persönliche Aktionsverweigerungen gemäß der gemeinsamen Zugriffsprüfung. Kontosperre, Rollenentzug, technische Betriebsfreigabe, gültiger Angebots-/Mandantenbezug und fachliche Sperren bleiben wirksam. Die Zulässigkeit von Vorlagen im gewählten Mandanten wird nicht durch automatische Hilfsfreigaben hergestellt.

Ein Fehler nimmt alle Änderungen dieses Einleitungsaufrufs einschließlich vorheriger Tagespreis-Fertigmarkierungen zurück. Kataloge, Strukturregeln und Ressourcenfreigaben werden nicht verändert. Keine Schemaanlage, kein Mailversand, kein PDF- oder Tokenvorgang. Das vollständige Fehlermeldungs-/Fortsetzungsverhalten des bisherigen Seitenaufrufs wird bei der späteren Orchestrierung erhalten; dieser Backenddienst allein ist keine Seitenumschaltung.

## Nachweise

- Neun Referenzdateien vor und nach Umsetzung ausschließlich per SFTP GET mit strikter Hostschlüsselprüfung gelesen; unveränderter Serverstand, neue Klasse dort nicht vorhanden. Wissensgraph war erreichbar und wurde für Klassen-/Methoden- und Aufrufsuche verwendet.
- `tests/tenant_offer_automatic_intro_mariadb_test.php`: eigene MariaDB 10.11, ausschließlich Unix-Socket, synthetische Daten und ausgeschaltete Ereignisjobs. Bestehende native Angebots-Workflowkette erfolgreich.
- Sieben Vergleiche gespeicherter Texte, JSON-Metadaten, Bearbeitungszustände, Akteure und Zeitpunkte gegen eine unveränderte Kopie des gelesenen Einleitungsdienstes (nur Klassenname geändert). Standard/Tagespreis/Mischangebot, aktuelle manuelle Texte, historisches Tagespreis-Merkmal und beide Profilwechsel. Die tatsächlich erkannten Profile werden vor Vergleich geprüft.
- Eigene, ausdrücklich freigegebene und entzogene Vorlagen; fremder höher priorisierter Kandidat; fehlende/inaktive Vorlage und fehlende Vorlagentabelle; unveränderte deaktivierte und fremde Instanzen; keine Änderungen an Katalogen, Regeln oder Freigaben.
- Mandanten-/Angebotsverwechslung, gesperrtes Konto, Aktionsverweigerung, Sysadmin ohne Mitgliedschaft, Rollenentzug, bestehende Angebots-Sperrzustände, fremde Bibliotheksreferenz und Aufrufertransaktion geprüft. Ein gezielter Datenbankfehler nach Statuspflege weist vollständigen Rollback nach.
- 37 Kontrollflussfälle für den echten `OfferShowMaintenanceService` mit aufgezeichneten Dienstgrenzen: Leserecht/Bearbeitungsrecht, erneute Prüfung nach Rechteänderung, Sperre, Baustein-/Editorbereitschaft, beide Profile und Fortsetzung nach Fehlern. Der bestehende Strukturtest der Detailansicht ist bestanden. Diese Tests prüfen die Orchestrierung; sie sind keine neue Endabnahme der Authentifizierung oder des produktiven Browseraufrufs.
- Sieben PHP-Dateien syntaktisch geprüft. Keine View-, CSS-, JS- oder PDF-Änderung und kein neuer visueller Nachweis. Die ganze Detailansicht sowie ihre spätere automatische Pflege sind damit nicht produktiv abgenommen. Last/Sperrzeiten mit operativem Datenumfang bleiben vor Aktivierung zu prüfen.

Nachweise: `/private/tmp/weconnect-offer-maintenance-8sifkc2b/evidence/`, insbesondere `native-intro-final.log`, `lint.json`, Serververgleich. Dauerhafter Prüfbericht: `_docs/mandantenfaehigkeit/angebotsdetail-automatische-einleitung-2026-10-07.json`.

## Nutzerupload und Rückweg

Zwei Laufzeitdateien: neue `app/Tenancy/TenantOfferAutomaticIntro.php` und geänderte `app/Services/OfferShowMaintenanceService.php`. Zusammen mit den vorhandenen Angebots-Abhängigkeiten gemäß `angebotsversand-backend-upload.json` bereitgestellt. Der Nutzer startet den Upload. Keine Migration in diesem Delta; bestehende kumulative Voraussetzungen bleiben bestehen. Keine Route oder Einstellung aktivieren.

Die neue Einleitungsklasse wird noch nicht aufgerufen. In `OfferShowMaintenanceService` wird nach Nutzerupload die automatische Bausteinstruktur nur noch bei `Auth::can('offers.edit')` gespeichert. Das ist die am 07.10.2026 ausdrücklich genehmigte Verhaltensänderung. Sperren, Fehlermeldungen, Einleitung, Kontakt-/Buchungskatalogpflege und Oberfläche bleiben erhalten. Die bisherige Katalogpflege ist dadurch noch nicht schreibfrei; ihre Mandantenanbindung steht gesondert aus. Rückweg bei einem Bereitstellungsproblem: nur diese Dienstdatei aus der gesicherten, erneut abgeglichenen Vorgängerversion wiederherstellen; das führt zeitweilig zum alten Verhalten zurück und ist keine dauerhafte Lösung für Leserechte. Nach späterer Anbindung einen kompatiblen Codefix verwenden; keine pauschale Datenbankrücksicherung und keine Rücknahme zwischenzeitlicher manueller Angebotstexte. Eine Vorlagenanwendung lässt sich nicht durch Löschen der Klasse rückgängig machen.

## Offen und konkrete nächste Schritte – OP-008

**Nutzerentscheidung vom 07.10.2026: Nur mit Bearbeitungsrecht.** Im bestehenden Detailaufruf lokal umgesetzt und für Nutzerupload bereitgestellt. Dieselbe Bedingung ist für die spätere Mandanten-Orchestrierung verbindlich: fehlendes Bearbeitungsrecht überspringt Struktur-/Einleitungspflege, ohne das Lesen des Angebots zu sperren. Produktiver Aufruf nach Upload noch nicht abgenommen.

Danach automatische Strukturpflege und bestehende Kontakt-/Buchungsbaustein-Katalogpflege einschließlich ihrer Nebenwirkungen abgrenzen; vollständige Datenaufbereitung/Aktionen der unveränderten `offers/show`-Ansicht anbinden. Bestehende Einleitungsberechtigung im späteren Orchestrator beachten: fehlendes Bearbeitungsrecht überspringt die Einleitungspflege und darf nicht pauschal die Angebotsanzeige sperren.

Volle Zielansicht, echte Browser-/Editor-/POST-Kette und offene Formulare, Queue-/Kalender-/Kontakt-Worker sowie autorisierte operative Endabnahme bleiben offen. Kein Gesamtabschluss und keine Produktivaktivierung.
