# Projektauftrag: Mandantenfähigkeit von WeConnect

**Stand:** 16.09.2026 · Entwurf 2.7
**Status:** Anforderungen und lokale Umsetzung mit synthetischen Testdaten; keine Produktivumstellung.  
**Mandanten:** Wenzel Logistics GmbH, Global Mind und WeCombi.  
**Auftraggeber, Projektleitung, Budget und Termine:** noch zu benennen bzw. nach Bestandsanalyse festzulegen.

**Arbeitsstand 17.09.2026:** Die statische [Bestandsmatrix mit Codebereichen](mandantenfaehigkeit-bestandsmatrix.md) und das [Auswirkungsregister](mandantenfaehigkeit-auswirkungsregister.md) liegen vor. Sie unterscheiden belegten Quellcodebestand, geplante G/M/F-Zuordnung und offene Betriebs-/Fachnachweise. Der Produktivabgleich und die technische Umsetzung sind damit nicht abgeschlossen. Hinweise zur Betriebsübergabe stehen in [Handbuch Kapitel 28](../_manual/28-mandantenfaehigkeit-bestandsaufnahme.md).

## 1. Projektziel

**Lokaler Umsetzungsstand 17.09.2026:** Mandantenregister und Benutzerzugehörigkeiten sind als isolierter Prototyp installiert und mit MariaDB getestet. GlobalMind und WeCombi bleiben deaktiviert; ausschließlich Wenzel ist in der optionalen synthetischen UI-Testfixture freigeschaltet. Rollenstandards und persönliche Ausnahmen werden je Mandant/Datenbereich separat ausgewertet und sind mit MariaDB getestet. Administrative Schreibdienste für Rollenstandards und persönliche Ausnahmen mit Delegationsprüfung und transaktionalem Audit sind ebenfalls lokal getestet. Die lokale Verwaltungsoberfläche für Rollenstandards, persönliche Ausnahmen und Audit ist angebunden und per HTTP geprüft. Delegations-/Rollenzuordnungsabläufe, konkrete produktive Rollenbelegung, gesonderte Aktionsrechte, operative HTTP-Anbindung und Datenzuordnung stehen aus. Betrieb und Prüfungen: [Handbuch Kapitel 29](../_manual/29-lokaler-testserver.md).

WeConnect soll mehrere Firmen in einer gemeinsamen Anwendung betreiben können. Die Firmen nutzen denselben Kundenstamm, bearbeiten ihre Geschäftsbeziehungen und operativen Vorgänge jedoch getrennt. Jede Firma erhält eigene Mitarbeiterzuordnungen, Berechtigungen, Gestaltung, Texte und Einstellungen.

Gemeinsame Ausschreibungen ermöglichen eine voneinander unabhängige Teilnahme der Firmen. Gemeinsame Originalunterlagen sind von firmeninternen Inhalten zu unterscheiden. Zusätzlicher Zugriff auf fremde Ausschreibungsdokumente wird ausdrücklich je Benutzer vergeben.

Das gemeinsame Grundlayout und einheitliche Bedienregeln sollen produktives, fehlerfreies Arbeiten ermöglichen. Die aktive Firma und die Reichweite jeder Einstellung müssen jederzeit eindeutig erkennbar sein.

## 2. Ausgangslage und verbindlicher Bestandsschutz

- Alle bisher vorhandenen operativen Daten gehören zu **Wenzel Logistics GmbH**.
- WeCombi wurde bereits als Firma konfiguriert, bisher ohne Mandantentrennung. Für WeCombi bestehen keine operativen Daten.
- WeCombi und Global Mind starten ohne eigene historische Vorgänge. Die vorhandene WeCombi-Konfiguration wird geprüft und gegebenenfalls übernommen.
- Der gemeinsame Kundenstamm bleibt bestehen. Es werden keine Kundendubletten je Mandant angelegt.
- Die vorhandene Auswahl einer anbietenden Firma ist von der neuen Mandantenzugehörigkeit fachlich zu unterscheiden; sie darf nicht als ungeprüfte Migrationsregel verwendet werden.

**Die Umstellung darf bestehende Angebote, Ausschreibungen, Leads, Dokumente und Funktionen nicht unbeabsichtigt verändern.** Zu erhalten sind insbesondere IDs, Nummern, Inhalte, Status, Beziehungen, Zuständigkeiten, bestehende Arbeitsmöglichkeiten und funktionierende Verweise.

Jede unvermeidbare Auswirkung wird vor Umsetzung in einem Auswirkungsregister beschrieben: betroffene Funktion/Daten, bisheriges Verhalten, zukünftiges Verhalten, Bereinigung, Prüfung und Rückweg. Auswirkungen müssen abgestimmt und notwendige Bereinigungen kontrolliert durchgeführt werden. Ungeklärte Abweichungen verhindern die Freigabe.

Gespeicherte PDFs und versendete Dokumentstände werden nicht überschrieben. Neue Vorlagen, Variablenwerte oder Firmendesigns ändern bestehende Vorgänge nicht automatisch. Für erneute PDF-Erzeugung ist der verfügbare historische Stand zu berücksichtigen. Wo historische Layout-/Textstände fehlen, ist diese Grenze im Auswirkungsregister auszuweisen; nicht rekonstruierbare Angaben dürfen nicht als wiederhergestellt gelten.

### 2.1 Verbindlicher Weiterbetrieb während der Einführung

**Die Kolleginnen und Kollegen müssen während der Einführung weiterarbeiten können.** Ein allgemeiner Wartungsmodus, eine reine Lesephase oder ein planmäßiger Stopp der Wenzel-Bearbeitung sind nicht als regulärer Umstellungsweg vorgesehen. Entwicklung und Probeläufe erfolgen getrennt vom Produktivbetrieb. Die technische Machbarkeit der unterbrechungsfreien Einführung muss vor der Produktivfreigabe auf der tatsächlichen Betriebsumgebung nachgewiesen werden.

- **Schrittweise Erweiterung:** Datenbank und Anwendung zunächst kompatibel erweitern. Bestehende Felder oder Tabellen erst entfernen, wenn kein produktiver Anwendungspfad oder Worker sie mehr benötigt und der vereinbarte Rückweg gesichert ist. Datenbankänderungen werden auf Sperrzeiten und Last geprüft; eine als „online“ bezeichnete Migration gilt nicht automatisch als unterbrechungsfrei.
- **Weiterlaufende Schreibvorgänge:** Neue und geänderte Wenzel-Daten müssen auch während der Bestandszuordnung korrekt gespeichert werden. Die Schreibpfade erhalten zuerst die notwendige Mandantenzuordnung; anschließend erfolgt die Bestandsübernahme in kleinen, fortsetzbaren und wiederholbaren Schritten. Zeitgleich geänderte Datensätze dürfen nicht durch einen älteren Migrationsstand überschrieben werden. Falls alte und neue Datenstrukturen zeitweise parallel gepflegt werden, sind Konsistenz, Fehlerbehandlung und Abschaltung dieser Übergangsphase ausdrücklich zu planen.
- **Laufende Bearbeitungen schützen:** Bereits geöffnete Formulare, Sitzungen und mehrere Browserfenster behalten ihren Wenzel-Bezug. Speichern, Uploads, PDF-Erzeugung, Kundenreaktionen und öffentliche Links müssen über einen Versionswechsel hinweg funktionieren. Ein erzwungenes Neuladen oder Abmelden darf keine ungespeicherten Eingaben vernichten. Alte Formulare werden nur innerhalb einer geprüften Übergangsregel akzeptiert; fehlende Mandantenangaben sind keine allgemeine Zugriffsausnahme.
- **Hintergrundverarbeitung erhalten:** Cronjobs, Queues, Importe und externe Rückmeldungen werden in die Umstellung einbezogen. Bereits laufende und wartende Aufträge behalten ihren eindeutigen Mandanten und werden weder verloren noch doppelt ausgeführt oder versendet. Anwendung und Worker müssen zu den jeweiligen Daten- und Auftragsformaten passen.
- **Kontrollierte Aktivierung:** Wenzel arbeitet zunächst unverändert weiter. Neue Mandanten bleiben bis zur vollständigen Prüfung aller Zugänge, Dokumente, Suche, Exporte und Hintergrundjobs gesperrt. Funktionsschalter dienen der schrittweisen Aktivierung; sie dürfen nach Aktivierung weiterer Mandanten niemals die Zugriffstrennung abschalten. Ein Pilotbetrieb ist erst mit vollständig wirksamer Trennung zulässig.
- **Rückweg ohne Datenverlust:** Zurückgeschaltet wird nur auf eine zuvor geprüfte, mit dem aktuellen Datenbestand kompatible Anwendungsversion. Zwischenzeitlich gespeicherte Vorgänge bleiben erhalten. Ein altes Datenbankbackup zurückzuspielen ist kein regulärer Rückfallweg, weil dadurch neue Arbeit verloren ginge. Nach Anlage von Daten weiterer Mandanten ist ein Rückfall auf die alte Anwendung ohne Mandantentrennung ausgeschlossen; gegebenenfalls werden nur die neuen Funktionen oder betroffenen Mandanten vorübergehend gesperrt.
- **Überwachung und Abbruchkriterien:** Fehlerquote, Antwortzeiten, Datenbanksperren, Queue-Rückstand, Zuordnungsvollständigkeit und Rechteverletzungen werden während jeder Stufe überwacht. Grenzwerte, Verantwortliche und der geprüfte Rückweg werden vorab festgelegt. Bei Abweichungen wird die Einführung angehalten, ohne den bestehenden Wenzel-Betrieb ungeprüft zurückzusetzen.

Falls ein einzelner Schritt auf der vorhandenen Infrastruktur nachweislich eine Unterbrechung erfordert, ist dies eine Abweichung von dieser Anforderung: Betroffene Funktionen, Dauer, Schutz offener Eingaben, Ausweichweg und Zeitpunkt müssen vorab gesondert abgestimmt werden. Eine Unterbrechung ist durch diesen Projektauftrag nicht pauschal genehmigt.

## 3. Fachlicher Projektumfang

### 3.1 Datenaufteilung

| Bereich | Regel |
|---|---|
| Kundenbasis | Firmenname, UID, Adressen und Kunden-Ansprechpartner gemeinsam |
| Kundenbetreuung | Eigener Innen- und Außendienst je Kunde und Mandant |
| Kundenbeziehung | Kundenstatus, Konditionen und Potential ausdrücklich je Kunde und Mandant |
| Leads | Je Mandant getrennt, einschließlich Verlauf, Notizen, Dokumenten und Zuordnungen |
| Angebote | Je Mandant getrennt, einschließlich Kalkulation, Freigaben, Dokumenten und Kundenreaktionen |
| Ausschreibungen | Gemeinsamer Ausschreibungskern; getrennte Teilnahme und Bearbeitung je Firma |
| Ausschreibungsportale | Eigene Portalliste je Mandant, einschließlich Zugangsdaten, Zuständigkeiten und Login-Erinnerungen |
| Dokumente | Gemeinsame Originalunterlagen einer Ausschreibung; sonst ausdrücklich zugeordnete firmeninterne Inhalte |
| Benutzer | Ein Konto je Person; Firmenmitgliedschaften mit jeweils eigenen Rollen und Rechten |
| Gestaltung und Inhalte | Einheitliches Grundlayout; Farben, Logos, Firmenangaben, Briefpapier und Inhalte je Mandant |
| Auswertungen | Firmen- und Benutzerrechte gelten auch für Kennzahlen, Filter und Exporte |

Leads und Angebote übernehmen die Betreuung aus der Kundenbeziehung ihrer eigenen Firma. Änderungen an der Wenzel-Zuordnung verändern keine Zuordnung von Global Mind oder WeCombi. Die bestehenden Regeln für Außendienständerungen und Änderungsanträge werden mandantenbezogen weitergeführt.

**Verbindlich mandantenbezogen:** Kundenstatus, Konditionen und Potential werden je Kunde und Firma unabhängig geführt. Derselbe Kunde kann bei Wenzel einen anderen Status, andere Konditionen und ein anderes Potential als bei Global Mind oder WeCombi besitzen. Änderungen wirken ausschließlich auf die betreffende Firmenbeziehung. Der gemeinsame Kundenstamm gewährt keinen automatischen Zugriff auf diese Angaben anderer Firmen.

Kundenansichten, Vorgänge, Filter, Auswertungen, Exporte und Berechnungen verwenden die Werte des jeweiligen Mandanten. Ein Kundenpotential darf nicht stillschweigend mit dem Potential eines anderen Mandanten oder eines einzelnen Leads vermischt werden. Die bestehenden Begriffe und Berechnungsregeln werden im Inventar erfasst und bleiben im Rahmen des Bestandsschutzes erhalten.

Bisherige Werte für Kundenstatus, Konditionen und Potential werden vollständig der Wenzel-Kundenbeziehung zugeordnet. Für Global Mind und WeCombi erfolgt keine automatische Kopie dieser operativen Werte. Fehlende Angaben und etwaige mandanteneigene Standardwerte werden gesondert definiert; ein fehlendes Potential ist nicht automatisch null Euro.

Externe Systemnummern sowie die Anbindung und Zuordnung von Adress- und Umsatzimporten werden gemäß Abschnitt 3.9 geführt. Bestehende Werte und bestätigte Zuordnungen dürfen dabei nicht verloren gehen.

#### Herkunft der Kontaktanlage

**Verbindlich:** Bei jedem neu angelegten Kunden-Ansprechpartner werden der anlegende Benutzer, der Mandant, in dessen Kontext die Anlage erfolgt, und der Anlagezeitpunkt dokumentiert. Beispiel der Anzeige im Kontaktdetail: „Angelegt von Erika Muster · Global Mind · 16.09.2026, 10:30“. Gemeint ist die anlegende Firma; das Unternehmen, dem der Ansprechpartner zugeordnet ist, bleibt eine separate Angabe.

Diese Herkunft bleibt bei späteren Bearbeitungen, Firmenwechseln oder Änderungen der Benutzer-Mitgliedschaften erhalten. Der Kontakt bleibt gemäß gemeinsamer Kundenbasis mandantenübergreifend nutzbar; die anlegende Firma erhält dadurch keine zusätzlichen Eigentums- oder Zugriffsrechte. Bearbeitungen dürfen die ursprünglichen Anlageangaben nicht überschreiben.

Die Zuordnung erfolgt serverseitig aus dem geprüften Benutzer- und Mandantenkontext des Anlagevorgangs. Bei mehreren offenen Fenstern gilt die Firma des jeweiligen Formulars, nicht eine später in einem anderen Fenster gewählte Firma. Das gilt auch für Anlage aus Texterkennung, Mailzuordnung, Importen und Hintergrundprozessen: Quelle sowie tatsächlich bekannter Benutzer oder Systemprozess werden nachvollziehbar erfasst; unbekannte Ersteller werden nicht erfunden.

Für Bestandskontakte bleibt eine belegte Erstellerinformation erhalten. Der bisherige Anlagekontext wird gemäß Bestandsschutz Wenzel zugeordnet und als nachträgliche Bestandszuordnung nachvollziehbar gekennzeichnet. Nicht belegbare ursprüngliche Benutzer oder Zeitpunkte bleiben ausdrücklich unbekannt; der Migrationsbenutzer und das Migrationsdatum gelten nicht als ursprüngliche Anlageangaben.

### 3.2 Benutzer und Berechtigungen

Eine Person wird nicht mehrfach angelegt. Sie kann mehreren Firmen angehören und innerhalb dieser Firmen unterschiedliche Rollen, Zuständigkeiten und Rechte besitzen. Rechte werden nicht automatisch zwischen Firmen vereinigt.

Firmenabhängige Funktion, Abteilung, Bereichsleitung und Innen-/Außendienstrolle sind zu berücksichtigen. Entfernen einer Firmenmitgliedschaft darf andere Mitgliedschaften und historische Nachweise nicht löschen.

**Kontaktprofil je Benutzer und Mandant:** Eine Person mit mehreren Firmenmitgliedschaften kann je Firma unterschiedliche geschäftliche E-Mail-Adressen, Telefonnummern, Mobilnummern, Durchwahlen, Funktionsbezeichnungen, Signaturen und Dienstanschriften besitzen. Diese Angaben werden bei der jeweiligen Firmenmitgliedschaft gepflegt. Änderungen an einem Kontaktprofil verändern keine Angaben dieser Person bei anderen Mandanten.

**Anschrift:** Jede Firma besitzt ihre eigene Firmenanschrift. Für das Benutzerprofil ist als Bedienung vorgesehen: „Firmenanschrift verwenden“ als Vorgabe oder „Abweichende Dienstanschrift“ mit Straße/Hausnummer, Adresszusatz, PLZ, Ort und Land. Die Oberfläche zeigt die tatsächlich verwendete Anschrift und deren Herkunft. Eine abweichende Dienstanschrift gehört ausschließlich zum betreffenden Benutzer-Mandanten-Profil und verändert weder die Firmenanschrift noch andere Profile. Eine fehlende Anschrift wird niemals aus einer anderen Firma übernommen. Bei Verwendung der Firmenanschrift wirken deren Änderungen auf zukünftige Ausgaben; geschützte historische Dokumentstände bleiben erhalten.

Bereits die erste Verwaltungsoberfläche für Mandanten und Benutzer muss diese getrennten Kontaktprofile einschließlich Anschrift berücksichtigen. In den Usereinstellungen werden sie je Firma klar getrennt dargestellt; ein gemeinsames Kontaktformular für mehrere Firmen ist nicht vorgesehen.

Das zentrale Benutzerkonto für Anmeldung und Identität bleibt einmalig bestehen. Eine mandantenbezogene Kontakt-E-Mail-Adresse ändert nicht automatisch die Anmeldeadresse oder die Zugangsdaten.

