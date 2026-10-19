# Dokumentprüfung: Formularbindung und dauerhafte Versandrückmeldung

Stand 16.10.2026: lokal geprüft und als abgegrenztes Paket im normalen Projektordner zum Nutzerupload bereitgestellt. Fünf PHP-Laufzeitdateien; keine neue Migration oder Assetänderung. Kein Agenten-Upload, keine Nachricht, Aktivierung oder produktive Abnahme. Der vollständige Mandanten-HTTP-Anschluss ist weiterhin offen.

## Verhalten und bestätigter Umfang

Der Nutzer hat ausdrücklich zugestimmt: „Ja, dauerhaften Hinweis ergänzen“. Ausschließlich auf der Dokumentdetailseite unter dem vorhandenen Seitenkopf erscheint bei ausstehenden, fehlgeschlagenen, übersprungenen oder ungeklärten Prüferbenachrichtigungen ein dauerhafter Hinweis mit Versandzahlen und Klärungsbedarf. Gemeinsames Muster ist `Ui::alert`, entsprechend `_docs/grafik-und-designregeln.md`, Abschnitt „Status, Badges und Hinweise“. Die ursprüngliche Rückfrage bezeichnete diesen Abschnitt verkürzt als „Meldungen“; der genaue Abschnitt wurde vor Umsetzung benannt. Aktionen, Felder, Beschriftungen, Editor, Navigation und Kopf-Rücksprung über `page_back_action()` bleiben erhalten.

`TenantCustomerDocumentReviewReceipt` liest ausschließlich die letzte mandantenbezogene Prüfanforderung und die zugehörigen gespeicherten Versandbelege. Er prüft aktuelle Konto-, Angebots- und Dokumentleserechte, einschließlich der gemeinsamen globalen Sysadmin-Regel. Dokument, Angebot, Mandant und Ereignis müssen zusammenpassen. Die vollständige Dokumentseite liest den Nachweis in derselben Momentaufnahme wie Dokumentdaten, Rechte und Formularversion. Ein paralleler Abschluss kann deshalb keinen gemischten Anzeigestand erzeugen. Das Lesen repariert oder versendet nichts.

Die Anzeige zählt alle geplanten Empfänger, auch diejenigen, die nach einem vorangegangenen Versandfehler noch nicht bearbeitet wurden. `sending` und `uncertain` bleiben klärungsbedürftig; fehlende/unvollständige Pläne und unbekannte Zustände werden niemals als vollständiger Erfolg angezeigt. Historische Prüfungen ohne Mandantenversandplan erhalten keinen erfundenen Nachweis. Die Oberfläche bekommt nur Zahlen und bekannte Grundkategorien, keine gespeicherten Mailinhalte, Empfängeradressen oder rohen Fehlermeldungen. `sent` bezeichnet die bestätigte Transportübergabe, nicht Zustellung oder Lesen.

`TenantOfferCustomerDocumentReview` verbindet die vorhandene signierte Formularprüfung mit atomarem Prüfstart und anschließender Benachrichtigung. Das bestehende Anforderungsformular übernimmt die vorbereiteten Kontext-/Signaturfelder unsichtbar. Vor dem Commit auftretende Fehler verhindern den Prüfstart. Nach dem Commit auftretende Versandfehler werden als Unterbrechung zurückgegeben; die erfolgreiche Speicherung wird nicht als verlorene Prüfanforderung ausgegeben. Wiederholungen verwenden das ursprüngliche Ereignis und versenden bestätigte oder ungeklärte Versuche nicht erneut. Bestehende Empfänger-, Freigabe-, Versions- und Rechteprüfungen bleiben wirksam.

Vollständiger Erfolg verwendet den vorhandenen Toast nur beim entsprechenden Aktionsrücksprung. Bei normalem Lesen erscheint keine wiederholte Erfolgsmeldung. Problemzustände bleiben beim Neuladen als Alert sichtbar. Der bestehende Wenzel-Controller liefert die neue Seitenvorbereitung noch nicht aus und ruft den neuen Koordinator noch nicht auf; seine Darstellung und Aktionen bleiben unverändert. Die lokale Verbindung von echtem Formular, Dienst, Datenbank und abgefangenem Transport ist kein echter HTTP-/Anmeldungs-/CSRF-Nachweis.

