# Mandantenbezogene Zahlungsbedingungen

Stand 10.10.2026: produktiv ausgeliefert, Migration 396 bestätigt und auf ausdrücklichen Nutzerauftrag aktiviert. 724 Wenzel-Zahlungsprofile übernommen; ausgelieferte Kundenansichten und PDF von Angebot 658 geprüft. Der feste Zehn-Tage-Satz dieses Angebots und nach anschließendem Nutzerauftrag auch die allgemeine Vorlage wurden durch die vorhandene Zahlungsvariable ersetzt. Nachweise und Grenzen im Betriebsprotokoll unten.

## Umfang und Bedienung

Die Zahlungsbedingungen derselben globalen Firma werden je Mandant getrennt gepflegt: Netto-Zahlungsziel, Fakturenlauf (einschließlich bestehender Freitexte) und bis zu zehn Skontostufen. BMD-Debitorennummer und andere unverändert globale Kundenfelder gehören nicht zu dieser Umstellung. Abteilungen bleiben global; die schon aktivierte Kontaktpflege ist ein eigenes Paket.

Der Nutzer hat den mandantenfähigen Aufbau beauftragt und die zuvor konkret angefragte Mandantenleiste im Finanzbereich sowie die Kennzeichnung in der Kunden-Detailanzeige mit „weiter“ freigegeben. Vorhandene Felder, Register, Skontostufen, Aktionen und Speicherung über das Kundenformular bleiben erhalten. Verwendet werden `wc-tabs`, `wc-tenant-switcher`, die gemeinsame Toolbar und das bestehende `wc-form-grid`-/`wc-field`-Raster. Ein Mandantenwechsel tauscht nur die Zahlungsfelder aus; andere Kundeneingaben bleiben stehen. Ungespeicherte Zahlungsänderungen können vor dem Wechsel behalten oder verworfen werden. Angezeigt und gespeichert wird nur der ausgewählte Zahlungsmandant, nicht jeder im Browser vorgeladene Mandant.

Kundendetails zeigen den Zahlungsmandanten im Abrechnungsbereich und übernehmen ihn in „Daten bearbeiten“. Die bisherige Anzeige leerer kundenbezogener Werte bleibt erhalten; in Angeboten gelten bei vollständig fehlenden Kundenbedingungen die Standardwerte genau dieses Angebotsmandanten. Skonto ohne Nettofrist bleibt ohne zusätzlich erfundene Nettofrist, ausdrücklich null Tage bleiben null Tage, Tagespreisangebote weiterhin ohne Fakturenlauf. Historische PDFs, Angebote, Preise und Status werden nicht geändert oder neu erzeugt.

## Daten, Berechtigungen und Parallelbetrieb

Migration 396 legt ausschließlich additive Tabellen an: die bereits vorgesehene kanonische `customer_tenant_relations`, `customer_tenant_discount_tiers`, `customer_tenant_audit` sowie Zahlungs-Aktivierungs- und Übernahmezustand. Keine Änderung operativer Fremdschlüssel, keine `customers.tenant_id`-Voraussetzung, keine Übernahme anderer privater Kundenfelder. Die breite lokale Kundenpilot-Migration darf hierfür nicht ausgeführt werden.

`CustomerPaymentRollout` übernimmt nur die bisherigen Wenzel-Zahlungswerte. Wenzel wird über seinen Code bestimmt. Es werden keine Konditionen nach Global Mind oder WeCombi kopiert. Vor Aktivierung ist die Übernahme wiederholbar und aktualisiert zwischenzeitliche Wenzel-Änderungen/neue Kunden; bereits abweichend bearbeitete Zielprofile führen zum Abbruch. Die finale Übernahme und Aktivierung erfolgen in einer Transaktion. Ein erneuter Lauf nach Aktivierung importiert nichts mehr. Die alten Kundenspalten und Skontotabellen werden nicht verändert.

Kundenformularanfragen und Aktivierung teilen einen begrenzten Advisory Lock. Die finale Übernahme sperrt die betroffenen Kundenzeilen nur während ihrer Transaktion, ohne Wartungsmodus oder erzwungene Abmeldung. Die Laufzeit des lokalen Tests ist kein Nachweis produktiver Sperrzeiten. Vor Aktivierung müssen auch Anfragen/Worker aus dem alten Programmstand abgeschlossen sein; `uploadOnSave=false` oder Dateihashes allein beweisen das nicht.

