# Optionaler News-Link – 13.10.2026

## Umfang und Status

Optionales Feld „Link (optional)“ in der bestehenden News-Erfassung. Vollständige HTTP-/HTTPS-Adresse, maximal 2048 Zeichen. Gespeicherte Links erscheinen als „Link öffnen“ im News-Modal (Dashboard und News-Liste) sowie auf der Detailseite. Öffnung in einem neuen Tab; `noopener noreferrer` trennt das Ursprungsfenster. Leeres Feld entfernt den Link. Bestehende News ohne Link zeigen keine zusätzliche Aktion. Titelkarte, Texteditor, Bilder, Autor, Status, Sichtbarkeit und Rücksprünge bleiben erhalten.

Isoliert implementiert und lokal geprüft; Paket im normalen Projektordner zum Nutzerupload bereitgestellt. Kein Upload, keine produktive Migration oder Abnahme durch den Agenten.

## Upload und Migration

Nur die acht Laufzeit-/Migrationsdateien aus `news-link-upload.json` übertragen, keine pauschale Projektsynchronisierung. Fünf vorhandene News-Dateien wurden vor Umsetzung und unmittelbar vor Bereitstellung lesend per SFTP mit dem Ausgangsstand verglichen. Parallele Änderungen im Projekt bleiben erhalten.

1. Bisherige Zieldateien sichern; reguläre Datenbanksicherung sicherstellen.
2. Nur `_database/migrations/414_system_news_link.sql` ausführen (News-Grundschema 407 muss vorhanden sein). Die Migration ergänzt `system_news.link_url` additiv und wiederholbar mit `ALGORITHM=INSTANT`, maximal fünf Sekunden Metadatensperrwartezeit. Keine Bestandsdatenumschreibung. Bei nicht unterstütztem INSTANT oder Sperrzeitüberschreitung abbrechen und Ursache prüfen, keine automatische Tabellenkopie als Ersatz. Dauer lokal unter fünf Sekunden; produktive Sperrlast wurde nicht simuliert.
3. `app/Services/NewsLinkService.php` und `app/Views/news/link.php` zuerst hochladen, anschließend `NewsService.php`, `NewsController.php`, `card.php`, `show.php` und zuletzt `form.php`. So trifft kein neues Formular auf einen alten Speicherweg. Bereits offene alte Formulare ohne Linkfeld erhalten einen gespeicherten Link; bestehende Versionskonflikte bleiben wirksam.
4. Normal neu laden. Keine CSS-/JavaScript-Änderung oder zusätzliche Asset-Version erforderlich; bestehende Inhalts-Hashes bleiben erhalten. Bei eingeschalteter PHP-OPcache-Verzögerung den üblichen Cache-Aktualisierungsweg verwenden.
5. Zielsystem mit konkret autorisierter Test-News abnehmen: Erfassen, speichern, erneut laden, Link im Modal/Detail öffnen und entfernen; Desktop/Mobil. Keine operativen News als Wegwerftest verändern.

Rückweg: zuerst vorheriges Formular und vorherige Views, danach vorherigen Controller/Service wiederherstellen. Additive Spalte und gespeicherte Links behalten; keine Datenbank zurückspielen. Neue Klasse/Teilansicht dürfen unreferenziert verbleiben. Betrieb überwacht Speicherfehler und vorhandene News-Ereignisse; verdächtige Linkänderungen nach dem bestehenden Vorfallprozess in `07-sicherheit-und-notfall.md` behandeln. Links dürfen keine Zugangsdaten oder Secrets enthalten.

## Prüfungen und Gestaltung

Gemeinsame Muster: `wc-form-grid`, `wc-field`, `uk-input`, `wc-actions`, `wc-button--secondary`, bestehendes UIkit-Modal. Rücksprung über `page_back_action()` vor/nach der Änderung auf Desktop/Mobil geprüft. Bestehende Reihenfolge der Felder bleibt erhalten; Linkfeld am Ende der Meldungsdaten in einer normalen Rasterspalte. Keine eigenen Styles.