**Gemeinsame Microsoft-365-Umgebung:** Die Benutzer von Global Mind sind laut Auftraggeber bereits in derselben Microsoft-365-/Entra-Umgebung wie Wenzel integriert. Für diese Benutzereinbindung ist deshalb keine zusätzliche Microsoft-Organisation vorgesehen; die bestehende Anbindung bildet die Grundlage. Microsoft-Organisation und WeConnect-Mandant sind unterschiedliche Zuordnungen: Eine gemeinsame Anmeldung gewährt keine automatischen Firmenmitgliedschaften oder Zugriffsrechte in WeConnect. Diese werden zusammen mit den jeweiligen Kontaktprofilen ausdrücklich gepflegt. Eine Person behält auch bei mehreren Firmenmitgliedschaften dieselbe Anmeldeidentität. Postfächer, Kalender, Absender und Signaturen werden weiterhin dem passenden Benutzer-/Firmenkontext zugeordnet; die bestehende Microsoft-Berechtigungskonfiguration wird im Integrationstest geprüft.

Ansprechpartnerdarstellungen, Signaturen, Angebote, Leadberichte und andere erzeugte Dokumente verwenden das Kontaktprofil des Mandanten, zu dem der Vorgang gehört. Dies gilt auch bei firmenübergreifender Bearbeitung und in Hintergrundjobs; ein späterer Wechsel im Firmenselektor darf die verwendeten Kontaktdaten nicht verändern. Bestehende versendete Dokumentstände bleiben geschützt.

Eine hinterlegte Kontakt-E-Mail-Adresse ist keine automatische Berechtigung, über dieses Postfach zu senden. Absender-/Postfachzuordnung und tatsächliche Microsoft-365-Senderechte werden gesondert geprüft. Fehlende Kontaktangaben dürfen nicht stillschweigend aus dem Profil einer anderen Firma übernommen werden.

Bestehende geschäftliche Kontaktdaten werden dem Wenzel-Profil zugeordnet und erhalten. Kontaktprofile für Global Mind und WeCombi werden ausdrücklich eingerichtet; es werden keine zusätzlichen Benutzerkonten benötigt.

**Empfängeradresse für Informationsmails:** Maßgeblich ist das Firmenprofil, in dessen Rolle der Benutzer die Information erhält. Wird ein Wenzel-Außendienstmitarbeiter über ein Global-Mind-Angebot informiert, geht die Nachricht an die E-Mail-Adresse seines Wenzel-Profils. Weder der Ursprungsmandant des Vorgangs noch eine zentrale Benutzeradresse oder die aktuell im Browser gewählte Firma ersetzen dieses Empfängerprofil. Fehlt dessen E-Mail-Adresse, gilt der ausdrücklich konfigurierte Ersatzempfänger; kein stillschweigender Wechsel zu einem anderen Firmenprofil.

Firmenübergreifende Ausschreibungsdokumentrechte werden in den **Usereinstellungen** gepflegt. Jede Freigabe benennt Benutzer, Zielmandant und Umfang. Beispiel: Ein Wenzel-Benutzer darf Global-Mind-Ausschreibungsdokumente lesen; daraus entsteht kein Gegenrecht für Global Mind. Ein solches Leserecht erlaubt weder Bearbeiten/Löschen noch Zugriff auf fremde Kalkulationen, Notizen, Leads, Angebote oder Kennzahlen.

Firmenübergreifende Rechte dürfen ausschließlich der Sysadmin und ausdrücklich dafür berechtigte Administratoren vergeben. Die Trennung zwischen zentraler Administration und Firmenadministration wird in einer Berechtigungsmatrix festgelegt. Direkte Dateiabrufe, Sammel-PDFs, Anhänge, Suche und Exporte unterliegen denselben Rechten wie die Oberfläche.

#### Funktionsbezogene Aktionsrechte (Ergänzung 17.09.2026)

Für die Rechtevergabe sind die konkreten Systemfunktionen je Bereich einzeln zu erfassen und getrennt zu vergeben. Bei Angeboten umfasst dies insbesondere Bearbeiten, Link senden, PDF senden, Kundenlink öffnen, PDF öffnen, Herunterladen, Kommentieren, intern senden, neue Version, Duplizieren, Papierkorb und Statusänderung. Dies gilt ebenso für Kunden, Leads, Dokumente, Ausschreibungen, Mail, Newsletter, Umsätze, Einstellungen und Administration.

Der [Funktionskatalog mit fachlichen Regeln](mandantenfaehigkeit/funktionsrechte.md) enthält die Gegenprüfung aller 668 Routenregistrierungen, 463 Controller-Funktionen sowie gesonderter Formular-/Backendaktionen. Datenstufen Info/Lesen/Schreiben und konkrete Aktionsrechte bleiben getrennt: Schreiben erteilt insbesondere kein pauschales Versand-, Export-, Download-, Lösch-, Freigabe- oder Administrationsrecht. Die bisherigen Sammelrechte werden vor produktiver Umstellung gezielt auf die einzelnen Funktionen abgebildet; bestehende Wenzel-Arbeitsmöglichkeiten werden dabei nachvollziehbar geprüft.

#### Rollenstandards und individuelle Übersteuerung

**Verbindliche Ergänzung:** Rollen erhalten administrierbare Standardberechtigungen. Diese werden bei der Rollenzuordnung übernommen und können in den Usereinstellungen für einzelne Benutzer gezielt übersteuert werden. Die Definition erfolgt je betroffenem Mandant, Fachbereich/Datenumfang und gegebenenfalls gesonderter Aktion.

Für die Informations-/Zugriffsstufen stehen als Standard oder individuelle Abweichung zur Verfügung: **kein Zugriff**, **nur Info**, **Leserecht**, **Schreibrecht**. „Rollenstandard verwenden“ ist eine eigene Auswahl und darf nicht mit „kein Zugriff“ verwechselt werden.

Vorgesehene Auswertung:

1. Ohne passende Rollen- oder individuelle Freigabe kein zusätzlicher Zugriff auf firmeninterne Daten.
2. Die zugewiesenen Rollen liefern die Standards innerhalb ihres ausdrücklich definierten Umfangs. Bei mehreren Rollen wird für dieselbe Zugriffsstufe der höchste gewährte Rollenstandard verwendet; getrennte Aktionsrechte bleiben getrennt.
3. Eine ausdrücklich gesetzte individuelle Abweichung ersetzt für genau diesen Umfang den Rollenstandard. Sie kann Rechte erweitern oder einschränken, einschließlich „kein Zugriff“.
4. Schreiben umfasst weiterhin Info und Lesen. Bei wirksamem Schreibrecht werden alle Informationen des berechtigten Umfangs automatisch bereitgestellt. Diese Folgerechte können nicht durch ein widersprüchliches separates Info-Häkchen abgeschaltet werden.
5. Gemeinsame Kundenstammdaten und die vereinbarte Sichtbarkeit von Ausschreibungsteilnahmen bleiben den eigenen gemeinsamen Zugriffsregeln unterworfen.

Die Usereinstellungen zeigen mindestens **Mandant**, **Bereich/Umfang**, **Rollenstandard mit Herkunft**, **individuelle Einstellung** und **wirksame Berechtigung**. Eine Aktion „Rollenstandard wiederherstellen“ entfernt die betreffende Ausnahme. Abweichungen werden optisch gekennzeichnet und Änderungen mit Bearbeiter, Zeitpunkt und vorherigem/neuem Wert protokolliert.

Änderungen an Rollenstandards wirken auf Benutzer, die den Standard erben; ausdrücklich gesetzte individuelle Ausnahmen bleiben erhalten. Bei Rollen-/Firmenwechsel oder Entzug einer Mitgliedschaft sind verbleibende individuelle und firmenübergreifende Freigaben zu prüfen; verwaiste Ausnahmen dürfen keine unbemerkten Zugänge erhalten. Eine Rollenzuordnung für eine Firma erzeugt keine stillschweigenden Rechte für andere Firmen.

Das Übersteuern in den Usereinstellungen ist eine administrative Funktion, keine Selbstfreigabe durch den betroffenen Benutzer. Firmenübergreifende Rollenstandards und individuelle Freigaben dürfen nur der Sysadmin und ausdrücklich dafür berechtigte Administratoren vergeben. Andere Administratoren dürfen Rechte nur innerhalb ihres delegierten Verwaltungsumfangs ändern.

Die konkreten Standardwerte der einzelnen Rollen werden in der Berechtigungsmatrix abgestimmt. Für bestehende Wenzel-Benutzer müssen dabei die bisherigen Arbeitsmöglichkeiten erhalten bleiben; Einführung oder Änderung der Rollenstandards darf keine ungeprüfte Rechtebereinigung auslösen.

### 3.3 Gemeinsame Ausschreibungen

- Jede Firma kann unabhängig festlegen, ob sie teilnimmt.
- Andere Firmen dürfen sehen, **welche Firma teilnimmt**, erhalten dadurch aber keinen Zugriff auf deren interne Inhalte.
- Originalunterlagen werden gemeinsam bereitgestellt. Arbeitsunterlagen, Kalkulationen, interne Notizen und Einreichungen bleiben der jeweiligen Firma zugeordnet.
- Gemeinsame Unterlagen und firmeninterne Dokumente sind beim Hochladen, Anzeigen und Exportieren eindeutig gekennzeichnet.
- Für Originalunterlagen sind Verantwortlichkeit, Änderungs-/Löschrechte, Versionierung und Information über neue Unterlagen oder Fristen festzulegen.
- Die Sichtbarkeit der Teilnahme umfasst nicht automatisch interne Bearbeitungsstände oder Ergebnisse. Ein weitergehender Umfang bedarf einer gesonderten Entscheidung.
- Historische Wenzel-Ausschreibungen samt Originalunterlagen bleiben für Global Mind und WeCombi unsichtbar, bis eine ausdrückliche Freigabe erfolgt. Die neue gemeinsame Ausschreibungsfunktion bewirkt keine rückwirkende Freigabe.

Als fachlicher Vorschlag für den internen Teilnahmeprozess gelten: Entscheidung offen, Teilnahme, keine Teilnahme, eingereicht, gewonnen, verloren. Bezeichnungen und Übergänge sind vor Umsetzung abzustimmen.

#### Portalliste je Mandant

**Verbindliche Ergänzung:** Die Ausschreibungsportale werden je Mandant getrennt geführt. Die Portalliste zeigt ausschließlich Einträge des ausgewählten Mandanten im Rahmen der Benutzerrechte.

- Jeder Portaleintrag gehört eindeutig zu einer Firma. Er umfasst Portalname, URL, Verknüpfung zum gemeinsamen Kundenstamm, Benutzername, Passwort, zuständige Benutzer und Login-Erinnerungen.
- Dasselbe externe Portal kann bei mehreren Mandanten unabhängig mit eigenen Einträgen, Zugangsdaten und Zuständigkeiten geführt werden. Gleiche URL oder gleicher Kunde führt nicht zur Zusammenführung.
- Loginintervalle, letzte Loginbestätigung, nächste Fälligkeit sowie E-Mail- und WeConnect-Erinnerungen werden je Mandant/Portaleintrag verwaltet.
- Zugangsdaten, Portalverwaltung und Erinnerungen werden nicht aufgrund einer gemeinsamen Ausschreibung oder einer Freigabe fremder Ausschreibungsdokumente mitgeteilt. Solche Dokumentrechte gewähren keine Portal- oder Zugangsdatenrechte.
- Eine firmeninterne Verknüpfung zwischen Ausschreibungsbearbeitung und Portal muss zum Mandanten der Teilnahme gehören. Eine gemeinsame Ausschreibungsansicht darf dadurch keine fremden Zugangsdaten offenlegen.
- Bestehende Portaleinträge, Kundenverknüpfungen und Erinnerungen gehören zu Wenzel Logistics GmbH. Sie bleiben bei der Umstellung erhalten; WeCombi und Global Mind erhalten keine automatisch kopierten Portalzugänge.

### 3.4 Firmenselektor und Gestaltung

Der Firmenselektor sitzt dauerhaft im Seitenkopf und zeigt Firmenname und Logo. Er bietet nur zulässige Firmen an. Bei einer einzigen Mitgliedschaft erscheint eine eindeutige Firmenanzeige ohne unnötige Auswahl.

Ein Firmenwechsel steuert die Datenansicht, Berechtigungen, Gestaltung und mandantenbezogenen Einstellungen. Neue Vorgänge werden der aktiven Firma zugeordnet. Bestehende Vorgänge und offene Formulare behalten ihre Firma, auch beim Arbeiten in mehreren Fenstern. Ungespeicherte Eingaben dürfen beim Wechsel nicht unbemerkt verloren gehen.

Das Grundlayout bleibt gemeinsam: Aufbau und Bedienung der Navigation, Formularraster, Feldhöhen, Abstände, Tabellen und Bedienverhalten. Welche Bereiche und Menüpunkte verfügbar sind, wird je Mandant gesteuert. Firmenfarben, Logos und Inhalte variieren. Farbe allein genügt nicht als Firmenkennzeichnung.

Verbindliche Bedienregeln:

- Deutlicher Firmenkopf unmittelbar über mandantenbezogenen Formularen.
- Pro Formular genau eine Firma bearbeiten; keine vermischten Eingabebereiche mehrerer Firmen.
- Eindeutige Aktionen, beispielsweise „Für WeCombi speichern“.
- Klare Gruppierung/Reiter, gleiche Feldhöhen und ausgerichtete Formularzeilen.
- Konsistente Positionen für Speichern, Abbrechen und Navigation; Fehler direkt am betroffenen Feld.
- Globale Einstellungen optisch getrennt und mit **„Gilt für alle Mandanten“** gekennzeichnet.
- Desktop- und Mobilansichten sowie Verwechslungsrisiken sind Teil der Abnahme.

#### Navigation und Funktionsfreischaltung je Mandant

**Verbindliche Ergänzung:** Nicht jeder Mandant muss alle Bereiche der Anwendung verwenden oder in seiner Navigation sehen. Funktionen/Module und die daraus abgeleiteten Navigationsbereiche werden je Mandant konfiguriert.

- Eine zentrale Funktionsübersicht legt je Mandant fest, welche Bereiche und zugehörigen Funktionen freigeschaltet sind. Beispiele sind WeMail, Leads, Angebote, Ausschreibungen, Portale, Auswertungen und Werkzeuge; konkrete Freischaltungen werden separat festgelegt.
- Die tatsächlich sichtbare Navigation ergibt sich aus Mandantenfreischaltung und wirksamen Benutzerrechten (Rollenstandard einschließlich individueller Übersteuerung). Reine Informationsrechte erlauben nicht automatisch das Öffnen einer Vorgangsverwaltung.
- Ein individuelles Benutzerrecht kann keine beim Mandanten deaktivierte Funktion freischalten. Die Funktionsfreigabe selbst benötigt eine entsprechende administrative Berechtigung.
- Deaktivierte Funktionen sind auch über direkte URLs, Schnittstellen, Schnellaktionen und eingebettete Bedienflächen gesperrt. Das Verstecken eines Menüeintrags allein ist keine Funktions- oder Zugriffssperre. Falls zusätzlich rein optische Menüausblendungen vorgesehen werden, müssen diese ausdrücklich von einer Funktionsdeaktivierung unterschieden werden.
- Die Steuerung berücksichtigt Untermenüs, Aktionen in Kundenakten, Dashboards, Suche und kontextbezogene Links. Leere Menügruppen werden ausgeblendet. Bezeichnungen, Anordnungssystem, Feld-/Menügestaltung und Bedienprinzipien bleiben konsistent.
- Abhängigkeiten zwischen Funktionen werden erfasst: Beispielsweise können Ausschreibungen, Portale, Angebote, Dokumente und Erinnerungen miteinander verbunden sein. Bei Änderungen müssen betroffene Funktionen und notwendige Voraussetzungen sichtbar sein; keine unbeabsichtigten Sackgassen in Arbeitsabläufen.
- Vor einer Deaktivierung sind Auswirkungen auf bestehende Vorgänge, offene Aufgaben, Informationsregeln, Integrationen und Hintergrundjobs zu definieren. Deaktivieren löscht keine Daten. Falls ein geregelter Lese-/Archivbetrieb für Bestandsdaten erforderlich ist, wird dieser ausdrücklich festgelegt.
- Bisherige Wenzel-Funktionen und Arbeitsmöglichkeiten bleiben bei der Migration freigeschaltet. Die neue Steuerung darf keine ungeprüfte Einschränkung des Bestands bewirken. Einstellungen für Global Mind und WeCombi werden gezielt eingerichtet.

Die Einstellungsmaske zeigt den betroffenen Mandanten, den Zustand der Funktion, zugehörige Navigationsbereiche und Abhängigkeiten. Eine Vorschau der resultierenden Navigation wird im Designkonzept berücksichtigt. Verwaltung und Änderungshistorie unterliegen den zentralen bzw. ausdrücklich delegierten Administrationsrechten.

### 3.5 Neuer Aufbau der Einstellungen

Bei gewähltem Mandanten werden dessen Einstellungen in einer einheitlichen Maske gepflegt:

| Bereich | Inhalte |
|---|---|
| Erscheinungsbild | Farben, Logo-Varianten, Browser-Icon |
| Firmendaten | Firmenwortlaut, Anschrift, UID, Kontakt- und Geschäftsangaben |
| Dokumente & PDF | Briefpapier, Kopf-/Fußzeilen, Layoutwerte und Dokumentgestaltung |
| Texte & Vorlagen | Textzuordnung, Standardtexte, Mail- und Angebotsvorlagen |
| Kommunikation | Absender, Postfächer, Signaturen und Benachrichtigungsempfänger |
| Mitarbeiter & Rechte | Firmenmitgliedschaften, Kontaktprofile je Mandant, Rollenstandards, individuelle Abweichungen, Abteilungen und Zuständigkeiten |
| Länder & Verfügbarkeit | Zugelassene Länder, Bausteintypen und Vorlagen |
| Funktionen & Navigation | Freigeschaltete Module, zugehörige Menüs, Abhängigkeiten und Auswirkungen von Änderungen |

