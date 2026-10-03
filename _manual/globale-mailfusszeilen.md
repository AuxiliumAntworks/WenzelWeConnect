# Globale Fußzeilen für Mailvorlagen

## 03.10.2026 – Kompakte Echtheitsprüfung einfügen

In der Fußzeile einen eigenen Absatz mit `{mail.pruefhinweis}` einfügen oder **Echtheitsprüfung → Kompakter Prüfhinweis** wählen. Die Variable enthält Prüfbutton, aktuellen Mandantennamen, zufälligen Code dieser Nachricht und den Vergleichshinweis. Sie wird erst beim Versand aufgelöst. Der bisherige automatisch angehängte Prüfbereich entfällt auf Nutzerwunsch vollständig; ohne Variable kein Prüfhinweis. Bestehende Fußzeilen werden nicht automatisch bearbeitet. Details und Prüfgrenzen: `41-mandanten-mailvorlagen.md`; vor Verwendung das vollständige Paket `mail-pruefhinweis-downloadversand-upload.json` hochladen. Noch keine produktive Abnahme.

Stand: 02.10.2026. Isoliert implementiert und lokal geprüft; für den Nutzerupload im normalen Projektordner bereitgestellt. Kein produktiver Upload, keine Migration und keine produktive Abnahme durch den Agenten.

## Verwaltung und Auswahl

Unter Einstellungen → Mailvorlagen öffnet „Globale Fußzeilen“ den gemeinsamen Katalog. Aktive globale Sysadmins können benannte Fußzeilen anlegen und bearbeiten. Editor.js und ein gemeinsamer, mandantenübergreifender Katalog wurden am 02.10.2026 ausdrücklich bestätigt. Die Inhalte besitzen keine mandanteneigenen Kopien.

Bei den 17 zentral verwalteten Mailvorlagen steht die Fußzeilenauswahl direkt neben dem Betreff:

- **Bisherige Fußzeile** erhält die bisherige Ausgabe des jeweiligen Mailwegs. Dies ist der Ausgangswert; vorhandene Mails und Einstellungen werden durch die Migration nicht verändert.
- **Keine Fußzeile** unterdrückt den bisherigen Fußbereich dieser Vorlage.
- Eine **benannte Fußzeile** ersetzt diesen Fußbereich mit dem Inhalt des gemeinsamen Katalogs.

Die bestehende persönliche Signatur bleibt unabhängig davon erhalten. Eigene Nachrichten und Entwürfe werden nicht neu aus der Vorlage aufgebaut. Änderungen am Katalog wirken auf danach erzeugte Nachrichten. Bereits aufgelöste Mailinhalte, Warteschlangen, Protokolle und Versandnachweise werden nicht rückwirkend umgeschrieben. Newsletter außerhalb des zentralen Mailvorlagenkatalogs und die Ausschreibungs-Downloadseite erhalten keine neue Fußzeilenauswahl.

Bei aktivierten Mandantenvorlagen wird die Auswahl mit den bestehenden eigenen Werten/Grundwerten gespeichert; der Katalog selbst bleibt gemeinsam. Die bestehende globale Verwaltung funktioniert auch ohne Aktivierung der Mandantenvorlagen. Bereits offene Formulare ohne Fußzeilenfelder erhalten die inzwischen gespeicherte Auswahl beim Speichern.

## Variablen und Ausgabe

Die Variablenauswahl enthält `{company.name}`, `{company.address}`, `{company.street}`, `{company.zip}`, `{company.city}`, `{company.country}`, `{company.phone}`, `{company.email}`, `{company.website}`, `{company.url}`, `{company.uid}`, `{company.register}`, `{company.court}`, `{company.legal_notes}` und `{company.certifications}`. Doppelte Klammern sind ebenfalls möglich.

