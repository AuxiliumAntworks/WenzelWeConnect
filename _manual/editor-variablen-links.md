# Variablen im Editor verlinken

Stand 06.10.2026: lokal geprüft und im normalen Projektordner bereitgestellt. Nutzerupload und produktive Zielsystemabnahme stehen noch aus.

Nachtrag 06.10.2026: Korrektur für Telefon-/E-Mail-Links neben leeren `.cl`-Zeilen vorbereitet. Einzeldatei-Upload und Prüfstatus: [Telefon-/Mail-Linkkorrektur](editor-telefon-mail-links-fix.md).

## Bedienung

Im bestehenden Editor den sichtbaren Variablentext markieren, das Kettensymbol wählen und das Linkziel eintragen:

| Sichtbarer Text | Linkziel |
| --- | --- |
| `{company.website}` | `{company.url}` |
| `{user.mobile}` | `tel:{user.mobile}` |
| `{user.phone}` | `tel:{user.phone}` |

Mit „Einfügen“/Enter bestätigen und die Vorlage speichern. Keine zusätzliche Vorlagenmigration notwendig. Die vorhandenen Linkdialoge, Editoren, Auswahl und Bedienabläufe bleiben bestehen. `{company.website}`/`{company.url}` sind als gleichbedeutende Aliase zu den bereits bestimmten Website-/URL-Signaturwerten auch in persönlichen Signaturen und Newsletter-Signaturen verfügbar; keine neue Firmen-/Mandantenauswahl.

Linktext und Ziel werden getrennt aufgelöst. Die sichtbare Telefonnummer behält ihre Formatierung, das Telefonziel erhält die wählbare Form (z. B. `tel:+4366412345`). Leere, unbekannte oder unzulässige variable Ziele erhalten keinen anklickbaren Link; der Text bleibt erhalten. `.cl` entfernt weiterhin vorher die ganze betreffende Textzeile. Unterstützte Ziele: HTTP(S), `tel:` und `mailto:`. Eventattribute und aktive URL-Schemata bleiben ausgeschlossen. Unicode-Pfade, Umlaute und URL-Parameter bleiben erhalten.

## Bestätigte Darstellung

Nutzerentscheid vom 06.10.2026: Website- und Telefonangaben in Signaturen bleiben **normale anklickbare Textlinks**. Dies ist die ausdrücklich bestätigte Ausnahme zur allgemeinen Button-Vorgabe aus `AGENTS.md`, Abschnitt „Globale Linkdarstellung in E-Mails“. Begründung: vorhandene Signaturdarstellung als Textangaben beibehalten und die gewünschten Variablen direkt verlinken. Andere Mail-Buttons und unbeteiligte Layouts bleiben unverändert; die allgemeine Richtlinie wurde nicht geändert.

## Technischer Umfang und Nachweise

- Zentraler `EditorLinkService` löst Attribute separat auf, korrigiert das vom Blockeditor vorangestellte `http://` vor einem vollständigen Variablenziel und validiert aufgelöste URLs. Werte werden für HTML-Attribute maskiert.
- Editor.js-Ausgabe erhält erlaubte Links in Absätzen, Überschriften und Listen; bisherige Formatierungsbereinigung bleibt erhalten. Der bestehende Inline-Linkdialog wird weiterverwendet, keine Vendor-Datei geändert.
- Mail-/Angebotsauflösung, persönliche Signatur sowie Newsletter-Speicherung, Ausgabe und Vorschau angeschlossen. Unabhängige parallele Änderungen bleiben erhalten.
- Vorhandene gemeinsame Variablenauswahl weiterverwendet. `editor-variables.js` und `newsletters.js` werden bereits vom Layout bzw. den Newsletteransichten über Inhalts-Hashes geladen.
- Regressionen: PHP-/JavaScript-Syntax, safe HTML/Editor-Listen, Katalog, Mail-/Signaturdienste, Live-Signaturvorschau, Logo-Breiten, Angebotstexte/PDF-Kontaktvariablen, Ausschreibungen/Firmenwerte, `.cl` und kanonische Newsletter-Telefonvariablen.
- Browser: native Editor.js-/Jodit-Linkdialoge bei 1280/390 Pixeln, beide gewünschten Beispiele, Speichern/erneutes Laden und PHP-Ausgabe. Persönliche Signatur und Newsletter in den tatsächlichen View-Dateien mit synthetischen Daten geprüft. Dialog- und Vorschau-Screenshots visuell geprüft.
- Design-System-Audit bestanden; Grafikprüfung ohne neue Warnungen. Keine realen Nachrichten, keine Änderungen an operativen Angeboten/Benutzern und keine Datenmigration.

## Übergabe und Rückweg

Alle neun bestehenden Laufzeitdateien wurden unmittelbar vor der Bereitstellung lesend mit dem Server verglichen und entsprechen der verwendeten Ausgangsbasis. Eine neue Serviceklasse kommt hinzu.

Die **10 Laufzeitdateien** stehen an ihren vorgesehenen relativen Pfaden im Projektordner. Laufzeitdateien und Hashes stehen in `editor-variablen-links-upload.json`. Das Paket zusammenhängend hochladen, einschließlich der neuen Serviceklasse. Tests/Dokumentation bleiben als Nachweise im Projektordner; keine Migration oder neue Betriebsfreigabe erforderlich. Normales Neuladen muss die neuen Asset-URLs liefern.

Vor Upload die betroffenen Serverdateien sichern. Bei Rücknahme nur dieses zusammengehörige Dateipaket wiederherstellen, parallel entstandene Änderungen erhalten und keine Datenbank zurückspielen. Neu gespeicherte variable Links können unter dem alten Renderer wieder verloren gehen; gespeicherte Vorlagen bleiben erhalten.

## Offene Abnahme

- Nutzerupload und Prüfung des ausgelieferten Stands bei normalem Neuladen (Desktop/Mobil).
- Tatsächliche Mailausgabe gegebenenfalls an einem ausdrücklich autorisierten Testfall abnehmen; es wurde kein produktiver Versand ausgelöst.
- Die bisherigen mobilen Bestandsabweichungen auf der Seite der zentralen Signatureinstellungen sind nicht Gegenstand dieses Auftrags und bleiben unverändert.
