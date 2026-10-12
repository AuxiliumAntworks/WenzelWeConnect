# Angebotsbaustein: einzeilige Iconleiste

Stand: 08.10.2026 – lokal geprüft und im Projektordner für den Nutzerupload bereitgestellt; nicht hochgeladen, produktive Abnahme offen.

## Änderung und gemeinsames Muster

Die fünf bisherigen Aktionen verwenden `wc-button--icon` mit 44 × 44 px Klickfläche. Schließen, Lucide-Diskette (wie Mandantenleiste), Übersicht, Weiter-Pfeil und Fertig-Haken bleiben in einer Zeile. Reihenfolge, bestehende Farb-Tokens, Formularwerte, Ziele und Speicherlogik bleiben erhalten. Vollständige Aktionsnamen stehen als visuell verborgener Text für Screenreader bereit; bisherige erklärende Tooltips und Tastaturfokus bleiben erhalten. Statusauswahl am Desktop daneben, bis 700 px darüber. Bis 380 px kleinere vorhandene Abstandstokens, damit alle fünf Aktionen auch bei 320 px innerhalb der Fläche liegen. Die ausdrücklich beauftragte mobile Einzeiligkeit ist als begrenzte Ausnahme zur allgemeinen Umbruchregel dokumentiert.

## Upload

Nur diese zwei Laufzeitdateien aus `angebotsbaustein-iconleiste-upload.json` zusammen hochladen:

1. `public/assets/design-system/wc-design-system.css`
2. `app/Views/offers/block-edit.php`

Keine Migration, kein neues JavaScript, keine gesonderte Aktivierung. Das gemeinsame Layout versioniert das CSS bereits per SHA-256-Inhalts-Hash. Vor Upload Serverdateien sichern und vollständig/atomar ersetzen. Rückweg: die zwei gesicherten Dateien gemeinsam zurückspielen; keine Datenbankrücknahme. Andere parallele Projektänderungen nicht pauschal mit hochladen. Tests, Dokumentation und isolierte Vorschau sind kein Laufzeit-Upload.

## Nachweise und Grenzen

- Produktive Zusatzleistungsansicht lesend aufgenommen: alle fünf Aktionen, Statusauswahl und Rücksprung im gemeinsamen Kopf. Beide betroffenen Serverdateien vor Umsetzung und vor Bereitstellung per SFTP mit Hostschlüsselprüfung gelesen; identisch zum lokalen Ausgangsstand.
- Isolierte Vorschau mit synthetischer In-Memory-SQLite-Fixture und tatsächlicher Baustein-View. Desktop 1440 px sowie Mobil 390/320 px visuell einschließlich langer Überschrift, Textfläche, Statusauswahl und Leiste geprüft. DOM-Messung bei 1440/1024/768/390/320 px: alle fünf Ziele 44 × 44 px, gleiche Oberkante, innerhalb der Leiste, kein horizontaler Seitenüberlauf. Ein zunächst bei 320 px festgestellter Überstand wurde behoben und erneut visuell sowie per DOM geprüft.
- Rücksprung lokal bei allen fünf Breiten genau einmal im gemeinsamen Kopf; fünf Editorvarianten zusätzlich per PHP-DOM-Test abgesichert. Unveränderte produktive Mobilansicht nicht separat aufgenommen.
- Alle vier Speicheraktionen mit synthetischen Daten im Browser bis zum Submit-Ereignis geprüft: `save`, `save_overview`, `save_next`, `finish_save_next`; verstecktes Aktionsfeld stimmt jeweils überein, vorhandener Inhalt bleibt im Formularpayload. Tab-Reihenfolge, sichtbarer Fokus und Enter-Speichern geprüft. Testfixture fängt die Submission ab: kein Datenbank-Speicher-/Wiederladetest und keine produktive Schreibaktion. Ein vorheriger lokaler POST-Versuch wurde von Chrome mit `ERR_BLOCKED_BY_CLIENT` abgewiesen.
- PHP-Syntax, `offer_block_header_back_test.php` einschließlich Icon-/Formularregression in fünf Editorvarianten, `offer_block_edit_new_structure_test.php`, `offer_block_actions_new_structure_test.php` und Design-System-Audit bestanden. Bestehenden Browserregressionstest um Einzeiligkeit, Mindestklickfläche und Begrenzung ergänzt; JavaScript-Syntax geprüft, dessen vollständiger automatisierter Lauf nicht ausgeführt. Die genannten Browserprüfungen erfolgten separat über die Browsersteuerung.
- Grafikprüfung: weiterhin 468 bestehende repositoryweite Risikosignale; keine neue Fundstelle durch diese Änderungen. Keine Änderung an Backend, Rechten oder PDF; dafür keine neue Gesamtprozessabnahme behauptet.

## Offene Zielsystemabnahme

Nach Nutzerupload normal neu laden: neuen CSS-Hash, initialisierte Icons, Tooltips/Fokus, einzeilige Aktionen auf Desktop/Mobil und unveränderten Rücksprung prüfen. Die produktiv konfigurierte Farbgebung bleibt über bestehende Tokens erhalten und ist im Zielsystem mitzuprüfen. Status bleibt bis dahin **bereitgestellt, nicht produktiv abgenommen**.