Die Werte werden über den gemeinsamen `MailCompanyVariableService` aus den Unternehmensangaben des tatsächlichen Nachrichtenmandanten aufgelöst (`tenant_company_contacts` beziehungsweise der bestehende bestätigte Wenzel-Fallback vor der Kontaktumstellung). Die Fußzeile verwendet denselben Variablenkatalog wie die übrigen Mailvorlagen. Systempfade ohne Datensatzmandanten verwenden die bestehende Wenzel-Vorlagenbindung beziehungsweise den bestätigten primären Mandanten, niemals die gerade im Browser ausgewählte Arbeitsumgebung. Fehlende Angaben bleiben leer; fremde Mandantendaten werden nicht ergänzt. Länder werden ausgeschrieben.

HTML-Fußzeilen verwenden den bestehenden Mailfußbereich und den gemeinsamen Mailbutton-Stil. Sichere Editorlinks behalten Beschriftung und Ziel; `mailto:` bleibt ein Textlink. In Textmails bleiben Webadressen lesbar. Die Auswahl greift auch bei abgeschaltetem allgemeinen Mailrahmen. Die bestehenden Sonderrahmen für externe Formularmails und Kundenmails aus Leads bleiben erhalten.

## Rechte und Speicherung

Migration `375_global_mail_footers.sql` legt additiv `global_mail_footers` und `global_mail_footer_audit` an. Kein automatischer Import und keine Änderung vorhandener Nachrichtentexte. Katalogänderungen werden atomar mit Akteur und Vorher-/Nachherwerten protokolliert. Aktiver Sysadminstatus wird beim Speichern innerhalb der Transaktion erneut geprüft. Normale Vorlagenbenutzer können bestehende Fußzeilen auswählen; Katalogbearbeitung ist Sysadmins vorbehalten. Gesperrte Konten, Rollenentzug, Ansichtswechsel, CSRF und signierte Formularbindung bleiben wirksam. Veraltete Bearbeitungsstände überschreiben keine neueren Kataloginhalte.

## Upload und Inbetriebnahme

Der genaue Umfang steht in `mailfusszeilen-upload.json`. Zusammengehörige Dateien vollständig bereitstellen: zuerst neue Services, Renderer und View/Controller, anschließend geänderte Verbraucher und Vorlagenverwaltung, zuletzt die Routendatei. Parallele Angebots-/Ausschreibungs- und Echtheitsprüfungsänderungen im Projekt wurden erhalten.

1. Aktuellen Serverstand und betroffene Dateien sowie Vorlageneinstellungen privat sichern. Der lesende FTPS-Abgleich am 02.10.2026 konnte wegen Datenkanal-Timeout nicht abgeschlossen werden; vor Upload bleibt dieser Vergleich offen.
2. Den abgegrenzten Umfang aus dem Manifest hochladen. Keine Wartungssperre, Abmeldung oder Datenbankrücksicherung vorsehen.
3. Migration **375** über den normalen Migrationsweg ausführen. Sie ist wiederholbar und legt ausschließlich neue Tabellen an; vorhandene Geschäftstabellen werden nicht umgebaut. Eine zusätzliche Aktivierung der Mandantenvorlagen ist für die Fußzeilen nicht erforderlich.
4. Nach normalem Neuladen Katalog, Editor, Variablenauswahl und die Auswahlfelder der Mailvorlagen im Zielsystem prüfen. Es gibt keine geänderten CSS-/JS-Dateien dieses Pakets; bestehende, inhaltsversionierte Editor- und Vorlagenassets werden weiterverwendet.
5. Synthetische fachliche Zielsystemabnahme nur mit separat autorisiertem Testfall und festgelegtem Empfänger. Der Agent hat keine produktive Nachricht gesendet und keine operativen Vorlagen bearbeitet.

Rückweg: betroffene Vorlagen bewusst auf „Bisherige Fußzeile“ zurückstellen; angelegte Kataloge und Auditdaten erhalten. Keine Datenbank zurückspielen. Vor einer Rücknahme von Laufzeitdateien den gesamten gemeinsamen Abhängigkeitsumfang berücksichtigen.

