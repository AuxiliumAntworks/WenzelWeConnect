# Bevorzugter Angebotsversand je Unternehmen

Stand 09.10.2026: isoliert umgesetzt und lokal geprüft, anschließend im normalen Projektordner für den Nutzerupload bereitgestellt. **Nicht hochgeladen, Migration nicht produktiv ausgeführt, Zielsystemabnahme offen.**

## Bedienung und Geltungsbereich

Im bestehenden Unternehmensformular unter „Angebote & Darstellung“ steht „Bevorzugter Angebotsversand“ mit „Keine Vorauswahl“, „Link per E-Mail“ und „PDF im Anhang“. Die Auswahl wird mit den Unternehmensstammdaten gespeichert und lässt sich wieder entfernen. Sie ist eine gemeinsame Eigenschaft des Kundenunternehmens, keine Mandanten- oder persönliche Benutzereinstellung.

In der Angebotsansicht bleibt die Reihenfolge „Link senden“, „PDF senden“ erhalten. Bei einer Präferenz erscheint der passende Button grün und der andere orange. Der Hinweis lautet beispielsweise: „Im Unternehmensstamm ist „PDF im Anhang“ als bevorzugter Versandweg hinterlegt.“ Beide Wege bleiben auswählbar. Bei fehlender Angebotsfreigabe bleiben beide Versandaktionen gesperrt; die Präferenz ist weiterhin als Hinweis erkennbar. Ohne Vorauswahl sind die bisherigen Farben und der bisherige Inhalt unverändert.

Es wird kein Versand ausgelöst. Bestehende Versandcontroller, Mailvorlagen, Freigaben, Empfängerregeln, öffentliche Links, PDF-Inhalte und Archive bleiben unverändert. Die Einstellung ist ausdrücklich eine übersteuerbare Präferenz; sie filtert keine vom Anwender selbst eingefügten Links oder Links aus individuell bearbeiteten Mailvorlagen. Die vorhandene PDF-Standardvorlage verweist auf den PDF-Anhang.

## Bereitstellung

Hochladen: neun Laufzeitdateien plus die additive Migration 402; vollständige Liste und Prüfsummen in `unternehmens-angebotsversand-upload.json`. Tests, Testvorschau und isolierte Nachweise nicht auf den Produktivserver kopieren. Den Upload führt der Nutzer aus.

1. Aktuelle betroffene Dateien sichern; spätere Serveränderungen gegenüber den Manifest-Prüfsummen abgleichen. Keine fremden/parallelen Änderungen überschreiben.
2. Die neuen Service-/View-Dateien und beide CSS-Dateien zuerst hochladen, anschließend die geänderten Services und zuletzt die beiden aufrufenden Views. Die im Manifest angegebene Reihenfolge verhindert fehlende Klassen/Partials. Der bisherige Versand bleibt währenddessen verfügbar.
3. Ausschließlich die SQL-Datei `402_customer_offer_delivery_preference.sql` in der WeConnect-Datenbank ausführen, beispielsweise über die bestehende Datenbankverwaltung. Kein pauschaler Lauf aller offenen Migrationen dieses stark parallel bearbeiteten Projekts. Wiederholtes Ausführen ist unschädlich.
4. Normal neu laden. Vorhandene Inhalts-Hashes in `App\Admin\Layout::staticAssetVersion()` versionieren beide geänderten CSS-Dateien automatisch; kein manuelles Hard-Reload als Einführungsweg.
5. Nach Upload Darstellung und geladene Asset-URLs auf dem Zielsystem lesend abnehmen. Speichern/Versand auf produktiven Datensätzen nur mit dem dafür konkret autorisierten Testfall; bisher kein solcher Test ausgeführt.

Die Migration ergänzt `customers.preferred_offer_delivery ENUM('link','pdf') NULL DEFAULT NULL` mit `ALGORITHM=INSTANT`. Kein Backfill, kein Umschreiben bestehender Kunden oder Angebote. Die Wartezeit auf Metadatensperren ist auf fünf Sekunden begrenzt und wird bei Erfolg auf den vorherigen Sitzungswert zurückgestellt. Bei Sperrkonflikt oder fehlender INSTANT-Unterstützung abbrechen und später erneut prüfen; keine automatische tabellenkopierende Ersatzmigration. Auf isolierter MariaDB 10.11 zweimal erfolgreich, insgesamt rund 61 ms auf synthetischem Kleinstbestand; dies ist kein Lastnachweis für die Produktivdatenbank.

Ohne installierte Spalte bleibt die neue Auswahl deaktiviert; die Angebotsansicht verwendet die bisherige Darstellung. Alte offene Formulare ohne neues Feld erhalten die inzwischen gespeicherte Präferenz. Kontoaktivität, tatsächlicher Akteur und `customers.edit` werden vor dem Schreiben innerhalb der bestehenden Transaktion erneut geprüft; `Auth` verwendet die gemeinsame globale `SysadminAccess`-Regel. Bestehende Mandanten-/Formularbindungen bleiben wirksam.