Gemeinsame Layoutvorgaben, globale Bibliotheken und Freischaltungen werden separat zentral administriert. Zuständigkeiten für jedes Einstellungsfeld sind zu definieren. Länderbeschränkungen betreffen ausschließlich die verfügbaren Transportländer. Sie begrenzen weder die Sichtbarkeit des gemeinsamen Kundenstamms noch unmittelbar die Auswertungen; dort gelten die jeweiligen Firmen- und Benutzerrechte.

### 3.6 Bausteine, Vorlagen und Mandantenvariablen

Die vorgesehene Struktur trennt:

1. **Bausteintyp:** gemeinsame technische Funktion und Eingabestruktur, etwa FTL oder Offertbedingungen.
2. **Inhalt:** gemeinsam gepflegte Textvorlage oder ausdrücklich eigene Mandantenversion.
3. **Angebotsvorlage:** mandantenspezifische Auswahl, Reihenfolge und Voreinstellungen der freigegebenen Bausteine.
4. **Angebotsstand:** übernommener und nachvollziehbarer Inhalt des konkreten Angebots.

Gemeinsame Texte können Mandantenvariablen enthalten, beispielsweise:

> Vertragspartner ist {{mandant.firmenname}}, mit Sitz in {{mandant.anschrift}}, UID {{mandant.uid}}.

Vorgesehene Variablen umfassen Firmenwortlaut, Kurzname, Anschrift, UID, Firmenbuchnummer, Kontaktmail, Auftragsmail und Website. Werte werden je Mandant gepflegt. Die Auflösung richtet sich immer nach dem Eigentümermandanten des Vorgangs, nicht nach der aktuellen Benutzerauswahl.

Der Editor bietet „Variable einfügen“ und eine Mandantenvorschau. Unbekannte Variablen oder fehlende Pflichtwerte verhindern Freigabe/Versand. Gemeinsame Rechtstexte und Mandantenabweichungen werden versioniert und fachlich freigegeben. Es gibt keinen stillen Rückfall auf Texte einer anderen Firma.

Bestehende Angebote behalten ihre Texte und Versionen. Aktualisierungen bestehender Entwürfe erfolgen ausdrücklich. Einschränkungen für neue Bausteine, Vorlagen oder Länder dürfen bestehende Vorgänge nicht unbemerkt unbenutzbar machen; erforderliche Ausnahmen/Bereinigungen werden definiert.

### 3.7 Querschnittsfunktionen

Die Bestandsanalyse erfasst alle betroffenen Zugänge und Abläufe, insbesondere Kundenchronik, Ansprechpartner, Leads, Angebote, Ausschreibungsportale, Dokumente, Adresskarten, Suche, Auswertungen, Excel-/PDF-Exporte, öffentliche Angebotslinks, Kundenreaktionen, E-Mail-Versand, WeMail, Microsoft-365-Kalender, Shipping.net-/Umsatzimporte, Erinnerungen und Hintergrundjobs.

Jeder Ablauf erhält eine eindeutige Regel für Mandant, Datenzugriff, Absender, Gestaltung und Zuständigkeit. Gemeinsame technische Kataloge und Integrationszugänge werden nicht ungeprüft dupliziert. Zusätzliche Dokumentrechte erweitern keine Auswertungsrechte.

### 3.8 Informationsmails und Empfängerregeln

**Ergänzte Anforderung:** Empfänger von Informationsmails müssen nach Ereignis und Mandant definierbar sein. Die Regelung umfasst auch bewusst erlaubte Informationen zwischen Firmen, insbesondere bei gemeinsamen Kunden mit unterschiedlicher Betreuung.

Beispiel: Global Mind legt für Kunde A ein Angebot an. Eine ausdrücklich aktivierte Regel kann den bei Kunde A zugeordneten Wenzel-Außendienst informieren. Es wird das tatsächliche Ereignis „Angebot angelegt“ gemeldet; ein neu angelegter Lead ist ein separates Ereignis.

Vorgesehene Regeldefinition unter **Einstellungen → Benachrichtigungen**:

| Merkmal | Bedeutung / Beispiel |
|---|---|
| Ereignis | Lead angelegt, Angebot angelegt/versendet, Kundenreaktion, Ausschreibungsteilnahme |
| Ursprungsmandant | Firma, zu der das Ereignis gehört, etwa Global Mind |
| Empfängermandant | Firma, deren zuständige Benutzer informiert werden sollen, etwa Wenzel Logistics GmbH |
| Empfängeradresse | E-Mail-Adresse des Benutzerprofils im Empfängermandanten; im Beispiel das Wenzel-Profil |
| Empfänger | Dynamisch zuständiger Innen-/Außendienst des betreffenden Kunden in dieser Firma; ergänzend ausdrücklich ausgewählte Benutzer |
| Bedingung | Beispielsweise: Kunde hat einen zugeordneten Außendienst im Empfängermandanten |
| Informationsumfang | Benutzerstufe: nur Info, Leserecht oder Schreibrecht; jeweils für den ausdrücklich berechtigten Datenumfang |
| Versand | E-Mail; zusätzliche WeConnect-Meldung bzw. Zusammenfassung als noch zu priorisierende Option |
| Ersatzempfänger | Ausdrücklich definierter Benutzer bei fehlender/ausgeschiedener Zuständigkeit; keine automatische Erweiterung auf alle Mitarbeiter |

Die Ereignis-/Empfängermatrix wird nicht ausschließlich auf Angebote beschränkt. In der Detailplanung sind insbesondere folgende Bereiche zu prüfen:

| Bereich | Mögliche Ereignisse | Mögliche zuständige Empfänger |
|---|---|---|
| Leads | Anlage, Zuweisung, Abschluss | Eigene Verantwortliche; zusätzlich freigegebene Kundenbetreuer anderer Firmen |
| Angebote | Anlage, Versand, Annahme, Ablehnung, Änderungswunsch | Eigene Bearbeiter und Betreuer; gegebenenfalls freigegebene Betreuer anderer Firmen |
| Ausschreibungen | Neue Ausschreibung, Teilnahme einer Firma, Friständerung, neue Originalunterlage | Zuständige Benutzer der zugelassenen/beteiligten Firmen entsprechend der Sichtbarkeit |
| Gemeinsame Kundenstammdaten | Änderungen an Firmenangaben, Hauptadresse, UID oder Ansprechpartnern | Zugeordnete Betreuer der betroffenen Firmen |
| Betreuung und Freigaben | Innen-/Außendienständerung, Änderungsantrag, erteilte/entzogene Dokumentfreigabe | Betroffene Zuständige und ausdrücklich bestimmte Entscheider |

**Verbindliche Berechtigungsstufen:** Die wirksamen Rechte ergeben sich aus Rollenstandards und individuellen Übersteuerungen gemäß Abschnitt 3.2. In den Usereinstellungen werden Rechte für den Mandanten, dessen Daten betroffen sind, und den jeweiligen Fachbereich bzw. Datenumfang vergeben. Ohne passende Berechtigung erhält ein Benutzer keine firmeninterne Aktivitätsinformation.

| Stufe | Information | Zugriff |
|---|---|---|
| Nur Info | Berechtigte Aktivitätsmeldung gemäß Empfängerregel, beispielsweise „Global Mind hat für Kunde A ein Angebot angelegt“ | Kein Öffnen des fremden Vorgangs; keine Preise, Texte oder Dokumente |
| Leserecht | Umfasst das Informationsrecht; Zustellung gemäß Empfängerregel | Freigegebene Vorgänge/Inhalte ansehen und berechtigte Dokumente öffnen/herunterladen; keine Bearbeitung |
| Schreibrecht | Umfasst Info und Lesen; alle Informationen innerhalb des berechtigten Bereichs werden automatisch bereitgestellt, ohne zusätzliche Informationsfreigabe oder Empfängereintragung | Bearbeiten innerhalb des ausdrücklich freigegebenen Umfangs; keine automatische Erweiterung auf weitere Firmen oder Fachbereiche |

Die Stufen gelten gerichtet und nur für den vergebenen Umfang. Ein Leserecht auf Global-Mind-Ausschreibungsdokumente erweitert sich nicht auf Global-Mind-Angebote oder Kalkulationen. Das eigene Informationsrecht ist eine ausdrückliche Ausnahme von der sonstigen Geheimhaltung firmeninterner Aktivitäten und gibt ausschließlich die dafür erlaubten Metadaten frei. Die bereits vereinbarte gemeinsame Sichtbarkeit der Ausschreibungsteilnahme bleibt davon unberührt.

Benachrichtigungsregeln bestimmen Ereignisse und zusätzliche Empfänger für Info-/Leseberechtigte; sie vergeben selbst keine Zugriffsrechte. Schreibberechtigte werden für alle Ereignisse ihres berechtigten Datenumfangs automatisch als Informationsempfänger berücksichtigt. Auch bei automatischer Aufnahme gelten Mandantengrenzen, eingeschränkte Zuständigkeiten und Dublettenvermeidung. Es entsteht keine rückwirkende Nachrichtenflut für historische Vorgänge.

Besondere Rechte gehören in die Usereinstellungen und werden durch den Sysadmin oder ausdrücklich dafür berechtigte Administratoren vergeben. Links und Anhänge dürfen nur innerhalb entsprechender Leserechte ausgegeben werden. Reine Informationsrechte schaffen keine Firmenmitgliedschaft. Schreiben umfasst keine zusätzlichen Lösch-, Freigabe- oder Administrationsrechte; solche getrennten Aktionsrechte bleiben ausdrücklich geregelt.

Verbindliche Rahmenbedingungen für das Konzept:

- Freigaben und Empfängerregeln gelten ausschließlich in der ausdrücklich konfigurierten Richtung.
- Bei dynamischen Empfängern zählt die Kundenbetreuung des Empfängermandanten, nicht die Betreuung des Ursprungsmandanten.
- Eine Person mit mehreren Rollen/Mitgliedschaften erhält ein Ereignis nicht mehrfach; Inhalte dürfen durch die Zusammenfassung nicht um fremde Rechte erweitert werden.
- Empfänger und Berechtigungen werden auch bei verzögertem Versand erneut geprüft. Ausgeschiedene Benutzer und entzogene Rechte werden berücksichtigt.
- Fehlende Empfänger und Versandfehler sind nachvollziehbar; Wiederholungen dürfen keine Mehrfachinformation desselben Ereignisses erzeugen.
- Bestehende Wenzel-Informationsmails werden inventarisiert und erhalten. Neue firmenübergreifende Regeln werden ausdrücklich eingerichtet; keine rückwirkenden Informationsmails aufgrund der Migration und keine automatische Freigabe historischer Ausschreibungen.
- Jede Regel muss vor Aktivierung erkennen lassen, welche Benutzer bei einem Beispielereignis informiert würden und welcher Inhalt zulässig wäre. Die konkrete Vorschau-/Prüfoberfläche wird im Designkonzept ausgearbeitet.

### 3.9 Datenherkunft, Adressqualität und externe Systemnummern

#### Quellen und führendes System

**Translogica ist das führende System.** Adressdaten werden von Translogica zu BMD exportiert. WeConnect soll Kunden-/Adressdaten und Umsatzdaten sowohl aus Translogica als auch aus Shipping.net erhalten. Laut Auftraggeber sind die Umsätze beider Quellen vollständig getrennt; sie können nach bestätigter Mandantenzuordnung und einheitlicher Betrags-/Periodendefinition gemeinsam ausgewertet werden.

| System | Zugang / Rolle | Bekannter Stand |
|---|---|---|
| Translogica | Ausschließlich lesender Datenbankzugriff auf vom Hersteller bereitgestellte Views | Details zu Views, Feldern, stabilen Schlüsseln und Aktualisierung folgen; Haupt- und Niederlassungsadressen sollen unterscheidbar sein |
| Shipping.net | CSV-Dateien für Adressen und Umsätze | Adressabgleich grundsätzlich aktiv, Feinschliff ausständig; Umsatzformat und fachliche Buchungsregeln noch zu spezifizieren |
| BMD | Empfänger des Translogica-Adressexports | TL-Nummer entspricht der BMD-Nummer; daraus folgt kein zusätzlicher BMD-Importauftrag |

**Aktuelle Quellenzuordnung je Mandant:**

| Mandant | Translogica | Shipping.net |
|---|---|---|
| Wenzel Logistics GmbH | Ja | Ja |
| Global Mind | Ja, derzeit einzige der beiden Quellen | Nein |
| WeCombi | Ja | Ja |

Wenzel und WeCombi nutzen aktuell Translogica und Shipping.net, Global Mind derzeit nur Translogica. Eine spätere Shipping.net-Nutzung durch Global Mind ist ausdrücklich vorgesehen und muss durch Konfiguration ohne Programmänderung möglich sein. Diese Matrix beschreibt externe Quellen, nicht bereits importierte operative WeConnect-Daten: Die Zuordnung aller bisherigen WeConnect-Bestandsvorgänge zu Wenzel bleibt unverändert.

Die Quellenfreigabe wird je Mandant beziehungsweise Datenanbindung konfiguriert, nicht fest im Programm verankert. Die Pflege erlaubt mehrere Quellen je Mandant und mehrere Mandanten je Quelle. Eine Freischaltung erfordert eine geprüfte Zuordnung der externen Mandantenkennzeichen und passende Importkonfiguration; sie überträgt keine bestehenden fremden Nummern oder Umsätze automatisch. Importzuordnung und Nummernpflege berücksichtigen diese Freigabe. Aktuell darf eine Shipping.net-Nummer nicht Global Mind zugeordnet werden; entsprechende Mandantenwerte in Importen werden zur Klärung angehalten. Für gemeinsame Shipping.net-Zuordnungen kommen nur die ausdrücklich gewählten, freigegebenen Mandanten Wenzel und WeCombi in Betracht. Daraus folgt keine automatische Gleichheit ihrer Geschäftspartnernummern. Die gemeinsame TL-/BMD-Nummer für Wenzel und Global Mind bleibt davon unabhängig. Spätere Änderungen der Quellenfreigabe werden ausdrücklich eingerichtet und protokolliert.

Translogica bleibt im Zugriff schreibgeschützt; WeConnect-Korrekturen werden darüber nicht zurückgeschrieben. Die Importadapter bleiben je Quelle getrennt und verwenden gemeinsame, geprüfte Zuordnungsregeln. Der aktive Shipping.net-Abgleich wird nicht ohne Prüfung durch die neue Konzeption ersetzt. Rohwerte, Quelle, Quellschlüssel, Importlauf und Importzeitpunkt bleiben nachvollziehbar; der Importzeitpunkt ist kein Beleg für den ursprünglichen Anlagezeitpunkt.

#### Hauptadresse, Niederlassung und Lieferadresse

- **Translogica:** Die Unterscheidung Hauptadresse/Niederlassungsadresse wird aus den dokumentierten Feldern und Beziehungen der Herstellerview übernommen. Die konkrete Zuordnung bleibt bis zum Vorliegen der View offen; sie wird nicht aus vermuteten Spalten oder Nummern abgeleitet.
- **Shipping.net:** Innerhalb einer eindeutig bestimmten Kundengruppe ist die Adresse mit der numerisch niedrigsten Geschäftspartnernummer die führende Adresse; weitere Adressen dieser Gruppe sind Lieferadressen. Dies ist keine globale Sortierung über alle Kunden und keine automatische Einstufung als rechtliche Niederlassung. Die UID ist laut Auftraggeber das zuverlässigste und vorrangige Gruppierungsmerkmal. Dafür wird sie einschließlich Länderpräfix normalisiert verglichen. Fehlende, offensichtlich fehlerhafte oder widersprüchlich zugeordnete UIDs führen zur gesonderten Prüfung; ein ähnlicher Firmenname ersetzt keine belastbare Gruppierung. Eine UID-Gruppe ist keine pauschale Freigabe, bereits getrennte WeConnect-Kunden automatisch zusammenzuführen. Die Originalnummer bleibt einschließlich führender Nullen erhalten; ungültige oder nicht eindeutig vergleichbare Werte erfordern Prüfung.
- **Quellenkonflikte:** Die Shipping.net-Hauptadressregel gilt für die Einordnung innerhalb dieser Quelle. Sie überschreibt keine bestätigte Translogica-Hauptadresse. Widersprüche zwischen Quellen werden gegenübergestellt und nachvollziehbar entschieden; bestehende bestätigte Verknüpfungen werden nicht allein wegen einer neu gelieferten kleineren Nummer umgehängt.
- **Datenqualität:** Lieferadressen aus Shipping.net sind häufig unzureichend gepflegt; auch bei Translogica ist die Qualität weiterer Adressen nicht vorauszusetzen. Sie bleiben mit Quelle und Prüfzustand erkennbar, gezielt bearbeitbar und werden nur im benötigten Umfang verwendet. Eine Lieferadresse ersetzt nicht automatisch die geprüfte Hauptadresse. Der Import einer schlechten Zusatzadresse darf den nutzbaren Kundenstamm nicht blockieren.
- **Korrekturen:** Für manuell geprüfte WeConnect-Korrekturen ist eine Regel je Feld vorzusehen: Quellwert, übernommener Wert und bestätigte lokale Abweichung bleiben unterscheidbar. Ein Folgeimport darf eine bestätigte Korrektur nicht unbemerkt zurücksetzen. Konflikte mit dem führenden System werden zur Klärung angezeigt; die konkrete Übernahme-/Freigaberegel ist vor Automatisierung festzulegen.
- **UID:** Bei einem Großteil ist eine UID vorhanden. Private, Kleinunternehmen, Vereine und Institutionen ohne UID werden gesondert behandelt. Aus einer fehlenden UID darf keine dieser Eigenschaften automatisch abgeleitet werden. Diese Fälle benötigen eigene, noch festzulegende Abgleich-/Anlageregeln und erzeugen keine pauschale Ausnahme von bestehenden Prüfungen.

