# Dokumentprüfung anfordern: transaktionale Datenbankphase

> Folgeschritt 16.10.2026: Die aktuelle Aktionsklasse plant inzwischen auch die Prüferbenachrichtigungen atomar. Für ihren neuen Stand gelten Migration 454 und der Uploadumfang in [Dokument-Prüferbenachrichtigung](angebotsdetail-dokumentprueferbenachrichtigung.md). Die nachfolgende Beschreibung dokumentiert die vorherige reine Datenbankphase; deren Zwei-Dateien-Upload allein ist kein aktuelles vollständiges Paket. HTTP-Anschluss und produktive Abnahme bleiben offen.

Stand 16.10.2026: lokal geprüft und zwei Laufzeitdateien im Projektordner zum Nutzerupload bereitgestellt. Keine Migration, kein Agenten-Upload, keine Route/Ansicht geändert und keine Aktivierung oder produktive Fachabnahme. Die vollständige Mandantenfähigkeit ist noch nicht produktionsbereit.

## Umgesetzter Umfang

`TenantOfferCustomerDocumentActions::requestReview()` ergänzt den bestehenden lokalen Mandantendienst um die Datenbankphase der internen Prüfanforderung. Der Aufrufer muss wie bei den bisherigen Aktionen aktuelle Anmeldung, eigene Rollenansicht, Arbeitsmandant, CSRF und signierten Formularkontext prüfen. Die gemeinsame Seitenvorbereitung stellt den Formularvertrag für die Prüfanforderung aus derselben lesenden Momentaufnahme wie Anzeige und zulässige Personen bereit. Die bestehende tatsächliche Dokumentroute nutzt diese Mandantendienste weiterhin nicht.

Innerhalb einer eigenen SERIALIZABLE-Transaktion werden Akteur, Mandant, konkretes Angebot, Dokumentrecht `documents.approval.request`, Dokumentzuordnung und Versionsstand geprüft. Jeder ausgewählte Prüfer benötigt zum Schreibzeitpunkt Zugriff auf genau dieses Angebot über dieselbe `view`-Berechtigungsprüfung wie die Kandidatenauswahl. Kontosperre, entzogene Mitgliedschaft, Rollen-/Objektzuordnung und persönlicher Rechteentzug werden berücksichtigt; aktive globale Sysadmins benötigen keine Mitgliedschaft/Einzelzuordnung. Ein handelnder Sysadmin darf keine Person ohne eigenen Angebotszugriff als Prüfer hinzufügen. Für die bloße Auswahl wird kein zusätzliches Entscheidungsrecht verlangt; die spätere Entscheidung prüft weiterhin ihr eigenes Dokumentrecht.

Der gegen den heruntergeladenen Bestandszweig geprüfte Ablauf bleibt erhalten: Start nur aus `draft` oder `rejected`, gewählte Regel `all`/`any`, bisherige Prüferzeilen dieses Vorgangs ersetzen, ausgewählte Personen einmalig als `pending` eintragen, Dokument auf `internal_review` setzen, öffentlichen Zugriff deaktivieren und tatsächlichen Akteur speichern. Vorhandener Token und übrige Dokumentinhalte bleiben erhalten. Historische Ereignisse bleiben bestehen. Die erforderliche Freigaberegel-Spalte muss vorhanden sein; keine Schema-Nachpflege.

Anfragekennung, Version, Prüfermenge und Freigaberegel sind dauerhaft im vorhandenen Dokumentereignis gebunden. Dieselben Personen in anderer Reihenfolge oder mehrfach gesendet bilden dieselbe Wiederholung; die ursprüngliche Ereigniskennung wird zurückgegeben. Eine bereits abgeschlossene Prüfung wird dadurch nicht erneut geöffnet und vorhandene Entscheidungen werden nicht gelöscht. Geänderte Personen/Regel bei derselben Anfragekennung werden abgewiesen. Auch bei Wiederholungen werden Akteur und ausgewählte Personen erneut berechtigt. Dokumentereignis und zentraler Audit werden atomar mit der Änderung gespeichert; bei einem Fehler bleibt kein Teilstand zurück.

## Unverzichtbare Grenze: Benachrichtigung noch offen

Dieser Dienst führt ausdrücklich nur die Datenbankphase aus. Die vorhandene Prüferbenachrichtigung gehört weiterhin zum vollständigen Fachablauf und ist hier noch nicht angeschlossen. `review_event_id` identifiziert den gespeicherten Prüfstart; sie ist **kein Versandbeleg**. Es gibt weder einen neuen Worker noch eine automatisch aktive Queue und keine Behauptung eines bereits hergestellten Benachrichtigungs-Wiederholungsschutzes.

Vor Anschluss an die tatsächliche Route muss der anschließende Versand die bisherigen Empfänger, Betreff, Nachricht, Freigabedetails und Rückmeldungen erhalten, aktuelle Berechtigungen an der Transportgrenze prüfen sowie bestätigte/fehlgeschlagene/unklare Versandversuche dauerhaft unterscheiden. Ein Retry darf weder die Prüfung neu starten noch bestätigte Benachrichtigungen doppelt senden. Den neuen Datenbankdienst nicht allein als fertigen HTTP-Ablauf aktivieren. Die bisherigen lokalen Angebots-/Arbeitsmandantenschalter und die Produktionssperre bleiben unverändert.

## Nachweise

Unter `_docs/pruefnachweise/angebots-dokumentpruefung-anfordern/`:

- 132 neue native MariaDB-Prüfungen, darunter acht direkte Datenbankvergleiche gegen den tatsächlichen heruntergeladenen Bestandszweig: zwei Dokumenttypen, zwei Ausgangsstatus und beide Freigaberegeln. Getestet sind ausgewählte Personen, globale Sysadmins als Akteur/Prüfer, Superadmin ohne Ausnahme, Rechte-/Konto-/Zuordnungsentzug, falsche Mandanten-/Objektbezüge, Versionskonflikte, unveränderte Wiederholungen nach späterer Entscheidung, abweichende Wiederholungen, optionale Schema-Voraussetzung und technische Sperren.
- Zweite Verbindung versucht während des Prüfstarts Konto-/Objektzuordnung oder globale Prüferrolle zu entziehen: Entzug wartet bis zum Commit; der folgende Aufruf berücksichtigt ihn. Eine vor der Dokumentsperre gespeicherte Änderung verhindert den Prüfstart ohne Verlust dieser konkurrierenden Änderung.
- Fehler beim Eintragen von Prüfer, Dokumentereignis oder Audit bewirken vollständigen Rollback; derselbe Auftrag bleibt danach wiederholbar. Signatur aus der gemeinsamen Seitenmomentaufnahme bis zum Datenbankdienst geprüft.
- 253 bestehende Statusaktionsprüfungen und 123 Prüfungen der gemeinsamen Seitenmomentaufnahme bestanden; insgesamt **508 native Prüfungen**, sieben PHP-Syntaxprüfungen. Ausschließlich markierte lokale synthetische MariaDB, keine operative Datenbank und keine Nachricht.
- Zehn Serverdateien vor/nachher ausschließlich lesend projektgleich verglichen. Die vorherigen Dokumentdienste waren auf dem Server bereits vorhanden; dies ersetzt keine Bedienungs-/Zielsystemabnahme.

Keine Oberflächen- oder PDF-Änderung, deshalb keine neue visuelle Abnahme in diesem Paket. Offene Zielabnahme des Editorpakets und die bestehende mobil beschnittene Prüfertabelle bleiben in `angebotsdetail-dokumenteditor.md` dokumentiert.

## Konkreter Nutzerupload und Rückweg

Genau zwei Dateien, Prüfsummen in `angebotsdetail-dokumentpruefung-anfordern-upload.json`:

1. `app/Tenancy/TenantOfferCustomerDocumentActions.php`
2. `app/Tenancy/TenantOfferCustomerDocumentPage.php`

Keine Migration oder Aktivierungseinstellung. Vorausgesetzt sind die vorhandenen Dokument-/Formularkataloge, lesenden Details/Personen und gemeinsamen Angebots-/Sysadminprüfungen aus den Vorpaketen. Die neue Aktionsklasse zuerst bereitstellen, danach die Seitenvorbereitung. Neue Prüfsummen ersetzen die älteren Paketprüfsummen dieser beiden Dateien. Kein pauschaler Projekt-/Ordnerupload; der Nutzer startet den Upload.

Vor einem späteren Upload zwischenzeitliche Serveränderungen erneut vergleichen und beide Dateien sichern. Vor tatsächlichem HTTP-Anschluss können beide gemeinsam auf ihren vorherigen ungerouteten Stand zurückgesetzt werden. Nach Anschluss muss der Rückweg die dann vorhandenen offenen Formulare und Benachrichtigungszustände berücksichtigen. Keine pauschale Datenbankrücksicherung; vorhandene Prüferentscheidungen, Ereignisse und Audit erhalten.

## Gesamtstatus und verbleibende Abschlusskriterien

Dokumentrechteverwaltung, Detail-/Dateilesepfade, gemeinsame Datenmomentaufnahme, vier Statusentscheidungen, bestätigte Sysadmin-Ausnahme sowie Editor-/Rücksprungänderungen sind lokal vorbereitet und geprüft. Mit diesem Schritt ist auch die Datenbankphase der Prüfanforderung vorbereitet. Der bisherige Wenzel-Ablauf bleibt aktiv.

Offen bleiben die vollständige Verbindung der bestehenden Dokumentformulare mit allen Mandantendiensten, Benachrichtigungen und dauerhafter Versand, Bearbeiten/Wiederherstellen, öffentliche Datei-/PDF-Integrität sowie zusammenhängende Desktop-/Mobil- und tatsächliche Zielsystemabnahme. Keine pauschale Prozent- oder Fertigmeldung für die Gesamtumstellung; einzelne lokale Prüfungen ersetzen diese Abschlusskriterien nicht.

## Betrieb und Sicherheit

Im betroffenen Umfang: aktuelle Mandanten-/Objekt-/Personenberechtigung, Integrität bei Parallelbearbeitung, atomarer Audit und geprüfter Rollback. Keine neue Abhängigkeit, externe Runtime-URL, Secrets, Schemaänderung oder Jobs. Ereignisse/Audit weiter gemeinsam sichern und bei Vorfällen auswerten; betriebliche Zuständigkeiten, Wiederherstellung und Meldeprozesse nach `07-sicherheit-und-notfall.md`. Offizieller NIS2-/RIS-Quellenstand und Grenzen der rechtlichen Einordnung vom 16.10.2026 in `angebotsdetail-dokumentfreigabe-widerruf.md`. Keine neue rechtliche Einstufung oder NIS2-Konformitätsbehauptung.