Formulare sind an Benutzer, Kunde, Mandant und Versionshash gebunden. Rechte, Kontoaktivität und Rollen werden beim Schreiben innerhalb der Kundentransaktion erneut geprüft. Aktive globale Sysadmins können alle Mandanten bearbeiten, auch ohne Mitgliedschaft und bei noch geschlossener operativer Mandantenfreigabe. Andere Benutzer benötigen das vorhandene Kundenrecht und eine aktive Mitgliedschaft im freigegebenen Mandanten; Superadmin erhält keinen Mandantengrenzen-Bypass. Die bestehenden Login-, CSRF-, Rollenansicht- und Impersonation-Prüfungen des Kundencontrollers bleiben vorgeschaltet.

Vor Aktivierung geöffnete unsignierte Formulare können nur dem bisherigen Wenzel-Pfad zugeordnet werden und nur solange das Zahlungsprofil noch nicht mandantenbezogen geändert wurde. Veraltete und echt signierte, abgelaufene Zahlungsformulare speichern nichts; ihre Eingaben werden über die vorhandene Formularwiederherstellung zur erneuten Prüfung erhalten. Keine automatische Wiederholung eines konflikthaften Speicherns. Unveränderte Zahlungsbedingungen erhöhen die Zahlungsrevision bei gewöhnlichen Kundenänderungen nicht. Fachliche Datei-Uploads bleiben Teil des bestehenden Kundenformulars; es werden keine operativen Uploads zu Testzwecken ausgelöst.

Die beiden PDF-Auflösungswege lesen den Mandanten des Angebots. Die Aktivierung ist unabhängig von `TENANT_OFFER_READS` und vom gesamten Kunden-/Angebotspiloten; diese Freigaben werden nicht verändert. Vorbereitete, noch nicht übernommene Tabellen dürfen nicht stillschweigend zu einer Ausgabe falscher Standardwerte führen.

## Upload und Aktivierung

1. Nur die **17 Dateien** aus `mandanten-zahlungsbedingungen-upload.json` an ihren vorhandenen relativen Projektpfaden hochladen. Entwicklungs-/Testdateien nicht auf den Webserver laden. Der Nutzer führt den Upload aus. Der separate, noch nicht produktiv geprüfte Kontakt-Anzeigenachtrag enthält weitere fünf Dateien laut `mandanten-kontaktpflege-anzeige-upload.json`.
2. Nach Upload sämtliche Paketdateien und PHP-Syntax auf dem Server prüfen; unveränderte gemeinsame Toolbar-Assets müssen verfügbar sein. Ende alter PHP-Anfragen/Worker belegen, ohne offene Browserformulare oder Benutzersitzungen zu verwerfen. Kein Teilstand aktivieren.
3. Vor Datenübernahme den aktuellen Zustand der bisherigen Zahlungsfelder, Skontostufen, Mandantenstandards und eventuell schon vorhandenen Ziel-/Übernahmetabellen zugriffsgeschützt sichern. Nur dafür erforderliche IDs/Werte, keine vollständigen Kundendatensätze, Zugangsdaten oder Tokens. Die produktive Sicherung vom 10.10.2026 ist im Betriebsprotokoll unten dokumentiert.
4. Mit dem vorhandenen Server-PHP im Projektstamm die begrenzte Vorschau ausführen. Danach nur Migration 396, Übernahme und Aktivierung wie unten. Für Übernahme/Aktivierung eine tatsächlich angemeldete bzw. bestätigte aktive Sysadmin-Benutzer-ID verwenden; keine fest hinterlegte ID, keine Hilfsrechte. Vor Aktivierung Bestandsparität nachlesen.
5. Danach Schema, Aktivierungswert, Wenzel-Parität, getrennte Mandantenprofile und unveränderte alte Daten nachlesen. Ausgelieferte Kundenformulare/Details auf Desktop und Mobil sowie normale Asset-Neuladung prüfen. Das neue Zahlungs-JavaScript trägt einen Inhalts-Hash. Einen ausdrücklich freigegebenen PDF-Prüffall über den bestehenden Weg abnehmen; kein Versand, keine Freigabe oder historische PDF-Neuschreibung allein zur Prüfung.