#### Gemeinsame und mandantenspezifische externe Nummern

**Bezeichnungen:** Die Shipping.net-Nummer heißt in der Oberfläche **„Geschäftspartnernummer“**, bei Bedarf mit dem Zusatz „Shipping.net“. Die Translogica-Nummer wird als **„TL-/BMD-Nummer“** bezeichnet; sie entspricht laut Vorgabe der BMD-Nummer. Die Begriffe bezeichnen unterschiedliche Quellsysteme und dürfen nicht allein wegen identischer Zahlen zusammengeführt werden.

Ein gemeinsamer WeConnect-Kunde kann mehrere externe Zuordnungen besitzen. Jede Zuordnung enthält Quellsystem beziehungsweise Datenanbindung, Originalnummer, Zielkunde und gegebenenfalls Zieladresse sowie ihren Geltungsbereich. Nummern werden als Identifikatoren gespeichert, nicht als frei verrechenbare Zahlen.

Vorgesehene Pflege in einer übersichtlichen Liste mit **System**, **Nummer**, **Kunde/Adresse** und Dropdown **Geltung**:

- **Gemeinsam:** Zuordnung für ausdrücklich gewählte Mandanten, zum Beispiel dieselbe TL-/BMD-Nummer für Wenzel Logistics und Global Mind.
- **Mandantenspezifisch:** Zuordnung für genau einen gewählten Mandanten; derselbe Kunde kann in einem anderen Mandanten eine andere externe Nummer besitzen.

Die Geltung wird ausdrücklich gepflegt und nicht aus dem aktuell im Browser gewählten Mandanten geraten. Ein neu angelegter Mandant erhält nicht automatisch alle gemeinsamen Zuordnungen. Widersprüchliche gemeinsame und individuelle Einträge für denselben Anbindungskontext sind vor Nutzung aufzulösen; kein stilles Überschreiben oder Erraten einer Nummer. Identische Nummern können in nachweislich getrennten externen Nummernräumen unterschiedliche Bedeutungen haben. Für denselben externen Schlüssel im selben Geltungsbereich darf dagegen keine mehrdeutige Kunden-/Adresszuordnung entstehen.

Die gemeinsame TL-/BMD-Nummer begründet weder gemeinsame Umsätze noch zusätzliche Zugriffsrechte. Bestehende externe IDs und bestätigte Adresszuordnungen bleiben erhalten und werden kontrolliert in das neue Zuordnungsmodell überführt. Änderungen an Verknüpfungen und deren Geltung werden mit Benutzer, Zeitpunkt und vorherigem/neuem Wert protokolliert.

#### Umsatzzuordnung und Abnahme der Daten

**Noch zu bestätigende Annahme:** Der Auftraggeber geht davon aus, dass die Umsatzdaten mit dem Mandanten gekennzeichnet werden können. Feldname, mögliche Werte und Vollständigkeit sind anhand der tatsächlichen Shipping.net-CSV und Translogica-View zu bestätigen. Die Quellkennzeichen werden ausdrücklich den WeConnect-Mandanten zugeordnet.

Jeder Umsatz benötigt unabhängig von der gemeinsamen Kundennummer einen eindeutig bestimmten Mandanten. Die Zuordnung erfolgt aus einem dokumentierten Mandantenmerkmal der Quelle oder einer ausdrücklich festgelegten, eindeutig getrennten Datenanbindung. Dieselbe TL-/BMD-Nummer bei Wenzel und Global Mind reicht dafür nicht aus. Unklare Datensätze bleiben in der Klärung und fließen nicht in Mandantensummen ein.

**Geklärt:** Translogica und Shipping.net liefern vollständig getrennte Umsätze. In einer gemeinsamen Auswertung werden die freigegebenen Beträge je Mandant, Zeitraum und kompatibler Währungs-/Betragsbasis addiert; die Quelle bleibt für Kontrolle und getrennte Auswertung erhalten. Gleiche Buchungsnummern in verschiedenen Quellen sind keine Umsatzdublette. Die Eindeutigkeit einer Buchung berücksichtigt Quelle, Datenanbindung, externen Mandanten und Buchungsschlüssel gemäß jeweiligem Datenvertrag. Je Quelle sind Buchungsschlüssel, Kunden-/Adressreferenz, Mandantenbezug, Zeitraum/Datumsbasis, Währung, Netto-/Bruttobedeutung, Vorzeichen, Stornos, Korrekturen und Vollbestand versus Änderungen zu definieren. Wiederholte Dateien oder wiederholtes Lesen derselben View dürfen Umsätze nicht vervielfachen. Fehlende Zeilen in einem Teilauszug sind keine automatische Löschanweisung.

Erst der Abgleich mit bestätigten Quellsummen je Mandant und Zeitraum gibt neue Umsatzdaten zur verlässlichen Auswertung frei. Die bestehende Vorgabe bleibt erhalten: Unvollständig oder fehlerhaft importierte Umsätze werden nicht zur Erkennung von Neukunden oder für umsatzbasierte Unternehmensfilter herangezogen. Neue Importquellen führen nicht rückwirkend zu ungeprüften Änderungen an historischen Vorgängen oder Benachrichtigungen.

## 4. Liefergegenstände

- Abgestimmte Daten-, Rechte- und Einstellungsmatrix.
- Bestandsinventar einschließlich WeCombi-Konfiguration und Auswirkungsregister.
- UI-/Designkonzept mit Mandantenselektor, Einstellungsstruktur und Beispieldarstellungen.
- Technisches Umsetzungskonzept mit klarer Mandantenzuordnung und zentraler Zugriffsprüfung.
- Konzept für gemeinsame Ausschreibungen, Teilnahme und gerichtete Dokumentfreigaben.
- Konzept für Textversionen, Variablen und historische Dokumentstände.
- Ereignis-/Empfängermatrix für Informationsmails einschließlich bestehender Benachrichtigungen, firmenübergreifender Regeln und zulässigem Informationsumfang.
- Migrations-, Bereinigungs-, Test-, Betriebs- und Rückfallplan.
- Stufenplan für die Einführung bei laufender Bearbeitung, einschließlich Versionskompatibilität, Schutz offener Formulare, Hintergrundjobs, Last-/Sperrprüfung und datenerhaltendem Rückweg.
- Quellen- und Zuordnungskonzept für Translogica, Shipping.net und die TL-/BMD-Nummer: gemeinsame/mandantenspezifische externe IDs, Adresshierarchie, Qualitäts-/Korrekturregeln und geprüfte Umsatzabgrenzung.
- Nach gesonderter Freigabe: Umsetzung, dokumentierte Migration und Abnahmeprotokoll.

Die bestehende Architekturvorgabe gilt weiter: keine neue Fachlogik im Monolith; Weiterentwicklungen erfolgen in benannten Controllern, Services und Views. Bestehende Übergangsabläufe sind vor ihrer fachlichen Erweiterung auszulagern.

## 5. Vorgehen und Freigabepunkte

| Phase | Ergebnis / Freigabepunkt |
|---|---|
| 1. Anforderungen und Inventar | Offene Entscheidungen, Datenklassifizierung und Auswirkungen abgestimmt |
| 2. Bedienung und Rechte | Designentwürfe, Firmenwechsel und Berechtigungsmatrix abgenommen |
| 3. Technisches Fundament | Mandantenzuordnung und Zugriffstrennung einschließlich gemeinsamer Daten geprüft |
| 4. Fachmodule und Einstellungen | Kundenbetreuung, Leads, Angebote, Texte, Gestaltung und Integrationen umgesetzt |
| 5. Ausschreibungen | Gemeinsame Originale, getrennte Teilnahme und Dokumentausnahmen geprüft |
| 6. Probelauf und Abnahme | Migration auf Testbestand unter gleichzeitiger Bearbeitung, Vorher-/Nachher-Vergleich, Last-/Sperrprüfung, offene Formulare, Worker und datenerhaltender Rückweg geprüft |
| 7. Produktive Einführung in Stufen | Gesondert freigegebene Erweiterung und Bestandszuordnung bei weiterlaufendem Wenzel-Betrieb; anschließend kontrollierte Mandantenaktivierung mit Überwachung und Übergabe |

Termin- und Aufwandsplanung erfolgen nach Phase 1. Dieser Entwurf ist kein Auftrag zur sofortigen Implementierung oder Produktivmigration.

## 6. Abnahmekriterien

- Gemeinsame und mandantenspezifische Systemnummern werden eindeutig gepflegt und aufgelöst; Originalnummern und bestehende Verknüpfungen bleiben erhalten. Eine gemeinsame TL-/BMD-Nummer vermischt weder Mandantenumsätze noch Rechte.
- Quellenfreigaben gelten auch für Import und Nummernpflege: Shipping.net aktuell nur Wenzel/WeCombi, Translogica für alle drei Mandanten. Eine spätere Shipping.net-Freigabe für Global Mind ist ohne Programmänderung möglich. Nicht freigegebene Kombinationen werden nicht stillschweigend zugeordnet; die externe Quellenmatrix verändert keine historischen WeConnect-Mandantenzuordnungen.
- Haupt-, Niederlassungs- und Lieferadressen folgen den bestätigten Quellregeln. Die niedrigste Shipping.net-Geschäftspartnernummer wird nur innerhalb einer eindeutig bestimmten Kundengruppe verwendet. Schlechte Zusatzadressen überschreiben keine geprüfte Hauptadresse oder bestätigte lokale Korrektur.
- Translogica-Zugriffe sind ausschließlich lesend. Wiederholte CSV-/View-Importe sind ohne doppelte Umsätze möglich; Quellsummen, Mandantenbezug und Korrekturen sind vor Freigabe der Umsatzdaten abgeglichen. Die vollständig getrennten Umsatzquellen werden bei gleicher fachlicher Bezugsbasis addiert, ohne gleichlautende Quellnummern fälschlich zusammenzuführen.
- Neue Kontakte dokumentieren anlegenden Benutzer, Anlage-Mandant und Zeitpunkt und zeigen diese Herkunft im Kontaktdetail. Parallele Fenster, alternative Anlagewege und spätere Änderungen verfälschen sie nicht. Bestandszuordnungen und unbekannte historische Angaben sind erkennbar; gemeinsame Kontaktnutzung bleibt erhalten.
- Alle Bestandsvorgänge sind eindeutig Wenzel Logistics GmbH zugeordnet; keine unbeabsichtigte Freigabe an neue Mandanten.
- Bestehende Wenzel-Arbeitsabläufe und Berechtigungen funktionieren nachweislich weiter; vereinbarte Abweichungen sind dokumentiert und bereinigt.
- Wenzel kann während der Einführung weiter anlegen, bearbeiten, speichern und versenden. Versionswechsel werden mit offenen Formularen, parallelen Sitzungen, Uploads, PDFs und Kundenreaktionen geprüft; keine verlorenen Eingaben oder falschen Mandantenzuordnungen.
- Die Bestandszuordnung berücksichtigt gleichzeitig neu angelegte und geänderte Daten, ist fortsetzbar und verursacht keine unvertretbaren Datenbanksperren oder Antwortzeiten. Konkrete Betriebsgrenzen sind vor Produktivfreigabe festgelegt und im Probelauf eingehalten.
- Cronjobs und Queues verarbeiten bestehende und neue Aufträge mit korrektem Mandanten, ohne Verlust oder Doppelversand. Der Rückweg erhält alle seit Beginn der Einführung gespeicherten Änderungen sowie die Zugriffstrennung; dies ist im Probelauf einschließlich Daten neuer Mandanten nachgewiesen.
- Ein Benutzer mit mehreren Firmenmitgliedschaften erhält ausschließlich die im jeweiligen Kontext erlaubten Rechte.
- Wenzel- und Global-Mind-Benutzer verwenden die bestehende gemeinsame Microsoft-365-Anbindung. Dieselbe Identität wird nicht je Firma doppelt angelegt; Anmeldung, Firmenmitgliedschaften und Kontaktprofile bleiben getrennte Zuordnungen. Die gemeinsame Microsoft-Organisation erzeugt keine unbeabsichtigten Firmenrechte.
- Rollenstandards, Vererbung und individuelle Erweiterung/Einschränkung bis „kein Zugriff“ werden korrekt ausgewertet und nachvollziehbar angezeigt. Das Wiederherstellen des Standards, Änderungen am Standard und mehrere Rollen sind geprüft. Benutzer können ihre Rechte nicht selbst erhöhen.
- Innen-/Außendienstzuordnungen desselben Kunden können je Firma unabhängig gepflegt und korrekt übernommen werden.
- Kundenstatus, Konditionen und Potential sind je Kunde und Mandant getrennt. Pflege, Filter, Auswertungen und Exporte verwenden den richtigen Firmenbezug. Bestehende Werte bleiben Wenzel zugeordnet; es gibt keine automatische Übertragung an neue Mandanten.
- Firmenwechsel und parallele Fenster verursachen keine falschen Zuordnungen, Absender oder Designs.
- Navigation und Funktionszugriff entsprechen Mandantenfreischaltung und wirksamen Benutzerrechten. Direkte Aufrufe umgehen keine deaktivierten Funktionen. Abhängigkeiten sind berücksichtigt; bisherige Wenzel-Arbeitsabläufe bleiben erhalten.
- Dieselbe Person kann je Mandant unterschiedliche Kontaktangaben einschließlich Dienstanschrift besitzen. Firmenanschrift und abweichende Dienstanschrift werden korrekt aufgelöst und in der Oberfläche kenntlich gemacht. Dokumente und Kommunikation verwenden das zum Vorgang gehörende Profil; Änderungen wirken nicht auf andere Firmenprofile oder die zentrale Anmeldung. Eine Kontaktadresse allein gewährt keine Sendeberechtigung.
- Teilnahme anderer Firmen ist sichtbar; deren interne Inhalte bleiben gesperrt. Gerichtete Dokumentausnahmen funktionieren ohne Gegenfreigabe.
- Portallisten, Zugangsdaten und Login-Erinnerungen sind mandantenbezogen getrennt. Gleiche externe Portale können unabhängig geführt werden; Dokumentfreigaben erweitern keine Portalrechte. Bestehende Wenzel-Portale und Erinnerungen bleiben erhalten.
- Zugriffsschutz gilt auch für direkte Links, Suchtreffer, Exporte, Sammelberichte, Anhänge und Hintergrundprozesse.
- Variablen verwenden den richtigen Mandanten; bestehende Dokumentstände bleiben erhalten.
- Länderbeschränkungen wirken ausschließlich auf verfügbare Transportländer. Kunden und Ansprechpartner werden dadurch nicht ausgeblendet. Einschränkungen für Bausteine und Vorlagen entsprechen der abgestimmten Regel und umgehen den Bestandsschutz nicht.
- Informationsmails erreichen ausschließlich berechtigte Empfänger gemäß ihrer Stufe. Schreibberechtigte werden innerhalb ihres berechtigten Umfangs automatisch informiert. Empfängerregeln berücksichtigen die richtige Kundenbetreuung und legen keine unzulässigen Inhalte offen. Keine rückwirkenden oder doppelten Migrationsbenachrichtigungen.
- Probelauf und Vorher-/Nachher-Vergleich zeigen keine ungeklärten Datenverluste oder Funktionsabweichungen; ein geprüfter Rückweg liegt vor.
- Handbuch, Zuständigkeiten und Abnahmeprotokoll sind vollständig.

## 7. Klärungen und verbleibende Planungsdetails

Die im Zuge der Zusammenfassung gestellten Fragen wurden wie folgt entschieden:

| Nr. | Entscheidung | Verbindliche Festlegung |
|---|---|---|
| E1 | Historische Ausschreibungen | Historische Wenzel-Ausschreibungen und ihre Originalunterlagen werden für andere Mandanten ausschließlich nach ausdrücklicher Freigabe sichtbar. |
| E2 | Kunden-Ansprechpartner | Gemeinsam gepflegt und genutzt, ebenso wie Firmenname, UID und Adressen. |
| E3 | Länderbeschränkungen | Ausschließlich verfügbare Transportländer. Keine zusätzliche Länderbeschränkung der Kundensichtbarkeit oder Auswertungen. |
| E4 | Vergabe firmenübergreifender Rechte | Sysadmin und ausdrücklich dafür berechtigte Administratoren; Pflege in den Usereinstellungen. |

**E5 entschieden:** Drei Benutzerstufen: nur Info, Leserecht und Schreibrecht. Leserecht umfasst Info; Schreibrecht umfasst beide und führt zur automatischen Bereitstellung aller Informationen im berechtigten Bereich. Die Rechte sind je Mandant/Fachbereich/Datenumfang begrenzt.

**E6 festgelegt:** Pflegbare Standardberechtigungen je Rolle, gezielt übersteuerbar in den Usereinstellungen. Individuelle Abweichungen können den Standard erhöhen oder einschränken; Standard und wirksame Rechte müssen sichtbar sein.

**E7 festgelegt:** Ausschreibungsportallisten werden je Mandant getrennt geführt, einschließlich Zugangsdaten, Zuständigkeiten und Login-Erinnerungen.

**E8 festgelegt:** Ein Benutzerkonto je Person mit unterschiedlichen geschäftlichen Kontaktprofilen einschließlich Dienstanschrift je Mandant. Jede Firma hat ihre eigene Firmenanschrift; die vorgesehene Profilpflege erlaubt deren Verwendung oder eine abweichende Dienstanschrift. Informationsmails gehen an die E-Mail-Adresse des Profils, in dessen Firmenrolle der Benutzer informiert wird: beim Wenzel-Außendienst über ein Global-Mind-Angebot an das Wenzel-Profil.

**E9 festgelegt:** Kundenstatus, Konditionen und Potential sind verbindlich je Kunde und Mandant zu führen.

