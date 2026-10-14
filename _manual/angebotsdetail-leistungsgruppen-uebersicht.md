# Leistungsgruppen: Formularbezug der Angebotsübersicht

Stand 13.10.2026: lokal geprüftes, abgegrenztes Paket zum Nutzerupload. **Keine Routenumschaltung, Mandantenaktivierung oder produktive Abnahme.**

## Umfang

Die bestehenden Leistungsgruppen-Einstiege in `offers/show.php` und den drei zugehörigen Teilansichten können jetzt denselben signierten Formularbezug verwenden. Er wird an das versteckte Ziehformular, Wiederherstellen, beide Sortierpfeile, Vorlagenladen und Einzelbausteinladen weitergegeben. Die Links für Anlegen, Zuordnen, Verschieben und Löschen sowie die Tastaturalternative am Ziehgriff enthalten den ausdrücklichen Mandanten. POST-Ziel, Aktionen, Parameter, Versionskennung, CSRF, Beschriftungen, Buttons und vorhandenes JavaScript bleiben erhalten.

`App\Views\OfferServiceGroupForms::fromOverview()` nimmt das bereits autorisierte Detaildatenmodell, den verifizierten Arbeitsbereich und den bestehenden Sitzungsschlüssel entgegen. Angebotsmandant und Arbeitsbereich müssen übereinstimmen. Ohne bearbeitbare Leistungsgruppen wird kein Kontext erzeugt. Der Kontext ist unveränderlich; Weiterverwendung für ein anderes Angebot oder eine andere Revision wird auch bei der Ausgabe abgewiesen. Signieren erfolgt durch den vorhandenen `TenantOfferServiceGroupFormContext`. Der Darstellungshelfer erteilt keine Rechte und führt keine Datenbankabfragen oder Initialisierungen aus.

Der spätere vollständige Mandantencontroller muss diesen Kontext als `serviceGroupForms` an die bestehende Ansicht übergeben. Er ist noch nicht angebunden. Ohne Kontext liefern sämtliche bearbeiteten Ansichten weiterhin die unveränderte Legacy-Ausgabe. Dieser Ausgabefallback ist keine Schreibfreigabe: `TenantOfferRouteBoundary`, `LegacyOfferAccess`, signierte Formularprüfung und aktuelle Mandantenrechte bleiben unverändert wirksam.

Das Entfernen einer **alten** Logistikgruppenüberschrift mit Kindern läuft im Bestand über `/system/offers/remove-block` und `OfferBlockActionService::remove()`, nicht über einen hier vorhandenen Gruppen-POST. Dieser separate Pfad bleibt unberührt und muss vor der vollständigen Umschaltung mandantenbezogen angebunden werden. Ebenso sind andere Bausteinaktionen wie Bearbeiten oder „Alle als fertig markieren“ nicht durch dieses Gruppenpaket aktiviert.

## Offene Formulare und Umschaltung

Der aufgenommene Bestand enthält keine unterschriebene Mandantenbindung in den bisherigen Gruppenformularen. Bei eingeschaltetem Mandantenbetrieb sperrt die vorhandene Routengrenze den alten Gruppencontroller; der neue Controller verwirft unsignierte POSTs. Der gemeinsame Signaturmechanismus hat zudem eine Stunde Gültigkeit. Eine bloße Routenumschaltung wäre daher noch kein belegter Übergang ohne Eingabeverlust.

Dieses Paket lässt alte Routen und Einstellungen unverändert und fügt dem bisherigen Aufrufer keinen neuen Pflichtschritt hinzu. Es versucht nicht, alte Eingaben als neu signierte Formulare umzudeuten oder Zugriffsprüfungen zu umgehen. **Vor Aktivierung offen:** ein konkret geprüfter Übergang für schon offene unsigned Formulare/Sitzungen sowie abgelaufene signierte Formulare, einschließlich eingegebener Texte, Auswahlzustände, Versionskonflikte und zwischenzeitlichem Mandantenwechsel. Keine allgemeine Schreibsperre oder erzwungene Abmeldung als Lösung vorsehen. Falls eine fachliche Verhaltensänderung nötig wird, ist genau diese vor Umsetzung zu klären.

## Prüfungen