## Prüfungen und Grenzen

Nachweise: `_docs/pruefnachweise/angebots-dokumentpruefungsrueckmeldung/`.

- 101 neue native MariaDB-Prüfungen, einschließlich tatsächlich gerenderter versteckter Formularfelder, Signaturmanipulationen, Arbeitsbereich/Akteur, Replay, atomarem Planungsfehler, Fehler nach Commit, Teilversand, fehlendem Schema/Plan, Mandantengrenzen, aktuellen Rechten, Sysadmin/Kontosperre/Rollenentzug und konkurrierenden Verbindungen.
- 383 bestehende native Fälle: Benachrichtigung 128, Seitenmomentaufnahme 123, Prüfanforderung 132. Zusammen 484 native Prüfungen; zusätzlich 40 Formularprüfungen. Nur synthetische lokale Daten, abgefangener Mailtransport, keine echten Nachrichten.
- 30 Browserfälle in Chrome bei 1440/390 px: sechs bisherige Dokumentzustände ohne neue Daten, acht Versandzustände, Neuladen und ausbleibender wiederholter Erfolgstoast. Vollständige bestehende Formulare, Texte und Links verglichen; keine zusätzliche Seitenüberbreite. Acht vollständige Vorher-/Nachher-Bilder; Hinweis, Teilversand, Erfolg, fehlender Nachweis und gesamte betroffene Seite visuell betrachtet. Alert vollständig innerhalb der jeweiligen Ansichtsbreite, unter dem Kopf und vor den Aktionen.
- Kopfgeometrie und Gestaltung unverändert, innerer Kopfbereich pixelgleich; Rücksprungziel erhalten. Ein erster strenger PNG-Vergleich erkannte zehn minimal abweichende Randpixel an den transparenten Rundungen durch die geänderte Seitenhöhe/Hintergrundmischung. Anschließend Geometrie, Gestaltung und Pixelinhalt ohne die äußeren sechs Randpixel getrennt geprüft. Keine Laufzeit- oder Layoutänderung zur Anpassung an den Test vorgenommen.
- Neun PHP-Syntaxprüfungen, gezielter strenger Design-Scanner und Grafikrichtlinienprüfung der betroffenen View-Klassen bestanden. Keine CSS-/JavaScript-Änderung, daher keine neue Asset-Version. Sieben verwendete Anzeige-/Editorassets zusätzlich lesend mit dem Server verglichen.
- Neun Serverreferenzen vor Beginn sowie 16 bestehende Referenzen abschließend projektgleich; drei neue Zielpfade nicht vorhanden. Gemeinsame Abhängigkeiten entsprechen dem getesteten Stand. Zwischenzeitliche/parallele Projektänderungen bei Übernahme erhalten.

Die lokale Browserhülle verwendet den tatsächlichen gemeinsamen Kopf, `Ui`, Assets und die vollständige View, aber eine synthetische äußere Navigation und Benutzerberechtigung. Authentifizierte Zielsystemabnahme steht aus. Die bereits im Editorpaket dokumentierte mobile Prüfertabelle schneidet historische Spalten ab und verursacht bestehende Überbreite; unverändert, keine pauschale Layoutkorrektur beauftragt. Neue Warnfläche und Toast bleiben innerhalb der mobilen Ansichtsbreite. Keine Behauptung einer vollständig abgenommenen Dokumentseite.

Reproduktion nur in isolierter Arbeitskopie mit markierter lokaler Test-MariaDB gemäß bestehendem Testgerüst: `tests/tenant_offer_customer_document_feedback_mariadb_test.php` ausführen und `DOCUMENT_REVIEW_FEEDBACK_FIXTURES` auf eine JSON-Datei unter `/private/tmp/` setzen. Anschließend `tests/customer_document_feedback_browser_test.cjs` mit derselben Fixture-Variable, `DOCUMENT_REVIEW_FEEDBACK_OUT` als Ausgabeverzeichnis und `DOCUMENT_REVIEW_FEEDBACK_BASELINE` als Pfad der zuvor gesicherten bisherigen Dokument-View ausführen. Playwright über das vorhandene lokale `NODE_PATH` bereitstellen; der Test verwendet lokalen Chrome und fängt alle Browserabrufe ab. Die Baseline vor einer Dateiübernahme sichern; nicht den neuen Stand gegen sich selbst vergleichen.

