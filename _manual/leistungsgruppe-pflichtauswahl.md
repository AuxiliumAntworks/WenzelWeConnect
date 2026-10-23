# Leistungsgruppe ausdrücklich auswählen – 20.10.2026

Nutzerauftrag: keine automatische Zielgruppenerkennung beim Laden eines Bausteins; fehlende Auswahl unmittelbar im Formular anzeigen.

Die Auswahl beginnt mit „Bitte auswählen“ und ist für leistungsbezogene Bausteine erforderlich, auch bei nur einer passenden Gruppe. Native Formularvalidierung verhindert das Absenden. Das sichtbare Feld erhält `aria-invalid`, den bestehenden roten Rahmen und eine verknüpfte Fehlermeldung; es wird gescrollt und fokussiert. Eingaben bleiben erhalten, nach gültiger Auswahl verschwindet die Markierung. Der Service lehnt eine fehlende, leere, nullwertige oder negative Gruppen-ID ebenfalls ab, ohne eine Gruppe zu ermitteln.

Basisbausteine (z. B. Deckblatt, Einleitung) behalten ihre bisherige angebotsweite Verwendung ohne Gruppenzuordnung. Wiederholte Destinationen verwenden weiterhin den bestehenden Dialog „bestehende oder neue Leistungsgruppe“. Auch dort wird keine Gruppe automatisch vorgeschlagen; eine zuvor ausdrücklich gewählte bzw. wiederhergestellte Auswahl bleibt erhalten. Bei fehlender bestehender Gruppe bleibt der Dialog mit Fehler und Fokus geöffnet. Neue Gruppen entstehen weiterhin ausschließlich nach ausdrücklicher Wahl in der vorhandenen Transaktion.

## Bestand und Prüfung

- Produktives Angebot 669 und seine Auswahl ausschließlich lesend aufgenommen. Betroffene Serverdateien vor Umsetzung und unmittelbar vor Bereitstellung per SFTP GET mit strikter Hostschlüsselprüfung abgeglichen: unverändert und gleich dem lokalen Ausgangsstand. Der zentrale Pflichtfeldrahmen ist auf dem Server bereits vorhanden; kein CSS-Upload erforderlich.
- Isolierte Arbeitskopie, Serverausgangsstände und Dateisicherungen: `/private/tmp/weconnect-group-assignment-20261020/`. Keine Produktivkonfiguration in der Testkopie, keine produktiven Schreibtests.
- `tests/offer_destination_group_choice_mariadb_test.php` einschließlich erweiterter `offer_service_groups_mariadb_test.php`: ausdrückliche Auswahl auch bei einer passenden Gruppe, fehlend/leer/0/negativ, unveränderte Daten und Ereignisse bei Ablehnung; erfolgreiche bestehende/neue Gruppen, Speicherung und erneutes Lesen, Basisbausteine, Rollenentzug, Kontoaktivität, Bearbeitungssperre und atomarer Rollback bestanden.
- `tests/tenant_offer_service_groups_mariadb_test.php`: fehlende Gruppenwahl, Mandanten-/Objektgrenzen, aktive Sysadmins, normale Bearbeiter, Rollen-/Rechteentzug, Revisionskonflikte, Parallelzugriffe und atomare Ereignisse bestanden. Die reguläre separate Testinstanz war nicht erreichbar. Ausschließlich im isolierten Harness wurde der bereits geprüfte lokale Socket `-servicegroups` zusätzlich zugelassen; diese Harness-Anpassung wird nicht übernommen. Synthetische Testdatenbanken wurden vom Test wieder entfernt.
- `tests/offer_destination_group_choice_view_test.php`: Pflichtauswahl, kein Automatik-Eintrag, Inhaltsversionierung, Dialogsichtbarkeit, signierter Mandantenkontext und einmaliger Header-Rücksprung bestanden. PHP-/JS-Syntax geprüft.
- Browserprüfung der echten View mit synthetischen Daten: Desktop 1440 × 1000 und Mobil 390 × 844; fehlende und gültige Gruppe, lange Bezeichnung, Such-/Bausteinauswahl bleibt erhalten, Fokus und Fehlerentfernung, Basisbaustein ohne Gruppe, erste und wiederholte Destinationen, eine bzw. mehrere zulässige Gruppen, bestehende/neue Gruppe und signierter synthetischer POST. Kein horizontaler Überlauf in der geprüften mobilen Formularansicht; keine JS-Fehler. Neuer Gruppenpfad nach abschließender Änderung erneut geprüft.
- Vorhandene UIkit-Felder und Buttons, `aria-invalid`/gemeinsame Fehlerfarbe sowie bestehender Dialog mit `wc-form-grid`/`wc-field`. Keine neue lokale Gestaltung; Rücksprung unverändert über `page_back_action()` im gemeinsamen Kopf. Grafikrichtliniencheck: 468 vorhandene Risikosignale, keine neuen CSS-Regeln. Nicht betroffene Ansichten und PDFs wurden nicht neu visuell abgenommen; kein physisches Mobilgerät geprüft.

