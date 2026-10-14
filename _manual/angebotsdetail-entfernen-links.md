# Angebotsdetail: signierte Entfernen-Links

Stand 13.10.2026. Der unabhängig prüfbare Einstieg für neu erzeugte signierte Links ist lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Kein Upload, keine Routenumschaltung, keine Aktivierung oder produktive Abnahme. Fortschreibung 14.10.2026: Der Nutzer hat die Aktualisierung mit Hinweis und erneutem Klick bestätigt. Umsetzung und aktuelle Übergabe stehen in `angebotsdetail-entfernen-uebergang.md`; die nachfolgende Entscheidungsbeschreibung dokumentiert den damaligen Stand.

## Vorbereiteter Einstieg

Die bestehenden Entfernen-Links in Bausteintabelle und Intermodalhinweis können über `OfferBlockRemovalLinks::fromOverview()` an die autorisierte Detailmomentaufnahme gebunden werden. Der Aufrufer übergibt den aktuellen verifizierten Arbeitsbereich und den bestehenden zufälligen Sitzungsschlüssel `tenant_permission_form_key`. Eine fehlende oder unvollständige Momentaufnahme wird nicht durch aktuelle Daten ersetzt. Ohne den optionalen Bezug bleiben die bisherigen HTML-Ausgaben unverändert; die bestehende produktive Route bleibt eingetragen.

Die HMAC-Signatur bindet Aktion, tatsächlichen Benutzer, Mandant, Arbeitsbereich, Angebot, konkrete Baustein-ID und ursprüngliche Revision aller eigenen Instanzen einschließlich deaktivierter Zeilen. Die zusätzliche Momentaufnahme funktioniert auch bei ausgeschalteter Leistungsgruppenfreigabe. Die Signatur gewährt keine Bearbeitungsrechte. Die Gültigkeit ist an Sitzung, Arbeitsbereich und Datenstand gebunden; dieser spezielle Linktyp besitzt keine zusätzliche starre Stundenfrist. Allgemeine Formularsignaturen und deren Ablaufregeln bleiben unverändert.

`TenantOfferBlockRemovalController` prüft Anmeldung, technische Freigabe, Rollenansicht/Impersonation, bestehenden Modul-/Baustein-/Editorstatus, Sitzungssignatur und aktuellen Arbeitsbereich. Nur GET-Aufrufe werden angenommen; erkennbare Prefetch-Aufrufe lösen keine Änderung aus. Die Sitzungssignatur dient dem Schutz vor gefälschten Änderungsaufrufen. Der Schreibdienst prüft Mandant, Instanz, aktuelle Berechtigung und ursprüngliche Version in der Transaktion erneut. Verwaltete Gruppen führen wie bisher zum Gruppen-Löschdialog. Erfolg führt zurück zum gleichen Angebot im aktuellen Mandanten.

Fehler verwenden das vorhandene Muster der Gruppenfehlerseite: gemeinsamer Kopf mit `page_back_action()`, Alert und unveränderter Datenbestand. Die tatsächliche Signatur wird nicht in die von `AuditedPDO` erfasste Request-URL übernommen; dort bleiben Pfad, Angebots-, Baustein- und Mandanten-ID. Die ursprüngliche Request-URL wird anschließend wiederhergestellt. Antworten sind nicht cachebar und senden `Referrer-Policy: no-referrer`. Webserver-/Proxy-Zugriffslogs liegen außerhalb dieser PHP-Protokollierung; vor Aktivierung deren Maskierung der Parameter `tenant_context` und `tenant_signature` prüfen. Keine Schlüssel oder echte Tokens in Nachweisen.

## Damalige offene Entscheidung (am 14.10.2026 erledigt)

Die bereits geöffneten alten Entfernen-Links enthalten keine Revision oder Sitzungssignatur. Die Freigabe für alte Gruppenformulare mit vorhandener Revision entscheidet diesen Fall nicht. Angefragt wurde:

> Soll der erste Klick eines alten Links die Angebotsansicht aktualisieren und einen Hinweis zum erneuten Entfernen zeigen, sodass erst der zweite Klick den frisch geprüften Stand entfernt?

Empfehlung: Ansicht aktualisieren, erneut klicken. Alternative: nach frischen Kontext-/Rechteprüfungen direkt den aktuellen Stand entfernen; dabei wären Änderungen seit Öffnen der alten Seite nicht erkennbar. Die Empfehlung fügt einen Schritt ausschließlich beim Übergang alter Links hinzu. Nach AGENTS.md, Echtbetriebsschutz („Bei Unsicherheit den Nutzer fragen“ und „Keine fachliche oder optische Neugestaltung“), ist hierfür eine ausdrückliche Entscheidung erforderlich. Dieser Teil wurde nicht vorweggenommen. Der vorbereitete Controller weist unsignierte/unvollständige Links vor jedem Schreibaufruf ab und bleibt ohne Routenregistrierung. Das ist kein freigegebener Einführungsweg für den laufenden Betrieb.

## Uploadumfang und Voraussetzung

Zuerst das vollständige Vorgängerpaket gemäß `angebotsdetail-bausteine-entfernen.md` hochladen. Beim erneuten lesenden Serverabruf fehlte `TenantOfferBlockRemoval.php`; der Gruppendienst entsprach noch dem vorherigen Altgruppenpaket. Dateiverfügbarkeit nicht mit Aktivierung verwechseln.

Danach sechs Dateien in dieser Reihenfolge; Prüfsummen in `angebotsdetail-entfernen-links-upload.json`:

1. `app/Tenancy/TenantOfferBlockRemovalLink.php`
2. `app/Views/OfferBlockRemovalLinks.php`
3. `app/Views/offers/block-removal-error.php`
4. `app/Tenancy/TenantOfferShowServiceGroups.php`
5. `app/Http/Controller/TenantOfferBlockRemovalController.php`
6. `app/Views/offers/show.php`

Keine Migration, neue Einstellung, externe Bibliothek, CSS-/JavaScript-Änderung oder Cronaufgabe. Bestehende Asset-Hashes bleiben erhalten. Kein Ändern von `APP_ENV`, keine Freigabe des Mandantenbetriebs und keine pauschale Übertragung aus dem kumulierten Backendmanifest. Tests/Nachweise müssen nicht auf den Webserver.

Der Serverstand der abgefragten Bestandsdateien blieb zwischen Erst- und Abschlussabruf unverändert. Parallel im Projekt geänderte Kundenbetreuer-Beschriftungen in der Angebotsansicht wurden erhalten; der eigene Eingriff in diese View betrifft nur die zwei Entfernen-Linkausgaben. Diese parallel geänderten Textbereiche gehören nicht zur hier neu geprüften Oberfläche. Der gemeinsame Changelog wurde gegen den jeweils aktuellen Projektstand ergänzt.

Vor Upload die beiden geänderten Bestandsdateien sichern und das vorherige Nichtvorhandensein der vier neuen Dateien festhalten. Rückweg vor Anbindung: zuerst bisherige Angebotsview und Momentaufnahme wiederherstellen, danach die vier ungenutzten neuen Dateien entfernen. Keine Datenbank zurückspielen. Nach späterer Aktivierung Rückweg gemeinsam mit Controller, offenen Seiten und zwischenzeitlichen Daten erneut nachweisen.

## Prüfungen

27 isolierte Controllerfälle für Anmeldung/Voraussetzungen, exakte Schreibargumente, getrennte Gruppen-/Erfolgsziele, falsche Aktion/Sitzung/Benutzer/Mandant/Instanz, geänderten Arbeitsbereich, Methoden/Prefetch, fehlende Signaturen und fehlgeschlagene Schreibvorgänge. Reine Linktests prüfen HMAC, Claim-Typen, Manipulation, leere Schlüssel, konkrete Instanzbindung und erhaltenen Bearbeitungszusatz.

