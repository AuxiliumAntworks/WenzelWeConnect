# Mailkopf-Logoauswahl und getrennte Markenmedien

Stand: 06.10.2026. Teilpaket des Auftrags „sämtliche Dateiablagen mandantengetrennt“.

## Verhalten

Unter `/system/settings/mail` ergänzt „Hochgeladenes Logo für den Mailkopf“ das vorhandene URL-Feld. Auswahl: PNG/JPEG aus den drei Logovarianten des gewählten Mandantendesigns. Quelle, Logo-Höhe, vorhandene URL-Eingabe, Mailvorschau und restliche Formularanordnung bleiben erhalten. Das Dropdown nutzt `uk-select` innerhalb der bestehenden Feldgruppe; kein neues CSS. Lange Namen erhalten einen vollständigen Tooltip. JavaScript-URL mit Inhalts-Hash.

Eine Auswahl wird beim normalen Speichern atomar mit der Mailkonfiguration übernommen. Der Server prüft den aktuellen Mandanten, die Live-Berechtigung, Profilrevisionen und die aktuelle Logoauswahl erneut. Eine zwischenzeitlich ersetzte, noch nicht veröffentlichte Datei wird abgewiesen. Ein erfolgreicher Speichervorgang hinterlegt die PNG-/JPEG-Datei separat in `tenant_mail_header_logos`, Schlüssel `(scope_id, sha256)`. `/asset/mail-header-logo?tenant=…&v=…` liefert ausschließlich solche ausdrücklich gewählten Dateistände. Private Logos, PDFs und andere Designdateien sind darüber nicht abrufbar. Bereits verwendete Bilder bleiben für versendete Nachrichten bestehen.

Markenmedien werden nach Migration 386 und expliziter Übernahme in `tenant_brand_media` mit `(scope_id, sha256)` getrennt gespeichert. Auch identische Dateien behalten mandanteneigene Metadaten. Lesen, Upload, autorisiertes Kopieren, Wiederherstellen, Designvorschau, WeMail und Mail-Signaturlogo verwenden den jeweiligen Kontext. Bestehende Altdateien und Historien bleiben erhalten; Übergangslesen setzt eine passende vorhandene Profil-/Historienreferenz voraus.

## Altbestand ausschließlich Wenzel

Nutzerentscheidung 06.10.2026: bisher gemeinsame Bestandsdateien gehören ausschließlich Wenzel. Das Übernahmewerkzeug ermittelt Wenzel aus `tenant_design_parameter_import`, nicht aus einer fest codierten ID. Vorhandene Medien des Grundwertprofils werden nach Wenzel kopiert; das aktuelle Grundwertprofil erhält dafür leere Medienwerte. Wenzels eigene Medienwerte werden nicht überschrieben. Profilrevisionen und Historieneinträge dokumentieren die Änderung; offene alte Designformulare erhalten den bestehenden Versionskonflikt statt Daten zu überschreiben. Historische Einträge und bereits veröffentlichte Mailbilder bleiben unverändert. Ein Abschlussmarker verhindert eine erneute Umdeutung bei Wiederholung. Später ausdrücklich neu angelegte Grundwertdateien behalten den vorhandenen Vererbungsablauf.

Nachtrag 09.11.2026: Die Logoauswahl ist auch ohne Übernahmemarker aktiv. Sie bietet dann aber nur Logos aus dem eigenen Profil an, keine geerbten Grundwert-Logos. Die Übernahme wird derzeit nicht ausgeführt, siehe [mailkopf-logovorschlag.md](mailkopf-logovorschlag.md). Die neue getrennte Schreibablage wird erst nach dieser expliziten Übernahme aktiv. Migration oder Teilupload allein ändern keine laufenden Uploadziele. Farben, Texte und sonstige Grundwerte werden nicht geändert. Diese Regel ist für Markenmedien umgesetzt; Kundenlogos/Kontaktbilder und weitere Ablagen außerhalb der Designprofile benötigen die im Projektauftrag geführten Folgepakete.

## Upload und Aktivierung

Der Nutzer lädt ausschließlich die im Manifest `mailkopf-logoauswahl-upload.json` mit `upload=true` markierten Dateien hoch. Das Paket liegt an den regulären Projektpfaden. Der Agent führte keinen Upload aus. Der zwischenzeitliche Nutzerupload wurde mit 19/19 identischen Serverdateien lesend bestätigt; Migration 386 ist vorhanden.

