# Bausteine direkt in bisherige Logistikgruppen ziehen

Stand: 08.10.2026. Lokal isoliert geprüft und im normalen Projektordner zum Nutzerupload bereitgestellt. **Noch nicht hochgeladen oder im Zielsystem abgenommen.**

## Beauftragte Bedienung

Nutzerentscheidung: Die bestehende Gruppe „Logistik-Leistungen“ bleibt bestehen; keine Umwandlung in eine Leistungsgruppe „Stückgut“. Die gesamte bisherige Gruppenzeile ist nun ein Ablageziel für den vorhandenen Ziehgriff. Loslassen speichert über den vorhandenen POST-Speicherweg. Alternativ funktioniert „Gruppe zuordnen“ bzw. Enter am Griff auch für bisherige Logistikgruppen.

Gruppentitel, Gruppentext, bestehende Kinder und individuelle Bausteininhalte bleiben erhalten. Nur ausdrücklich verschobene Bausteine erhalten eine Zuordnung. Bestehende Kinder bleiben in ihrer bisherigen Reihenfolge; zugezogene Bausteine werden dahinter angefügt und lassen sich untereinander reihen. Bedingungen behalten ihre Ausgabe am Angebotsende mit Gruppenbezeichnung. Die bisherige Gruppe hat keine neue Leistungsart; Leistungsartbeschränkungen für benannte Leistungsgruppen bleiben unverändert. Basis-/Kontaktbausteine und Gruppen lassen sich nicht als Unterbausteine verschachteln.

Die vorhandene Struktur, Nummerierung, PDF-Ausgabe und Kopierzuordnung verwenden dieselbe ausdrückliche Mitgliedschaft. Beim bisherigen Entfernen einer Logistiküberschrift bleiben die Kinder erhalten; neue Zuordnungen werden dabei atomar gelöst. Dieser vorhandene Entfernungsweg funktioniert auch bei abgeschalteter neuer Gruppenbedienung. Bestehende fachliche Prüfungen, Kontosperren, Live-Sysadminprüfung, Rollenentzug, Angebotssperren, CSRF, Versionsprüfung und atomare Gruppenprotokollierung bleiben wirksam.

## Upload

Die **neun Laufzeitdateien** mit SHA-256 und überprüfter Serverbasis stehen in [angebotsbausteine-in-bestandsgruppe-ziehen-upload.json](angebotsbausteine-in-bestandsgruppe-ziehen-upload.json), in empfohlener Uploadreihenfolge. Ausschließlich diese Dateien hochladen, keine Ordner-/Projektpauschale. Tests und lokale Router nicht hochladen.

Vor dem Nutzerupload die neun Serverdateien sichern. Die Serverbasis wurde vor Umsetzung und unmittelbar vor Bereitstellung erneut per SFTP lesend verglichen: alle neun Dateien stimmten mit der lokalen Ausgangsbasis überein. Parallel vorhandene Änderungen im Projekt wurden erhalten. Upload startet ausschließlich der Nutzer.

Keine neue Migration und kein neues Flag. Voraussetzung bleibt das bereits installierte Gruppenschema 398 und die aktivierte Gruppenbedienung. Die JS-URL erhält über den bestehenden `hash_file`-Mechanismus automatisch den neuen Inhalts-Hash. Nach Upload normal neu laden und die ausgelieferte URL gegen das Manifest prüfen.

Vor der ersten Verwendung können gesicherte Dateien zurückgenommen werden. **Nach der ersten Zuordnung zu einer Altgruppe nicht pauschal alte PHP-Dateien zurückspielen:** Die ausdrücklichen Zuordnungen benötigen die kompatible Struktur-/PDF-Aufbereitung. Bei Problemen Gruppenbedienung vorübergehend deaktivieren, kompatible Leser installiert lassen und vorwärts korrigieren. Keine Datenbankrücksicherung über zwischenzeitliche Änderungen.

## Prüfungen

