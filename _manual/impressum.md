# Mandantenbezogenes Impressum

Stand: 15.10.2026. Nutzerauftrag: Impressumsseite, Link in der WeConnect-Fußzeile; mandantenfähig. Der zunächst genannte Eintrag im Usermenü wurde durch den Fußzeilenauftrag ersetzt.

## Bedienung und Datenpflege

Der gemeinsame Footer enthält „Impressum“ mit Ziel `/system/impressum`. Die Seite gehört zum angemeldeten WeConnect-Bereich und verwendet den aktuell zulässigen Arbeitsmandanten aus `TenantWorkspace`, einschließlich Domainbindung. Ein URL-Parameter kann keinen anderen Mandanten auswählen. Ohne Arbeitsmandanten erscheint ein Auswahlhinweis. Keine öffentliche Freischaltung, keine Änderung der Kundenportal-Fußzeile.

Quelle sind ausschließlich die bereits gespeicherten zentralen Firmendaten des Mandanten (`tenant_company_contacts.central_json`). Pflege wie bisher unter **Einstellungen → Mandanten · Firmendaten** (`/system/settings/tenant-company-contact`), Bereich **Zentrale**: Firmenname, Straße, PLZ, Ort, Land, Telefon, E-Mail, Website, UID, Firmenbuchnummer, Firmenbuchgericht und weitere rechtliche Angaben. Weitere erforderliche Angaben, etwa Vertretung oder Aufsichtsbehörde, gehören in die vorhandenen rechtlichen Angaben. Die bestehende Administration mit Berechtigungen, Versionskontrolle und Audit bleibt unverändert. Es gibt kein neues Textarea-Feld und keine Editoränderung.

Keine Übernahme von Wenzel-Webseitentexten, globalen Standardkontakten, anderen Mandanten oder Signaturdaten eines anderen anbietenden Unternehmens. Fehlende Unternehmens-/Rechtsdaten werden sichtbar kenntlich gemacht. Die Anzeige ist keine rechtliche Vollständigkeitsprüfung; die inhaltliche Freigabe und Aktualität liegt beim jeweiligen Betreiber. Länder werden ausgeschrieben. Inhalte werden HTML-escaped, Zeilenumbrüche bleiben erhalten; Website-Links erlauben nur gültiges HTTP/HTTPS, E-Mail-Links nur gültige Adressen. Gespeicherte Telefonnummern und sonstige Stammdaten werden nicht geändert.

## Projektangaben

Auf ausdrücklichen Nutzerauftrag erscheint bei allen Mandanten zusätzlich **Projekt WeConnect**: „Projektidee und Umsetzung“ mit „Werner Moritz“ in der nächsten Zeile, Projektstart **01.06.2026**, Werkzeuge **Visual Studio, ChatGPT, Claude**. Diese projektweiten Angaben werden getrennt von den mandantenspezifischen Betreiberangaben ausgegeben und sind auch ohne ausgewählten Arbeitsmandanten sichtbar.

## Uploadumfang

Diese fünf Dateien zusammen aus dem normalen Projektordner hochladen:

- `app/Admin/Layout.php`
- `app/Http/routes.php`
- `app/Http/Controller/ImprintController.php`
- `app/Services/TenantImprintService.php`
- `app/Views/legal/imprint.php`

Keine neue Migration, kein Aktivierungsschalter und keine neuen CSS-/JS-Dateien. Voraussetzung sind die vorhandene Mandanten-/Arbeitsplatzstruktur und die Firmendaten aus Migration 349. Keine Migration allein für diesen Upload ausführen. Bei fehlendem Schema erscheint eine neutrale Nichtverfügbarkeitsmeldung; es gibt keinen mandantenfremden Rückfall. Erst neue Controller-/Service-/View-Dateien, danach Layout und Routendatei übertragen, damit kein Link auf eine fehlende Implementierung zeigt. Regulären Sicherungs-/Uploadprozess verwenden.

Vorbereitung außerhalb des Uploadkontexts unter `/private/tmp/weconnect-impressum-lwfi6hed`. `Layout.php` und `routes.php` wurden lesend über die vorhandene SFTP-Verbindung vom Zielserver abgerufen: beide entsprachen vollständig dem lokalen Ausgangsstand. Die Übernahme in den Projektordner erhält sämtliche bestehenden Änderungen. Keine Serverdatei hochgeladen, keine produktiven Daten geändert. Prüfsummen des Pakets stehen in `impressum-upload.json`.

Rückweg: ausschließlich den Impressumslink und die deklarative Route entfernen; die drei neuen PHP-Dateien können danach entfernt werden. Aktuelle parallele Änderungen erhalten. Kein Datenbank-Restore erforderlich.

## Sicherheitsumfang / NIS2

Neue rein lesende Route mit `Router::LOGIN` und zusätzlichem Login-Aufruf im Controller; bestehende Anmeldung, MFA und Geräteprüfung bleiben wirksam. Datenabfrage prüft Kontostatus, Mandantenfreigabe, Arbeitsplatzfreigabe sowie Mitgliedschaft oder die gemeinsame globale `SysadminAccess`-SQL-Regel im selben Abfragestand. Sysadmin benötigt keinen Einzelgrant; Rollenentzug und gesperrte Konten wirken beim nächsten Zugriff. Keine neuen Rollen-/Mitgliedschaftsvergaben oder Schreibwege. `Cache-Control: private, no-store` verhindert die Wiederverwendung mandantenspezifischer Antworten. Fehler zeigen keine Datenbankdetails; das Serverlog erhält nur den Ausnahmetyp. Keine neuen externen Ressourcenabrufe, Abhängigkeiten, Secrets, Jobs oder Versandaktionen. Bestehende Sicherungs-, Vorfall- und Zuständigkeitsregeln aus `07-sicherheit-und-notfall.md` gelten weiter.

