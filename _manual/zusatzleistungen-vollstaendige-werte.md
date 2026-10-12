# Zusatzleistungen: vollständige Werte in Baustein und PDF

Stand 08.10.2026: isoliert implementiert und lokal geprüft; sechs Laufzeitdateien im Projektordner zum Nutzerupload bereitgestellt. Kein Agentenupload, keine produktive Datenänderung. Nutzerentscheidung: bestehende Angebotswerte erhalten; keine Angleichung gespeicherter Angebote an aktuelle Katalogpreise oder Texte.

## Umfang

- Die bisher versteckt mitgeführten Angaben „Zusätzlich verweist auf“ und „Zusätzlicher Preistext“ sind im Angebotsbaustein sichtbar und bearbeitbar. Die vollständige Katalogübernahme füllt beide Felder. Bestehende Verweise bleiben auch bei inzwischen fehlendem Katalogeintrag erhalten.
- Verweis und zusätzlicher Preistext werden gemeinsam ausgegeben, auch bei Anfragepreis oder leerem Aufpreis. Identischer Hinweis wird nicht doppelt ausgegeben. Prozent-Mindestwerte erscheinen auch in der JavaScript-Akkordeonübersicht; der Hilfetext benennt beide prozentualen Parameter.
- Alle vier Werte jeder Staffelzeile werden auch im bisherigen mPDF-Ausgabeweg ausgegeben. Lange Staffeln nutzen das vorhandene Dreispaltenmuster in umbrechbaren Gruppen. Der SimplePdf-Text erhält ebenfalls sämtliche Staffelzeilen und die Laufzeit. Der Mandanten-PDF-Weg verwendet weiterhin ausschließlich seine erfassten Leistungsreferenzen.
- Titel, Beschreibung, Preise, Einheiten, Länder, Filter, Reihenfolge, angebotsspezifische Kopien, Rechte und Speicherweg bleiben erhalten. Keine Migration oder automatische Ergänzung alter Angebote. Globale Verwaltungsangaben wie Aktivstatus und Katalogsortierung werden nicht zu Kunden-PDF-Inhalten.

## Gemeinsame Gestaltung

Bestehendes `wc-accordion` und Kopf-Rücksprung über `page_back_action()` erhalten. Die beiden ergänzten Felder verwenden `wc-form-grid`/`wc-field`: Desktop zwei Spalten mit gleichen Oberkanten und 44 px Eingabehöhe; mobil eine Spalte. Keine CSS-Änderung. Die vorhandene Inhalts-Hash-Versionierung bindet das aktualisierte JavaScript ein. Bestehende Beschreibungs-/Staffel-Textarea-Felder werden in diesem Paket nicht auf einen anderen Editor umgestellt.

## Prüfungen

- Zwölf produktive Referenzdateien vor Umsetzung und unmittelbar vor Bereitstellung ausschließlich lesend per SFTP mit strikter Hostschlüsselprüfung verglichen; identisch mit dem lokalen Ausgangsstand. Zentrale Leistungsdefinition und Angebot 658 / Zusatzleistungsbaustein 9023 lesend im Browser aufgenommen.
- Isolierte Kopie `/private/tmp/weconnect-service-complete-20261008`, eigene Composer-Dateien und synthetische SQLite-Daten. Neuer Regressionstest scheitert gegen die gelesene Ausgangsfassung am versteckten Verweis und besteht mit der Korrektur.
- Vollständiger Formular-POST und SQLite-Speichern/Wiederladen: Titel, Beschreibung, Laufzeit, Preisparameter, Aufpreis, Mindestbetrag, Verweis, Preistext, Staffel, Länder und Frachtartzuordnung bleiben zusammen. Katalogübernahme, Bestandskopien, Sortierung, B2C-Aviso, Preisparameter, Kopf-Rücksprung, weitere Laufzeiten und Seitenumbrüche mit bestehenden Regressionen geprüft.
- Legacy-mPDF, Mandanten-mPDF und SimplePdf mit je 70 Staffelzeilen: sämtliche Texte bis zur letzten Zeile geprüft; sechs PNG-Seiten vollständig visuell kontrolliert, ohne Abschneiden oder Überlagerung. Unveränderte PHP-8.5-Deprecation in `SimplePdf::text()` protokolliert.
- Lokaler Browser: Desktop und 390 × 844 px, lange Namen, leere/befüllte neue Felder, Übernahme, Wechsel/Entfernen des Verweises, zusätzlicher Preistext, Anfragepreis, Prozentminimum, Hinzufügen/Entfernen, Speichern/Wiederladen. Neue Feldpaare geometrisch verglichen, vorhandene Kopf-Rücksprungposition mobil und Desktop kontrolliert. JavaScript nach normalem Neuladen mit neuem Inhalts-Hash angekommen.
- PHP-/JavaScript-Syntax und Design-System-Audit bestanden. Keine produktiven Schreib-, Versand-, Freigabe- oder Statuswechseltests. Keine physische Touchgeräteprüfung.

## Übergabe, Upload und Rückweg

Die sechs Laufzeitdateien aus `zusatzleistungen-vollstaendige-werte-upload.json` gehören zusammen und liegen an ihren regulären Projektpfaden. Der Nutzer startet den Upload selbst; die Paketliste ersetzt nicht die allgemeine Upload-Changed-Files-Liste. Keine `.env`, privaten Nachweise, Testdaten oder Vorschauseiten hochladen. Keine Migration und kein Aktivierungsschalter erforderlich.

Vor Upload Serverfassungen sichern und zwischenzeitliche Änderungen abgleichen. Rückweg: zusammengehörige Laufzeitfassungen wiederherstellen bzw. diesen abgegrenzten Diff zurücknehmen, ohne parallele Änderungen zu verlieren. Bereits gespeicherte Angebotswerte bleiben kompatibel; kein Datenbankrestore.

Offen: Nutzerupload und Prüfung des tatsächlich ausgelieferten Stands auf Desktop/Mobil einschließlich geladenem Asset-Hash und neu erzeugtem PDF. Historische/archivierte PDFs werden nicht neu geschrieben. Abschlusskriterium: beide Zusatzfelder im Zielsystem, unveränderte gespeicherte Werte und vollständige PDF-Ausgabe nach normalem Neuladen bestätigt.
