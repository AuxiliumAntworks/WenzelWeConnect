# Projektauftrag: Mandantenfähigkeit von WeConnect

**Stand:** 16.09.2026 · Entwurf 2.0
**Status:** Anforderung und Planung; keine Freigabe zur technischen Umsetzung oder Produktivumstellung.  
**Mandanten:** Wenzel Logistics GmbH, Global Mind und WeCombi.  
**Auftraggeber, Projektleitung, Budget und Termine:** noch zu benennen bzw. nach Bestandsanalyse festzulegen.

## 1. Projektziel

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

Weitere Angaben wie externe Kundennummern sowie die Anbindung und Zuordnung von Umsatzimporten werden in der Bestandsanalyse konkretisiert. Bestehende Werte dürfen dabei nicht verloren gehen.

### 3.2 Benutzer und Berechtigungen

Eine Person wird nicht mehrfach angelegt. Sie kann mehreren Firmen angehören und innerhalb dieser Firmen unterschiedliche Rollen, Zuständigkeiten und Rechte besitzen. Rechte werden nicht automatisch zwischen Firmen vereinigt.

Firmenabhängige Funktion, Abteilung, Bereichsleitung und Innen-/Außendienstrolle sind zu berücksichtigen. Entfernen einer Firmenmitgliedschaft darf andere Mitgliedschaften und historische Nachweise nicht löschen.

**Kontaktprofil je Benutzer und Mandant:** Eine Person mit mehreren Firmenmitgliedschaften kann je Firma unterschiedliche geschäftliche E-Mail-Adressen, Telefonnummern, Mobilnummern, Durchwahlen, Funktionsbezeichnungen und Signaturen besitzen. Diese Angaben werden bei der jeweiligen Firmenmitgliedschaft gepflegt. Änderungen an einem Kontaktprofil verändern keine Angaben dieser Person bei anderen Mandanten.

Das zentrale Benutzerkonto für Anmeldung und Identität bleibt einmalig bestehen. Eine mandantenbezogene Kontakt-E-Mail-Adresse ändert nicht automatisch die Anmeldeadresse oder die Zugangsdaten.

Ansprechpartnerdarstellungen, Signaturen, Angebote, Leadberichte und andere erzeugte Dokumente verwenden das Kontaktprofil des Mandanten, zu dem der Vorgang gehört. Dies gilt auch bei firmenübergreifender Bearbeitung und in Hintergrundjobs; ein späterer Wechsel im Firmenselektor darf die verwendeten Kontaktdaten nicht verändern. Bestehende versendete Dokumentstände bleiben geschützt.

Eine hinterlegte Kontakt-E-Mail-Adresse ist keine automatische Berechtigung, über dieses Postfach zu senden. Absender-/Postfachzuordnung und tatsächliche Microsoft-365-Senderechte werden gesondert geprüft. Fehlende Kontaktangaben dürfen nicht stillschweigend aus dem Profil einer anderen Firma übernommen werden.

Bestehende geschäftliche Kontaktdaten werden dem Wenzel-Profil zugeordnet und erhalten. Kontaktprofile für Global Mind und WeCombi werden ausdrücklich eingerichtet; es werden keine zusätzlichen Benutzerkonten benötigt.

**Empfängeradresse für Informationsmails:** Maßgeblich ist das Firmenprofil, in dessen Rolle der Benutzer die Information erhält. Wird ein Wenzel-Außendienstmitarbeiter über ein Global-Mind-Angebot informiert, geht die Nachricht an die E-Mail-Adresse seines Wenzel-Profils. Weder der Ursprungsmandant des Vorgangs noch eine zentrale Benutzeradresse oder die aktuell im Browser gewählte Firma ersetzen dieses Empfängerprofil. Fehlt dessen E-Mail-Adresse, gilt der ausdrücklich konfigurierte Ersatzempfänger; kein stillschweigender Wechsel zu einem anderen Firmenprofil.

Firmenübergreifende Ausschreibungsdokumentrechte werden in den **Usereinstellungen** gepflegt. Jede Freigabe benennt Benutzer, Zielmandant und Umfang. Beispiel: Ein Wenzel-Benutzer darf Global-Mind-Ausschreibungsdokumente lesen; daraus entsteht kein Gegenrecht für Global Mind. Ein solches Leserecht erlaubt weder Bearbeiten/Löschen noch Zugriff auf fremde Kalkulationen, Notizen, Leads, Angebote oder Kennzahlen.

Firmenübergreifende Rechte dürfen ausschließlich der Sysadmin und ausdrücklich dafür berechtigte Administratoren vergeben. Die Trennung zwischen zentraler Administration und Firmenadministration wird in einer Berechtigungsmatrix festgelegt. Direkte Dateiabrufe, Sammel-PDFs, Anhänge, Suche und Exporte unterliegen denselben Rechten wie die Oberfläche.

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