**E10 festgelegt:** Navigation und zugehörige Funktionen werden je Mandant freigeschaltet; sichtbare Bereiche hängen zusätzlich von den wirksamen Benutzerrechten ab. Einheitliches Grundlayout bleibt erhalten.

**E11 festgelegt:** Die Einführung erfolgt bei weiterlaufender Arbeit der Kolleginnen und Kollegen. Schutz laufender Bearbeitungen, kompatible Zwischenstände und ein datenerhaltender Rückweg sind verbindlich. Etwaige unvermeidbare Unterbrechungen benötigen eine gesonderte Abstimmung und sind nicht pauschal freigegeben.

**E12 festgelegt:** Die Kontaktanlage dokumentiert den ausführenden Benutzer, die Firma des Anlagekontexts und den Zeitpunkt. Die Herkunft bleibt dauerhaft nachvollziehbar, ohne die gemeinsame Nutzung der Kunden-Ansprechpartner einzuschränken.

**E13 festgelegt:** Translogica ist das führende System mit lesendem View-Zugriff; Shipping.net liefert CSV. TL-Nummer entspricht BMD-Nummer, die Shipping.net-Nummer heißt Geschäftspartnernummer. Externe Nummern müssen gemeinsam oder mandantenspezifisch pflegbar sein. Shipping.net: niedrigste Geschäftspartnernummer je eindeutig bestimmter Kundengruppe als Hauptadresse, weitere als Lieferadressen; die UID ist das vorrangige Gruppierungsmerkmal; fehlende oder widersprüchliche UIDs werden gesondert geprüft.

**E14 festgelegt:** Die UID ist das zuverlässigste Gruppierungsmerkmal für Shipping.net-Adressen. Translogica- und Shipping.net-Umsätze sind vollständig getrennt. Eine Mandantenkennzeichnung der Umsatzdaten wird erwartet, ist aber erst anhand der Lieferformate zu bestätigen.

**E15 festgelegt:** Wenzel Logistics und WeCombi nutzen derzeit Translogica und Shipping.net, Global Mind derzeit nur Translogica. Die Zuordnung ist offen konfigurierbar: mehrere Quellen je Mandant, mehrere Mandanten je Quelle. Shipping.net kann später ohne Programmänderung für Global Mind freigeschaltet werden; externe Mandantenkennzeichen und Zuordnungen sind dabei ausdrücklich einzurichten.

**E16 bestätigt:** Global-Mind-Benutzer sind in derselben Microsoft-365-Umgebung wie Wenzel integriert. Die bestehende Anbindung ist Grundlage der Benutzereinbindung; Firmenmitgliedschaften, Rechte und Kontaktprofile werden unabhängig davon in WeConnect gepflegt.

Folgende Details werden in der Anforderungs-/Bestandsanalyse konkretisiert und sind noch keine festgelegten Automatismen:

- Änderungs-, Lösch-, Zusammenführungs- und Versionsrechte für gemeinsame Stammdaten und Originalunterlagen; Zuständigkeit für ausdrückliche historische Ausschreibungsfreigaben.
- Translogica-Views mit Hersteller klären: stabile Schlüssel, Mandantenmerkmal, Haupt-/Niederlassungsbeziehung, Änderungs-/Löschkennzeichen und Umsatzdefinition; konkrete Muster und Zugriffskonfiguration folgen.
- Shipping.net-Umsatz-CSV und Translogica-View: angenommene Mandantenkennzeichnung mit realen Feldern/Werten und Vollständigkeit bestätigen; Perioden-/Betragsdefinitionen und Quellschlüssel dokumentieren. Die Umsatzquellen sind laut Auftraggeber vollständig getrennt. Nummerngleichheit allein begründet weder Kundenzusammenführung noch Umsatzgleichheit.
- Regeln für UID-lose Kunden, lokale Korrekturen gegenüber führenden Quellwerten und verbleibende Kundenbeziehungsfelder konkretisieren. Kundenstatus, Konditionen und Potential sind bereits verbindlich mandantenbezogen festgelegt.
- Nummernkreise, firmenspezifische Absender und verbindliche Firmendaten.
- Projektverantwortlichkeiten, Budget, Termin und Priorisierung des Zusatzumfangs.
- Technische Bereitstellungsstrategie, unterstützte Versionsübergänge, Messgrenzen für Antwortzeiten/Sperren/Queues und Verantwortliche für die überwachte Einführung auf der vorhandenen Infrastruktur.

## 8. Ergänzende Ideen – noch nicht verbindlich beauftragt

Die folgenden Vorschläge sind separat zu priorisieren. Sie gelten nicht automatisch als freigegebener Zusatzumfang:

- Einrichtungsassistent mit Vollständigkeitsprüfung vor Freischaltung eines Mandanten.
- Vorbereitete Design-/Textänderungen mit Vorschau und ausdrücklicher Veröffentlichung.
- Übersicht der tatsächlich wirksamen Rechte („Wer sieht was?“), einschließlich aller Fremdfreigaben.
- Befristete Vertretungen und automatische Beendigung zusätzlicher Rechte.
- Kontrollierte Übernahme/Kopie von Vorgängen oder Vorlagen zwischen Mandanten.
- Schutz vor gleichzeitigem Überschreiben gemeinsamer Kundenstammdaten.
- Kenntnisnahmebestätigung je Firma bei neuen Ausschreibungsunterlagen oder Friständerungen.
- Stilllegung eines Mandanten mit Erhalt historischer Unterlagen und geregeltem Umgang mit offenen Aufgaben.

Die korrekte Firmenbindung in mehreren Fenstern und die richtige Firma auf externen Angebots-/Download-/Bestätigungsseiten sind bereits Teil des Kernumfangs.

### Konkretisierung Rollenstandards: Angebote / Wenzel (17.09.2026)

[39 Angebotsaktionen mit vorgeschlagenen Rollenstandards und Codebefunden](mandantenfaehigkeit/rollenmatrix-angebote-wenzel.md) dokumentiert. Der Live-Abgleich bestätigt sieben Rollen einschließlich Disponent und 80 relevante Rechtezuweisungen. Alle fünf Fachrollen haben im Dialog bestätigte Aktionsstandards. Lokaler Aktionsresolver und 195 Ausgangswerte sind implementiert; Objektzuordnung und operativer Anschluss bleiben offen. Keine automatische Übernahme globaler Superadmin-/Sysadmin-Freigaben. Erst bestätigte Standards lokal implementieren, danach Benutzerrollen und persönliche Ausnahmen anschließen.

### Ergänzung 17.09.2026: Angebotsumfang Außendienst

[Datenumfang und Umsetzungsstand](mandantenfaehigkeit/angebots-datenumfang.md): drei mandantenbezogene Einstellungen für Außendienst; eigene Angebote sind selbst erstellt oder ausdrücklich zugeordnet. Disponent und Lesend sehen alle Wenzel-Angebote entsprechend ihren Aktionsrechten. Lokale Prüfoberfläche umgesetzt, bestehende operative Wege noch nicht angeschlossen.

Fortschritt 17.09.2026: Die bestehenden Angebots-Lesewege sind im explizit aktivierten lokalen Modus angeschlossen: Übersicht mit Suche, Zählern und Auswahlwerten sowie reine Grunddatenansicht. Übrige Aktions-/Datei-/Token-/Jobwege bleiben offen. Details und Grenzen im Dokument „Angebots-Datenumfang“ und Betriebshandbuch Kapitel 29. Keine produktive Aktivierung.

Fortschritt 21.09.2026: Zentrale lokale Oberflächenadministration unter Einstellungen → Mandanten & Rechte, zusätzlich beim Benutzer. 39 Angebotsaktionsrechte je Rolle und persönliche Ausnahmen wirksam administrierbar, getrennt von Entwürfen; versionierter Formularbezug und atomare Änderungshistorie. Datenstufen und Außendienstumfang zentral erreichbar. Weitere Fachbereiche, Rollenzuweisungen und Produktivumstellung bleiben offen. Einzelheiten im Angebots-Datenumfang und Betriebshandbuch 29.


### Umsetzungsstand 21.09.2026: lokale Mandantenpflege

Einstellungen → Mandantenpflege (`/admin/settings/tenants`) bietet Registry-Übersicht, Anlage deaktivierter Mandanten, Namensänderung und Änderungshistorie. Kürzel sind unveränderlich. Separate explizite Registry-Administratorenberechtigung; keine Ableitung aus mandantenbezogenen Angebotsrechten. Neue Struktur: `TenantRegistryController`, `TenantRegistry`, View `tenancy/registry.php`, deklarative GET-/POST-Routen; lokale Migration 009. Revision, CSRF, signierter Kontext und atomarer Audit abgesichert und mit MariaDB-/HTTP-Regression geprüft. Keine automatische operative Datenzuordnung, Mitgliedschaft oder Rolle bei Anlage. Aktivierung weiterer Mandanten, produktive Migration und Mitgliedschaftspflege bleiben offen. Details im Betriebshandbuch Kapitel 29.


### 21.09.2026 – Mandantendesign lokal umgesetzt

Gemeinsames Grunddesign und getrennte Profile mit 22 zulässigen Designwerten. Mandantenreiter, Vererbungskennzeichnung, eigene Werte, unabhängige Gruppenkopie mit ausdrücklich ausgewähltem Logo, Vorschau/Änderungsvergleich, Wiederherstellung und Konfliktschutz. Wenzel-Ausgangswerte aus dem synthetischen lokalen Bestand einmalig gesichert. Separate Design-Lese-/Schreibrechte, Prüfung von Quelle/Ziel, eigene Logo-Inhalte im Profil/Audit, keine globale Rollenabkürzung. Neue Controller-/Service-/View-Struktur und lokale Migration 010, keine Monolitherweiterung. Die neuen Profile wirken derzeit in den Muster-/PDF-Bildschirmvorschauen; operative Darstellung und tatsächliche PDF-Erzeugung bleiben anzubinden. Produktive Wenzel-Daten unverändert. Betriebsdetails und Tests: Kapitel 29.


### 21.09.2026 – Lokale Mailprofile und Nummernkreise je Mandant

Separate Einstellungsoberfläche mit Mandantenreitern, Vorschauvergleich und Audit; Wenzel als expliziter primärer Mandant. Mailkonfiguration kann eigenständig von Wenzel übernommen werden, ohne Kennwörter/OAuth-Verbindungen/Versandfreigaben. Eigene SMTP-Kennwörter mandantengebunden verschlüsselt; Rechte getrennt für Mail und Nummernkreise. Angebote/Kunden/Kooperationen besitzen eigene Präfixe, Formate und Zähler, eindeutige Reservierungen, Altbestandsprüfung und Sperren; Präfixänderung schreibt keine Bestandsnummern um. Lokale Migration 011; Controller und Services außerhalb des Monolithen. Neue explizite APIs für Mailversand und Nummernreservierung vorhanden; Altaufrufer ohne Mandantenbezug, OAuth je Mandant und produktiver Umschaltpunkt bleiben offen. Lokale externe Versandsperre bleibt bestehen. Datenbank-/HTTP-Regression und parallele Reservierung geprüft. Details: Betriebshandbuch Kapitel 29.

## Arbeitsmandant / Kopfzeilenumschalter – lokaler Stand 21.09.2026

Kopfzeile zeigt den aktiven Arbeitsmandanten links vom Benutzermenü; Auswahl nur bei mehreren aktiven, operativ freigegebenen Mitgliedschaften. Administration und Arbeitsmandant bleiben getrennt. Neue Zuordnung: `tenant_workspace_releases` ist mandantenbezogen, `tenant_workspace` in der Sitzung benutzer- und mandantenbezogen; Browser-Revision enthält keine Geschäftsdaten. Neue Routen `/admin/tenant-home` (GET) und `/admin/tenant-switch` (POST), Controller/Service/Renderer `TenantWorkspace*`, eigene Views/Assets, Layout und Angebotslesecontroller betroffen.

Auswirkungen: Signierter Wechsel mit CSRF, erneut geprüfter Mitgliedschaft/Freigabe und Revisionskonflikt; feste Startseite statt alter Objekte, Warnung vor Datenverlust und Bearbeitung in alten Tabs. Sitzungskontext ersetzt keine Objekt-/Aktionsrechte. Nur Wenzel operativ freigegeben; Mehrmandantenwechsel nur in isolierter Regression getestet. Browser-Tab-Sperre ersetzt keine serverseitigen Prüfungen der noch globalen Altwege. Vollständige Isolierung von Schreiben, Dateien/PDF, Suche/Export, öffentlichen Links, Microsoft und Jobs bleibt Voraussetzung für weitere operative Freigaben. Handbuch 29 enthält Installation, Rücknahme und Prüfnachweise.

Kompakte Kopfzeile: Benutzer zeigt die Initialen des ersten und letzten Namensteils; Mandanten verwenden WZ (Wenzel), GM (GlobalMind) und WC (WeCombi), weitere Mandanten die ersten drei Zeichen ihres Codes. Vollständige Namen bleiben im Tooltip, in der barrierefreien Beschriftung und in den geöffneten Menüs erhalten.

### 21.09.2026 – Mitgliedschafts- und Rollenzuordnung lokal

Neue Benutzerzuordnung unter `/admin/settings/tenant-memberships`, verlinkt aus Mandantenpflege und Benutzer. Aktive/gesperrte Mitgliedschaft und vorhandene Rollen je Mandant; nur explizite Registry-Administratoren, keine eigene Zuordnung bearbeitbar. Neue Service-/Controller-/View-Struktur und Migration 013: Mitgliedschaftsrevision sowie mandanten-/benutzerbezogenes Audit. Datenbank-, HTTP- und Designregression geprüft.

Auswirkung: Rollenänderungen greifen in angeschlossenen Mandantenentscheidungen; persönliche Ausnahmen bleiben erhalten und gelten nach Reaktivierung wieder. Mitgliedschaft aktiviert weder Konto, Mandant noch operative Freigabe. Fremde Rollen, veraltete Formulare und globale Rollenübernahme gesperrt. Einrichtung der Rollen weiterer Mandanten sowie vollständige Isolierung der übrigen Datenwege bleiben offen; keine produktive Bereitstellung. Details und Installation in Handbuch 29.

### 21.09.2026 – Erster Angebots-Schreibbaustein

Vorbereitende Status Entwurf/Angelegt/In Prüfung lokal mandantenbezogen änderbar. Neuer `TenantOfferStatus`-Service, Controller und View am vorhandenen Status-POST-Pfad; Migration 014 mit Angebotsrevision und mandantenbezogenem Statusaudit. Aktionsrecht, Objektumfang, aktiver Arbeitsmandant, signierter Versionsbezug und transaktionale Prüfungen; alte oder manipulierte Formulare gesperrt. Versand-/Freigabestände und ausgeblendete Angebote ausgeschlossen, keine PDF-/Mail-/Freigabenebenwirkungen. Statuskatalog bleibt im Wenzel-Pilot gemeinsam. Flag `TENANT_OFFER_STATUS_WRITES`; kein Legacy-Rückfall innerhalb des aktivierten Mandantenpiloten. Prüfungen und Betriebsgrenzen in Handbuch 29. Weitere Datenwege und operative Aktivierung weiterer Mandanten bleiben offen.

### 21.09.2026 – Angebotskommentare lokal schreiben

`action.offers.comment.create` im lokalen Angebotsdetail angeschlossen, zusätzlich Leserecht und eigener/freigegebener Objektumfang. Neue mandantenbezogene Tabellen `tenant_offer_comments` und `tenant_offer_comment_audit` (Migration 015). Signierter Formular-/Arbeitsmandantenbezug, Wiederholungsschutz und atomare Speicherung mit erneuter Rechteprüfung. Klartext wird maskiert angezeigt. Bestehende Lead-Kommentare bleiben über den gefilterten Reader lesbar; neue Kommentare erzeugen keine Leads, Kalenderaktivitäten oder Benachrichtigungen. Diese Folgewege bleiben ausdrücklich offen. Controller/Service/View außerhalb des Monolithen, Flag `TENANT_OFFER_COMMENTS`, bestehender Kommentar-POST ohne globalen Rückfall im Pilot. Datenbank-/HTTP-/Kommentarregression und Design geprüft; Betriebsdetails in Handbuch 29. Keine operative Aktivierung weiterer Mandanten.

### 21.09.2026 – Angebotspapierkorb lokal angeschlossen

Verschieben, Anzeigen/Suchen und Wiederherstellen prüfen nun separate Mandantenaktionen und Objektumfang. Controller/Service/Views am vorhandenen Papierkorbpfad; Migration 016 ergänzt Angebotsrevision und mandantenbezogenes Aktionsaudit. Signierter Angebots-/Aktions-/Arbeitsmandantenbezug, Versionskonflikte und atomare Speicherung. Keine physische Löschung; öffentliche Links, PDFs und übrige Folgewege bleiben gesondert abzusichern. Flag `TENANT_OFFER_TRASH`, lokale Installation und Prüfnachweise in Handbuch 29. Keine operative Aktivierung weiterer Mandanten.


## Ergänzung 21.09.2026: GlobalMind-Domain und öffentliche Angebote