## Performance, Sicherheit und Betrieb

Keine neuen Datenbank-, Schema- oder externen Aufrufe. Die Pflichtinformation nutzt die vorhandenen Katalogdaten und dieselbe Basisbausteinerkennung wie der Service. Im Browser wird der Katalog einmal in einer Map indexiert; die Auswahlprüfung benötigt keinen Serveraufruf. Ein kleines, inhaltsversioniertes Asset kommt hinzu. Keine Laufzeit-/Lastverbesserung behauptet; keine Lastmessung erforderlich für diese begrenzte Formularvalidierung.

Bestehende CSRF-, Signatur-, Revisions-, Berechtigungs-, Sysadmin-, Mandanten-, Katalog- und Sperrprüfungen bleiben verbindlich. Die neue Clientprüfung ist keine Berechtigung und ersetzt keine Serverprüfung. Kein neues Secret, keine Abhängigkeit, keine Runtime-URL und keine Änderungen an MFA, Backups oder Meldewegen.

NIS2: sichere Änderung, Zugriffsschutz, Regressionen und atomarer Rollback im betroffenen Umfang berücksichtigt. [NISG 2026, RIS-Fassung vom 20.10.2026](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065) geprüft: Einrichtungszuordnung nach §§ 24–28, Risikomanagement § 32, Inkrafttreten/Übergänge § 51 (grundsätzlich neun Monate nach Kundmachung zum nächsten Monatsersten). Die [Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) bleibt Referenz; der Direktabruf lieferte keinen auswertbaren Volltext. Keine neue rechtliche Einrichtungszuordnung oder Konformitätsbehauptung. Betriebliche Zuständigkeiten und Meldewege bleiben im Sicherheits- und Notfallhandbuch.

## Nutzerupload und offener Abschluss

Vier zusammengehörige Laufzeitdateien mit SHA-256 stehen in [leistungsgruppe-pflichtauswahl-upload.json](leistungsgruppe-pflichtauswahl-upload.json):

1. `public/assets/admin/offer-block-group-validation.js` (neu)
2. `public/assets/admin/offer-destination-group-choice.js`
3. `app/Services/OfferServiceGroupService.php`
4. `app/Views/offers/show.php`

Zuerst Assets, danach Service und View vollständig übertragen. Keine Migration oder Aktivierung erforderlich. Projektweiter Upload umfasst auch parallele Änderungen; das Manifest grenzt nur diesen Auftrag ab. Vorhandene offene alte Formulare werden nicht automatisch abgesendet oder überschrieben. Ohne ausdrückliche Gruppe lehnt der neue Service alte Requests sicher ab; die neue Formularvalidierung steht nach normalem Neuladen bereit. Rückweg ausschließlich über die gesicherten vier Dateien, ohne Datenbankrücksicherung.

Status: lokal geprüft und im normalen Projektordner bereitgestellt; kein Agentenupload. Offen nach Nutzerupload: auf dem Zielsystem bei normalem Reload beide Asset-URLs/Inhaltshashes und initialisierte Pflichtauswahl auf Desktop/Mobil prüfen. Fehlende Gruppe muss ohne Request im Formular bleiben; diese Prüfung speichert nichts. Fachliche produktive Schreibabnahme nur mit konkret autorisiertem Testfall. Bereitstellung ist keine produktive Abnahme.