Rückweg: ausschließlich die abgegrenzten Code-/CSS-Änderungen zurücknehmen, additive Spalte und inzwischen gespeicherte Werte behalten. Keine Datenbankrücksicherung. Historische Angebote, PDFs, Links und Versandprotokolle werden durch diese Funktion nicht verändert.

## Prüfungen und Grenzen

- 13 betroffene bzw. zugehörige Serverquellen per SFTP GET mit strikter Hostschlüsselprüfung vor der Änderung und abschließend lesend abgeglichen; alle stimmen mit der Arbeitsbasis überein. Keine Server-Schreiboperation.
- `customer_offer_delivery_preference_test.php`: echter Formularservice mit isoliertem synthetischem SQL-Adapter, Bearbeiten/Neuanlage, GET und gespeicherte Werte, beide Optionen und Entfernen, ungültige Eingaben, alte offene Formulare, fehlende Migration, Sysadmin ohne Mitgliedschaft/Einzelgrant, normaler berechtigter Editor, Rollenentzug und gesperrtes Konto, echte Angebotsabfrage ohne Übernahme der Präferenz eines anderen Kunden, gerenderte Farben/Hinweise und Freigabesperre.
- `customer_offer_delivery_mariadb_test.php`: echte native MariaDB, ausschließlich netzwerkfreie synthetische Instanz; additive INSTANT-Migration zweimal, Bestands-NULL, beide Werte und Entfernen.
- `offer_show_new_structure_test.php`, `customer_form_sections_test.php` und eingebundene `tenant_customer_payment_form_test.php` erfolgreich; zwölf PHP-Syntaxprüfungen. Vier gerenderte Versandbereiche ohne Präferenz (mit/ohne Freigabe und Portal) bytegleich zur aktuellen Serverreferenz.
- Lokaler Chrome mit tatsächlich gerendertem Unternehmensformular und dem ausgelagerten echten Versandbereich: 1440 × 1000 sowie 390 × 844, Link/PDF/keine Präferenz, Auswahlwechsel, deaktivierte Auswahl ohne Migration, lange Unternehmensnamen, leere/befüllte Ansprechpartner und gesperrter Versand. Keine Seitenüberbreite; neues Feld 44 px hoch, Ansprechpartnerfelder am Desktop beide bei y=682,78125 px mit 44 px Höhe. Rücksprung genau einmal im gemeinsamen Formular-Seitenkopf; Angebotsrücksprung unverändert über `page_back_action()` und Strukturtest gesichert. Die komplette produktive Angebotsseite wurde nicht im Browser abgenommen.
- Bestehendes Formularraster und `w-offer-action-button` beibehalten. Bestandseinschränkung: vorhandene Versandbuttons sind 39 px hoch; die beantragte Farbänderung verändert deren Maße nicht. Kein pauschaler Umbau auf die 44-px-Empfehlung. Gemeinsamer Fokusindikator für diese Farbvarianten ergänzt.
- Grafikcheck: vorher und nachher 468 vorhandene Risikosignale, kein zusätzlicher Treffer. Der vorhandene statische Test `customer_form_new_structure_test.php` scheitert bereits auf der unveränderten Projektbasis an einer inzwischen ausgelagerten UID-Eingabe; nicht durch diesen Auftrag verursacht, nicht beiläufig umgeschrieben.
- Die Vorschau ergänzt nur im Testheader die realen gemeinsamen Headerklassen, damit die bestehenden mobilen Kürzungsregeln korrekt mitgeprüft werden. Keine Änderung des produktiven Headers.

## Offene Abnahme

Nutzerupload, produktive Migration und anschließende Zielsystemprüfung stehen aus. Die automatische Browser-Freigabeprüfung hat die Microsoft-Anmeldung wegen fehlender ausdrücklicher Anmeldeautorisierung abgelehnt; diese Freigabe bzw. eine Anmeldung durch den Nutzer steht weiterhin aus. SFTP-Quellabgleich ersetzt die Browserabnahme nicht. Keine produktive Mail versendet.

Abschlusskriterium: vollständiger Upload und Migration, korrekte Asset-URLs nach normalem Neuladen, beide gespeicherten Präferenzen und fehlende Präferenz in den echten Ansichten auf Desktop/Mobil geprüft; vorhandene Sperrzustände und Linkziele unverändert. Echtversand ist für die Farb-/Präferenzabnahme nicht erforderlich.

Isolierte Arbeitskopie/Nachweise: `/private/tmp/weconnect-customer-delivery-_e3lhy7q`.