- Eigene GlobalMind-Adresse: `https://weconnect.global-mind.at`, vom Betreiber auf denselben Server und dasselbe `public`-Verzeichnis gelegt. Feste Hostzuordnung und kanonische URL-Basis in `TenantDomain`; keine automatische Berechtigung oder Änderung des globalen `APP_URL`.
- Einrichtungssperre für GlobalMind im Bootstrap und vor der Apache-Dateiauslieferung. nginx-Direktauslieferung benötigt zusätzlich eine vHost-Sperre. Keine Livebereitstellung; operative GlobalMind-Freigabe weiterhin offen.
- Öffentliche Angebotslinks: Migration 017, explizite aktivierte Token-Hash-/Mandanten-/Angebotsbindung, Hostprüfung, aktueller Token, aktive Mandanten-/Arbeitsbereichsfreigabe, gleicher Kundenmandant und Papierkorbausschluss. Lokal nur Wenzel, keine automatische Freigabe alter Links.
- Lokale reine Zuordnungsvorschau unter `/angebot`; öffentliche PDF-/Foto-/Antwortwege und implizite Token-Erzeugung im Pilot gesperrt. Außerhalb des Piloten bleibt der alte Wenzel-Ablauf unverändert und weiter zu isolieren. Wiederherstellen kann einen weiterhin aktiven Kundenlink erneut lesbar machen.
- Betroffen: `TenantDomain`, gemeinsamer Bootstrap, `.htaccess`, `TenantPublicOfferAccess`, `TenantPublicOfferController`, Portal-/Asset-Controller, Token-/Aktionsservice und lokale Installationswerkzeuge. Regressionen mit synthetischen Daten bestanden; HTTP-Fixture wiederhergestellt.
- Betriebsdetails und noch offene Domain-/Session-/Microsoft-/Datei-/Cacheprüfungen: `_manual/32-mandantendomains.md`.


## Ergänzung 21.09.2026: Einstiegsdomain ist Mandanteneinstellung

Die zuvor feste Hostzuordnung wird durch `app_tenants.entry_domain` (Migration 018) ersetzt. Verwaltung unter Einstellungen → Mandanten & Rechte → Mandantenpflege, Feld **Einstiegsdomain**, Anzeige auch in Übersicht und Historie. Vorbelegt: Wenzel und GlobalMind; andere Mandanten ohne Wenzel-Fallback. Eindeutigkeit, Hostvalidierung, zentrale Verwaltungsberechtigung, signierter Formularbezug, Versionsschutz und atomare Auditierung geprüft. Der neue Domainresolver und die öffentliche Pilot-Linkprüfung lesen den gespeicherten Wert. Keine DNS-/Webserveränderung oder automatische Mandantenaktivierung; Anmeldung, Arbeitsmandantenwechsel und weitere URL-Erzeuger bleiben noch umzustellen. Die bisherige GlobalMind-Einrichtungssperre bleibt als Übergangsschutz bestehen. Installation/Betrieb: `_manual/32-mandantendomains.md`.


### Arbeitsmandant und Einstiegsdomain, 21.09.2026

Im lokalen Pilot liest `TenantWorkspace` die gespeicherte Domainzuordnung. Auswahl und Wechsel sind auf deren freigegebenen Mandanten beschränkt; unbekannte Hosts und fehlende Mitgliedschaften gewähren keinen Arbeitsbereich. Host-/Zuordnungswechsel invalidieren den Sitzungs- und Formularkontext. MariaDB-Regressionen mit Mehrfachmitgliedschaften und widerrufener/änderbarer Domain ergänzt; Loopback-Tests bleiben neutral. Anmeldung, Mail-/Joblinks und produktive Freigabe weiterhin offen. Betriebsdetails: `_manual/32-mandantendomains.md`.


### Interne Angebotslinks, 21.09.2026

Neue `TenantOfferUrl`-Klasse und Anbindung von `ApplicationUrlService::offer` im lokalen Pilot. Mandant/Domain aus dem Angebot, explizite Mandantenkennung, gleiche Kundenzuordnung, aktive Freigaben und Papierkorbausschluss. Ohne gültige Domain/Zuordnung kein globaler Fallback. Synthetische Links bleiben lokal. Vorlagen-Aufrufer profitieren von der zentralen Methode; direkt zusammengesetzte URLs, Anmeldung, weitere Module und produktive Aktivierung bleiben offen. Keine E-Mails verschickt. Prüfungen und Betrieb: `_manual/32-mandantendomains.md`.


### Domainbezogene Anmeldung im lokalen Pilot, 21.09.2026

`TenantLoginAccess` prüft gespeicherte Domain, aktives Konto, Mitgliedschaft und operative Freigabe vor der Sitzungsvergabe. Passwort-/2FA-/Geräteabschluss, Microsoft-Anmeldung und Browser-Testzugang verwenden dieselbe Regel; `Auth::check` prüft bestehende Sitzungen erneut. Entzug sperrt weitere Zugriffe und eine erneute Anmeldung. Lokale Loopback-Hosts bleiben neutral, benötigen aber eine freigegebene Mitgliedschaft. Policy-, lokale HTTP-Widerrufs-/Login- und bestehende Auth-Tests bestanden; Testmitgliedschaft wiederhergestellt. Produktive Authentifizierung/Microsoft-Konfiguration und vollständige fachliche Isolation bleiben offen. Details in `_manual/32-mandantendomains.md`.


### Unternehmensakt: verbindliche Zuordnung und erster Datenweg, 21.09.2026

Nutzervorgabe: **Leads, Angebote, Ausschreibungen, Dokumente und Umsätze sind mandantenbezogen.** Auch Zähler, Suche, Detailansichten, Dateien/Downloads und Exporte benötigen dieselbe Begrenzung; der Unternehmensstammsatz ist keine Freigabe für fremde Vorgänge.

Lokal umgesetzt: Angebotsliste über `TenantCustomerOffers` mit bestehendem `OfferReadFilter`, Kunden-/Mandantenbindung, eigener/gesamter Objektsicht und Papierkorbausschluss. Liste und Angebotszähler verwenden denselben Filter; bis 100 geladene Zeilen. Controller bindet an den Arbeitsmandanten, Detailverweise enthalten `tenant`. Pilot-Teilansicht stellt nur Suche und Detailzugriff bereit. Tests für Datenbankgrenzen, widerrufene Rechte, Zähler/Limit, Browsernavigation und Suchanzeige bestanden. Adressen/Routen bleiben zusammengefasst.

Offen: Leads, Ausschreibungen, Dokumente und Umsätze einschließlich des gemeinsamen Angebots-/Ausschreibungszählers, globaler Unternehmensaktionen und aller nachgelagerten Zugriffswege. Keine vollständige Isolation der Unternehmensansicht und keine produktive Freigabe. Betriebsdetails in `_manual/29-lokaler-testserver.md`.


### Ausschreibungsübersicht beim Unternehmen, 21.09.2026

Lokal ergänzt: `tenders.tenant_id` mit überprüfter Wenzel-Erstzuordnung (Migration 019), `TenantCustomerTenders` und separate Übersichtsteilansicht. Liste und Zähler verwenden explizites Mandanten-Leserecht `tenders`, persönliche Ausnahmen, Mitgliedschaft/Freigabe und passenden Kundenmandanten. Keine automatische Übernahme globaler Rollenrechte. Nur Titel, Status und Frist; keine Portalzugänge oder Altpfad-Links. Der gemeinsame Angebots-/Ausschreibungszähler ist nun ebenfalls gefiltert.

Weiterhin offen bleiben die anderen Ausschreibungszugriffe (Details, Schreiben, Dateien, Versand, Portale/Exporte) sowie Leads, Unternehmensdokumente und Umsätze. Die Übersicht ist keine vollständige Mandantenfreigabe des Ausschreibungsmoduls. Tests und Betrieb siehe `_manual/29-lokaler-testserver.md`; keine Produktivbereitstellung.


### Lead-Vorschau beim Unternehmen, 21.09.2026

Migration 020 und `TenantCustomerLeads`: zugeordneter Mandant/Kunde, explizites Leserecht **leads**, persönliche Ausnahmen und Löschstatus begrenzen Liste und Zähler. Angebotsbezüge beachten zusätzlich Angebotsleserecht/Objektumfang/Papierkorb; Ausschreibungsbezüge Leserecht **tenders**. Fremde Kontakt-/Adressbezüge werden ausgeschlossen. Vorschau zeigt nur Datum, Betreff und Status; Suche nur im geladenen Bestand, maximal 100 Zeilen. Keine automatische Bereichs-/Rollenfreigabe oder Übernahme globaler Rechte.

Gemeinsamer `TenantScopeReadFilter` für Leads und Ausschreibungen. Datenbank-, Browser-, Such-/Escaping- und bestehende Strukturprüfungen bestanden. Offen bleiben vollständige Lead-Datenwege und Integrationen, Unternehmensdokumente und Umsätze sowie weitere Ausschreibungszugriffe. Keine Produktivbereitstellung; Details in Handbuch 29.


### Dokumentvorschau beim Unternehmen, 21.09.2026

Migration 021: Dokumente/Adresskarten mit Mandantenzuordnung über verifizierten Wenzel-Kunden. `TenantCustomerDocuments` prüft explizites Leserecht **documents**, persönliche Ausnahmen, aktive Mitgliedschaft/Freigabe, Kunden-/Kontaktbezüge und Angebotsobjektrecht. Liste/Zähler umfassen nur zulässige Metadaten; widerrufene Dokumente bleiben ausgeblendet. Keine automatische Rechtevergabe. Titel/Art/Datum, keine Dateipfade, Tokens, Inhalte, Koordinaten oder Downloadprotokolle; keine Altpfad-Aktionen in der Vorschau.

Offen bleiben sämtliche direkten Datei-/Download-/öffentlichen Dokumentzugriffe, Schreib-/Freigabeabläufe, Angebotskarten-Verknüpfungen und Exporte sowie Unternehmensumsätze. Keine physische Dateitrennung oder vollständige Dokumentmodulfreigabe. Datenbank-, Struktur- und Designprüfungen bestanden; Betriebsdetails in Handbuch 29. Keine Produktivbereitstellung.


### Umsatzvorschau beim Unternehmen, 21.09.2026

Migration 022 ergänzt `revenue_facts.tenant_id` mit verifizierter Wenzel-Erstzuordnung. `TenantCustomerRevenue` bindet Jahresauswahl, Zähler und Summen an aktiven Mandanten/Kunden, explizites Leserecht **revenue**, persönliche Ausnahmen und aktive Freigaben. Fremde Adressen oder widersprüchliche externe Kunden-/Quellenzuordnungen werden ausgeschlossen. Zusätzlich bleibt `revenue.view` erforderlich. Keine automatische Rechtevergabe.

Separate Teilansicht `customers/tenant-revenue.php`, angebunden über `CustomerShowService` und `customers/show.php`: Umsatz, Kosten und Deckungsbeitrag getrennt je Währung und Quelle, explizite Mandantenkennung in Zeitraumlinks. Keine Konzernaggregation, globalen Jahrespräferenzen, Rohdaten oder Buchungs-/Exportlinks im lokalen Pilot. Datenbank-, View-, Struktur-, Design- und Browserregressionen bestanden; Betrieb siehe Handbuch 29.

Die fünf Unternehmensvorschauen (Leads, Angebote, Ausschreibungen, Dokumente, Umsätze) sind lokal gefiltert. Das ersetzt die früheren offenen Hinweise zur jeweiligen Vorschau, nicht zu den vollständigen Modulen. Umsatzimporte/Schreiben, eigenständige Berichte, Konzernaggregation, Buchungsdetails und Exporte bleiben offen; alte Importwege erzeugen unzugeordnete und deshalb unsichtbare Buchungen. Auch die zuvor dokumentierten nachgelagerten Datenwege anderer Module bleiben offen. Keine Produktivbereitstellung oder operative GlobalMind-Freigabe.


### Priorität Kunden, Angebote und Leads / direkter Leadaufruf, 21.09.2026

Umsatzimporte zugunsten von Kunden, Angeboten und Leads zurückgestellt. Kundenstammdaten bleiben gemäß D02 ein gemischter Bereich (gemeinsame Stammdaten plus mandantenbezogene Beziehung); keine pauschale neue Einstufung als ausschließlich mandanteneigener Stammsatz.

Lokal abgesichert: `/admin/leads/show` über `TenantLeadController`, `TenantLeadReader` und gemeinsamen `LeadReadFilter`. Unternehmensvorschau und Detail prüfen identische Mandanten-, Kunden-, Bereichs- und verknüpfte Angebots-/Ausschreibungsrechte. Fremde IDs und widersprüchliche Kontakt-/Adressbezüge bleiben unsichtbar; POST auf diesem Detailpfad ist im Pilot gesperrt. Mandantengebundene Verweise Kunde → Lead → Angebot. Detail enthält nur Betreff, Art, Status, Datum und escaped Beschreibung; keine Dateien, Mailhistorie oder Kalenderanbindung.

Keine automatische Rechtevergabe, Migration oder Produktivbereitstellung. Weitere Leadendpunkte einschließlich Liste/Kalender und Schreiben sind noch nicht isoliert. Kundenfelder/Geschäftsbeziehungen und vollständige Angebotsschreibwege bleiben offen. Prüfungen und Einschränkungen siehe Handbuch 29.


### Einfache Leads anlegen/bearbeiten, 21.09.2026

Lokal implementiert: `TenantLeadFormController`, `TenantLeadWriter`, `tenancy/lead-form.php` und `tenant-lead-form.js`. Die bisherigen Anlage-/Bearbeitungspfade delegieren im Pilot an den neuen Ablauf; der neue deklarative Kundensuchpfad nutzt gemeinsamen Company-Picker, Mandantenfilter und explizites Lead-Schreibrecht. Typ Anfrage, Status Offen, Quelle `tenant_manual`, Ersteller als Zuständiger; Betreff und Beschreibung bearbeitbar. Verknüpftes Angebot muss zum Kunden/Mandanten gehören und lesbar sein. Altleads und angebundene Kalender-/Mail-/Importabläufe bleiben gesperrt in dieser Textbearbeitung.

Migration 023 ergänzt `tenant_lead_write_audit`: serialisierbare Transaktion, erneute Rechteprüfung, signierter Formular-/Arbeitsbereichsbezug, Versionskontrolle, Wiederholungsschutz und atomare Historie. Keine automatische Rollen-/Bereichsfreigabe; Angebotsstandards werden nicht übernommen. Lead-Rollenstandards sind ausdrücklich separat festzulegen. Datenbank-, echte HTTP-/Browser-, Design- und Strukturprüfungen bestanden; temporäre synthetische Rechte/Testdaten entfernt. Details und offene nachgelagerte Wege siehe Handbuch 29. Keine Produktivbereitstellung oder GlobalMind-Freigabe.


### Leadliste und konfigurierbare Rollenstandards, 21.09.2026

Zentrale Liste `/admin/leads` lokal über `TenantLeadController::index`, `TenantLeadReader::page` und `tenancy/leads.php`: Suche nach Betreff/Kunde/Nummer, Statusfilter, Zähler und 50er-Cursorseiten verwenden dieselbe Mandanten-/Objektprüfung wie Vorschau und Detail. Keine Beschreibung, Mailtexte oder Dateien in der Listenprojektion. Filter- und Detaillinks enthalten den Mandanten.

Benutzerfestlegung umgesetzt als **änderbare Rollenstandards im bestehenden Rechtssystem**, nicht als fest codierte Rollenprivilegien: Administrator, Innendienst, Disponent und Außendienst erhalten lokal in Wenzel **leads / Schreiben**. Persönliche Ausnahmen bleiben vorrangig; keine neuen Rollenzuordnungen, keine Freigabe weiterer Mandanten. Bestehende Administration `/admin/tenant-permissions?tenant=1&scope=leads`; Schutz gegen Selbständerung bleibt erhalten. Der lokale Initialisierer ergänzt nur fehlende genehmigte Werte und überschreibt keine spätere abweichende Konfiguration.

Anlage und Textbearbeitung verwenden derzeit dieselbe Bereichsstufe; separate Aktionsschalter dafür bleiben offen. Keine neue Freigabe für Löschen, Versand, Kalender oder Dateien. Die frühere offene Frage nach den vier Lead-Schreibrollen ist damit entschieden. Datenbank-/Darstellungs-/Browserprüfungen und Betrieb siehe Handbuch 29. Nicht produktiv bereitgestellt.


## Fortschreibung 21.09.2026: Kundenstamm und Mandantenbeziehung

Im lokalen Pilot umgesetzt: gemeinsame Kundenidentität in `customers`; Status, Kundentyp, Konditionen/Skontostaffeln, Betreuung/Zuständigkeit, interne/CAS-/Finanzangaben in `customer_tenant_relations` und `customer_tenant_discount_tiers`. Interne Ansprechpartner werden über `tenant_internal_contacts` freigegeben. Kundenpotential auf ausdrückliche Benutzerentscheidung nur als nullable Betrag/Währung/Zeitraum vorbereitet, ohne Eingabefeld oder Ableitung aus Leads/Angeboten.

Migration 024 übernimmt ausschließlich eindeutig Wenzel zugeordnete Bestände nach Wenzel. Ungeklärte Bestände bleiben ungeklärt; keine automatische Freigabe durch WeCombi-Firmenauswahl. Bestehende private Kundenfelder bleiben Legacy-Snapshot. Ohne eigene Beziehung keine privaten Standardwerte oder fremden Notizen. Kindtabellen für Angebote, Leads, Dokumente, Ausschreibungen und Umsätze verwenden den Beziehungsschlüssel; derselbe Kunde ist für getrennte Vorgänge mehrerer Mandanten verwendbar.

Betroffene Codebereiche: `TenantCustomerRelation`, `TenantCustomerSearch`, `CustomerController`, `CustomerFormService`, `CustomerShowService`, `CustomerListService`, `CustomerLookupService`, `CustomerLiveSearchService`, `CustomerHierarchyService`, `CustomerPaymentTermsService`, `LeadLookupController`, Kunden-Views sowie mandantenbezogene Leser/Objektfilter. Der bestehende Kunden-XLSX-Export erhält bereits gefilterte/projizierte Zeilen. Anlage/Bearbeitung sichern Mandant und Versionsstand mit signiertem Formular; gemeinsame/private Änderungen und Audit werden atomar geschrieben. Bestehende Kundenrechte bleiben erforderlich, keine festen Rollensonderrechte ergänzt.

