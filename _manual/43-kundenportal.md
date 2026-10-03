# Kundenportal ohne Anmeldung

Stand: 02.10.2026. Nutzerentscheidung: sichere Kundenlinks ohne Kundenkonto. Lokal umgesetzt und geprüft; Bereitstellung im Projektordner für den Nutzerupload. Kein Serverupload und keine produktive Abnahme.

## Umfang und Zugriff

- `/portal`: öffentliche Einstiegsseite ohne Vorgangs- oder Kundenliste.
- `/portal/tender?link=…#token=…`: neuer Kundenlink zu genau einem freigegebenen Ausschreibungspaket.
- `/portal/tender/access`: vorhandene Tokenprüfung per POST mit CSRF-Prüfung.
- `/portal/tender/download?link=…`: unveränderte freigegebene ZIP-Datei nach erneuter Zugriffs- und Integritätsprüfung.
- `/tender/package`, `/tender/package-access` und `/tender/package-download` bleiben als kompatible Zugänge erhalten. Neue Seiten wechseln die sichtbare Adresse ohne zusätzlichen Seitenaufruf zu `/portal/tender`; bereits versendete Links und Versandnachweise werden nicht umgeschrieben.

Der rohe Schlüssel wird nach Öffnen aus der Adresszeile entfernt. Ausschließlich sein Hash und die bereits bestehende 30-Minuten-Frist liegen in der Serversitzung. Ein normales Neuladen prüft diese Freigabe erneut gegen den aktuellen Datensatz; es verlängert die Frist nicht. Nach Sitzungsablauf kann der vollständige ursprüngliche Kundenlink erneut geöffnet werden, solange der Link selbst gültig ist. Kopieren der bereinigten Adresszeile ersetzt nicht den ursprünglichen Kundenlink. Es werden keine Schlüssel im Local-/Session-Storage abgelegt.

Falsche ausdrücklich übermittelte Tokens fallen nicht auf vorhandene Sitzungsrechte zurück. Mandant, Domain, Betriebsfreigabe, Paket-/Freigabebindung, Ablauf und Widerruf bleiben wirksam; der ZIP-Download prüft weiterhin die Inhaltsintegrität. Bei jedem erfolgreichen Neuladen entsteht ein Seitenaufrufnachweis, kein Downloadnachweis. Eine Datenbankmigration, neue Benutzerkonten oder neue Betriebsfreigaben sind nicht erforderlich. Bestehende Angebote und andere öffentliche Fachabläufe werden durch dieses Paket nicht umgestellt.

## Gestaltung und gemeinsames Muster

Start-, Download- und Fehlerseite verwenden gemeinsam `app/Views/portal/start.php` und `end.php`, die zentralen `wc-card`-/`wc-button`-Komponenten und `public/assets/design-system/wc-customer-portal.css`. Der dunkle öffentliche Markenkopf orientiert sich am vorhandenen Angebots-Kundenbereich. Logo, Logo-Höhe, Schrift, Markenfarben und Fußzeile kommen aus vorhandenen zentralen Quellen. Website und Impressum erscheinen nur mit hinterlegtem gültigem HTTP(S)-Ziel.

Die öffentliche Domain bestimmt das Branding, nicht eine möglicherweise gleichzeitig bestehende Mitarbeitersitzung. Globale Wenzel-Logo-/Fußzeilenwerte gelten nur für die eindeutig zugeordnete aktive Wenzel-Domain. Andere oder mehrdeutige Domains erhalten keine Wenzel-Assets und keine fremde Fußzeile. Dieses Paket richtet keine weiteren Mandantenportale ein. Die fachlichen Paketdaten werden immer erst nach ihrer eigenen Linkprüfung ausgegeben.

Überschrift, Begleittext, Downloadbeschriftung und Hinweis verwenden weiter die separat beauftragte Downloadvorlage (`42-ausschreibungs-downloadvorlage.md`). Deren Service ist als Laufzeitabhängigkeit im Uploadumfang enthalten. Die Einstellungsmasken dieses separaten Pakets sind dadurch nicht automatisch mit hochgeladen. Bestehende Textvorlagenänderungen im Projekt wurden erhalten.

CSS und JavaScript sind mit Inhalts-Hashes versioniert. Auch ungültige Links und direkte abgewiesene Downloads erhalten den gemeinsamen Markenkopf und die Fußzeile. Bei einem vorübergehenden Netzwerkfehler zeigt die Seite eine erneute Versuchsmöglichkeit als verständlichen Hinweis.

## Upload und Rückweg

Verbindlicher Umfang: `kundenportal-upload.json`, **13 Laufzeitdateien in Übertragungsreihenfolge**. Davon sind zwölf Portaländerungen und eine bereits vorbereitete Vorlagenabhängigkeit. Alle liegen an ihren vorgesehenen relativen Pfaden im normalen Projektordner. Tests und Handbuch sind separat aufgeführt und keine öffentlich benötigten Laufzeitdateien.

