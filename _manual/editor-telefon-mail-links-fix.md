# Telefon- und E-Mail-Links nach Clear-Line-Verarbeitung

Stand 06.10.2026: lokal geprüft; eine Laufzeitdatei für Nutzerupload bereitgestellt. Kein Upload und keine produktive Abnahme der Korrektur.

## Ursache und Korrektur

Im geöffneten produktiven Editor waren `tel:{user.mobile}` und `mailto:{user.email}` korrekt eingetragen, in der Vorschau fehlten beide Links. Die vier beteiligten Serverdateien entsprachen dem lokalen Stand. Der Fehler wurde mit synthetischen Daten reproduziert: Wird eine leere `.cl`-Zeile entfernt, serialisiert DOMDocument auch benachbarte Linkziele als `tel:%7Buser.mobile%7D` bzw. `mailto:%7Buser.email%7D`. Diese Ziele wurden bislang nicht aufgelöst; die nachfolgende HTML-Bereinigung entfernte die Links.

`EditorLinkService::templateTarget()` erkennt jetzt auch die kodierten vollständigen Variablen hinter `tel:` und `mailto:`. Die bestehenden Prüfungen der aufgelösten Ziele bleiben wirksam. Literal kodierte URL-Bestandteile werden nicht pauschal dekodiert. Festnetz/Mobil, `.cl`, Tabellenstruktur und bestehende Textlinkdarstellung bleiben erhalten. Vorlagen müssen nicht neu eingegeben werden.

## Prüfung

- Neue Regressionen für den gemeldeten Fall schlugen vor der Korrektur sowohl im Renderer als auch im echten Vorschaucontroller fehl und bestehen danach.
- HTML, Editor.js-Absatz/Liste, leeres Festnetz bzw. leere Mobilnummer, benachbarter E-Mail-Link, einzelne/doppelte Klammern, kodierte Ziele, ungültige/leere Werte und Erhalt vorhandener URL-Kodierungen geprüft.
- Vorschau und Versandrenderer liefern dieselbe Signatur; vorhandene Prüfungen für Mandanten, Sysadmin, Rollenentzug, gesperrte Benutzer, Formularbindung/CSRF und rein lesende Vorschauerzeugung bestehen.
- Acht PHP-Testsuiten und Syntaxprüfung bestanden. Bestehende Mail-, Angebots-, Signatur-, Logo-, Clear-Line- und HTML-Sicherheitsregressionen eingeschlossen.
- Tatsächliche Maileinstellungs-View mit synthetischen Daten lokal im Browser geprüft: normale Seitenausgabe und „Aktualisieren“, Desktop 1280 px und Mobil 390 px. Beide Linkziele vorhanden und korrekt; leere Festnetzzeile entfernt. Bestehende Editor-/Vorschaukomponenten und Gestaltung verwendet, keine CSS-/JS-/View-Laufzeitänderungen. Keine externen Telefon-/Mailprogramme gestartet und kein Versand ausgelöst.
- Design-System-Audit erfolgreich. Grafikcheck erfolgreich mit 468 bestehenden Risikohinweisen in unveränderten Dateien; keine neue Oberflächengestaltung. Unbeteiligte Formularbereiche nicht erneut fachlich abgenommen.

## Upload und Rückweg

Nur **`app/Services/EditorLinkService.php`** aus dem normalen Projektordner hochladen. Hash und Serverreferenz stehen in `editor-telefon-mail-links-fix-upload.json`. Keine Migration, keine Aktivierung, keine Assetänderung. Nach Upload normal neu laden und Vorschau aktualisieren. Die vollständigen früheren Linkfunktionen sind bereits Voraussetzung; die vier betroffenen Serverdateien wurden hier identisch lesend bestätigt.

Vor Upload die einzelne Serverdatei sichern. Rückweg: ausschließlich diese Dateiversion wiederherstellen; Vorlagen/Daten unverändert lassen. Bei Rücknahme tritt der ursprüngliche Fehler bei leeren `.cl`-Zeilen wieder auf.

## Offene Abnahme

Nutzerupload und Kontrolle der korrigierten Vorschau im Zielsystem nach normalem Neuladen stehen aus. Keine produktive Mail versendet. Tests und Dokumentation sind Nachweise und müssen nicht hochgeladen werden.