```sh
php tools/customer-payment-tenancy.php
php tools/customer-payment-tenancy.php --schema
php tools/customer-payment-tenancy.php --prepare --actor=ID
php tools/customer-payment-tenancy.php --activate --actor=ID
php tools/customer-payment-tenancy.php
```

Die Vorschau schreibt keine Migrationen oder Geschäftsdaten. Keine allgemeine Migration mit anderen noch ausstehenden Paketen ausführen. Eine Bereitstellung allein weist diese Schritte nicht nach; die tatsächlich ausgeführten Schritte stehen im folgenden Betriebsprotokoll.

Rückweg: Vor Aktivierung ausgeschaltet lassen und Paketfehler korrigieren. Keine alten Resolver über vorbereitete/teilweise übernommene Tabellen legen. Nach ersten mandantenbezogenen Änderungen weder den Schalter auf globale Altwerte zurücksetzen noch die Datenbank pauschal zurückspielen; die getrennten Profile und Audits erhalten und einen kompatiblen Mandantenstand/Korrekturstand ausliefern. Die unveränderten Altdaten dienen dem Nachweis, nicht einem mandantenübergreifenden Laufzeit-Fallback.

## Entwicklungsprüfungen vom 07.10.2026

- Native, netzwerkfreie MariaDB mit synthetischen Daten: additive Migration wiederholt, Übernahme vor Aktivierung wiederholt, parallele Altwertänderungen und Neuanlagen vor finaler Übernahme, Konflikt bei verändertem Zielprofil, 718 Profile in einer Aktivierung (lokal ca. 0,22 Sekunden), zweite Verbindung am gemeinsamen Lock abgewiesen. Alte Werte unverändert, keine Kopie in andere Mandanten, erneute Aktivierung ohne erneuten Import.
- Live-Berechtigungen: Sysadmin ohne Mitgliedschaft, deaktivierter operativer Mandant, normaler Benutzer, Viewer, Superadmin, gesperrtes Konto und Rollenentzug. Signaturmanipulation, fremder Benutzer/Kunde, unsignierte alte Formulare, veraltete Revision und signierter Ablauf geprüft. Fehler bei Audit/Skonto rollen die Transaktion zurück.
- Tatsächlicher `CustomerFormService`: Bearbeiten und Neuanlage, kundenglobale Daten erhalten, keine globalen Zahlungswrites, Skontovalidierung, überlanger Fakturenlauf, Konflikt-Rollback einschließlich gemeinsamer Kundenänderung, Erhalt anderer Eingaben und Zahlungswerte, Ablauf-Wiederherstellung, keine neue Zahlungsrevision bei unveränderten Konditionen.
- Angebotsauflösung: derselbe Kunde in zwei Angebotsmandanten, je eigene Konditionen/Standards, null/leer/null Tage, Skonto ohne Nettofrist, Freitext-Fakturenlauf, Tagespreis, einfache/doppelte Variablenklammern, ungültiger Angebotsbezug. Bestehende Zahlungs-/PDF-Regressionen einschließlich eingefrorenem PDF-Datenstand bestanden; keine produktive PDF-Erzeugung in dieser Phase.
- Browser: echte Formular-Views mit synthetischen MariaDB-Profilen, Desktop 1440 px und Mobil 390 px. Gesamter Zahlungsbereich und Kunden-Finanzdetail geprüft; lange Mandantennamen, leere/mehre Skontostufen, Feldkanten/-höhen, keine abgeschnittenen Zahlungsfelder, Hinzufügen/Entfernen, Mandantenwechsel/Abbruch, Erhalt anderer Kundeneingaben, Speichern/Wiederladen, Fehleranzeige und neue Asset-URL. Der lokale Browser-Router verwendet synthetische Anmeldung und den echten Zahlungsdienst; der vollständige Kundenspeicherablauf ist separat als Service-Integration geprüft.
- Bestehende Kundenformular-Browserregression: vier Breiten und fünf Zustände einschließlich Tastatur, Deep Links, unabhängiger Formulare, Werte und Berechtigungsdarstellung bestanden. PHP-/JS-Syntax, Design-System-Audit und Kunden-Detail-/Formularstrukturprüfungen bestanden.
- Bekannter unveränderter Alt-Test: `customer_form_new_structure_test.php` erwartet die UID-Eingabe direkt in `form.php`; sie liegt bereits vor diesem Auftrag im Partial `uid-fields.php`. Dieselbe fehlschlagende Erwartung ist im Ausgangsstand belegt. Kein Rückbau der bestehenden Struktur zur Erfüllung dieser veralteten Textsuche.