Auswirkungen/Prüfung: voneinander unabhängiger Status, Betreuung und Konditionen pro Mandant; keine privaten Rückfallwerte aus `customers`; kein stilles Überschreiben nach Mandantenwechsel oder Paralleländerung. MariaDB-Integration mit zwei Mandanten, Kind-FKs, Suche/Export, Rollback und Rechteentzug sowie echter lokaler Browserablauf für Anlage/Bearbeitung und Formularschutz bestanden. Bestehende Objektisolationstests bestanden.

Weiter offen: sonstige Legacy-Verbraucher, Import-/Integrationswege, vollständige Angebotsschreibwege, eigenständige Kundenportal-/Preislistenpfade, granularere Kundenaktionsrechte und Verwaltung weiterer interner Kontaktfreigaben. Vor Produktion vollständigen Verbraucher- und Datenabgleich sowie Migration/Restore planen. Altcode liest den alten Snapshot: Abschalten des Piloten ist deshalb kein vollständiger Rollback. Nur lokale synthetische Installation, keine Produktion und keine zusätzliche operative Mandantenfreigabe. Betriebsdetails und Testaufrufe: `_manual/29-lokaler-testserver.md`, Abschnitt „Gemeinsame Kundenstammdaten und Mandantenbeziehungen“.


## Angebotsabläufe: erster angeschlossener Schreibbereich, 21.09.2026

**Gesamtauftrag weiterhin in Arbeit:** Anlage/Bearbeitung, Kalkulation, Kopieren/Versionieren, Freigaben, PDFs, Versand und Exporte mandantenbezogen absichern.

Benutzerentscheidung: Bestehende Kalkulationsgrundlagen, Tarife, Bausteine und Angebotsvorlagen gehören ausschließlich Wenzel. Andere Mandanten benötigen eine ausdrückliche Freigabe oder Kopie. Die WeCombi-Firmenauswahl definiert weiterhin keinen Mandanten.

Lokale Migration 025 (`tenant-offer-resources.sql`) ergänzt `tenant_offer_resources` (Eigentümer), `tenant_offer_resource_grants` (ausdrückliche Empfängerfreigabe) und `tenant_offer_workflow_audit`. Erfasste Ressourcenarten: anbietende Firmenkonfiguration, Angebotsvorlage, Baustein, Bausteinvorlagensatz, Textvorlage, Frachttarif und Zonenmodell. Bestehende Datensätze werden Wenzel zugeordnet; kein anderer Mandant wird aktiviert. Weitere Kataloge/abhängige Kalkulationsgrundlagen und eine Freigabe-/Kopieroberfläche sind noch anzuschließen. Neuanlage in alten Katalogverwaltungen wird nicht automatisch freigegeben.

Angeschlossen: `/admin/offers/create` und `/admin/offers/edit` über einen eigenen Controller/Writer, Firmen-/Kontakt-/Adresssuche und Kundennotiz über `TenantOfferLookupController`, Angebote-nach-Typ-Auswertung und deren Kunden-/Angebots-XLSX-Exporte. Bestehende globale Rechte gelten zusätzlich zu konfigurierbaren Mandanten-/Aktionsrechten und Außendienst-Sichtumfang. Buttons Anlage/Bearbeiten werden nur bei passender Berechtigung angeboten; Schreiben prüft erneut. Eigentlicher Ersteller wird unveränderlich in `tenant_offer_creators` erfasst; Objektzuordnungen folgen nur expliziten Benutzer-Kontaktverbindungen, nicht E-Mail-/Namensähnlichkeit.

Anlage/Bearbeitung übernehmen Nummern ausschließlich aus `TenantNumberService` und Kundenkonditionen/Betreuung aus der eigenen Beziehung. Gesperrte/archivierte Kundenbeziehungen, fremde interne Kontakte, fremde Kundenkontakte und nicht freigegebene Vorlagen werden abgewiesen. Bestehende Firmen-Leistungsbereichsregeln bleiben erhalten. Status, Versand/Freigabe und Ersteller sind eigenständige Vorgänge; Bearbeiten kann diese nicht durch zusätzliche POST-Felder umgehen. Die Firmenwahl ändert keine Mandantenzuordnung oder bestehende Angebotsnummer. Neue Angebote starten als Entwurf.

Speicherung: SERIALIZABLE-Transaktion, erneute Rechteprüfung, Zeilensperre, Versionsvergleich, eindeutiger Formularschlüssel, Hauptdaten, Kontakte, Ersteller-/Außendienstobjektbezug und Audit in einem Commit. Signierter Kontext bindet Akteur, Mandant, Angebot und Arbeitsbereichsrevision. Wiederholte/veraltete Formulare liefern 409, falsche Signatur/fremder Mandant 403. Ein Auditfehler rollt die gesamte Anlage zurück. Runtime-Schemaänderungen und globale Nachbefüllungen der Firmen-/Kontaktverwaltung werden im Mandantenpilot nicht beim Aufruf ausgeführt. Das Schema muss vorab installiert sein.

`TenantOfferRouteBoundary` sperrt alle noch nicht angeschlossenen `/admin/offers/...`-Pfade im lokalen Pilot auch bei direktem Aufruf. Außerhalb `APP_ENV=local` + `TENANT_OFFER_READS=1` bleibt die bisherige Delegation erhalten. Bestehende scoped Status-/Kommentar-/Papierkorbpfade bleiben zugänglich. Dies ist keine Freigabe der alten Kalkulations-, Freigabe-, PDF-, Versand-, Kooperations-, Datei- oder Preisabfrageabläufe. Diese müssen jeweils vollständig umgestellt werden, bevor sie in die Positivliste aufgenommen werden. Weitere Modul-/Job-/Integrationspfade werden durch diese HTTP-Grenze nicht automatisch abgesichert.

Prüfungen: `tests/tenant_offer_workflow_mariadb_test.php`, `tests/tenant_offer_write_browser_test.js` (Playwright über lokale Laufzeit; eigene Fixture wird bereinigt), bestehende Formular-/Kontakt-/Typauswertungs-/XLSX-Regressionen und `router_declarative_permissions_test.php`. Browsertest erzwingt einen Auditfehler ausschließlich für seinen eigenen synthetischen Angebotstitel und prüft den Rollback. Lokale Webkopie aktualisiert; Migration 025 nur synthetisch installiert.

Offene Arbeit in diesem Auftrag: vollständige Baustein-/Kalkulationsquellen und deren Kindbezüge, vollständiges Kopieren/Versionieren inklusive Matrizen und Gruppenverweisen, Freigabezuordnung/Entscheidungen, unveränderliche mandantenbezogene PDF-Artefakte und Archive, mandanteneigene Versandkonfiguration samt Wiederholungs-/Fehlerbehandlung, öffentliche Links und Hintergrundjobs. PDF-Lesen darf keine automatische Bausteinergänzung auslösen. Keine Produktivbereitstellung oder operative GlobalMind-Freigabe.


### Ergänzung: Kopieren/Versionieren angeschlossen

Die bestehenden URLs `/admin/offers/duplicate` und `/admin/offers/create-version` verwenden lokal `TenantOfferCloneController`. GET zeigt ein signiertes Bestätigungsformular und legt nichts an; POST benötigt CSRF, richtigen Arbeitsmandanten, Quellobjekt-/Aktionsrecht und zusätzlich Anlagerecht. Die Kopie verbleibt im Quellmandanten. Kopieren erhält eine neue Nummer aus dessen Nummernkreis; Versionieren sperrt die eigene Versionsfamilie und setzt die nächste Versionsnummer. Fremde Familienbezüge, nicht freigegebene Vorlagen und fremde Kunden-/interne Kontakte werden abgewiesen.

`TenantOfferClone` und `TenantOfferCloneChildren` kopieren in einer Transaktion mit Workflowaudit: sichere Angebotskopfdaten, Kundenkontakte, interne Kontaktzuordnungen, Bausteine einschließlich Struktur-/Gruppenbezügen, Abschnitte/Positionen, gespeicherte Frachtzeilen, Matrizen/Zeilen/Zellen, Preisänderungen und Angebotsorte. Angebotslokale IDs werden auf neue IDs umgeschrieben; keine Matrixzelle verweist auf die ursprüngliche Angebotszeile. Freigaben, Versandstände, öffentliche Tokens und Dokumentarchive werden nicht als gültiger Zustand übernommen. Neuanlage beginnt als Entwurf. Wiederholte Bestätigungen werden abgewiesen. Für einen vollständig vorhandenen Datenbestand sind alle Kalkulationsvarianten weiterhin separat abzunehmen; die operative Kalkulationsbearbeitung bleibt noch gesperrt.

Der echte lokale Browsertest umfasst jetzt zusätzlich Duplizieren und Versionieren mit Abschnitt/Position und einer vollständigen Frachtmatrix. Er prüft die neuen Beziehungen über Joins, gleiche gespeicherte Preise, identischen Mandanten, Entwurfsstatus und Wiederholungsschutz. Legacy-Kopierregression bestanden. Direkte Serviceaufrufe für Anlage/Kopie benötigen im Pilot expliziten Mandantenkontext; der alte PDF-Anhang-/Mailversandservice wird dort auch außerhalb der Angebots-HTTP-Pfade abgewiesen.

**Noch offen im Gesamtauftrag:** vollständige Kalkulationsbearbeitung und sämtliche Abhängigkeiten, Freigaben, PDF-Erzeugung/-Archive, Versand einschließlich Jobs/öffentlicher Links sowie weitere nicht angeschlossene Exporte. Typauswertungen und deren zwei XLSX-Exporte sind angeschlossen. Alte Listenfilter können weiterhin eigenständige zusätzliche Module betreffen; keine pauschale Produktivfreigabe.


## 22.09.2026 – Mandantenbezogene Freigabeentscheidungen als Dienst vorbereitet

`TenantOfferApproval` speichert Anforderungen und Entscheidungen mit explizitem Benutzer-/Mandanten-/Angebotsbezug. Konfigurierbare Einzelaktionen und Objektumfang gelten auch für zugeordnete Entscheider; keine Rollenfestverdrahtung und kein Administrator-Override. Auswählbar sind nur aktive interne Mandantenkontakte mit expliziter Verknüpfung zu einem aktiven Mitglied, das mindestens eine Entscheidungsaktion am Angebot ausführen darf. Bei jeder Entscheidung werden das tatsächlich ausgeführte Aktionsrecht, Mitgliedschaft, Kontaktfreigabe und offene Zuordnung erneut geprüft. Namen-/E-Mail-Übereinstimmungen begründen keine Zuständigkeit.

Modi `all` und `any`, Teilentscheidungen, Ablehnung und Abschluss verbleibender Zuständigkeiten sind umgesetzt. Versandte/abgeschlossene Angebote lassen keine neue Anforderung zu. Fingerprint über Angebotszeile und Freigabezeilen, einmaliger Auftragsschlüssel, SERIALIZABLE-Transaktion und vollständige Vorher-/Nachher-Protokollierung sichern Konflikte und Rollback ab. Frühere Runden bleiben im Workflowprotokoll erhalten. Keine Schemaänderung; verwendet Migration 025 und das vorhandene Freigabeschema, ohne Laufzeit-DDL.

**Noch keine Freigabeoberfläche angeschlossen:** Der Dienst erzeugt weder PDF-Archiv noch Benachrichtigungen und wird noch nicht über HTTP angeboten. Die bestehenden Freigaberouten bleiben im Pilot gesperrt. Zusätzlich weist `OfferApprovalActionService` indirekte Altaufrufe im Pilot vor Schema-/Versandänderungen ab. Vor Öffnung der Oberfläche müssen mandantenbezogene, unveränderliche PDF-Artefakte, dauerhafte Benachrichtigungsaufträge sowie signierte HTTP-Formulare und die zulässige Kontakt-Livesuche angeschlossen werden. Auch Kalkulationsbearbeitung, weitere PDF-/Versand-/Integrationswege bleiben im Gesamtauftrag offen. Kein Deployment und keine Aktivierung weiterer Mandanten.

Prüfungen bestanden: `tenant_offer_workflow_mariadb_test.php` einschließlich `support/tenant_offer_approval_cases.php` (isolierte synthetische Wegwerfdatenbank; all/any, Fremdmandanten, fehlende Benutzerzuordnung, Rechte-/Mitgliedschafts-/Kontaktentzug, fehlende Zuständigkeit, Konflikte/Wiederholung und erzwungener Auditfehler mit vollständigem Rollback); `offer_approval_workflow_service_test.php` einschließlich indirekter Altaufrufsperre; deklarative Routenprüfung (685 Routen) und PHP-Syntax. Die fehlende Kennzeichnungsdatei des laufenden lokalen Testservers wurde erst nach Prüfung von Benutzerbesitz, exaktem temporärem Datenpfad, Socket-only-Betrieb und deaktivierten Events wiederhergestellt. Die Webkopie wurde in diesem Schritt nicht aktualisiert.


## 22.09.2026 – Angebots-PDF-Archiv mandantenbezogen lesend angeschlossen

`TenantOfferArchive` prüft aktiven Benutzer, Mandantenmitgliedschaft, Arbeitsfreigabe, Angebotsumfang und die getrennten konfigurierbaren Aktionen `archives.view` beziehungsweise `archives.download`. Archivzeilen werden ausschließlich über das geprüfte Angebot gelesen; ausgeblendete Angebote sowie fremde Dokument-/Angebotskombinationen werden abgewiesen. Keine pauschale Zuordnung anhand der Firmenauswahl. Die Liste zeigt nur als unveränderlich gekennzeichnete PDF-Archive und gibt keine Dateipfade aus.

Download verlangt eine vorhandene SHA-256-Prüfsumme, übereinstimmende Dateigröße (maximal 64 MiB) und PDF-Kennung. Der zugelassene bestehende Pfad lautet `storage/offer_pdf_archive/YYYY/MM/<offer_id>/<datei>.pdf`; fremde Angebotsverzeichnisse, Traversal und symbolische Links werden abgewiesen. Fehlende/abweichende Metadaten erfordern eine gesonderte Bestandsprüfung, sie werden nicht automatisch repariert. Nach erfolgreicher Prüfung wird der Download gemeinsam mit der aktuellen Zugriffsprüfung transaktional protokolliert. Bei Auditfehlern werden keine Bytes ausgegeben. Sichere Downloadnamen, `no-store` und `nosniff` im Controller.

`TenantOfferArchiveController` bedient die bestehenden deklarativen Pfade `/admin/offers/pdf-archives` und `/admin/offers/pdf-archive-download`; der Download enthält explizit `offer_id`, Dokument-`id` und `tenant`. Der Pilot erlaubt diese beiden Pfade jetzt. Einstieg „PDF-Archiv“ in der Angebotsansicht nur mit Archivleserecht; Download-Schaltfläche nur mit Downloadrecht. Eigene View mit vorhandenen UI-Komponenten und responsiver Tabelle. Außerhalb des Piloten bleiben die bisherigen Controllerabläufe erhalten. Indirekte alte Archiv-Lese-/Schreib-/Downloadaufrufe werden im Pilot vor Dateizugriffen gesperrt, auch bei übergebenen PDF-Bytes.

**Abgrenzung:** Dies schließt vorhandene Archive lesend an. Neue PDF-Erzeugung, neue Archivstände, Freigabeoberfläche und Versand sind weiterhin offen. Vorhandene PDFs behalten ihr historisches Erscheinungsbild; sie werden nicht mit aktuellem Mandantendesign neu erzeugt. Globale Renderer-/Design-/Katalogzugriffe und schreibende PDF-Vorbereitung müssen für neue PDFs noch ersetzt werden. Keine Migration, keine Produktivbereitstellung. Die temporäre Webkopie hat derzeit keine `ready.json`; sie wurde in diesem Schritt nicht neu aufgebaut oder aktualisiert. Der neue Einstieg ist deshalb noch nicht in einer laufenden lokalen Weboberfläche verifiziert.

Geprüft: synthetischer MariaDB-Workflowtest mit `support/tenant_offer_archive_cases.php` (Fremdmandant/-angebot, verstecktes Angebot, fehlende Unveränderlichkeit, getrennte Rechte, Pfad-/Symlink-/Prüfsummenfehler, Audit-Rollback), neue Archiv-View-Regression (Maskierung, Links, Downloadrecht, Leerzustand), bestehende Detailansicht, Legacy-Archivregression einschließlich Pilotsperren, deklarative Routen (685), strenger Design-System-Audit und PHP-Syntax. Synthetische Dateien und Wegwerfdatenbank werden bereinigt.


## 22.09.2026 – Lokalen Testbestand wiederaufgebaut und PDF-Designbezug vorbereitet

Die vorhandene temporäre Webdatenbank war unvollständig (nur noch 46 sichtbare Tabellen; `ready.json` und `ACCESS.txt` fehlten). Ihre Konfiguration wurde unter `/private/tmp/weconnect-web-<UID>/recovery-20260922-080342/` gesichert. Eine neue synthetische Webdatenbank wurde mit `prepare-web-database.php` angelegt, anschließend wurden die 25 Mandantenmigrationen und die vorhandenen Wenzel-Testkonfigurationen für Rollen, Arbeitsbereich, Design, Mail/Nummernkreise, Status, Kommentare, Papierkorb und Leads eingerichtet. Keine alten Produktivdaten importiert; die alte Testdatenbank wurde nicht gelöscht. Wenzel bleibt der einzige operative Testmandant. Zugangsdaten der neuen Testinstanz stehen ausschließlich in der privaten `ACCESS.txt`; bestehende lokale Anmeldungen können eine Neuanmeldung benötigen.

Reproduzierbarkeitskorrektur in `prepare-tenant-offer-pilot.php`: Bei Neuinstallation läuft Migration 024 vor der Zuordnung der synthetischen Kunden. Deshalb werden fehlende Kunden-Mandantenbeziehungen nun innerhalb derselben Seed-Transaktion vor der Angebotszuordnung angelegt. Bestehende Beziehungen werden nicht überschrieben; Fremdschlüssel bleiben aktiviert. Die Einrichtung wurde auf der frischen Testdatenbank erfolgreich ausgeführt. Produktivmigrationen und deren Prüfsummen wurden nicht verändert.

