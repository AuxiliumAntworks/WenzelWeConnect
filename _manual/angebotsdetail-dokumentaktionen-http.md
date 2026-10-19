# Dokumentaktionen: Controller und Formularaufruf isoliert geprüft

Stand 16.10.2026: drei PHP-Laufzeitdateien lokal geprüft und im normalen Projektordner zum Nutzerupload bereitgestellt. Kein Agenten-Upload, keine Migration, keine echten Nachrichten, keine Aktivierung oder produktive Abnahme. Der neue Controller ist bewusst noch nicht in `app/Http/routes.php` registriert. Die vorhandenen Produktionsrouten und der Wenzel-Controller bleiben unverändert.

## Abgegrenzter Anschluss

`TenantOfferCustomerDocumentActionController` verbindet die vollständige bestehende Dokumentansicht mit der vorbereiteten Seitenmomentaufnahme und fünf Aktionen: Prüfanforderung, interne Freigabe, Ablehnung, öffentliche Freigabe und Widerruf. `TenantOfferCustomerDocumentSubmission` wählt die signierte Aktion, übernimmt den bereits bestätigten Editor-/Klartextadapter und ruft die vorhandenen transaktionalen Dienste auf. Keine neue Statuslogik, Datenbankabfrage oder Formularverarbeitung im Frontcontroller beziehungsweise Übergangs-Handler.

Der Controller prüft den lokalen Betriebsmodus, Anmeldung einschließlich aktueller MFA-/Geräteprüfung, eigene Rollenansicht und CSRF. Der aktuelle Akteur kommt ausschließlich aus der Sitzung. POST bezieht Mandant, Angebot, Dokument und Arbeitsbereich aus dem verifizierten Formular; der aktuelle Arbeitsmandant muss noch übereinstimmen. Ein Wechsel weg und zurück macht alte Formulare ungültig. Die eigentlichen Dienste prüfen die aktuellen Objekt-/Aktionsrechte und Dokumentversion beim Schreiben erneut. Erfolgreiche Aufträge verwenden einen 303-Rücksprung mit festem internem Ziel und konkretem Mandanten-/Angebots-/Dokumentbezug. Antworten sind nicht cachebar; unerwartete Fehler liefern weder SQL noch Inhalte oder Zugangsdaten.

Die beiden Entscheidungsschaltflächen behalten ein gemeinsames Kommentarfeld. Unsichtbare, je Aktion getrennte Kontext-/Signaturfelder funktionieren ohne zusätzliche JavaScript-Logik. Vertauschte Signaturen, ein anderer Akteur, eine andere Aktion oder widersprüchliche flache/verschachtelte Bindungen werden abgewiesen. Der bestehende Angebots-E-Mail-Editor und seine Variablenauswahl bleiben erhalten; gespeichert wird weiterhin Klartext.

Die vom Nutzer bereits bestätigten einzelnen Dokumentrechte steuern die fünf vorbereiteten Aktionen auch in der Anzeige. Freigeben und Ablehnen können getrennt verfügbar sein. Der primäre Freigabelink verlangt ebenfalls das Freigaberecht. Ein aktiver globaler Sysadmin sieht die vorhandenen Entscheidungsschaltflächen auch ohne eigene Prüferzeile und kann entsprechend der bestätigten Ausnahme unmittelbar entscheiden. Keine Zustimmung anderer Prüfer wird fingiert. Ohne neue Mandanten-Seitendaten bleibt die bisherige View unverändert.

Prüfstart und Benachrichtigungsplan werden weiterhin gemeinsam gespeichert. Der lokale HTTP-Test führt keinen echten Transport aus; der dauerhafte Hinweis zeigt deshalb korrekt ausstehende Nachrichten. Fehler nach gespeichertem Prüfstart bleiben vom Erfolg der Speicherung getrennt. Bestätigte/ungeklärte Versuche werden nicht automatisch wiederholt. Der Widerruf erhält den Token, deaktiviert aber den Abruf; die Wiederholung einer älteren Freigabe öffnet ihn nicht erneut.

## Prüfnachweise

Unter `_docs/pruefnachweise/angebots-dokumentaktionen-http/`:

- 79 neue HTTP-/MariaDB-Prüfungen mit echtem `Auth`, `Router`, `Csrf`, Controller, View und transaktionalen Diensten: alle fünf Aktionen, beide Freigaberegeln, normale Prüfer, globale Sysadmin-Ausnahme, Konto-/Rollen-/Geräteentzug, fehlende MFA, Rollenansicht/Impersonation, aktuelle Einzelrechte, Mandantengrenzen, Arbeitsbereichswechsel, manipulierte Signaturen, veraltete Fassung, doppelte Aufträge, Klartextspeicherung, ungültige Editorinhalte, Betriebsmodusschalter und atomarer Planungsfehler.
- 128 bestehende native Benachrichtigungsprüfungen laufen im selben isolierten Testgerüst vor den HTTP-Fällen. Nur markierte lokale MariaDB, eigener zufälliger Datenbankname, synthetische Konten und lokale Sitzungen. Testdatenbank und HTTP-Server werden anschließend entfernt/beendet; die gemeinsam genutzte lokale MariaDB bleibt bestehen.
- 18 neue Browserfälle bei 1440/390 px mit vollständigen, tatsächlich vom Controller erzeugten HTML-Ausgaben: alle sechs Dokumentzustände, sämtliche sichtbaren Feldwerte, Feldgeometrien, Links und Kopf verglichen; globale Sysadmin-Entscheidung ohne Zuordnung; beide Entscheidungsschaltflächen mit befülltem Editor tatsächlich bedient und übertragene Formulardaten geprüft. Sechs vollständige Vorher-/Nachher-/Sysadmin-Bilder plus zwei Detailausschnitte. Historie und 100 synthetische Downloadnachweise bleiben vollständig erhalten.
- 30 bestehende Desktop-/Mobilfälle der Versandrückmeldung bestanden: bisherige Ansicht ohne Mandantendaten, acht Versandzustände, permanenter Hinweis nach Neuladen, kein wiederholter Erfolgstoast. Insgesamt 48 Browserfälle.
- Neun PHP-Syntaxprüfungen, strenge gezielte Designprüfung und Grafikrichtlinienprüfung der betroffenen View vorher/nachher bestanden. Gemeinsame Muster: bestehender Seitenkopf mit `page_back_action()`, `Ui`-Schaltflächen/Alert/Toast und bestehender Angebotseditor. Keine Änderung an CSS, JavaScript, PDF oder Asset-Versionierung.
- Zwölf Referenzen vor Beginn und 22 bestehende Referenzen abschließend ausschließlich lesend projektgleich; zwei neue Klassenpfade waren noch nicht auf dem Server vorhanden. Die sieben verwendeten Anzeige-/Editorassets entsprechen dem getesteten Stand. Vor Übernahme parallele Projektänderungen verglichen und erhalten.

Zwei erste HTTP-Läufe erwarteten eine 403/404-Antwort, obwohl die echte vorgeschaltete Anmeldung bei Rollenentzug beziehungsweise Produktionsmodus auf dem synthetischen Host schon zur Anmeldung umleitete. Die Tests berücksichtigen nun beide sicheren Abweisungsstufen und prüfen ausbleibende Datenänderungen. Ein erster visueller Vergleich enthielt zufällig erzeugte Editor-DOM-Kennungen; der endgültige Vergleich prüft sichtbaren Inhalt, Formularwerte, Ziele, Geometrie und Kopf-Pixel. Keine Runtime-Sicherheitsprüfung zur Anpassung an Tests abgeschwächt.

Die Sitzungsanlage und äußere Browserhülle sind synthetisch; gemeinsame Kopfkomponente und Assets sind echt. Die Test-Routenzuordnung steht ausschließlich im geschützten lokalen Testserver. Das ist ein HTTP-Nachweis des vorbereiteten Controllers, keine Abnahme der ausgelieferten Produktionsrouten. Reale Zustellung und authentifizierte Zielsystemabnahme stehen aus. Die bereits dokumentierte mobile Prüfertabellen-Überbreite bleibt unverändert; kein beiläufiger Layoutumbau.

## Upload und Rückweg

Drei Dateien in dieser Reihenfolge, SHA-256 im Begleitmanifest `angebotsdetail-dokumentaktionen-http-upload.json`:

1. `app/Tenancy/TenantOfferCustomerDocumentSubmission.php`
2. `app/Http/Controller/TenantOfferCustomerDocumentActionController.php`
3. `app/Views/documents/show.php`

Voraussetzungen sind die vorherigen Dokumentpakete, zuletzt `angebotsdetail-dokumentpruefungsrueckmeldung.md`, einschließlich der bestehenden Dienste, Rechte, Klartextadapter und Migration 454. Die bereits erforderlichen Mailkonfiguration-/Vorlagenbindungen 373/380 werden hier weder eingerichtet noch aktiviert. Keine neue Migration, keine Rechtevergabe, kein neuer Job oder externer Runtime-Endpunkt.

Nur diese drei Dateien übertragen; keinen pauschalen Ordnerupload. Der Nutzer startet den Upload. Vor einem späteren Upload Serverstand erneut vergleichen und die ersetzte View sichern. Tests, lokale Router und synthetische HTML-Prüfnachweise sind keine Laufzeit-Uploaddateien. Die unregistrierten neuen Klassen bleiben inaktiv. Vor Routenanschluss genügt als Rückweg die vorherige View; vorhandene Editor-/Klartextadapter und Versandbelege erhalten, kein Datenbankrestore. Nach einem späteren Routenanschluss muss dessen Rückweg zusätzlich offene Formulare und inzwischen entstandene Ereignisse berücksichtigen.

Reproduktion: `tests/tenant_offer_customer_document_http_mariadb_test.php` in isolierter Arbeitskopie mit markierter lokaler Test-MariaDB ausführen. `DOCUMENT_HTTP_OUT` bestimmt das Verzeichnis für synthetische HTML-Ausgaben; `DOCUMENT_HTTP_BASELINE` zeigt auf die vor Änderung gesicherte Dokument-View. Danach `tests/customer_document_action_http_browser_test.cjs` mit demselben `DOCUMENT_HTTP_OUT`, `DOCUMENT_HTTP_BROWSER_OUT` und lokal verfügbarem Playwright/Chrome ausführen. Kein Produktionsbootstrap und keine produktiven Testdatensätze.

## Noch vor der Routenfreischaltung erforderlich

Der bestehende gemeinsame Dokumentbereich enthält zusätzlich Bearbeiten/Wiederherstellen, Upload, internen/externen Versand, Download/PDF und öffentliche Links. Diese Wege werden nicht durch einen teilfertigen Controller ersetzt. Unfertige Schreibaktionen werden vom neuen Controller ausdrücklich abgewiesen; kein Rückfall in den ungebundenen Wenzel-Handler. Die alte Produktionsseite behält währenddessen ihren bisherigen vollständigen Ablauf.

Vor Registrierung sind sämtliche Dokumentwege, Links, eigenen Rechte und Formulare zusammenhängend anzubinden. Insbesondere verlangt die neue GET-Vorbereitung einen expliziten Mandanten-/Angebotsbezug; bestehende Benachrichtigungslinks mit ausschließlich Dokument-ID benötigen noch einen geprüften kompatiblen Auflösungsweg. Öffentlicher Abruf und Datei-/PDF-Integrität, administrative Versandklärung, offene alte Formulare und vollständige Zielsystemabnahme bleiben offen. `TenantOfferRouteBoundary` schützt Pfade unter `/system/offers`; daraus darf keine pauschale Sperre der bestehenden `/system/documents`-Routen abgeleitet werden. Der vollständige Dokumentbereich darf erst nach seiner eigenen abgesicherten Einbindung in einen aktivierten Mandantenbetrieb übernommen werden. Dieses Paket ändert keine Routen- oder Betriebsfreigabe.

Im betroffenen NIS2-Umfang: reale Authentifizierungs-/Geräteprüfung, Mandantentrennung, aktuelle Rechte, signierte Formulare, CSRF, Versionskonflikte, atomare bestehende Auditwege, sichere Fehlerausgabe und wiederholbare Aufträge geprüft. Keine neue rechtliche Einstufung oder Konformitätsbehauptung; offizieller Quellenstand 16.10.2026 im Freigabe-/Widerrufspaket. Zuständigkeiten, Vorfall-/Meldeprozesse und Sicherung/Wiederherstellung weiterhin gemäß `07-sicherheit-und-notfall.md` und Benachrichtigungspaket.