## Konkreter Upload

Fünf Dateien in dieser Reihenfolge; SHA-256 im Begleitmanifest `angebotsdetail-dokumentpruefungsrueckmeldung-upload.json`:

1. `app/Tenancy/TenantCustomerDocumentReviewReceipt.php`
2. `app/Tenancy/TenantOfferCustomerDocumentReview.php`
3. `app/Views/CustomerDocumentReviewFeedback.php`
4. `app/Tenancy/TenantOfferCustomerDocumentPage.php`
5. `app/Views/documents/show.php`

Voraussetzung ist das vorherige Paket `angebotsdetail-dokumentprueferbenachrichtigung.md`, einschließlich Migration 454 und bestehender mandantenbezogener Mailkonfiguration/Vorlagenbindungen 373/380. Dieses Paket führt keine Migration aus, vergibt keine Rechte und aktiviert keine Konfiguration, Route oder Nachricht. Keine neuen externen Runtime-URLs. Tests und Prüfnachweise sind Entwicklungsunterlagen, keine zusätzlichen Laufzeit-Uploaddateien.

Der Nutzer startet den Upload. Nur diese fünf Dateien übertragen, keinen pauschalen Ordnerupload. Vor späterer Übertragung den Serverstand erneut vergleichen und ersetzte Dateien sichern. Die Bereitstellung im Projektordner bedeutet weder erfolgten Upload noch Aktivierung oder produktive Abnahme.

Vor einem späteren HTTP-Anschluss können View und Seitenvorbereitung auf den gesicherten vorherigen Stand zurückgenommen werden. Neue Klassen können liegen bleiben. Den bereits vorhandenen Klartextadapter/Editoranschluss und alle Versandbelege erhalten; kein DROP, Zurücksetzen auf `pending` oder Datenbankrestore. Nach späterer Aktivierung muss der Rückweg zusätzlich offene signierte Formulare und inzwischen entstandene Prüf-/Versandereignisse berücksichtigen.

## Offener Abschluss und Betrieb

Die gesamte Mandanten-Dokumentroute bleibt gesperrt. Noch erforderlich: vollständiger Controller-/HTTP-Anschluss mit Anmeldung, eigener Rollenansicht, CSRF und aktuellem Arbeitsbereich; übrige Statusformulare; Bearbeiten/Wiederherstellen; interner und externer Versand; öffentlicher Datei-/PDF-Abruf mit Integritätsnachweis; zusammenhängende Desktop-/Mobil- und produktive Abnahme. Die neue Warnung ist vorbereitet, aber im bestehenden Produktivweg noch nicht sichtbar.

Bei unklarem Versand prüft die zuständige Administration Ereignis, dauerhafte Versandbelege und Transportprotokoll. Kein automatisches Wiederholen oder pauschales Freigeben unklarer Versuche. Eine kontrollierte administrative Klärungsaktion ist noch offen. Das Anzeigen einer Warnung ersetzt diesen Prozess nicht. Speicherung des Prüfstarts und tatsächlicher Versand bleiben getrennte Sachverhalte.

Im betroffenen NIS2-Umfang geprüft: aktueller Zugriffsschutz, Mandantentrennung, Inhalts-/Versionsbindung, atomare Protokollierung aus den vorhandenen Diensten, sichere Fehlerrückgabe und Erhaltung der Versandnachweise. Keine neue rechtliche Einstufung; offizieller Quellenstand 16.10.2026 im Freigabe-/Widerrufspaket. Zuständigkeiten, Sicherung/Wiederherstellung und Vorfall-/Meldeprozesse gemäß `07-sicherheit-und-notfall.md` und vorherigem Benachrichtigungspaket; keine Konformitätsbehauptung durch Code allein.