## Nachweise und offene Abnahme

Bestanden: PHP-Syntax des Pakets; synthetische MariaDB-Tests für Migration, Anlegen/Ändern, Editorinhalte, Rechte, Kontosperre/Rollenentzug, Versionskonflikte, alte Formulare, Auswählen und erneutes Laden, Mandantentrennung, HTML-/Textausgabe, sichere Variablen/Links, Nachrichten-Snapshots und Unterdrückung des Fußbereichs. Tatsächliche Renderer für Ausschreibungseinreichung, Benutzereinladung und externe Formularmails wurden mit ausgewählten Fußzeilen geprüft. Bestehende Vorlagen-, Mailtransport-, Angebots-, Lead-, Preisanfrage-, Reminder- und Ausschreibungsregressionen wurden ausgeführt.

Browser lokal mit synthetischen Daten: 1440 × 1000 und 390 × 900, gesamte Fußzeilenmaske, lange Namen, leere/befüllte Eingaben, Variableneinfügung, Editor.js-Formularübermittlung, Fehlerzustand, eigene/geerbte Auswahl sowie alle 17 Auswahlfelder ohne horizontalen Seitenüberlauf. Betreff und Fußzeilenauswahl verwenden gemeinsame `wc-form-grid`/`wc-field`-Paare; auf Desktop fluchten die 44-px-Bedienelemente. Katalog verwendet `wc-section`, vorhandene Buttons und `page_back_action()` im Seitenkopf. Mailausgabe auf Desktop und Mobil visuell geprüft.

Design-System-Audit bestanden; Grafikcheck unverändert 467 Bestandssignale. Der allgemeine Routentest `router_declarative_permissions_test.php` scheitert bereits im Ausgangsstand an der Erwartung `offers.edit` für die Angebotsfreigabe; die bestehende Freigaberegel wurde in diesem Auftrag nicht verändert.

Offen: Serverdateiabgleich, Nutzerupload, Migration 375 und Prüfung des tatsächlich ausgelieferten Zielstands. Lokale Prüfung und Bereitstellung sind keine produktive Abnahme.

## Korrektur der Neuanlage am 02.10.2026

Der Nutzer meldete beim Anlegen „Fußzeile nicht gefunden.“. Die Fehlerursache wurde isoliert mit der tatsächlichen Produktionsklasse `AuditedPDO` und aktivem zentralem Audit reproduziert: Nach dem Katalog-INSERT überschreibt ein Audit-INSERT die allgemeine Verbindungs-ID. Die Suche verwendete dadurch beispielsweise die Audit-ID 9000 statt der Fußzeilen-ID 1; die Transaktion wurde zurückgerollt.

`MailFooterCatalog` liest bei aktivem Audit jetzt die bereits von `AuditedPDO` gespeicherte tabellenspezifische ID. Bei normalem PDO beziehungsweise bewusst deaktiviertem Audit bleibt die normale ID-Ermittlung erhalten. Transaktion, Rechte, Versionsschutz, Katalogaudit und Oberfläche bleiben unverändert.

Zusätzlicher Regressionstest `tests/global_mail_footer_audited_create_mariadb_test.php`: echte Audit-Schicht, unabhängige Audit-ID-Sequenz, zwei Neuanlagen mit erneutem Laden, korrekte Katalog-Auditzuordnung, Bearbeitung, verweigerte Berechtigung, veraltete Revision sowie Rücknahme von Katalog- und zentralem Auditeintrag bei erzwungenem Auditfehler. Vor Korrektur dieselbe Fehlermeldung, danach erfolgreich; auch die vollständige Fußzeilenregression und PHP-Syntax bestanden. Der bestehende Variablentest prüft nun gezielt Unternehmensvariablen, da die zwischenzeitlich ergänzte Mailprüfziffer ausdrücklich erst beim Versand aufgelöst wird.