**Damals offen, am 10.10.2026 nachgeholt:** Nutzerupload-Abgleich, Server-/Worker-Prüfung, Sicherung, Migration 396, Übernahme/Parität, Aktivierung und ausgelieferte Desktop-/Mobil-/Asset-Abnahme. Produktiver PDF-Prüffall ist Angebot 658 / WEL26-00642; WEL26-00406 wurde nicht erneut geöffnet. Keine produktive PDF-Gesamtabnahme aller Angebote behaupten.


## Uploadkontrolle 07.10.2026, 14:14 Uhr

Der lesende Serverabgleich findet noch keinen der 17 Paketpfade mit dem vorbereiteten Inhalt (0/17 Hashübereinstimmungen). Das Zahlungsbedingungen-Paket wartet weiterhin auf den Nutzerupload. Keine Migration, Übernahme oder Aktivierung ausgeführt. Danach sind vollständiger Paketabgleich, Sicherung, Migration 396, aktuelle Wenzel-Übernahme und separate Aktivierung sowie die dokumentierten produktiven Abnahmen erforderlich. Der unabhängige Kontakt-Anzeigenachtrag ist dagegen mit 5/5 Dateien ausgeliefert und hinsichtlich Bildvorschauen und Bereichsleiterbeschriftung auf Desktop/Mobil geprüft; Grenzen siehe Kontaktpflege-Handbuch.


## Betriebsprotokoll 10.10.2026 – Aktivierung und Angebot 658

Auf ausdrücklichen Auftrag „Mandantenzahlungsbedingungen aktivieren“ mit dem bestehenden CLI-Werkzeug ausgeführt. Der aktuell angemeldete aktive Sysadmin wurde anhand des Kontos ermittelt (Akteur 15); keine neuen Rechte oder Mitgliedschaften. Vor Aktivierung: 17/17 Paketdateien entsprechen dem aktuellen Projektstand, PHP-Syntax mit Server-PHP 8.5.11 bestanden. Drei gemeinsame Kundendateien enthalten inzwischen weitere Änderungen gegenüber dem ursprünglichen Manifest vom 07.10.; der damalige Stand wurde nicht zurückgespielt. Laufende PHP-Worker waren neuer als die ausgelieferten Dateien; kein Neustart, keine Abmeldung oder Wartungssperre.

- Begrenzte Sicherung außerhalb des Webroots: `/var/www/vhosts/weconnect.wenzel-logistics.com/private/payment-activation-20261010/before.json`, Verzeichnis 0700, Datei 0600; SHA-256 `716ff5a153f9b694498bc49a4d8b69cf54559a878679dff8ad96cd0c03e09b71`.
- Migration 396 idempotent bestätigt/journalisiert; keine breite Migration. Bestehender Prepare-/Activate-Ablauf mit Live-Sysadmin-Prüfung und Transaktion.
- Aktiviert am **10.10.2026 16:20:14.739355 Europe/Vienna**, `enabled=1`, Akteur 15. 724 Wenzel-Profile; keine Quell-Skontostufen vorhanden. Alle 724 Profile und Übernahmehashes stimmen mit den Altwerten überein; alte Zahlungsdaten und Mandantenstandards unverändert. Keine Zahlungsprofile in andere Mandanten kopiert.
- Erneute isolierte Prüfungen: native MariaDB mit synthetischen Daten (718 Profile), Kundenformular-Integration und Angebotsauflösung bestanden. Die lokale Testdatenbank wurde danach gestoppt. Keine produktiven Kunden-Speichertests.
- Produktive Kunden-Detail-/Bearbeitungsansicht: gemeinsames `wc-tabs`-/Mandantenleisten-/Formularraster auf Desktop und schmaler Mobilansicht geprüft; zweispaltige Zahlungsfelder auf Desktop, einspaltig mobil. Mandantenwechsel ohne Speichern geprüft. Nach normalem Laden ausgeliefertes Asset: `customer-payment-terms.js?v=585e39ee072fd1e9`. Bestehende zusätzliche Rücksprungaktion in der Kundendetail-Aktionsfläche unverändert; kein zusätzlicher Seitenumbau.