Die zuletzt entwickelte Archivoberfläche ist jetzt in der lokalen Webkopie vorhanden und über „PDF-Archiv“ beim synthetischen Beispielangebot erreichbar. Neuer `tenant_offer_archive_browser_test.js`: echte lokale Anmeldung, Detail-Einstieg, Leerzustand bei 1440/390 px, kein horizontaler Überlauf, fremder/fehlender Kontext, nicht vorhandenes Dokument und weiterhin gesperrte neue PDF-Erzeugung. Erfolgreich mit installiertem Chrome (`PLAYWRIGHT_CHANNEL=chrome NODE_PATH=/private/tmp/weconnect-ui-tests/node_modules node tests/tenant_offer_archive_browser_test.js`). Mobile Darstellung zusätzlich visuell geprüft. Kein Archivbeispiel mit Kundendaten angelegt.

`TenantOfferPdfDesign` stellt einen ausdrücklich mandantenbezogenen Designstand für eine berechtigte PDF-Aktion am Angebot bereit. Gemeinsames Grunddesign und eigenes Profil werden in einer Abfrage mit Revisionen gelesen, gemäß bestehendem Designkatalog validiert und zusammen mit Mandantenkennung und SHA-256-Fingerabdruck zurückgegeben. Absichtlich leere Werte bleiben leer. Kein Zugriff auf globale `offer_settings`/`design_settings`, keine implizite Übernahme vom Wenzel-Profil und keine Design-Administrationsrechte für reine PDF-Nutzung erforderlich. Fehlendes Grund-/Mandantenprofil und nicht zulässige externe Logos werden abgewiesen.

**Noch nicht abgeschlossen:** Der Designstand ist als Dienst vorbereitet, noch nicht an den vollständigen Angebotsrenderer angeschlossen. Neue Angebots-PDFs, deren Archivierung, Freigabeoberfläche und Versand bleiben gesperrt. Die Prüfung der reinen PDF-Datenaufbereitung und aller Baustein-/Tarif-/Dateireferenzen steht weiter aus. MariaDB-Regressionssuite einschließlich neuer `support/tenant_offer_pdf_design_cases.php` besteht (zwei Mandanten, getrennte Rechte, explizite Vererbung, Leerwerte, Revisionen, fehlende Profile, externe Logos). Routenprüfung und PHP-Syntax bestehen. Keine Produktivbereitstellung.


## 22.09.2026 – Kalkulationsänderungen in Angebots-Standprüfung einbezogen

`TenantOfferContentSnapshot` liest Angebotszeile, Kontaktzuordnungen, Freigabezeilen, Abschnitte/Positionen, Bausteine, Frachtzeilen, Matrizen samt Zeilen/Zellen, Preisanpassungen und Angebotsorte in stabiler Reihenfolge. Eigenständige Aufrufe verwenden eine wiederholbar lesbare Read-only-Transaktion; innerhalb eines Schreibworkflows bleibt dessen Transaktion unangetastet. Der Dienst ist ein interner Leser für bereits autorisierte Abläufe, kein neuer öffentlicher Datenendpunkt. Fehlende optionale Tabellen werden im Stand explizit als fehlend erfasst. Er ruft weder PDF-Renderer noch automatische Bausteinergänzungen auf und verändert keine Angebotsdaten.

`TenantOfferWriter::version` und `TenantOfferApproval` verwenden diesen Inhaltsstand. Damit führen auch reine Baustein-/Matrixzellenänderungen zu einem Konflikt bei veralteten Bearbeitungs-, Kopier-/Versionierungsbestätigungen oder Freigabeentscheidungen. Bisher konnten solche Änderungen ohne Änderung der Angebotsgrundzeile unbemerkt bleiben. Der Fingerabdruck umfasst gespeicherte Angebotsinhalte, noch keine vollständige Ausgabeauflösung aller externen Katalog-, Datei- und Designabhängigkeiten.

Beim Kopieren prüft `TenantOfferCloneChildren` nun auch die alten JSON-Felder `freight_matrix_id` und `matrix_id`, die im bestehenden PDF-Ablauf Tarifkatalog-IDs bezeichnen, gegen Mandanteneigentum/ausdrückliche Freigabe. Beschädigtes oder nicht objekt-/arrayförmiges Baustein-JSON wird abgewiesen und nicht unverändert weitergetragen. Die gesamte Kopie bleibt transaktional.

Prüfungen bestanden: MariaDB-Workflowregression mit neuer `support/tenant_offer_snapshot_cases.php` (Baustein-/Zelländerungen ohne Grunddatenänderung, Ausschluss fremder Matrizen, keine Schreibwirkung, Transaktionsbesitz, veraltete Freigabe, nicht freigegebene Tarif-Aliasreferenzen, beschädigtes JSON); echter lokaler Browser für Anlage/Bearbeitung/Kopie/Version/Export einschließlich Änderung einer Matrixzelle zwischen Bestätigung und POST (409); Legacy-Kopie und Freigabe, deklarative Routen und Syntax. Die Browserfixture legt jetzt eine eigene ausdrücklich Wenzel zugeordnete Firmenkonfiguration an und entfernt sie wieder, statt einen früheren Testbestand vorauszusetzen. Optional `PLAYWRIGHT_CHANNEL=chrome` für vorhandenes Chrome. Lokale Webkopie aktualisiert.

**Offen:** Dies ist ein Schritt zur reinen PDF-Datenaufbereitung und zugleich eine Korrektur bestehender Schreib-/Freigabeprüfungen. Vollständige mandantenbezogene Renderer-Datenauflösung, neue PDF-Erzeugung/Archivierung, Freigabeoberfläche und Versand bleiben gesperrt. Kein Produktivdeployment und keine neue Migration.


## 22.09.2026 – Zusammengesetzte Kalkulationsbezüge und PDF-Eingangsdaten geprüft

`TenantOfferCalculationAccess` prüft gespeicherte Kalkulationsbezüge vor dem Kopieren und bei der neuen PDF-Datenvorbereitung. Baustein-/Abschnitts-/Matrix-/Zeilenreferenzen müssen im selben Angebot liegen; explizite abweichende Mandantenzuordnungen werden abgewiesen. Eine Matrixzelle darf keine Zeile einer anderen Matrix verwenden, auch wenn beide Matrizen zum selben Angebot gehören. Bei verknüpfter Frachtzeile müssen die Bausteine zusammenpassen. Zonen und Preiszeilen müssen zum ausgewählten Ursprungstarif gehören; bloße Freigabe beider Tarife reicht nicht. Verschachtelte JSON-Bezüge, ältere Tarif-Aliase und bekannte Kindbausteinlisten werden geprüft. Mandanteneigentum beziehungsweise ausdrückliche Ressourcenfreigaben werden aktuell ausgewertet.

`TenantOfferClone` ruft diese Prüfung innerhalb seiner Schreibtransaktion vor dem Anlegen der Kopie auf. Damit werden inkonsistente Quellbezüge nicht in neue Angebote übernommen. Neue `TenantOfferPdfPreparation::capture` verbindet Angebots-Aktions-/Objektrecht, gespeicherten Inhaltsstand, bekannte Kalkulationsbezüge und validiertes Mandantendesign in einer gemeinsamen schreibgeschützten, wiederholbar lesbaren Transaktion. Zusätzlich prüft sie freigegebene Firmenkonfiguration/Vorlage, interne Kontaktzuordnungen sowie Haupt-/weitere Kundenkontakte und Empfängeradresse gegen den Angebotskunden. Fehlende Inhalts-Tabellen werden für diese Vorbereitung abgewiesen. Kein Aufruf des alten PDF-Renderers, keine automatischen Kontaktbausteine, kein Datei-/Netzzugriff und kein Versand. Der zurückgegebene Stand ist intern und enthält einen Fingerabdruck; er ist kein öffentlicher PDF-/JSON-Endpunkt.

Prüfungen bestanden: `tenant_offer_workflow_mariadb_test.php` mit `support/tenant_offer_calculation_cases.php` (fremde Angebotsbestandteile, Zeile einer anderen Matrix im gleichen Angebot, zum Tarif unpassende Zone/Preiszeile, abweichende Mandantenzuordnung, ausdrückliche Ressourcenfreigabe und Entzug); lokale Browserregression für Anlage/Bearbeitung/Kopie/Version und Export. Die zugehörige synthetische Fixture ruft die PDF-Vorbereitung auf und prüft unveränderten Inhaltsfingerabdruck sowie geschlossene Transaktion; zusätzliche Fälle für Fremdmandant, entzogene interne Kontaktfreigabe und fremden Kundenhauptkontakt werden abgewiesen und zurückgesetzt. Bestehende Legacy-Kopie, Routen und PHP-Syntax geprüft. Webkopie aktualisiert, keine Migration oder Produktivbereitstellung.

**Weiterhin offen:** Diese Eingangsdaten sind noch nicht an einen vollständigen mandantenbezogenen PDF-Renderer angeschlossen. Die Auflösung aller Bibliotheksinhalte, abgeleiteten Kontakte, JSON-Spezialfelder und Dateianhänge/Logos/Briefpapiere sowie deren Standbindung muss ergänzt werden. Die Prüfung bekannter gespeicherter Bezüge ist keine Freigabe des alten Renderers. Neue PDF-Erzeugung, Archivschreiben, Freigabeoberfläche und Versand bleiben gesperrt. Bestehende Archivlesewege bleiben unverändert verfügbar.


## 22.09.2026 – Empfänger- und Kontaktwerte im vorbereiteten PDF-Stand

`TenantOfferPdfParties` ergänzt die interne PDF-Vorbereitung um konkrete Ausgabedaten: gemeinsame Kundenadresse, gegebenenfalls ausdrücklich ausgewählte Niederlassungsadresse, ausgewählte Kundenkontakte, ausdrücklich zugeordnete aktive interne Mandantenkontakte und freigegebene Firmen-/Absenderangaben. Der Aufruf benötigt die bestehende Snapshot-Transaktion; `TenantOfferPdfPreparation` übernimmt die Autorisierung und bindet die aufgelösten Werte in den Fingerabdruck ein. Eine spätere Kontaktänderung verändert damit den neuen PDF-Stand; ein bereits zurückgegebener Stand bleibt unverändert.

Die Auswahl ist feldweise begrenzt. Interne Kundennotizen, Dateipfade und globale Kontakt-/Mailbox-Standards werden nicht in diese Ausgabeprojektion übernommen. Nicht zugeordnete Personen bleiben ausgeschlossen, auch wenn sie für den Mandanten grundsätzlich zulässig sind. Sichtbarkeits- und Rolleneinstellungen verbleiben in den gespeicherten Zuordnungen; deren endgültige Umsetzung im Renderer ist damit noch nicht vorweggenommen. Eine gewählte Empfängeradresse muss wie im bisherigen Angebotsablauf eine Niederlassung des Angebotskunden sein; unpassende Adressen führen zu einem Fehler statt zum stillen Rückfall auf die Hauptadresse. Erforderliche Stammdatenspalten werden geprüft; optionale Anzeigeangaben bleiben optional.

Geprüft im lokalen Browser-/Fixtureablauf: unveränderter Angebotsinhalt bei Vorbereitung, geänderte Kontakt-E-Mail verändert den PDF-Fingerabdruck, alter Stand bleibt erhalten, unzugeordneter interner Kontakt wird ausgeschlossen, Niederlassung wird korrekt aufgelöst und Rechnungsadresse an ihrer Stelle abgewiesen. Bestehende Fälle für Kontaktfreigabeentzug/fremden Kundenkontakt sowie Anlage/Bearbeitung/Kopie/Version/Export bestehen weiterhin. Teständerungen werden zurückgesetzt. PHP-Syntax und deklarative Routenprüfung bestehen. Webkopie aktualisiert; keine Migration und kein Produktivdeployment.

**Offen:** Diese Daten sind für den neuen Renderer vorbereitet, werden noch nicht als neue Angebots-PDF ausgegeben. Bibliotheks-/Tarifinhalte, abgeleitete Kontaktrollen, Dateianhänge/Briefpapier und deren vollständige Standbindung sowie Renderer, Archivschreiben, Freigabeoberfläche und Versand bleiben umzusetzen.


## 22.09.2026 – Referenzierte PDF-Katalogstände erfasst

`TenantOfferPdfCatalogs` ergänzt die interne PDF-Vorbereitung um referenzierte Angebotsvorlagen, Bausteinbibliothekszeilen, automatisch zugeordnete Textvorlagen, Tarife und Zonenmodelle. Bekannte Bezüge werden auch aus verschachtelten JSON-Daten und Bibliotheksvorgaben verfolgt. Für jeden Katalogeintrag wird Eigentum oder ausdrückliche Mandantenfreigabe separat geprüft; eine freigegebene Vorlage erteilt keine automatische Freigabe für ihre abhängigen Tarife. Herkunfts-Zonen/-Preiszeilen ohne direkt gespeicherte Tarif-ID werden über ihren tatsächlichen Katalogparent aufgelöst.

Tarifzonen, Tarifpreiszeilen und Preise werden ausschließlich für verwendete Tarife gespeichert. Jede Preiszeile muss auf eine Zone und Preiszeile desselben Tarifs verweisen. Alle erfassten Werte fließen in den Fingerabdruck von `TenantOfferPdfPreparation` ein. Nicht referenzierte Tarife bleiben ausgeschlossen. Wiederholte beziehungsweise zyklische bekannte Referenzen werden nur einmal geladen. Schutzgrenzen: höchstens 2.048 referenzierte Katalogobjekte und 50.000 Zeilen je Tarif-Kindtabelle; Überschreitung führt zu einem Fehler, nicht zu einer gekürzten Ausgabe. Beschädigte JSON-Daten werden abgewiesen. Ausschließlich lesend innerhalb der bestehenden Snapshot-Transaktion; keine Katalogänderung und kein Datei-/Netzzugriff.

Tests: `tenant_offer_workflow_mariadb_test.php` mit neuer `support/tenant_offer_pdf_catalog_cases.php` prüft abhängige Ressourcen, Ausschluss unbenutzter Tarife, konkrete Preisänderungen bei unverändertem früherem Stand, indirekte Preiszeilenherkunft, Freigabeentzug, fremde Preis-/Zonenbezüge, beschädigtes JSON und Referenzzyklen. Lokaler Angebots-Browserablauf einschließlich PDF-Vorbereitung, Routenprüfung und PHP-Syntax geprüft. Webkopie aktualisiert. Keine Migration oder Produktivbereitstellung.

**Offen:** Dies erfasst bekannte Katalogbezüge, ersetzt noch nicht die vollständige Renderer-Datenauflösung. Weitere fachliche Kataloge/Gruppierungen, Anhänge/Briefpapier, abgeleitete Kontakte und die Ausgabe ohne globale Laufzeitabfragen müssen weiter angeschlossen werden. Neue PDF-Erzeugung, Archivschreiben, Freigabeoberfläche und Versand bleiben gesperrt.


## 22.09.2026 – Briefpapier und Designlogo als PDF-Dateistand erfasst

`TenantOfferPdfAssets` ergänzt die interne PDF-Vorbereitung um den konkreten Inhalt des Firmenbriefpapiers und des selbstenthaltenen Mandantendesign-Logos. Die Dateiwerte (MIME-Angabe, Größe, SHA-256 und Base64-Inhalt) fließen in den gemeinsamen Fingerabdruck ein; der spätere Renderer soll diese Bytes verwenden und nicht erneut einen veränderlichen Pfad laden. Absolute Dateipfade werden nicht im Ergebnis ausgegeben. Das Designlogo wird erneut gemäß bestehendem Designkatalog validiert, einschließlich der Regeln für selbstenthaltene SVGs.

Briefpapier benötigt eine für den Mandanten eigene oder ausdrücklich freigegebene Firmenkonfiguration und den vorhandenen Uploadpfad `storage/offer-company-letterheads/company-<company_id>-offer-<YYYYMMDDHHMMSS>.pdf`. Kein Rückfall auf globale Branding-Dateien. Ein leerer konfigurierter Pfad ergibt kein Briefpapier; ein nicht leerer, aber unzulässiger/fehlender Pfad führt zu einem Fehler. URLs, absolute/fremde Pfade, Traversal und Symlinks in Pfadkomponenten werden abgewiesen. Es werden nur reguläre Dateien bis 20 MiB gelesen; Dateiidentität und Größe werden vor/nach dem Öffnen beziehungsweise Lesen geprüft. Die PDF-Kennung ist erforderlich. **Die Importierbarkeit und vollständige PDF-Struktur müssen weiterhin vom späteren Renderer geprüft werden**; die synthetischen Byte-Fixtures sind ausdrücklich keine visuellen PDF-Abnahmedokumente.

Prüfungen bestanden: MariaDB-Workflowtest mit neuer `support/tenant_offer_pdf_asset_cases.php` (eigene/fremde Firmenbezüge, ausdrückliche Freigabe/Entzug, Dateiaustausch und unveränderter alter Stand, Inline-Logo, fehlendes Briefpapier ohne Fallback, URL-/Pfad-/Symlink-/fehlende-/ungültige-/übergroße Dateien); lokaler Browserablauf einschließlich PDF-Vorbereitung, Routenprüfung und Syntax. Temporäre Testdateien und Wegwerfdatenbank werden entfernt. Webkopie aktualisiert, keine Migration und keine Produktivbereitstellung.

**Offen:** Dateiressourcen aus Kundenlogos, Kontaktfotos/-signaturen, weiteren Branding-Schlüsseln, Anhängen und Lageplänen sind damit noch nicht vollständig zugeordnet. Auch weitere Renderer-Kataloge und Ausgabeoptionen sind weiter anzuschließen. Neue PDF-Erzeugung, Archivschreiben, Freigabeoberfläche und Versand bleiben gesperrt. Der bestehende Archivdownload wird nicht verändert.