- Isolierte MariaDB mit synthetischen Angeboten: Zuordnung zur unveränderten bisherigen Gruppe; unveränderte vorhandene Kinder, Titel, Texte, Preise und Status; bestehende/neue Gruppe wechseln; Kopierbezüge; Entfernen ohne Kinderverlust; Bedingungen am Ende.
- Aktiver Sysadmin ohne Mitgliedschaft/Einzelgrant, normaler Bearbeiter, fehlendes Recht, gesperrter Sysadmin, Rollenentzug, fremdes Angebot, veralteter Stand sowie atomarer Rollback bei Protokollfehler. Bestehende Gruppen-/Vorlagen-/Basis-Regressionen bestanden.
- JavaScript-Regression: Altgruppe als Ziel, Typbeschränkungen neuer Gruppen, Einfügeposition, getrennte Bedingungen, Escape, Pointer-Abbruch, Loslassen außerhalb, keine Gruppenverschachtelung, Tastaturalternative.
- Elf weitere passende PHP-Regressionen bestanden: Gruppen-PDF, Frachtkopie, gemeinsamer Rücksprung, Bausteinreihenfolge, hierarchische Nummerierung, Angebotsnummerierung, Zuschlagsreihenfolge, Logistik-PDF-Renderer/-Kontext, Architektur der Bausteinaktionen und Mandanten-PDF-Struktur. Der Kopiertest meldet bestehende Fixture-Warnungen zur fehlenden Spalte `c.default_sales_contact_id`; der Test selbst besteht.
- Echter lokaler Browser: direktes Ziehen in die vorhandene Gruppenzeile gespeichert; Tastaturalternative; mobile Formularzuordnung gespeichert und nach normalem Neuladen bestätigt. Desktop 1440 × 1000 und Mobil 390 × 844 visuell geprüft, langer Bausteinname, leere/befüllte Zielauswahl. Desktop-Feldpaar fluchtet bei 44 px Höhe. Rücksprung genau einmal über gemeinsamen Kopf und `page_back_action()` auf beiden Ansichten. Geprüftes JS-Asset: neuer Inhalts-Hash nach normalem Neuladen.
- Bestehende Ziehgriff-/Tabellen-/Formularkomponenten und hellblaue Zielmarkierung verwendet; keine CSS-, Layout- oder Buttonänderung. Die bisherige horizontal scrollbare Bausteintabelle bleibt auf schmaler Ansicht bestehen; keine pauschale Umgestaltung. Bestehender Statushinweis kann beim Beginn des Ziehens Platz beanspruchen; keine Änderung dieses Bestandsverhaltens.
- Zwei synthetische PDFs mit je zwei Seiten erzeugt und sämtliche Seiten gerendert/visuell geprüft; Altgruppe und benannte Leistungsgruppen. Texte jeweils genau einmal, Preis unverändert, keine Überlagerung, Bedingungen mit Gruppentitel am Ende.
- Endgültige PHP-/JS-Syntax bestanden. Grafikcheck Exit 0; 468 Hinweise auf vorhandene projektweite Muster, keine neue CSS-Regel.

Reproduzierbar: `bash tools/local-test/legacy-group-drag-mariadb.sh start`, danach `php tests/offer_service_groups_mariadb_test.php --drag-ui`; JS-Test: `node tests/offer_legacy_group_drag_test.js`. Lokale Vorschau: `php -S 127.0.0.1:8779 -t public tests/support/offer_legacy_group_drag_router.php`. Die Vorschau verwendet ausschließlich die synthetische Datenbank am separaten lokalen Socket. Abschließend `bash tools/local-test/legacy-group-drag-mariadb.sh stop`.

## Offene Abnahme

| Punkt | Status / Abschlusskriterium |
|---|---|
| Nutzerupload | Offen: neun Manifestdateien vollständig übertragen |
| Ausgelieferte Oberfläche | Offen: normal neu laden, Asset-Hash und Gruppen-Ablageziel im Zielsystem auf Desktop/Mobil prüfen |
| Produktive Schreibabnahme | Offen: konkret autorisierter Testfall; Angebot 666 wurde nicht für Schreibtests verwendet |
| Reales Touchgerät | Offen: lokale Mobilansicht und Formularalternative geprüft, keine Prüfung an einem physischen Touchgerät |

Freigabe, Versand, Kundenlink und Archiv wurden nicht produktiv ausgelöst. Die neue Bedienung ist bis zum Nutzerupload nicht auf dem Server verfügbar.