Vor Upload die bestehenden betroffenen Serverdateien sichern und mit zwischenzeitlichen Änderungen abgleichen. Der aktuelle lesende FTPS-Abgleich konnte trotz erfolgreicher Anmeldung und gültig geprüftem Serverzertifikat nicht abgeschlossen werden: beide passiven Datenkanalvarianten liefen in ein Zeitlimit. Es wurde kein unverschlüsselter Rückfall verwendet und nichts auf dem Server geschrieben. Der lokale Ausgangsstand wurde vor der Übernahme gegen parallele Änderungen geprüft.

Abhängigkeiten, gemeinsame Views, Stylesheet und neuer Portalcontroller zuerst übertragen; dann die Routen, Fachservice, bestehender Controller, Downloadview und JavaScript in der Manifestreihenfolge. Dateien vollständig/atomar ersetzen. Die neuen Pfade müssen erreichbar sein, bevor neue Links erzeugt oder Antworten mit den neuen Downloadzielen ausgegeben werden. Kein Wartungsmodus, keine erzwungene Abmeldung, keine Änderung an `.env`, Cronjobs oder Datenbank nötig.

Die überlappenden Dateien aus `downloadvorlage-upload.json` und `ausschreibungsversand-widerruf-upload.json` müssen in ihrer jetzigen gemeinsamen Fassung übertragen werden. Deren ältere Hashstände sind für diese Dateien durch das Portalmanifest überholt. Keine frühere Fassung darüberkopieren; parallele Änderungen sind in der aktuellen Fassung enthalten.

Rückweg ohne Datenbank-Restore: die bisherigen Fachdateien aus der gesicherten Vorfassung wiederherstellen. Die neuen Portalrouten, der Portalcontroller, der Präsentationsservice und die gemeinsamen Portalviews/-assets bleiben zunächst vorhanden, damit seit der Bereitstellung erzeugte `/portal/tender`-Links weiter auf den bestehenden Kundenlinkcontroller zeigen. `/portal/tender/access` und `/portal/tender/download` bleiben als Aliase erhalten. Ein vollständiges Entfernen der Portalrouten ist erst möglich, wenn keine noch gültigen Links auf diese Pfade angewiesen sind. Historische Links, Pakete, Vorlagenwerte und Versandnachweise nicht löschen oder ändern.

## Prüfstand und offene Abnahme

Lokal erfolgreich:

- Gesamte synthetische MariaDB-Ausschreibungsregression einschließlich Anlage, Rechte/Sysadmin, Freigabe, Versand-Simulation, Paketintegrität, Widerruf und Wiederholungen.
- Zusätzliche Controllerprüfung: frischer Browser ohne Token, gültiger Token, Neuladen, feste Sitzungsfrist, fremde Ressource/Domain, falscher expliziter Token, Ablauf, Widerruf, Betriebsabschaltung, gebrandeter Downloadfehler und identische ZIP-Bytes.
- HTTP-Prüfung mit tatsächlichem Router und CSRF-Prüfung auf isoliertem Testserver: alte/neue Pfade, Headers, fehlendes CSRF, Sitzungsfortsetzung, Download, abgelaufene/widerrufene/unbekannte Links.
- PHP-/JavaScript-Regressionen für Branding, HTML-/CSS-Escaping, Vorlagen, Assetversionen und Kompatibilität; PHP-/JS-Syntax, Routenregression und Klassenimporte.
- Design-System-Audit der Portalviews und des neuen Stylesheets bestanden. Grafikcheck: unverändert 467 Bestandssignale, keine neuen Signale.
- Browser: 1440 px Desktop, 390 px und 320 px Mobil; Startseite, gültiges Paket, abgelaufener/widerrufener Link, alter URL-Pfad, normales Neuladen, sehr langer Paketname, vollständige Seite, Logo, Footer, Fokus und geladene Hash-URLs. Kein horizontaler Überlauf; Download-Tippfläche 44 px. Tatsächlich ausgeliefertes öffentliches Logo als Referenz verwendet. Keine operativen Datensätze oder Nachrichten als Test verändert.

Offen:

1. Serverdateivergleich/Sicherung vor Nutzerupload abschließen.
2. Nach Nutzerupload `/portal` und eine ungültige Downloadseite auf dem Zielsystem mit normalem Neuladen sowie Desktop/Mobil prüfen; Logo, Fußzeile und Hash-Assets kontrollieren.
3. Einen konkret autorisierten synthetischen Kundenlink im Zielsystem öffnen, neu laden und herunterladen; nach Widerruf Ablehnung prüfen. Keine operativen Kundenlinks allein zu Testzwecken widerrufen oder versenden.

Bis dahin: lokal geprüft und im Projektordner bereitgestellt; nicht hochgeladen, nicht produktiv abgenommen.