1. Aktuelle Datei-/Datenbanksicherung; zwischenzeitliche Änderungen mit dem Manifest abgleichen. Die parallel ausgelieferte Signaturvorschau ist in `mail.php` und `routes.php` erhalten.
2. Migration `386_tenant_brand_media.sql` über den bestehenden Migrationsweg ausführen. Sie legt nur neue Tabellen an; Wiederholung ist möglich. Voraussetzungen sind die bestehenden Migrationen 380/381 und das aktivierte Mandantendesign. Keine globale Sperre oder Abmeldung.
3. Die Laufzeitdateien vollständig hochladen. Vorhandene Formulare funktionieren weiter; die neue Auswahl bleibt ohne Übernahmemarker aus.
4. Lesende Vorschau: `php tools/backfill-tenant-brand-media.php --actor=<aktive-Sysadmin-ID>`. Ausgabe enthält Zahlen und Status, keine Geheimnisse.
5. Nach geprüftem Vorschauergebnis übernehmen: `php tools/backfill-tenant-brand-media.php --actor=<aktive-Sysadmin-ID> --apply`. Die bereits beauftragte Zuordnung wird einmal protokolliert. Anschließend werden eigene aktuelle und historische Medienreferenzen in kurzen Transaktionen je Profil kopiert. Wiederholung ist fortsetzbar und überschreibt keine Dateien. Bei fehlendem Wenzel-Import bleibt die Auswahl aus.
6. Normal neu laden; `mail-header-logo-picker.js?v=<Inhaltshash>` und initialisierte Auswahl auf Desktop/Mobil kontrollieren. Tatsächliche Wenzel-/weitere Mandantenauswahl lesen, keine operativen Versandtests. Produktive Speicherprüfung nur mit konkret autorisiertem Testfall.

Rückweg nach neuen Uploads/Übernahme: keine alten Runtime-Dateien zurückspielen, die nur die globale Ablage kennen, und kein Datenbank-Restore. Neue Dateistände/Profile/Revisionen erhalten, Fehler vorwärts korrigieren. Die Alttabelle bleibt als unveränderte Historienquelle vorhanden; kein automatisches Löschen.

## Nachweise und offene Grenzen

Lokal: synthetische MariaDB, wiederholte additive Migration, getrennte Inhalte/Dateinamen, Speichern/Neuladen, Grundwertwechsel, aktuelle Auswahl, fremde Mandanten, Sysadmin ohne Grants, gesperrte Konten und Rechteentzug, atomare Rücknahme bei Auditfehler, historische veröffentlichte Bilder, Wenzel-Altzuordnung und Wiederholung. Bestehende Design-, WeMail-, Signatur- und Controllerregressionen. Öffentlicher Controller: gültige Veröffentlichung, falscher Mandant/Hash, manipulierte Eingaben und Inhaltsintegrität. PHP-/JavaScript-Syntax und Klassenimporte geprüft. Das Inventarwerkzeug wurde mit synthetischem Dateibaum und striktem Datenbank-Testdouble auf READ-ONLY-Transaktion, Rollback, Mandanten-/Grundwertzählung, Symlink-Ausschluss und Verzicht auf Dateinamen/-inhalte geprüft; ein Produktivlauf steht aus.

Browser lokal bei 1440 und 390 Pixeln: Auswahl, lange Namen, leere Auswahl, geerbter deaktivierter Zustand, Quellenwechsel und Wiederherstellung eigener URL. Desktop-Eingabekanten von Logo, Höhe und Akzentfarbe fluchten (44 px Höhe); mobil kein horizontaler Überlauf. Vorhandene Komponenten verwendet. Grafikrichtlinienprüfung durchgeführt; bestehende projektweite Risikosignale bleiben, neue Auswahl ohne eigene Styles. Produktive Ausgangs-Mailseite lesend aufgenommen; Designverwaltung verweigerte der aktuellen Sitzung den Zugriff.

Produktivdateien und Migration 386 inzwischen lesend bestätigt. Noch nicht aktiviert oder abgenommen. Die aktuelle Benutzer-ID 1 wird vom Werkzeug bereits in der Vorschau als nicht berechtigter Sysadmin abgewiesen; Anmeldung/Übernahme durch einen bestehenden aktiven globalen Sysadmin erforderlich. Kein `--apply` ausgeführt. Vollständige Dateiablagen-Trennung ist ausdrücklich noch offen; siehe `_docs/mandantenfaehigkeit/dateiablagen-auftrag-2026-10-06.md`.