### Freigegebene Korrektur im Entwurf 658

Das PDF löste nach Aktivierung „netto 14 Tage“ und „Fakturenlauf: alle 7 Tage“ aus den Wenzel-Standards auf. In Baustein 9036 stand zusätzlich die feste Zehn-Tage-Frist. Nach ausdrücklichem „Ja, Widerspruch bereinigen“ wurde am **10.10.2026 16:33:41** ausschließlich in diesem Angebotsbaustein die Phrase `Die Rechnung ist innerhalb von 10 Tagen fällig` durch `{customer.payment_terms}` ersetzt. Bestehender EditorJS-Listenaufbau, Listenicon, Schrift und PDF-Stile bleiben erhalten. Resultat: **„Zahlungsziel: netto 14 Tage“**.

Sicherung von Angebot, seinen 27 Bausteinen und der zugehörigen Vorlage: `terms-before.json` im selben geschützten Sicherungsverzeichnis; SHA-256 `a8d53423a77c265f5ad32a2ad0530a1b633620766085b5013582c08cd36ef2a3`. Vorheriger Inhaltshash `01e3346891cb547cc9fd80406237d2a66c9adf6c84258dacb7b2561ce5376af2`, nachher `807cda67d0a305d4491bd02e4c5d2b25dcc2fad8310bcbeb3a43fd6569f9727a`.

Der Angebotseditor wurde nach Ablehnung durch die automatische Sicherheitsprüfung nicht aufgerufen: Sein GET kann zusätzlich die Einleitung automatisch umstellen. Stattdessen erfolgte die ausdrücklich genehmigte einzelne Inhaltskorrektur über eine begrenzte Wartungstransaktion mit Live-Sysadmin-Prüfung, gesperrtem unverändertem Entwurf (`draft`, `not_requested`), exaktem Sicherungs-/Hashvergleich und Pflichtaudit. Ein erster Versuch wurde wegen fehlender EditorJS-Textverarbeitung im Audit vollständig zurückgerollt; anschließend wurde die vorhandene gemeinsame Hilfsfunktion geladen. Keine Laufzeitdatei oder Route geändert. Erfolgreicher Auditnachweis: `change_logs.id=3320182`, geändertes Fachfeld `content`; `audit_logs.id=3069816`, Akteur 15.

Das anschließend neu erzeugte produktive PDF wurde visuell geprüft: weiterhin zehn Seiten; Seite 10 zeigt oben „Zahlungsziel: netto 14 Tage“ und unten dieselbe Nettofrist sowie den unveränderten Fakturenlauf, ohne sichtbaren Überlauf. Keine Freigabe, kein Versand und keine Archiv-Neuschreibung ausgelöst. Nachprüfung: Angebotszeile einschließlich Status vollständig unverändert; übrige 26 Bausteininhalte und Vorlage unverändert. Beim bestehenden PDF-Aufruf wurde zusätzlich allein `updated_at` von Baustein 9031 aktualisiert; keine weitere fachliche Änderung festgestellt. Dieser Zeitstempel wurde nicht zurückgesetzt.

### Grenzen und verbleibender gesonderter Umfang

- Der zunächst getrennt offene Vorlagenpunkt wurde nach anschließendem Nutzerauftrag „weiter“ am selben Tag erledigt; siehe Nachtrag unten. Andere bestehende Angebote bleiben außerhalb einer Bestandsmigration.
- Die übrigen `PDF prepare`-/`PDF WriteHTML`-/`PDF Output`-Warnzeilen sind das weiter eingeschaltete Diagnoseprotokoll. Es wurde nicht abgeschaltet. Der Shell-Zugriff auf Apache-Logs war wegen Dateirechten nicht möglich; deshalb keine lückenlose Aussage über neue Serverlogeinträge. Die erfolgreiche produktive Zahlungsauflösung ist im PDF nachgewiesen.
- Für Aktivierung und diese Inhaltskorrektur ist kein weiterer Laufzeit-Upload erforderlich. Nur dieses Handbuch, das Statusmanifest und der Changelog wurden im Projektordner fortgeschrieben. Historische Manifestdaten bleiben nachvollziehbar erhalten.


