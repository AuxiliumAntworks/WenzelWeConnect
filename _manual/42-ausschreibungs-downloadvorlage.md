# Ausschreibungen: Vorlage der Downloadseite

Stand: 02.10.2026. Lokal umgesetzt und geprüft; im Projektordner für den Nutzerupload bereitgestellt. Noch nicht hochgeladen oder produktiv abgenommen.

## Bearbeitung

Unter **Einstellungen → Mailvorlagen → Ausschreibungen · Downloadseite** (`/system/settings/mail-templates#tender-package-template`) lassen sich Überschrift, Download-Button, Begleittext und Hinweistext bearbeiten. Editor.js mit Variablenauswahl wurde vom Nutzer für diesen Umfang am 02.10.2026 bestätigt. Die Textfelder bieten `{tender.title}`, `{company.name}` (Name des Paketmandanten) und `{download.expires_at}` (Europe/Vienna). Beide Klammerformen werden aufgelöst.

Die gemeinsame Vorlagenverwaltung übernimmt Berechtigungen, Speichern und nach ihrer separaten Aktivierung auch Mandantenwahl, Grundwerte und feldweise Vererbung. Vor Aktivierung gelten globale Bestandswerte ausschließlich für den nachgewiesenen Wenzel-Mandanten. Andere Mandanten erhalten neutrale Standardtexte. Dieses Paket aktiviert die Mandantenumstellung nicht.

Die Texte werden erst nach der bestehenden Token-, Domain-, Mandanten-, Ablauf- und Freigabeprüfung aufgelöst. Paketname, Gültigkeitsanzeige, Prüfsumme, ZIP-Ziel und Protokollierung bleiben technisch gebunden. Ein eigener Hinweistext schaltet die Protokollierung nicht ab. Fehlerseiten vor erfolgreicher Linkprüfung bleiben neutral. Änderungen betreffen die aktuelle Seitendarstellung, niemals die ZIP-Datei oder historische Versandnachweise.

Leere Überschrift und Buttonbeschriftung verwenden den bisherigen Standard. Leere Editorfelder werden als leeres Editor.js-Dokument gespeichert und ausgegeben. HTML in gewöhnlichem Text wird maskiert; Editorinhalte verwenden den gemeinsamen bereinigenden Renderer. Alte globale Einstellungsformulare ohne die neuen Felder überschreiben diese nicht. Unvollständige Mandantenformulare werden ohne Datenverlust zurückgewiesen.

## Upload und Rückweg

Der genaue Umfang mit SHA-256 steht in `downloadvorlage-upload.json`: **9 Laufzeitdateien**, zusätzlich Handbuch/Changelog. Keine neue Datenbankmigration, keine Aktivierung, keine Änderung an `.env`, Versand oder Jobs nötig. Der Nutzer startet den Upload selbst.

Die neuen Dateien `TenderPackageTemplateService.php` und `tender-package-template-fields.php` zuerst bereitstellen. Danach Katalog/Settings-Service, Einstellungen-View, JavaScript und öffentliche View übertragen; `TenantTenderPublicLink.php` vor `TenantTenderPublicLinkController.php`, Controller zuletzt. Alle Dateien bilden ein Paket. JavaScript wird über seinen Inhalts-Hash versioniert; bereits offene alte Seiten bleiben mit dem erweiterten API-Ergebnis kompatibel.

Vor Upload die in der Liste genannten bestehenden Serverdateien sichern. Rückweg: genau diese Dateien als zusammengehörigen Vorzustand wiederherstellen; neue unreferenzierte Dateien dürfen liegen bleiben. **Keine Datenbank zurückspielen.** Gespeicherte neue Vorlagenschlüssel bleiben erhalten, werden vom alten Stand aber nicht verwendet. Die unabhängig bereitgestellte Mailvorlagen-Mandantenumstellung nicht zurücksetzen.

Der lesende FTP-Abgleich aller sieben geänderten Bestandsdateien und der vier bestehenden Vorlagenabhängigkeiten stimmte vor Bereitstellung mit dem lokalen Ausgangsstand überein. Keine FTP-Schreibaktion durchgeführt.

## Prüfstand

- Syntax aller acht PHP-Laufzeitdateien und des JavaScripts erfolgreich.
- Neue PHP-Regression: Standardtexte, Formatierung, Variablen, Europe/Vienna, leere Inhalte und HTML-Maskierung.
- Neue synthetische MariaDB-Regression: globales und mandantenbezogenes Speichern/Wiederladen, Editor-JSON, leere Texte, Mandantentrennung, Grundwerte, Vererbung, alte/unvollständige Formulare, Sysadmin ohne Mitgliedschaft, normaler Benutzer, Kontosperre und Rollenentzug.
- Neue JavaScript-Regression: neue/alte Seiten, Tokenentfernung, ungültige Links und Fehlerzustand.
- Bestehende Vorlagen-, Variablen-, Routen- und Ausschreibungsregressionen bestanden. Die umfassende synthetische Ausschreibungsprüfung schließt Kundenlink, Ablauf, Widerruf, Paketintegrität und simulierten Versand ein; keine echten Nachrichten versandt.
- Browser lokal: neue Formulargruppe auf Desktop (1440 × 900) und Mobil (390 × 900), beide initialisierten Editoren, Variableneinfügung, eigene/geerbte Felder; Labels und Eingabekanten der Feldpaare fluchten. Öffentliche Seite mit Standardtexten, langen eigenen Texten und ungültigem Link geprüft; kein horizontaler Überlauf. Browserübermittlung erfolgreich: alle 60 Quellenfelder, eigene Überschrift und Editor.js-JSON empfangen, geerbte Felder ausgelassen. Die anfängliche Chrome-Blockade der reinen Testantwort wurde durch eine reguläre HTML-Testantwort behoben. Produktive Desktopansicht als Bestandsreferenz aufgenommen. Gemeinsame `wc-section`, `wc-form-grid` und `wc-field` verwendet.
- Design-System-Audit der neuen View erfolgreich. Grafikcheck: unverändert 467 Bestandssignale, keine neuen Signale.

## Offene Abnahme

1. **Nach Nutzerupload:** ausgelieferte Einstellungsgruppe und Downloadseite auf Desktop/Mobil sowie die neue JavaScript-URL nach normalem Laden kontrollieren. Für Kundenlinks den vollständigen ursprünglichen Link mit Tokenfragment erneut öffnen; das bisherige Entfernen des Tokens aus der Adressleiste bleibt erhalten.
2. **Produktive Speicherabnahme offen:** Browserübermittlung und synthetisches Speichern/Wiederladen sind lokal belegt. Speichern/Wiederladen im Zielsystem ausschließlich an einem konkret freigegebenen synthetischen Testfall prüfen.
3. Keine produktive Änderung von Vorlagen, Links, Angeboten oder Ausschreibungen zur Prüfung durchgeführt. Kein Upload und keine produktive Fertigmeldung.