- Vorheriger und abschließender lesender Serververgleich der betroffenen Bestandsansichten, des alten Gruppencontrollers, Bausteinentfernens, Routenkatalogs und Gruppen-JavaScripts. Die zwei vorbereiteten Mandantenklassen des vorausgehenden Pakets waren beim Abruf nicht verfügbar; kein bestätigter Upload dieses Vorgängerpakets. Voraussetzung ausdrücklich in der Uploadliste geführt.
- Vier synthetische Zustände (normal, lange Bezeichnung, leeres und gesperrtes Angebot): Legacy-Ausgabe vollständig bytegleich. 35 tatsächlich gerenderte POST-Formulare mit gültiger gemeinsamer Signatur geprüft; sämtliche Gruppendialog-/Tastaturlinks mit passendem Angebot und Mandanten. Vertauschte Angebots-ID/Revision, andere Sitzung/Benutzer sowie unpassender Angebotsmandant oder fehlender Arbeitsbereich verweigert; keine Signierung bei nur lesbarem oder abgeschaltetem Gruppenbereich.
- Nativer Socket-MariaDB-Test: echte versteckte Formularfelder → Signaturprüfung → bestehender Mandantenschreibdienst → erneut geladene Gruppenreihenfolge. Alte Revision und entzogenes Bearbeitungsrecht verweigert. Vorhandene Gruppen-/Formular-/Angebotsregression einschließlich atomarer Rollbacks, Sysadmin und konkurrierender Rechteänderung bestanden. Im ersten Lauf fehlten Schema-Testdateien in der isolierten Kopie; nach vollständiger Übernahme dieser Testvoraussetzung bestand der gesamte Lauf.
- Browser bei 1440 und 390 px: originale Serveransicht, neue Legacy-Ausgabe und signierte Ausgabe zeigen gleiche Texte und Geometrie. Vollständiger betroffener Bausteinbereich geprüft, einschließlich leerer/gesperrter Zustände, langer Bezeichnungen, Auswahl und bestehender mobiler Tabellen-Scrollfläche. Aktuelle Formulardaten bei Wiederherstellen, Pfeilen, Vorlagen, Einzelbausteinen und echtem Pointer-Ziehen geprüft; Escape löst kein Speichern aus, Enter am Griff öffnet den mandantengenauen Dialog. Keine JavaScript-Fehler. Elf Vorher-/Nachher-Bildpaare (acht Gesamtflächen und drei mobile Aktionsflächen) pixelgleich.
- Gemeinsames Muster erhalten: vorhandener `page_back_action()`-Rücksprung im Seitenkopf, bestehende Tabellen-, Aktions- und Auswahlkomponenten. Keine sichtbare Umgestaltung, keine neuen CSS-/JS-Dateien; bestehende Inhalts-Hashes bleiben erhalten. Die unveränderte mobile Tabelle bleibt horizontal scrollbar, die rechts stehenden Aktionen sind erreichbar. Nur der betroffene Bausteinbereich samt gemeinsamem Kopf wurde visuell geprüft; übrige Abschnitte der vollständigen Angebotsseite und Zielsystemabnahme bleiben offen.

Nachweise: `_docs/mandantenfaehigkeit/angebotsdetail-leistungsgruppen-uebersicht-2026-10-13.json`; lokale Logs und vollständige Aufnahmen unter `/private/tmp/weconnect-offer-group-overview-20261013/evidence/`.

## Upload und Rückweg

Fünf Laufzeitdateien gemäß `angebotsdetail-leistungsgruppen-uebersicht-upload.json`: zuerst `app/Views/OfferServiceGroupForms.php`, dann `toolbar.php`, `row-actions.php`, `arrows.php`, zuletzt `app/Views/offers/show.php`. Die vier vorhandenen Templates vorher sichern. Dateien an ihren normalen Projektpfaden bereitgestellt; Upload durch den Nutzer. Keine Migration, kein Schema-/Datenumbau und keine Änderung einer Betriebsfreigabe.

Das vorausgehende Paket `angebotsdetail-leistungsgruppen-formulare-upload.json` bleibt Voraussetzung für den späteren Mandantenaufrufer, ebenso der aktuelle Mandantenschreibdienst und seine Gruppen-/Sortiervoraussetzungen. Separate Kontaktkatalogvorbereitung unverändert. Kein kumulativer Komplettupload anhand des großen Backendmanifests.

Solange kein neuer Aufrufer angebunden ist, können die vier gesicherten Templates zurückgespielt und anschließend der neue Darstellungshelfer entfernt werden. Kein Datenbank-Restore; Gruppen, Ereignisse und zwischenzeitliche Daten erhalten. Nach späterer Anbindung Rückweg gemeinsam mit dem Aufrufer planen. Nach Nutzerupload bei normalem Neuladen den tatsächlichen Zielstand prüfen; lokale Prüfungen ersetzen diese Abnahme nicht.

## Sicherheit und Betrieb

Im technischen NIS2-Umfang: konsistenter Mandanten-/Benutzer-/Arbeitsbereichs-/Angebots-/Versionsbezug, CSRF erhalten, keine Signatur als Ersatz für aktuelle Rechte, keine zusätzlichen Datenzugriffe, Erhalt bestehender Bedienung und rückbaubares Paket. Keine neuen externen Abhängigkeiten, Runtime-URLs, Secrets, MFA- oder Jobänderungen. Protokollierung und Rollback bleiben im geprüften Schreibdienst. Betrieb und Vorfälle gemäß `07-sicherheit-und-notfall.md`; rechtliche Einordnung/Prüfgrenzen aus `angebotsdetail-leistungsgruppen.md` unverändert, keine Konformitätsbehauptung.