Für diese Korrektur ausschließlich `app/Services/MailFooterCatalog.php` hochladen; Umfang und Hash stehen in `mailfusszeilen-neuanlage-fix-upload.json`. Keine zusätzliche Migration, Aktivierung oder Assetänderung. Projektdatei bereitgestellt; produktiver Upload und Prüfung der tatsächlich ausgelieferten Neuanlage sind offen. Erneuter lesender FTPS-Abgleich endete mit Timeout. Keine produktiven Datensätze für Tests angelegt. Rückweg auf Dateiebene möglich, würde aber den gemeldeten Neuanlagefehler wiederherstellen; keine Datenbankrücksicherung nötig.

## Kleine Schrift im Editor (03.10.2026)

Text markieren und in der bestehenden Editor.js-Formatierungsleiste **A− / Kleine Schrift** wählen. Erneutes Anklicken entfernt die kleine Schrift im markierten Bereich. Funktioniert in Absätzen, Überschriften und Listen. Andere Formate und Variablen bleiben erhalten; es gibt keinen zusätzlichen Blocktyp und keinen geänderten Formularablauf. Bestehende Editor.js-Buttons und deren aktiver Zustand werden verwendet, ohne neue CSS-Regeln.

Gespeichert wird das sichere `<small>`-Element im vorhandenen Editor-JSON. Der gemeinsame HTML-Renderer erhält es einschließlich Listen; benutzerdefinierte Attribute werden entfernt. Textausgaben bleiben ohne Markup vollständig lesbar. Bestehende Listen ohne kleine Schrift behalten ihre bisherige Ausgabe.

Für diesen Zusatz **zuerst `app/Helpers/helpers.php`, danach `public/assets/admin/editorjs-init.js`** hochladen; vollständiger Umfang und Prüfsummen in `editor-kleine-schrift-upload.json`. Keine Migration, keine Konfiguration, kein Versand erforderlich. Die bestehende `Layout::staticAssetVersion()` versioniert das Editor-Asset anhand seines Inhalts. Bereits offene Formulare nicht verwerfen; nach dem Sichern und normalen Neuladen die neue Asset-URL und A− kontrollieren. Vor dem Nutzerupload die beiden Serverdateien sichern. Rückweg bei einem Frontendproblem: vorherige Editor-JS-Datei, HTML-Unterstützung für bereits gespeicherte kleine Schrift beibehalten; kein Datenbank-Restore.

Lokal in isolierter Arbeitskopie bestanden: Browserregression 1280/390 px, gesamte Editorfläche mit langen Texten visuell verglichen, Auswahl/Teilrücknahme/überlappende Markierungen/Fett/Kursiv, Überschriften/Listen, Formularübermittlung und Editor-Neuladen; bestehende Variablenauswahl-Browserregression; sichere HTML-/Textausgabe; synthetische MariaDB-Persistenz, erneutes Laden und aufgelöste Fußzeile; vollständige aktuelle Fußzeilen-Datenbankregression; Syntax und strenger Design-System-Audit. Ein anfangs im alten Fußzeilentest beobachteter Variablenfehler war unabhängig korrigiert worden; mit diesem aktuellen Bestand ist der vollständige Test erfolgreich.

Status: im normalen Projektordner für den Nutzerupload bereitgestellt, nicht hochgeladen oder produktiv abgenommen. Öffentliche Editor-JS-Datei lesend mit dem Ausgangsstand verglichen: hashgleich; PHP-Serverdateivergleich offen. Keine produktiven Inhalte geändert oder Mails versandt. Nach dem Nutzerupload bleiben normale Asset-Neuladung und Darstellung/Funktion im Zielsystem zu prüfen; keine Abnahme realer Mailclients oder sämtlicher PDF-Verbraucher in diesem Arbeitspaket.