Native MariaDB: vier signierte Links über den echten Schreibdienst gespeichert und erneut gelesen, einschließlich Altgruppe, normalem Baustein, ausgeschalteter Gruppenfreigabe und reinem Dialogverweis. Veraltete Wiederholung, nachträglich gespeicherte Inhalte, Umadressierung und Rechteentzug scheitern. Vollständige bisherige Entfernen-Kette einschließlich 15 Bestandsfällen, fünf atomaren Fehlerfällen, drei Zweitverbindungsfällen und echter AuditedPDO-Protokollierung bestanden. Separater Detail-Leselauf: acht bisherige Gruppenreferenzen und neue Linkrevision/IDs in derselben schreibfreien Momentaufnahme, einschließlich ausgeschalteter Gruppenfreigabe, Sysadmin-/Kontogrenzen und Konkurrenz; bestehende Detail-/Historienkette bestanden.

Fünf Legacy-Ansichtsausschnitte bytegleich; 13 tatsächlich gerenderte Tabellen-/Intermodal-Links kryptografisch geprüft. Zehn Desktop-/Mobilpaare (1440/390 px, normal, lang, leer, gesperrt, Intermodalhinweis) sind pixelgleich. Maus- und Tastaturaufruf aus dem Browser erreichen den isolierten Controller-Test mit unverändertem Angebots-/Bausteinbezug. Fehleransicht auf beiden Breiten zusätzlich geprüft, gemeinsamer Rücksprung genau einmal im Kopf, kein Seitenüberlauf. Repräsentative Gesamtflächen visuell gelesen. 14 PHP-Dateien und Browser-JavaScript bestehen Syntaxprüfung.

Grenzen: Browser zeigt betroffene Originalsektionen mit synthetischen Daten, keine vollständige produktive Angebotsseite. Controllerprüfung verwendet isolierte Umgebungsadapter; der Schreibnachweis verwendet echte lokale MariaDB. Keine produktiven Schreibtests und kein neuer PDF-Render. Nachweise: `../_docs/pruefnachweise/angebots-entfernen-links/`; Auswertung: `../_docs/mandantenfaehigkeit/angebotsdetail-entfernen-links-2026-10-13.json`.

## Betrieb, NIS2 und offener Abschluss

Technischer Beitrag: Sitzungsschutz gegen gefälschte Aktionen, aktuelle Mandantentrennung/Zugriffsprüfung, Versions- und Konkurrenzschutz, atomare Änderung/Akteursprotokollierung und Ausschluss der Signatur aus dem Anwendungsprotokoll. Bestehende MFA-/Geräteprüfung bleibt Voraussetzung. Keine neue Lieferkettenabhängigkeit. Dateisicherung und Fehler-/Zugriffsüberwachung durch Betriebsverantwortliche; Vorfälle nach `07-sicherheit-und-notfall.md` behandeln.

Die am selben Tag für das fortlaufende Paket geprüfte rechtliche Grundlage und Abrufgrenzen bleiben in `angebotsdetail-leistungsgruppen-uebergang.md` dokumentiert (NIS2 Artikel 20/21/23; NISG 2026 §§ 24–28 und § 51). Keine neue Betroffenheitsentscheidung und keine Bestätigung einer NIS2-Konformität; organisatorische Pflichten bleiben Betreiberaufgaben.

Vor Aktivierung: Altlinkentscheidung umsetzen und prüfen, vollständiger autorisierter Detailaufrufer muss `blockRemovalLinks` aus genau seiner Momentaufnahme/Arbeitsbereich/Sitzung bilden, deklarative Route zusammenhängend umstellen sowie Gesamtansicht, offene Sitzungen/Seiten und Zielsystem fachlich abnehmen. Bis dahin gilt der bestehende geprüfte Legacy-Weg.