Offizielle Grundlagen am 15.10.2026 geprüft: [Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), [österreichisches NISG 2026](https://ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), [§ 51: Inkrafttreten und Übergänge](https://ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273912/NOR40273912.html). Der allgemeine Anwendungsbeginn ist 01.10.2026; konkrete Unternehmensbetroffenheit, sektorale Einordnung, Registrierungs- und Meldepflichten sind organisatorisch je Rechtsträger zu klären. Dieses Arbeitspaket trifft dazu keine neue rechtliche Einstufung und behauptet keine NIS2-Konformität. Die technische Umsetzung folgt unabhängig davon den bestehenden projektweiten Schutzvorgaben.

## Prüfungen und Abnahmegrenze

- PHP-Syntax der fünf Laufzeitdateien und der PHP-Testdateien erfolgreich.
- `tests/tenant_imprint_mariadb_test.php`: eigene lokale MariaDB ohne Netzwerk, eigene kurzlebige Datenbank und ausschließlich synthetische Daten. Mandantenwechsel und -trennung, kein URL-Override, leere Daten ohne Fremdfallback, Mitgliedschaftsentzug, aktiver globaler Sysadmin ohne Mitgliedschaft, gesperrter Sysadmin/Benutzer, Rollenentzug, Superadmin ohne Zusatzrecht, technische Freigabe, unbekannte Domain sowie sichere Links und Routendeklaration bestanden. Testdatenbank anschließend gelöscht.
- `tests/imprint_controller_test.php`: Anmeldung vor Datenzugriff, fehlender Arbeitsmandant, 403 bei entzogenem Zugriff und neutrale 503-Fehlermeldung ohne interne Details bestanden.
- `tests/tenant_imprint_browser_test.cjs`: 18 Kombinationen aus 320/390/1440 px und Normal-/Langtext-/Leer-/Kein-Mandant-/Sysadmin-/XSS-Zuständen bestanden. Footerlink, Tastaturfokus, Rücksprung und alle ausdrücklich vorgegebenen Projektangaben geprüft; keine horizontalen Überläufe oder JavaScript-Fehler. Desktop zweispaltig, Mobil einspaltig. Gemeinsame echte `pageStart`-/`pageEnd`-Methoden; DB-abhängige Navigation und Shell in der Fixture ersetzt. Vollständige neue Inhaltsfläche samt Footer bei Desktop/Mobil visuell geprüft, einschließlich langer und leerer Inhalte. Rücksprung genau einmal über `page_back_action()` im gemeinsamen Kopfbereich. Vorher-Footer ohne Link mit Nachher verglichen. Screenshots: `_docs/pruefnachweise/impressum/`.
- Gemeinsame Muster: `wc-page-header`, `wc-section` mit `wc-section__heading`/`wc-section__title`/`wc-section__body`, vorhandenes responsives UIkit-Raster und unveränderter Footerstil. Strenger Design-System-Audit der neuen View erfolgreich. Grafikprüfung: 459 Bestandssignale, kein neues Signal in der Impressumsview; keine nebenläufige Gestaltungskorrektur.
- Allgemeiner Routentest `tests/router_declarative_permissions_test.php` scheitert schon im unveränderten Ausgangsstand an `GET /system/login/device-request must not be declared public`. Derselbe Fehler nach Änderung; nicht Bestandteil dieses Auftrags. Die neue Route wurde separat erfolgreich geprüft.

Status: lokal geprüft und im Projektordner für Nutzerupload bereitgestellt. Upload und produktive Abnahme offen. Nach Nutzerupload bei normalem Neuladen Footerlink, Rücksprung und vollständige Seite auf Desktop/Mobil sowie Inhalt nach Mandantenwechsel im Zielsystem lesend prüfen. Es wurden keine Änderungen an operativen Datensätzen zum Testen vorgenommen. Noch keine Prüfung mit echten produktiven Firmendaten; rechtliche Vollständigkeit und Aktualität der gespeicherten Inhalte sind nicht bestätigt. Loginseite und öffentliche Kundenportale gehören nicht zum geänderten Umfang.

## Textkorrektur 16.10.2026

Projektangabe auf Nutzerauftrag geändert zu „Projektidee und Umsetzung“, darunter „Werner Moritz“. Bestehender Absatz, Section, Rücksprung und sonstige Inhalte bleiben erhalten. Nur `app/Views/legal/imprint.php` erneut hochladen; keine Migration oder Assetänderung. Die Ausgangsdatei wurde lesend mit dem Server abgeglichen und war identisch. Syntax, strenger Design-Audit und vorhandene Browserregression (18 Kombinationen) bestanden; Desktop/Mobil samt Rücksprung visuell geprüft. Rein statische Textänderung ohne Änderung von Zugriffen, Datenflüssen oder Sicherheitsmaßnahmen. Im Projektordner bereitgestellt; Upload und Zielsystemprüfung der Textkorrektur offen.