- `tests/news_link_test.php`: leeres Feld, HTTP(S), lange/ungültige/aktive URLs, Zugangsdaten, nicht skalare Eingaben, sichere Ausgabe und neuer Tab.
- `tests/news_link_mariadb_test.php`: echte Speicherung, Wiederladen, Ändern/Entfernen, alte Formulare, Versionskonflikt, veränderter Replay, globale Sysadmins ohne Grants, normale Benutzer, gesperrte Konten/Rollenentzug, Mandantengrenzen und atomarer Rollback bei Auditfehler; normale PDO und produktive AuditedPDO. Wiederholte additive Migration erhält Bestandsdaten.
- Bestehende `news_mariadb_test.php` mit beiden PDO-Varianten, `news_content_test.php`, `news_structure_test.php` und HTTP-Regression bestanden. HTTP-Regression gegen isolierte Vorschau auf Port 8157 statt 8146; CSRF, signierter Kontext, Validierung und Rechte geprüft.
- `tests/news_link_browser_test.cjs`: Chrome 1440 × 900 und 390 × 900, vollständige Formulare leer/befüllt, lange Titel/URLs, Fehlermeldung mit erhaltenen Eingaben, fluchtende Feldpaare, Speichern/Neuladen/Entfernen. Tatsächliche Taböffnung aus Dashboard, Liste und Detail gegen abgefangenes synthetisches Linkziel; `window.opener === null`. Keine fremde Website abgerufen.
- Bestehender Bild-/gemischter HTML-Paste samt Upload/Speichern/Wiederladen sowie Bildmodal mit Tastatur, Escape, Fokusbegrenzung und Rückkehr auf Desktop/Mobil geprüft.
- PHP-Syntax der sieben Laufzeitdateien bestanden. Grafikcheck: 468 bestehende allgemeine Hinweise, keine Treffer in geänderten News-Views.
- Vorher-/Nachher-Screenshots unter `_docs/pruefnachweise/news-link/` visuell betrachtet. Vorschaugrenze: der bestehende synthetische Router liefert das Navbar-Logo nicht aus; dieser unveränderte Fixturefehler ist kein Nachweis über das produktive Logo. Vollständige Produktionsnavigation, Browser außerhalb Chrome und produktiv ausgelieferte Darstellung nicht abgenommen.

Lokale Wiederholung: isolierte News-MariaDB mit `tools/local-test/news-mariadb.sh start`, `php tests/support/news_link_preview_setup.php`, dann `php -S 127.0.0.1:8157 tests/support/news_preview_router.php`; Browserprüfung benötigt Playwright und Chrome. Fixture und Preview-Marker ausschließlich lokal verwenden, nicht hochladen.

## Sicherheitsumfang / NIS2

HTTP(S)-Allowlist, Längen-/Strukturprüfung, HTML-Escaping und erneute Prüfung gespeicherter Werte vor Anzeige. Kein serverseitiger Abruf, keine neue Integration, Abhängigkeit, externe Runtime-URL oder Secret-Konfiguration. Bestehende Login-/Geräte-/MFA-Regeln, Live-Sysadminprüfung innerhalb der Transaktion, Mandantensichtbarkeit, CSRF, Formularsignatur und atomare Ereignisprotokollierung bleiben bestehen. Der Link ist Bestandteil des Replay-Digests. Fachliche Ereignismetadaten enthalten weiterhin keinen vollständigen News-Inhalt; bestehende allgemeine Auditregeln bleiben wirksam. Sicherung/Wiederherstellung und Vorfallverantwortung bleiben beim Betreiber.

Offizielle Grundlagen am 13.10.2026 geprüft: [NIS2, Artikel 20/21/23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), [österreichisches NISG 2026, insbesondere §§ 24–28 und 51](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065). Kundmachung am [23.12.2025](https://www.ris.bka.gv.at/eli/bgbl/I/2025/94); aus § 51 ergibt sich für die dort genannten Kernbestimmungen der 01.10.2026. Übergangsregelungen und konkrete Einstufung sind betreiberbezogen zu beurteilen. Keine rechtliche Betroffenheits- oder Konformitätsbehauptung; diese kleine Erweiterung ändert keine organisatorische Einstufung oder Meldeprozesse.

## Offener Abschluss

Nach Nutzerupload: Migration bestätigen, tatsächlich ausgelieferte Erfassung/Linkanzeige bei normalem Neuladen prüfen und den autorisierten Speicher-/Lesefall auf dem Zielsystem abnehmen. Bis dahin Status „lokal geprüft und bereitgestellt“, nicht „produktiv abgenommen“.