## Nachtrag 10.10.2026, 17:32 Uhr – allgemeine Vorlage korrigiert

Nach dem ausdrücklichen Folgeauftrag „weiter“ wurde auch die allgemeine Bausteinvorlage **ID 4 / `terms.conditions`** umgestellt. Ausschließlich die Phrase `Die Rechnung ist innerhalb von 10 Tagen fällig` wurde durch `{customer.payment_terms}` ersetzt; sonstiger Text, EditorJS-Struktur, Formatierung, Bausteinzuordnung und Einstellungen unverändert. Neues Fachfeld ist allein `default_content`; Änderungsmetadaten wurden regulär aktualisiert.

Vorherige Verwendungsprüfung: 168 Instanzen dieser Vorlage, keine mit leerem Inhalt. 160 enthalten noch den alten festen Satz, eine die bereits korrigierte Variable, sieben andere Texte. Der tatsächlich ausgelieferte `OfferBlockInstanceService` kopiert den Vorlageninhalt bei Neuanlage; `OfferBlockTemplateService` übernimmt ihn bei ausdrücklich ausgelöstem Neuladen. Beide Dienste sowie Datenaufbereitung und Zahlungsresolver wurden auf Hashgleichheit mit dem untersuchten Quellstand geprüft. Bestehende Inhalte sind gespeicherte Angebotstexte und werden durch diese Vorlagenkorrektur nicht überschrieben. Neue Angebote durch Kopieren alter Angebote können daher weiterhin deren alte Texte übernehmen; keine automatische Bestandsbereinigung beauftragt.

Die vorhandene geschützte Sicherung `terms-before.json` enthält den unveränderten Vorlagen-Vorherstand. Zusätzlicher Vorher-Nachweis aller 168 vollständigen Instanzzeilen als Hashes: `library-instances-before.json` im selben geschützten Verzeichnis, SHA-256 `01870b07f6a51aaf2d7b3b5e4367cbebbf44a029af7a67b639e4a6ff84a6206f`. Kein Aufruf des breit wirkenden Katalog-Speicherwegs, der zusätzlich Strukturzuordnungen bestehender Angebote synchronisieren würde. Begrenzte Wartungstransaktion mit aktiver Sysadmin-Prüfung, Vorlagenzeilensperre, exaktem Sicherungsvergleich und Pflichtaudit; bei Abweichung Rollback.

Produktiv gespeichert **10.10.2026 17:32:24 Europe/Vienna**, Akteur 15. Vorlageninhalt vorher SHA-256 `3129c378e7dc5aab41913b4470712f16150cae959f986db6dfecb019110f6b9c`, nachher `badbe5ab8a77e8e435d0552a29214c552938bd59e922cacc194ce289a099d53b`. Nachweise: `change_logs.id=3320411`, geändertes Fachfeld `default_content`; `audit_logs.id=3069817`.

Unabhängige schreibgeschützte Nachprüfung: alle 168 Instanzzeilen vollständig unverändert, sonstige Vorlagenfelder unverändert, Audit vorhanden. Der echte Zahlungsresolver löst den gespeicherten Vorlagentext im Angebotskontext 658 zu **„Zahlungsziel: netto 14 Tage“** auf. Dabei wurde eine bestehende Schema-Ensure-Anfrage des Resolvers von der READ-ONLY-Transaktion abgewiesen und als Warnung protokolliert; die Auflösung selbst war erfolgreich, keine Schemaänderung ausgeführt. Dies ist keine erneute Warnung über deaktivierte Mandantenzahlungsbedingungen.

Verwendetes Darstellungsmuster bleibt die vorhandene EditorJS-Liste mit gemeinsamem PDF-Listenicon und bestehenden PDF-Styles. Die identische dynamische Zahlungszeile war zuvor im produktiven PDF 658 visuell geprüft. Für den Vorlagennachtrag wurde kein neues operatives Testangebot angelegt und keine erneute vollständige Desktop-/Mobil-/PDF-Neuanlageabnahme behauptet; geprüft sind gespeicherter Produktivstand, Bestandsunverändertheit und echte Auflösung. Keine Laufzeitdatei, Migration oder zusätzliche Aktivierung; kein weiterer Upload erforderlich.