- Alle Bestandsvorgänge sind eindeutig Wenzel Logistics GmbH zugeordnet; keine unbeabsichtigte Freigabe an neue Mandanten.
- Bestehende Wenzel-Arbeitsabläufe und Berechtigungen funktionieren nachweislich weiter; vereinbarte Abweichungen sind dokumentiert und bereinigt.
- Wenzel kann während der Einführung weiter anlegen, bearbeiten, speichern und versenden. Versionswechsel werden mit offenen Formularen, parallelen Sitzungen, Uploads, PDFs und Kundenreaktionen geprüft; keine verlorenen Eingaben oder falschen Mandantenzuordnungen.
- Die Bestandszuordnung berücksichtigt gleichzeitig neu angelegte und geänderte Daten, ist fortsetzbar und verursacht keine unvertretbaren Datenbanksperren oder Antwortzeiten. Konkrete Betriebsgrenzen sind vor Produktivfreigabe festgelegt und im Probelauf eingehalten.
- Cronjobs und Queues verarbeiten bestehende und neue Aufträge mit korrektem Mandanten, ohne Verlust oder Doppelversand. Der Rückweg erhält alle seit Beginn der Einführung gespeicherten Änderungen sowie die Zugriffstrennung; dies ist im Probelauf einschließlich Daten neuer Mandanten nachgewiesen.
- Ein Benutzer mit mehreren Firmenmitgliedschaften erhält ausschließlich die im jeweiligen Kontext erlaubten Rechte.
- Rollenstandards, Vererbung und individuelle Erweiterung/Einschränkung bis „kein Zugriff“ werden korrekt ausgewertet und nachvollziehbar angezeigt. Das Wiederherstellen des Standards, Änderungen am Standard und mehrere Rollen sind geprüft. Benutzer können ihre Rechte nicht selbst erhöhen.
- Innen-/Außendienstzuordnungen desselben Kunden können je Firma unabhängig gepflegt und korrekt übernommen werden.
- Kundenstatus, Konditionen und Potential sind je Kunde und Mandant getrennt. Pflege, Filter, Auswertungen und Exporte verwenden den richtigen Firmenbezug. Bestehende Werte bleiben Wenzel zugeordnet; es gibt keine automatische Übertragung an neue Mandanten.
- Firmenwechsel und parallele Fenster verursachen keine falschen Zuordnungen, Absender oder Designs.
- Navigation und Funktionszugriff entsprechen Mandantenfreischaltung und wirksamen Benutzerrechten. Direkte Aufrufe umgehen keine deaktivierten Funktionen. Abhängigkeiten sind berücksichtigt; bisherige Wenzel-Arbeitsabläufe bleiben erhalten.
- Dieselbe Person kann je Mandant unterschiedliche Kontaktangaben besitzen. Dokumente und Kommunikation verwenden das zum Vorgang gehörende Profil; Änderungen wirken nicht auf andere Firmenprofile oder die zentrale Anmeldung. Eine Kontaktadresse allein gewährt keine Sendeberechtigung.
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

**E8 festgelegt:** Ein Benutzerkonto je Person mit unterschiedlichen geschäftlichen Kontaktprofilen je Mandant. Informationsmails gehen an die Adresse des Profils, in dessen Firmenrolle der Benutzer informiert wird: beim Wenzel-Außendienst über ein Global-Mind-Angebot an das Wenzel-Profil.

**E9 festgelegt:** Kundenstatus, Konditionen und Potential sind verbindlich je Kunde und Mandant zu führen.

**E10 festgelegt:** Navigation und zugehörige Funktionen werden je Mandant freigeschaltet; sichtbare Bereiche hängen zusätzlich von den wirksamen Benutzerrechten ab. Einheitliches Grundlayout bleibt erhalten.

**E11 festgelegt:** Die Einführung erfolgt bei weiterlaufender Arbeit der Kolleginnen und Kollegen. Schutz laufender Bearbeitungen, kompatible Zwischenstände und ein datenerhaltender Rückweg sind verbindlich. Etwaige unvermeidbare Unterbrechungen benötigen eine gesonderte Abstimmung und sind nicht pauschal freigegeben.

Folgende Details werden in der Anforderungs-/Bestandsanalyse konkretisiert und sind noch keine festgelegten Automatismen:

- Änderungs-, Lösch-, Zusammenführungs- und Versionsrechte für gemeinsame Stammdaten und Originalunterlagen; Zuständigkeit für ausdrückliche historische Ausschreibungsfreigaben.
- Externe Kundennummern, Umsatzimport-Zuordnung und verbleibende Kundenbeziehungsfelder anhand des Inventars konkretisieren. Kundenstatus, Konditionen und Potential sind bereits verbindlich mandantenbezogen festgelegt.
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
