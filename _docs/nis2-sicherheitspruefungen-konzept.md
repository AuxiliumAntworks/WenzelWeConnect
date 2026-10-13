# Konzept für NIS2 Sicherheitsprüfungen in WeConnect

Stand: 12.10.2026. Status: Konzept zur Abstimmung, keine Umsetzungs- oder Testfreigabe.

WeConnect erhält eine zentrale Verwaltung für Sicherheitsprüfungen, Befunde, Maßnahmen und Nachweise in den Einstellungen. Externe Angriffstests laufen auf einem getrennten Prüfserver. Damit lassen sich die Erreichbarkeit von außen und die Wirksamkeit der Schutzmaßnahmen prüfen, ohne Angriffssoftware in den produktiven PHP-Prozess einzubauen.

Empfohlen wird ein gemeinsamer Nachweisbereich für automatisierte Prüfungen und Berichte unabhängiger Prüfer. Ergebnisse werden gegen einen versionierten Anforderungskatalog eingeordnet. Ein erfolgreicher Scan belegt ausschließlich die tatsächlich geprüften Kontrollen am bezeichneten Systemstand; daraus entsteht keine pauschale NIS2-Konformitätsaussage.

## Rechtlicher Rahmen und Nachweise

Der Katalog berücksichtigt die [NIS2-Richtlinie, insbesondere Artikel 20, 21 und 23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de). In Österreich gilt das NISG 2026 laut [Bundesamt für Cybersicherheit seit 01.10.2026 vollständig](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html). Die konkrete Betroffenheit von Betreiber und Mandanten bleibt festzustellen. Nationale Detailvorgaben einschließlich der veröffentlichten [NISV 2026](https://www.ris.bka.gv.at/eli/bgbl/II/2026/290) sind vor Freigabe des verbindlichen Prüfkatalogs einzeln zuzuordnen; diese Zuordnung ist noch offen.

Die technischen, operativen und organisatorischen Maßnahmen werden risikogerecht ausgewählt. Der Nachweisbereich soll diese Maßnahmen und ihre Wirksamkeit nachvollziehbar machen. Grundlage ist [§ 32 NISG 2026](https://ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273893/NOR40273893.html).

Interne Prüfprotokolle unterstützen die Nachweisführung. Sie ersetzen keine gegebenenfalls verlangte Prüfung durch eine unabhängige Stelle. Für den formellen Nachweis nach § 33 sind unter anderem Prüfbericht, festgestellte Mängel, Maßnahmenplan und vorgesehene Unterschriften relevant. Geplante unabhängige Prüfungen nach dieser Vorschrift sind grundsätzlich mindestens einen Monat vorher bekanntzugeben. Dafür wird im System eine eigene Berichtskategorie vorgesehen. [§ 33 NISG 2026](https://ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273894/NOR40273894.html)

Die folgenden Felder, Intervalle und technischen Schutzmaßnahmen sind ein Projektvorschlag. Sie werden nicht als gesetzlich vorgeschriebenes einheitliches Protokollformat oder allgemeine gesetzliche Scanfrequenz dargestellt.

## Ausgangspunkt im Projekt

Die [Bestandsaufnahme vom 10.10.2026](nis2-pruefung-2026-10-10.md) liefert erste Prüfthemen. Die zwischenzeitlich dokumentierten Arbeiten am PDO-Secret-Schutz und an der Sysadmin-Geräteauthentifizierung zeigen, warum jeder Befund einen konkreten Versions- und Umgebungsbezug benötigt. Laut [Betriebshandbuch](../_manual/07-sicherheit-und-notfall.md) war deren produktive Abnahme noch offen. Der alte Bericht wird als historische Bestandsaufnahme erhalten und nicht als aktueller Scan importiert.

Der vorhandene `SettingsNavigationCatalog` enthält die Gruppe „Protokollierung“ mit Änderungsprotokoll, KI-Protokoll und Mail-Log. Sicherheitsprüfungen bekommen dort einen eigenen Eintrag. Das bestehende Änderungsprotokoll und dessen Rückgängig-Funktion bleiben eigenständig; ein abgeschlossener Sicherheitsnachweis darf nicht auf diesem Weg zurückgesetzt werden.

## Prüfprogramm

| Prüfbereich | Inhalt und Angriffsperspektive | Nachweis |
| --- | --- | --- |
| Externe Angriffsfläche | Freigegebene Domains, HTTPS/TLS, erreichbare Dienste, Sicherheitsheader, unbeabsichtigt öffentliche Dateien und Diagnosepfade | Ziel, externe Herkunft, Messwerte, redigierte Antwortbelege und Abdeckung |
| Anmeldung und Sitzungen | Passwort-, MFA-/Geräteprüfung, Netzwerkregeln, Sitzungsablauf, Kontosperre und Rollenentzug; begrenzte Fehlversuche nur mit Testkonten | Erwartetes und tatsächliches Verhalten je Fall |
| Rechte und Mandanten | Direkte Aufrufe, Datenzugriff, Exporte und Schreibzugriffe zwischen zwei synthetischen Mandanten; globaler Sysadmin, normaler Benutzer, gesperrtes Konto | Testidentitäten ohne Geheimnisse, erlaubte und verweigerte Zugriffe |
| Webanwendung und Schnittstellen | Injection, XSS, CSRF, SSRF, Pfadmanipulation, Uploads, öffentliche Links, API-/Cron-Zugriffe und fachliche Umgehungen | Reproduzierbarer Befund, Voraussetzungen, Auswirkung und Gegenprüfung |
| Quellcode und Abhängigkeiten | Statische Analyse, Geheimnisse im Code, Paketversionen, bekannte Schwachstellen und Komponentenverzeichnis | Code-/Paketstand, Werkzeugversion, Datenstand der Schwachstellenquelle |
| Betrieb und Wiederherstellung | Backup-Verschlüsselung, Trennung von Schlüsseln, Wiederherstellung in Isolation, Protokollierung und Erkennung | Wiederherstellungsprotokoll, gemessene Zeiten und Datenverlustspanne, Alarmtest |
| Organisation und Lieferanten | Zuständigkeiten, Schulungen, Risikoentscheidungen, Notfallübung, Dienstleister und Meldeprozess | Verantwortliche, Datum, Dokument und nächste Überprüfung |

Externe Tests erfolgen einmal ohne Anmeldung und zusätzlich mit begrenzten Testkonten. Ein Scan vom eigenen Anwendungsserver zählt nicht als unabhängige externe Perspektive. Durch WAF, MFA, fehlende Zugangsdaten oder Netzwerkregeln blockierte Prüfschritte werden als „blockiert“ dokumentiert. Das ist kein Beleg, dass die dahinterliegende Anwendung geprüft wurde. Ein gesonderter Ursprungssystem-Test ist nur mit eigenem freigegebenem Zielumfang zulässig.

Als anfänglicher Rhythmus wird vorgeschlagen: Code-/Abhängigkeitsprüfung vor Releases, wöchentliche schonende Außenprüfung, monatlicher Abgleich offener Befunde, aktive Prüfungen bei sicherheitsrelevanten Änderungen in der Testumgebung sowie eine jährliche unabhängige Untersuchung und Notfallübung. Die endgültige Frequenz folgt der Risikoanalyse und den anwendbaren Detailvorgaben; ausgefallene oder überfällige Prüfungen bleiben sichtbar.

## Externe Angriffstests und Echtbetriebsschutz

Jeder aktive Auftrag erhält einen versionierten Testplan mit Eigentümerfreigabe, exakten Hosts beziehungsweise IP-Adressen, Ports, Umgebung, Testkonten, erlaubten Verfahren, Ausschlüssen, Herkunftsadressen, Zeitfenster und festen Lastgrenzen. Weiterleitungen, Subdomains und zusätzliche IP-Ziele erweitern diese Freigabe nicht automatisch. Fremde Microsoft-, Cloudflare-, Hosting- oder Kundensysteme werden nicht durch ihre Einbindung in WeConnect zum freigegebenen Angriffsziel.

Die erste aktive Prüfung findet in einer getrennten Umgebung mit synthetischen Daten statt. Mail- und SMS-Versand, öffentliche Kundenaktionen, Jobs und Integrationen sind dort auf Testziele begrenzt oder abgefangen. Tests verändern keine operativen Angebote und lösen keine echten Freigaben oder Nachrichten aus.

Produktive Prüfungen beginnen mit ausdrücklich freigegebenen, begrenzten Außenchecks. Lasttests, breite Passwortversuche, Datenveränderungen, destruktive Exploits und Verfügbarkeitstests gehören nicht in dieses Standardprofil. Weitergehende Verfahren brauchen einen eigenen konkreten Testplan. Beim Überschreiten vereinbarter Fehler-/Latenzgrenzen, bei unerwarteten Schreibzugriffen oder realen Datenabflüssen wird der Lauf gestoppt und der Verantwortliche informiert.

Ein Abbruch beendet auch bereits laufende Prüfprozesse. Der Prüfserver setzt Ablaufzeit, Anfragelimit und Zielbindung selbst durch; die Sperre hängt nicht nur von einem Button in WeConnect ab. Ausbleibende Verbindung beendet den Auftrag nach einer kurzen festgelegten Frist. Abbruch, Teilergebnisse und Fehler bleiben im Protokoll.

## Aufbau der Protokolle

| Datensatz | Zu erfassende Angaben |
| --- | --- |
| Anforderung | Kennung, Rechts-/Kontrollbezug mit Fassung, Geltungsbereich, Anwendbarkeit samt Begründung, Verantwortlicher, Prüfverfahren und Fälligkeit |
| Prüfauftrag | Freigebender, freigegebener Plan, Ziel/Umgebung/Mandant, Grenzen, Zeitfenster und zugeordnete Anforderungen |
| Prüflauf | Eindeutige Kennung, Start/Ende, Prüfer oder Prüfserver, Tool-/Regelversion, Anwendungsversion bzw. Build-Hash, Konfigurationsbezug ohne Secrets, Herkunft und Abschlussstatus |
| Einzelergebnis | Testkennung, Soll/Ist, bestanden/nicht bestanden/nicht geprüft/blockiert/nicht anwendbar, Begründung und Evidenzverweis |
| Befund | Erst-/Letztfeststellung, betroffene Ressourcen, reproduzierbare Schritte, Schweregrad und Begründung, Sicherheit der Bewertung, gegebenenfalls CWE/CVE und CVSS-Version/-Vektor |
| Maßnahme | Zuständiger, Frist, Bearbeitungsstand, Entscheidung und gegebenenfalls befristete Risikoakzeptanz mit Genehmigendem |
| Nachprüfung | Bezug zu Befund und Korrekturstand, unabhängiges Ergebnis, Restunsicherheit und Abschlussentscheidung |
| Bericht und Historie | Zusammenfassung, Prüfabdeckung, Ausschlüsse, offene Punkte, Nachweise, Unterzeichnungen bei formellen Berichten sowie alle Statusänderungen mit Akteur und Zeit |

Technische Zeitstempel werden in UTC geführt und mit synchronisierten Uhren erfasst; die Oberfläche zeigt sie nachvollziehbar in Europe/Vienna. Ein nicht ausgeführter Test erhält niemals automatisch „bestanden“. Ein Befund wird erst nach belegter Nachprüfung als behoben geführt. Fehlalarme und akzeptierte Risiken brauchen eine dokumentierte Begründung; sie werden nicht gelöscht. Wiederauftreten öffnet einen verknüpften Befund, ohne die ursprüngliche Historie zu überschreiben.

Abgeschlossene Läufe und Rohbelege bleiben unverändert; Korrekturen werden als neue Version oder ergänzendes Ereignis gespeichert. Geschützte Belege liegen außerhalb des Webroots und werden verschlüsselt gespeichert. Tokens, Kennwörter, Sitzungscookies und unnötige personenbezogene Inhalte werden vor Speicherung beziehungsweise Anzeige entfernt. Auszüge und Downloads erhalten dieselben Zugriffskontrollen wie die Ansicht.

Prüfsummen, signierte Berichtsstände und eine getrennt administrierte unveränderbare Archivkopie ermöglichen Integritätsprüfungen. Eine Hashkette in derselben Datenbank allein schützt nicht gegen einen kompromittierten Datenbankadministrator. Schlüssel, Archivzugang und Wiederherstellung sind deshalb Teil des Betriebskonzepts. Aufbewahrung wird für Rohbelege, Berichte und Vorfälle gesondert anhand anwendbarer Vorgaben und Datenschutz festgelegt; keine erfundene pauschale NIS2-Löschfrist. Beweissicherungsbedarf kann die reguläre Löschung sperren.

## Einbindung in die Einstellungen

Vorgeschlagener Menüpfad: **Einstellungen → Protokollierung → NIS2-Sicherheitsprüfungen**. Der bestehende gemeinsame Katalog liefert denselben Eintrag für Übersicht, Desktopmenü und Mobilmenü.

Die Übersicht zeigt letzte Prüfung und geprüften Stand, Abdeckung, blockierte Prüfungen, offene bestätigte Befunde nach Schwere sowie überfällige Maßnahmen. Die Detailbereiche sind „Prüfläufe“, „Befunde und Maßnahmen“, „Anforderungen und Nachweise“ und „Prüfpläne“. Ein grüner Status beschreibt immer eine konkrete Kontrolle und einen bestimmten Stand; eine Gesamtanzeige „NIS2-konform“ ist nicht vorgesehen.

Filter umfassen Zeitraum, Umgebung, freigegebenes Ziel, Mandant beziehungsweise globalen Bereich, Status, Schweregrad und Prüfer. Laufdetails enthalten Ergebnisse, Abdeckung, Fehler, Belege und exportierbaren Bericht. Exporte bestehen aus einem lesbaren Bericht und strukturierten Daten mit Evidenzmanifest; sensible Rohbelege werden nur im ausdrücklich gewählten Umfang beigefügt. Externe Berichte können mit Herkunft und Prüfdatum erfasst werden, ohne dadurch automatisch als validierte Einzelbefunde zu gelten.

Die geplante Oberfläche verwendet den gemeinsamen Seitenkopf mit genau einer Rücksprungaktion über `page_back_action()`, bestehende Filter-, Tabellen-, Status- und Paginierungskomponenten sowie `wc-form-grid` für kompakte Formulare. Referenz sind `_docs/grafik-und-designregeln.md`, Abschnitte „Seitenstruktur“, „Tabellen und Listen“, „Paginierung“ und „Formulare“. Desktop-/Mobilabnahme einschließlich langer Inhalte, leerer Listen und Fehlermeldungen gehört zur späteren Umsetzung. Für benötigte Textarea-Felder ist die Editorwahl vor Umsetzung noch abzustimmen.

Aktive globale Sysadmins behalten den projektweit festgelegten Vollzugriff. Anmeldung, Gerätepflicht, Rollenansicht, CSRF und technische Testfreigaben bleiben wirksam. Für weitere Benutzer werden getrennte Rechte für Lesen, Export, Maßnahmenpflege, Testplanung und Teststart vorgeschlagen; deren Vergabe ist noch zu entscheiden. Mandantenzuordnung und globale Infrastrukturberichte werden explizit unterschieden. Ein Recht auf einen Mandanten darf keinen Zugriff auf fremde Befunde oder globale Geheimnisse vermitteln. Die Live-Berechtigung wird auch beim Schreiben und unmittelbar vor dem Start erneut geprüft.

## Technische Umsetzung und Absicherung

WeConnect speichert Prüfaufträge und Ergebnisse. Ein separater Prüfserver holt ausschließlich ihm zugewiesene, kurzlebig autorisierte Aufträge ab und liefert Ergebnisse über eine authentifizierte Schnittstelle zurück. Die Anwendung bietet keine freie Shell, keine frei eingebbaren Scanbefehle und keine ungebundene URL-Prüfung an. Versionierte Prüfprofile und eine feste Zielliste begrenzen den ausführbaren Umfang.

Der Prüfserver benötigt eigene, begrenzte Zugangsdaten ohne produktiven Datenbankzugriff. Zielvalidierung erfolgt auch nach DNS-Auflösung und bei Weiterleitungen; interne Adressen und Metadatenendpunkte bleiben außerhalb ausdrücklich eingerichteter interner Testprofile gesperrt. Dadurch wird die Prüffunktion nicht selbst zu einem SSRF- oder Netzwerkangriffswerkzeug. Laufzeit, Antwortgrößen und Parallelität sind begrenzt.

Ergebnisse gelten als nicht vertrauenswürdige Eingaben: Schema-, Größen- und Typprüfung, sichere Textdarstellung, Behandlung gefährlicher Tabellenexportwerte und geschützte Downloads verhindern Angriffe durch Scannerantworten oder importierte Berichte. Auftrag, Ziel, Laufkennung und Prüfer müssen zum Ergebnis passen. Wiederholte Übertragung wird idempotent behandelt, fremde oder veraltete Aufträge werden abgewiesen. Verlorene Teilmeldungen und fehlende Abschlüsse erzeugen einen sichtbaren Fehlerzustand.

Geplant sind ein eigener Controller, getrennte Services für Aufträge, Ergebnisse, Bewertung und Berichte sowie Views unter `app/`. Routen werden mit expliziter Zugriffsregel in `app/Http/routes.php` registriert. `public/index.php` und Übergangs-Handler erhalten keine neue Fachlogik. Ein eigenes additives Datenmodell bewahrt Prüfstände, Befunde, Maßnahmen, Evidenzverweise und Ereignisse; das allgemeine Audit protokolliert die Bedienhandlungen zusätzlich. Fachlicher Statuswechsel und Pflichtaudit werden atomar gespeichert. Bestehende Protokoll-Löschjobs dürfen die neuen Nachweise nicht erfassen.

## Umgang mit tatsächlichen Sicherheitsvorfällen

Ein Scannerbefund ist zunächst ein zu bewertender Hinweis. Hinweise auf eine reale Kompromittierung werden in einen verknüpften Vorfall übernommen und unverzüglich an die festgelegte Bereitschaft eskaliert. Dort werden Entdeckung, Kenntnisnahme, Erheblichkeitsbewertung, betroffene Dienste, Auswirkungen, Verantwortliche, Entscheidungen und Meldungen nachvollziehbar erfasst. Das spätere interne Bestätigen darf den tatsächlichen Fristbeginn nicht verschieben.

Für betroffene Einrichtungen sieht § 34 grundsätzlich unverzügliche Meldungen vor: Frühwarnung spätestens nach 24 Stunden, Vorfallsmeldung spätestens nach 72 Stunden ab Kenntnisnahme des erheblichen Vorfalls, Abschlussbericht spätestens einen Monat nach der Vorfallsmeldung; laufende Vorfälle und besondere Einrichtungstypen sind gesondert zu behandeln. Fristen und Empfänger werden entsprechend der rechtlichen Einordnung konfiguriert. [§ 34 NISG 2026](https://ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273895/NOR40273895.pdf)

Eine kritische Scannerbewertung allein sendet keine automatische Behördenmeldung. Verantwortliche bewerten Erheblichkeit und Meldepflicht. Kontaktweg, Vertretung und Erreichbarkeit werden vor Aktivierung festgelegt. Alarmierung und ein exportierter Notfallablauf müssen auch bei Ausfall von WeConnect erreichbar sein. Regelmäßige Scans ersetzen keine laufende Vorfallerkennung.

## Umsetzungsschritte und Abnahmekriterien

1. **Anforderungen und Verantwortung festlegen:** rechtliche Betroffenheit, nationalen Kontrollkatalog, Ziele, Ansprechpartner, Leserechte, Risiko-/Behebungsfristen und Aufbewahrung entscheiden. Abschluss: freigegebener Katalog und Testplan.
2. **Nachweisbereich aufbauen:** Einstellungen, Anforderungskatalog, Prüfprotokolle, Berichtimport, Maßnahmen und Exporte. Abschluss: isolierte Speicher-/Berechtigungstests, Integritätsprüfung und Desktop-/Mobilabnahme.
3. **Automatisierte schonende Prüfungen anbinden:** separater Prüfserver, feste Profile, authentifizierte Ergebnisübermittlung und vollständige Fehlerzustände. Abschluss: demonstrierte Zielbindung, Wiederholbarkeit, Abbruch, Wiederanlauf und sichtbarer Ausfall.
4. **Aktive Tests ergänzen:** zunächst synthetische Testumgebung, danach separat freigegebene produktive Fälle und gegebenenfalls unabhängiger Prüfer. Abschluss: bestätigte Befunde, Maßnahmenzuständigkeit und erfolgreiche Nachprüfung; keine unbeabsichtigten Echtaktionen.
5. **Betrieb abnehmen:** Sicherung und Wiederherstellung der Nachweise, Alarmübung, Aufbewahrung, externe Archivintegrität und Prüfung des tatsächlich ausgelieferten Menüs. Bereitstellung, Nutzerupload, Aktivierung und produktive Abnahme bleiben getrennte Schritte.

Die Tests des neuen Moduls umfassen insbesondere Mandantentrennung, Sysadmin ohne Mitgliedschaft, normale Benutzer, gesperrte Konten, Rollenentzug vor Start und Speichern, manipulierte Ergebnisdateien, unzulässige Ziele, Weiterleitungen, wiederholte Ergebnisse, fehlgeschlagene Läufe, konkurrierende Statuswechsel und geschützte Exporte. Die Vorlage eines alten Berichts darf keine aktuelle erfolgreiche Prüfung erzeugen.

Offene Entscheidungen vor der Umsetzung: Prüfserver und Hosting, konkrete Testziele und Profile, zuständige Personen, zusätzliche Rollen, Aufbewahrung/Archiv, Alarmempfänger, Import-/Exportformate und Editorwahl. Diese Punkte benötigen derzeit keine sofortige Antwort; sie bilden die Abstimmungsliste für das erste Umsetzungspaket.

Durch dieses Konzept wurden keine Scans, aktiven Angriffstests, Laufzeitänderungen, Migrationen oder produktiven Aktionen ausgeführt.
