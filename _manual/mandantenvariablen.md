# Mandantenvariablen statt Wenzel-Präfix

Stand 05.10.2026: lokal geprüft und im Projektordner für den Nutzerupload bereitgestellt. Nicht durch diesen Auftrag hochgeladen oder produktiv abgenommen.

## Verhalten

Alle bislang unterstützten Systemvariablen mit `wenzel_` oder `wenzel.` besitzen die entsprechende Schreibweise `mandant_` bzw. `mandant.`. Das betrifft 32 unterschiedliche Namen im Angebotstext und die dort bisher unterstützten 23 Namen in Angebots-Mailvorlagen. Beispielsweise wird `{wenzel_innendienst_telefon}` zu `{mandant_innendienst_telefon}`; Signaturen wie `{wenzel.signatur.innendienst}` werden zu `{mandant.signatur.innendienst}`. Sowohl `{…}` als auch `{{…}}` funktionieren.

Die zentrale Systemvariablenliste, die zugehörigen Editor-Auswahlen und die Hinweise in Bausteinen/Nummernkreisen verwenden die neuen Namen und den Bereich „Mandant“. Die Auswahl der Ansprechpartner bleibt an das jeweilige Angebot gebunden. Die bisherigen Namen bleiben kompatible Aliase. Gespeicherte Vorlagen, offene Formulare und historische Inhalte werden nicht umgeschrieben; vorhandene PDFs und Archive bleiben erhalten. Vorhandene eigene Variablen werden nicht migriert. Eigene Werte mit reserviertem Kontaktvariablennamen überschreiben keine aufgelösten Systemwerte.

Im Mandanten-PDF werden Kontaktwerte ausschließlich aus den zuvor mandantenbezogen autorisierten und erfassten Angebotskontakten gelesen. Keine Live-Abfrage, kein Rückgriff auf den aktuellen Browsermandanten oder globale Wenzel-Kontakte beim Rendern. Innendienst und Kundenbetreuer verwenden die erfassten Rollenzuordnungen; ohne Kundenbetreuer wird der Innendienst verwendet. Allgemeine Kontaktvariablen verwenden die sichtbaren zugeordneten Kontakte mit der bisherigen Rollenpriorität Signatur/Innendienst/Kundenbetreuer/Kontakt. Fehlende Werte bleiben leer, Telefon verwendet ersatzweise Mobiltelefon. Die bereits bewusst leeren Abteilungsvariablen bleiben leer. Anrede, Vor- und Nachname werden bei neuen PDF-Datenständen zusätzlich erfasst; fehlende Felder alter Datenstände werden nicht aus aktuellen Stammdaten rekonstruiert. Signaturgrafiken, Formatierung und Integritätsprüfungen bleiben bestehen.

Der alte Text-/Mailpfad behält seine vorhandene Kontakt- und Verfasserauflösung und seine bestehenden Zugriffsgrenzen. Diese Änderung aktiviert keinen bisher gesperrten Mandantenablauf und erweitert keine Versandberechtigung.

## Bereitstellung

Der vollständige Uploadumfang mit Reihenfolge und SHA-256 steht in `mandantenvariablen-upload.json`. Es sind elf Laufzeitdateien; Tests und Dokumentation sind separat ausgewiesen. Keine Datenbankmigration, kein Aktivierungsschalter, keine CSS-/JavaScript-Änderung und kein Composer-Paketupdate erforderlich. Neue Klasse `app/Tenancy/TenantOfferPdfContactVariables.php` vor ihrem Aufrufer bereitstellen; Variablenauflösung vor den Katalogen/Hinweisen ausliefern. Dateien vollständig temporär übertragen und atomar ersetzen. Vorher die betroffenen Serverfassungen sichern und mit dem Ausgangsstand vergleichen.

Die Änderungen an `app/Views/settings/tenant-offer-numbering.php` sind ausschließlich die Variablenhinweise auf der bereits lokal vorbereiteten Nummernkreisseite; deren bestehende Controller-/Migrationsvoraussetzungen werden durch dieses Paket nicht ersetzt oder aktiviert. Parallele Änderungen wurden erhalten. Kein pauschaler Projektupload erforderlich.

Ein Rückweg darf keine Datenbank zurücksetzen. Solange keine Vorlage die neuen Namen verwendet, kann das abgegrenzte vorherige Dateipaket wiederhergestellt werden. Nach Nutzung der neuen Namen muss bei einem Rückweg die Alias-Unterstützung erhalten bleiben; kein blindes Zurückrollen auf einen Stand, der `mandant…` nicht kennt.

## Nachweise und offene Abnahme

- Produktive Variablenübersicht am 05.10.2026 lesend aufgenommen: elf Systemzeilen mit Wenzel-Präfix; keine produktiven Schreib- oder Versandtests.
- Syntax aller elf Laufzeitdateien bestanden. 30 vorhandene/ergänzte PDF-Testprogramme bestanden. Textvariablen-, Kundenbetreuer-, Katalog-, Renderer-, Signatur-, Mailvorlagen-, Editor.js-, Unternehmensvariablen- und Nummernkreisregressionen bestanden.
- Neue Tests `mandant_variable_aliases_test.php` und `tenant_offer_pdf_contact_variables_test.php`: alte/neue Namen, beide Klammerformen, Angebotstrennung, zwei synthetische Mandanten, falsche Referenzen, fehlende Kontakte, Mobiltelefon-/Kundenbetreuerrsatz, HTML-Escaping, Signaturgleichheit, keine Live-Abfragen im PDF und Vorrang der Systemwerte vor eigenen Variablen.
- Zentrale Tabelle lokal vor/nach bei 1440 × 1000 und 390 × 844 visuell verglichen; alle elf umbenannten Variablen bleiben innerhalb ihrer Zellen. Bestehendes Tabellen-/Header-/Signaturmuster weiterverwendet. Die bereits vorhandene horizontal scrollbare mobile Tabelle bleibt erhalten; keine allgemeine mobile Richtlinienkonformität behauptet. Die drei unverändert aufgebauten Hinweisblöcke in Bausteinen/Nummernkreisen wurden per Quellvergleich, nicht auf ihren vollständigen Zielseiten visuell abgenommen.
- Synthetisches PDF mit Kontaktwerten und Signatur gerendert und betroffene Seite visuell geprüft; alte/neue Signaturvarianten liefern identisches HTML. Grafikrichtlinienprüfung ausgeführt: 458 bestehende Risikosignale, keine neue Gestaltung im Paket.
- **Offen vor Upload:** Serverdateiabgleich. FTPS-Verbindung mit Zertifikatsprüfung und Anmeldung erfolgreich, aber Datenkanal bei beiden lesenden Versuchen im Zeitlimit. Keine Serverdateien geändert. Lokaler Ausgangsstand vor Übernahme erneut unverändert bestätigt.
- **Offen nach Nutzerupload:** Normales Neuladen der produktiven Variablenliste und Editor-Auswahl, vollständige Desktop-/Mobilansicht der betroffenen Seiten sowie alte/neue Variablen in einem konkret autorisierten Testangebot/PDF prüfen. Keine produktiven Teständerungen oder Nachrichten ohne passenden Testfall. Erst danach produktive Abnahme dokumentieren.
